"""
TRITON SECURITY – Laravel szenzor platform.

Konfigurálás configuration.yaml-ban:
  sensor:
    - platform: triton_laravel
      megrendeles_id: 1
      laravel_url: "http://127.0.0.1:8000"
      webhook_secret: !secret triton_webhook_secret
      scan_interval: 300

Létrehozott szenzorok:
  sensor.triton_megrendeles_statusz   – megrendelés aktuális státusza
  sensor.triton_szerviz_nyitott       – nyitott szervizjegyek száma
  sensor.triton_utolso_szinkron       – utolsó sikeres szinkronizáció időpontja
  sensor.triton_eszkozok_online       – online entitások száma

Létrehozott szolgáltatások:
  triton_laravel.webhook              – aláírt esemény küldése a Laravelnek
  triton_laravel.szerviz_bejelentes   – aláírt szervizbejelentés küldése
"""

from __future__ import annotations

import hashlib
import hmac
import json
import logging
from datetime import datetime, timedelta
from typing import Any

import requests
import voluptuous as vol

from homeassistant.components.sensor import (
    PLATFORM_SCHEMA,
    SensorEntity,
    SensorStateClass,
)
from homeassistant.const import CONF_URL, CONF_SCAN_INTERVAL
from homeassistant.core import HomeAssistant, ServiceCall
from homeassistant.exceptions import HomeAssistantError
from homeassistant.helpers import config_validation as cv
from homeassistant.helpers.entity_platform import AddEntitiesCallback
from homeassistant.helpers.typing import ConfigType, DiscoveryInfoType

_LOGGER = logging.getLogger(__name__)

CONF_MEGRENDELES_ID = "megrendeles_id"
CONF_LARAVEL_URL    = "laravel_url"
CONF_WEBHOOK_SECRET = "webhook_secret"

DEFAULT_SCAN_INTERVAL = timedelta(minutes=5)
TIMEOUT = 8

PLATFORM_SCHEMA = PLATFORM_SCHEMA.extend({
    vol.Required(CONF_MEGRENDELES_ID): cv.positive_int,
    vol.Required(CONF_LARAVEL_URL): cv.string,
    vol.Required(CONF_WEBHOOK_SECRET): cv.string,
    vol.Optional(CONF_SCAN_INTERVAL, default=DEFAULT_SCAN_INTERVAL): cv.time_period,
})

DOMAIN          = "triton_laravel"
SERVICE_WEBHOOK = "webhook"
SERVICE_WEBHOOK_SCHEMA = vol.Schema({
    vol.Required("entity_id"): cv.string,
    vol.Required("state"): cv.string,
    vol.Optional("attributes", default={}): dict,
})
SERVICE_SZERVIZ = "szerviz_bejelentes"
SERVICE_SZERVIZ_SCHEMA = vol.Schema({
    vol.Required("cim"): cv.string,
    vol.Required("leiras"): cv.string,
    vol.Optional("prioritas", default="normal"): vol.In(["normal", "surgos"]),
})


def setup_platform(
    hass: HomeAssistant,
    config: ConfigType,
    add_entities: AddEntitiesCallback,
    discovery_info: DiscoveryInfoType | None = None,
) -> None:
    megrendeles_id = config[CONF_MEGRENDELES_ID]
    laravel_url    = config[CONF_LARAVEL_URL].rstrip("/")

    data = TritonLaravelData(laravel_url, megrendeles_id, config[CONF_WEBHOOK_SECRET])
    data.update()

    def webhook_kuldese(call: ServiceCall) -> None:
        data.send_webhook(dict(call.data))

    hass.services.register(DOMAIN, SERVICE_WEBHOOK, webhook_kuldese, schema=SERVICE_WEBHOOK_SCHEMA)

    def szerviz_kuldese(call: ServiceCall) -> None:
        # Kézi bejelentésnél a felhasználónak látnia kell, ha nem ment el
        if not data.send_webhook(dict(call.data), "/szerviz"):
            raise HomeAssistantError("A szervizbejelentést nem sikerült elküldeni, a részletek a naplóban.")

    hass.services.register(DOMAIN, SERVICE_SZERVIZ, szerviz_kuldese, schema=SERVICE_SZERVIZ_SCHEMA)

    add_entities([
        TritonMegrendelesStatuszSensor(data),
        TritonSzervizNyitottSensor(data),
        TritonUtolsoSzinkronSensor(data),
        TritonEszkozokOnlineSensor(data, hass),
    ], update_before_add=True)


# ── Adatgyűjtő osztály ──────────────────────────────────────────────────────────

class TritonLaravelData:
    """Lekéri és tárolja a Laravel API válaszát."""

    def __init__(self, base_url: str, megrendeles_id: int, webhook_secret: str) -> None:
        self._base_url      = base_url
        self._megrendeles_id = megrendeles_id
        self._webhook_secret = webhook_secret
        self.data: dict[str, Any] = {}
        self.last_update: datetime | None = None
        self.ok: bool = False

    def _sign(self, message: bytes) -> str:
        """HMAC-SHA256 aláírás az X-HA-Signature-256 fejléchez."""
        return "sha256=" + hmac.new(self._webhook_secret.encode(), message, hashlib.sha256).hexdigest()

    def send_webhook(self, payload: dict[str, Any], suffix: str = "") -> bool:
        """Küldés a Laravelnek – pontosan az elküldött bájtokat írja alá. Igaz, ha elfogadta."""
        body = json.dumps(payload, default=str).encode()
        try:
            resp = requests.post(
                f"{self._base_url}/webhooks/ha/{self._megrendeles_id}{suffix}",
                data=body,
                headers={
                    "Content-Type": "application/json",
                    "X-HA-Signature-256": self._sign(body),
                },
                timeout=TIMEOUT,
            )
            if not resp.ok:
                _LOGGER.error("TRITON webhook elutasítva: HTTP %s", resp.status_code)
            return resp.ok
        except requests.RequestException as err:
            _LOGGER.error("TRITON webhook küldése sikertelen: %s", err)
            return False

    def update(self) -> None:
        """Szinkron lekérés – HA ütemezi a scan_interval alapján."""
        path = f"/api/megrendeles/{self._megrendeles_id}/ha-summary"
        try:
            resp = requests.get(
                f"{self._base_url}{path}",
                headers={"X-HA-Signature-256": self._sign(f"GET {path}".encode())},
                timeout=TIMEOUT,
            )
            if resp.ok:
                self.data = resp.json()
                self.last_update = datetime.now()
                self.ok = True
                _LOGGER.debug("TRITON: adatok frissítve – %s", self.data)
            else:
                _LOGGER.warning("TRITON Laravel API hiba: HTTP %s", resp.status_code)
                self.ok = False
        except requests.RequestException as err:
            _LOGGER.error("TRITON Laravel kapcsolat sikertelen: %s", err)
            self.ok = False


# ── Szenzor entitások ───────────────────────────────────────────────────────────

class _TritonBaseSensor(SensorEntity):
    """Alap osztály – közös attribútumok."""

    _attr_has_entity_name = True

    def __init__(self, data: TritonLaravelData) -> None:
        self._data = data

    @property
    def available(self) -> bool:
        return self._data.ok

    @property
    def extra_state_attributes(self) -> dict[str, Any]:
        return {
            "megrendeles_id": self._data._megrendeles_id,
            "laravel_url":    self._data._base_url,
            "utolso_frissites": self._data.last_update.isoformat() if self._data.last_update else None,
        }

    def update(self) -> None:
        self._data.update()


class TritonMegrendelesStatuszSensor(_TritonBaseSensor):
    _attr_name       = "TRITON Megrendelés Státusz"
    _attr_unique_id  = "triton_megrendeles_statusz"
    _attr_icon       = "mdi:clipboard-check"

    @property
    def native_value(self) -> str | None:
        return self._data.data.get("statusz")

    @property
    def extra_state_attributes(self) -> dict[str, Any]:
        attrs = super().extra_state_attributes
        attrs.update({
            "megrendeles_nev": self._data.data.get("megrendeles_nev"),
            "ugyfel_nev":      self._data.data.get("ugyfel_nev"),
            "ha_aktiv":        self._data.data.get("ha_aktiv"),
        })
        return attrs


class TritonSzervizNyitottSensor(_TritonBaseSensor):
    _attr_name         = "TRITON Nyitott Szervizjegyek"
    _attr_unique_id    = "triton_szerviz_nyitott"
    _attr_icon         = "mdi:wrench-clock"
    _attr_state_class  = SensorStateClass.MEASUREMENT

    @property
    def native_value(self) -> int:
        return int(self._data.data.get("nyitott_szerviz", 0))

    @property
    def extra_state_attributes(self) -> dict[str, Any]:
        attrs = super().extra_state_attributes
        attrs["szervizjegyek"] = self._data.data.get("szervizjegyek", [])
        return attrs


class TritonUtolsoSzinkronSensor(_TritonBaseSensor):
    _attr_name      = "TRITON Utolsó Szinkron"
    _attr_unique_id = "triton_utolso_szinkron"
    _attr_icon      = "mdi:sync"

    @property
    def native_value(self) -> str | None:
        if self._data.last_update:
            return self._data.last_update.strftime("%Y-%m-%d %H:%M")
        return None


class TritonEszkozokOnlineSensor(_TritonBaseSensor):
    _attr_name         = "TRITON Online Eszközök"
    _attr_unique_id    = "triton_eszkozok_online"
    _attr_icon         = "mdi:devices"
    _attr_state_class  = SensorStateClass.MEASUREMENT

    def __init__(self, data: TritonLaravelData, hass: HomeAssistant) -> None:
        super().__init__(data)
        self._hass = hass

    @property
    def native_value(self) -> int:
        """Nem unavailable/unknown HA entitások száma."""
        count = 0
        for state in self._hass.states.all():
            if state.state not in ("unavailable", "unknown", ""):
                count += 1
        return count
