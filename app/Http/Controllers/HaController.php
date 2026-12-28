<?php

namespace App\Http\Controllers;

use App\Models\Megrendeles;
use App\Models\SzervizBejelentes;
use App\Services\EsemenyLogService;
use App\Services\HomeAssistantService;
use Illuminate\Support\Facades\Validator;

class HaController extends Controller
{
    /**
     * Ügyfél HA instance állapotainak lekérése – admin nézethez.
     * Backend proxy: a token soha nem kerül a kliensre.
     */
    public function status(int $id)
    {
        $megrendeles = Megrendeles::findOrFail($id);

        $eredmeny = HomeAssistantService::getStates($megrendeles);

        if (! $eredmeny['ok']) {
            EsemenyLogService::ha(
                'ha_allapot_hiba',
                'HA állapotlekérés sikertelen: ' . $eredmeny['hiba'],
                $megrendeles->id,
                ['hiba' => $eredmeny['hiba'], 'ha_url' => $megrendeles->ha_url]
            );

            return response()->json([
                'ok'    => false,
                'hiba'  => $eredmeny['hiba'],
            ]);
        }

        // Csak a lényeges mezőket küldjük a frontendre – token soha nem megy ki
        $allapotok = collect($eredmeny['allapotok'])->map(fn ($e) => [
            'entity_id'    => $e['entity_id'] ?? '—',
            'allapot'      => $e['state'] ?? '—',
            'utolso_valtozas' => isset($e['last_changed'])
                ? \Carbon\Carbon::parse($e['last_changed'])->format('Y-m-d H:i')
                : '—',
            'baratnevu'    => $e['attributes']['friendly_name'] ?? null,
        ])->sortBy('entity_id')->values();

        EsemenyLogService::ha(
            'ha_allapot_lekerdezve',
            'HA állapot sikeresen lekérve – ' . $allapotok->count() . ' entitás',
            $megrendeles->id,
            ['entitasok_szama' => $allapotok->count()]
        );

        return response()->json([
            'ok'        => true,
            'allapotok' => $allapotok,
            'utolso'    => now()->format('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Bejövő HA webhook fogadása.
     * HMAC-SHA256 signature ellenőrzés: X-HA-Signature-256 header.
     *
     * HA oldalán automation példa:
     *   service: rest_command.triton_webhook
     *   data:
     *     url: https://yourapp.hu/webhooks/ha/{{ megrendeles_id }}
     *     payload: '{"entity_id":"binary_sensor.motion","state":"unavailable"}'
     */
    public function webhook(\Illuminate\Http\Request $request, int $id)
    {
        $megrendeles = Megrendeles::find($id);

        // Azonos válasz minden hibára, hogy az azonosítók ne legyenek kitalálhatók
        if (! $megrendeles?->ha_webhook_secret) {
            return response()->json(['hiba' => 'Érvénytelen signature.'], 403);
        }

        if (! HomeAssistantService::verifyWebhookSignature(
            $request->getContent(),
            $request->header('X-HA-Signature-256', ''),
            $megrendeles->ha_webhook_secret
        )) {
            EsemenyLogService::webhook(
                'webhook_signature_hiba',
                'Érvénytelen HMAC signature – lehetséges jogosulatlan hívás',
                $megrendeles->id,
                ['ip' => $request->ip()]
            );

            return response()->json(['hiba' => 'Érvénytelen signature.'], 403);
        }

        // Csak a szükséges, ellenőrzött mezőket dolgozzuk fel és naplózzuk
        $payload = Validator::make($request->json()->all(), [
            'state' => 'nullable|string|max:255',
            'entity_id' => 'nullable|string|max:255',
        ]);
        if ($payload->fails()) {
            return response()->json(['hiba' => $payload->errors()->first()], 422);
        }
        $payload = $payload->validated();

        EsemenyLogService::webhook(
            'webhook_fogadva',
            'HA webhook beérkezett',
            $megrendeles->id,
            ['payload' => $payload, 'ip' => $request->ip()]
        );

        // ── Offline riasztás detektálás ───────────────────────────────────────
        $state    = $payload['state'] ?? null;
        $entityId = $payload['entity_id'] ?? 'ismeretlen';

        if (in_array($state, ['unavailable', 'unknown'], true)) {
            // Admin(ok) értesítése
            $adminok = \App\Models\User::where('role', 'Admin')->get();
            foreach ($adminok as $admin) {
                $admin->notify(new \App\Notifications\HaOfflineNotification(
                    $megrendeles,
                    $entityId,
                    $state
                ));
            }

            EsemenyLogService::webhook(
                'ha_offline_riasztas',
                "HA offline riasztás: {$entityId} → {$state}",
                $megrendeles->id,
                ['entity_id' => $entityId, 'state' => $state]
            );
        }

        return response()->json(['ok' => true]);
    }

    /**
     * HA kapcsolat tesztelése a megrendelés aktuális URL + token alapján.
     */
    public function test(int $id)
    {
        $megrendeles = Megrendeles::findOrFail($id);

        if (! $megrendeles->ha_url || ! $megrendeles->ha_token) {
            return response()->json(['ok' => false, 'hiba' => 'Nincs mentett HA URL vagy token.'], 422);
        }

        $token = \App\Services\HomeAssistantService::decryptToken($megrendeles->ha_token);
        if (! $token) {
            return response()->json(['ok' => false, 'hiba' => 'A token nem olvasható (sérült titkosítás?).'], 422);
        }

        $eredmeny = HomeAssistantService::testConnection($megrendeles->ha_url, $token);

        EsemenyLogService::ha(
            $eredmeny['ok'] ? 'ha_kapcsolat_ok' : 'ha_kapcsolat_hiba',
            $eredmeny['ok']
                ? 'HA kapcsolat teszt sikeres. Verzió: ' . ($eredmeny['version'] ?? '?')
                : 'HA kapcsolat teszt sikertelen: ' . $eredmeny['hiba'],
            $megrendeles->id,
            $eredmeny
        );

        return response()->json([
            'ok'      => $eredmeny['ok'],
            'message' => $eredmeny['ok']
                ? 'Kapcsolat sikeres. Verzió: ' . ($eredmeny['version'] ?? '?')
                : ($eredmeny['hiba'] ?? 'Kapcsolat sikertelen.'),
            'version' => $eredmeny['version'] ?? null,
        ]);
    }

    /**
     * Szervizbejelentés a Home Assistantból (triton_laravel.szerviz_bejelentes szolgáltatás).
     * HMAC-SHA256 védelem: X-HA-Signature-256 = a kérés törzsének aláírása, mint a webhooknál.
     */
    public function szervizBejelentes(\Illuminate\Http\Request $request, int $id)
    {
        $megrendeles = Megrendeles::find($id);

        if (! $megrendeles?->ha_webhook_secret || ! HomeAssistantService::verifyWebhookSignature(
            $request->getContent(),
            $request->header('X-HA-Signature-256', ''),
            $megrendeles->ha_webhook_secret
        )) {
            return response()->json(['hiba' => 'Érvénytelen signature.'], 403);
        }

        $validator = Validator::make($request->json()->all(), [
            'cim'       => 'required|string|max:255',
            'leiras'    => 'required|string|max:3000',
            'prioritas' => 'required|in:normal,surgos',
        ]);

        if ($validator->fails()) {
            return response()->json(['hiba' => $validator->errors()->first()], 422);
        }

        $bejelentes = SzervizBejelentes::bekuld($megrendeles, $validator->validated(), 'home_assistant');

        return response()->json(['ok' => true, 'bejelentes_id' => $bejelentes->id], 201);
    }

    /**
     * HA szenzor összefoglaló – a custom_components/triton_laravel/sensor.py hívja.
     * HMAC-SHA256 védelem: X-HA-Signature-256 = a "GET /api/megrendeles/{id}/ha-summary"
     * szöveg aláírása a megrendelés ha_webhook_secret értékével.
     */
    public function summary(\Illuminate\Http\Request $request, int $id)
    {
        $megrendeles = Megrendeles::with(['ugyfel', 'szervizBejelentesek'])->find($id);

        // Azonos válasz minden hibára, hogy az azonosítók ne legyenek kitalálhatók
        if (! $megrendeles?->ha_webhook_secret || ! HomeAssistantService::verifyWebhookSignature(
            "GET /api/megrendeles/{$id}/ha-summary",
            $request->header('X-HA-Signature-256', ''),
            $megrendeles->ha_webhook_secret
        )) {
            return response()->json(['hiba' => 'Érvénytelen signature.'], 403);
        }

        // Az aláírt lekérés a ház központjának életjele, a ha:kimaradas parancs ezt figyeli.
        $megrendeles->updateQuietly(['ha_utolso_ellenorzes' => now()]);

        $nyitottSzerviz = 0;
        $szervizJegyek  = [];

        if ($megrendeles->relationLoaded('szervizBejelentesek')) {
            $nyitott = $megrendeles->szervizBejelentesek
                ->whereNotIn('statusz', ['megoldva', 'lezarva']);
            $nyitottSzerviz = $nyitott->count();
            $szervizJegyek  = $nyitott->map(fn ($s) => [
                'id'       => $s->id,
                'cim'      => $s->cim,
                'prioritas'=> $s->prioritas,
                'statusz'  => $s->statusz,
            ])->values()->toArray();
        }

        return response()->json([
            'megrendeles_id'  => $megrendeles->id,
            'megrendeles_nev' => $megrendeles->megrendeles_nev,
            'statusz'         => $megrendeles->statusz,
            'ugyfel_nev'      => $megrendeles->ugyfel?->nev,
            'ha_aktiv'        => (bool) $megrendeles->ha_aktiv,
            'nyitott_szerviz' => $nyitottSzerviz,
            'szervizjegyek'   => $szervizJegyek,
            'sync_at'         => now()->toIso8601String(),
        ]);
    }
}
