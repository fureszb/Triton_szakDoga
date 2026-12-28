<?php

namespace App\Services;

use App\Models\Megrendeles;
use App\Models\TervezoTerv;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

/**
 * Az okosotthon-tervező API-jának hívása. A szerződés a tervező docs/portal-api.md fájljában van.
 *
 * Minden művelet ismételhető: időtúllépés után ugyanaz a kérés újraküldhető.
 * A hibák RuntimeExceptionként, a felhasználónak is kiírható szöveggel érkeznek.
 */
class TervezoService
{
    private const TIMEOUT = 8;

    private const ALAP = '/api/portal/v1';

    public static function beallitva(): bool
    {
        return config('services.tervezo.url') && strlen((string) config('services.tervezo.secret')) >= 32;
    }

    public static function alairas(string $titok, string $ido, string $metodus, string $utvonal, string $torzs): string
    {
        return 'sha256='.hash_hmac('sha256', implode("\n", [$ido, $metodus, $utvonal, $torzs]), $titok);
    }

    /** A megrendelésből ház a tervezőben. Csak a ház neve, a helyszín címe és a mintajelölés megy át. */
    public static function kuldes(Megrendeles $megrendeles): int
    {
        $adat = self::hivas('PUT', "/megrendelesek/{$megrendeles->id}", [
            'nev' => mb_substr($megrendeles->megrendeles_nev, 0, 120),
            'cim' => mb_substr(trim("{$megrendeles->varos?->Irny_szam} {$megrendeles->varos?->nev}, {$megrendeles->utca_hazszam}", ' ,'), 0, 300),
            'minta' => (bool) $megrendeles->minta,
        ], ['hazId' => 'required|integer|min:1']);

        $masikHaz = $megrendeles->tervezo_haz_id !== $adat['hazId'];
        $megrendeles->update(['tervezo_haz_id' => $adat['hazId']] + ($masikHaz ? ['tervezo_allapot' => null] : []));

        return $adat['hazId'];
    }

    /** Lekéri a jóváhagyott tervet, és ha új verzió, eltárolja. A már eltárolt verziót nem írja felül. */
    public static function frissites(Megrendeles $megrendeles): array
    {
        $adat = self::hivas('GET', "/megrendelesek/{$megrendeles->id}/terv", null, [
            'allapot' => 'required|in:nincs_jovahagyva,jovahagyva,modositva',
            'hazId' => 'required|integer|min:1',
            'szereles.kesz' => 'required|integer|min:0',
            'szereles.osszes' => 'required|integer|min:0',
            'terv' => 'present|nullable|required_unless:allapot,nincs_jovahagyva|array',
            'terv.verzio' => 'required_with:terv|integer|min:1',
            'terv.jovahagyva' => 'required_with:terv|date',
            'terv.jovahagyta' => 'required_with:terv|string|max:255',
            'terv.minta' => 'required_with:terv|boolean',
            'terv.nev' => 'required_with:terv|string|max:255',
            'terv.cim' => 'nullable|string|max:300',
            'terv.netto' => 'required_with:terv|integer|min:0',
            'terv.afa' => 'required_with:terv|integer|min:0',
            'terv.brutto' => 'required_with:terv|integer|min:0',
            'terv.arNelkul' => 'required_with:terv|integer|min:0',
            'terv.helyek' => 'required_with:terv|array|max:500',
            'terv.helyek.*.nev' => 'required|string|max:255',
            'terv.helyek.*.tetelek' => 'present|array|max:500',
            'terv.helyek.*.tetelek.*.szam' => 'required|integer',
            'terv.helyek.*.tetelek.*.nev' => 'required|string|max:255',
            'terv.helyek.*.tetelek.*.gyarto' => 'present|nullable|string|max:255',
            'terv.helyek.*.tetelek.*.mennyiseg' => 'required|string|max:50',
            'terv.helyek.*.tetelek.*.netto' => 'present|nullable|integer|min:0',
        ]);

        if ($adat['terv']) {
            TervezoTerv::firstOrCreate(
                ['megrendeles_id' => $megrendeles->id, 'haz_id' => $adat['hazId'], 'verzio' => $adat['terv']['verzio']],
                ['terv' => $adat['terv']],
            );
        }
        $megrendeles->update([
            'tervezo_haz_id' => $adat['hazId'],
            'tervezo_allapot' => ['allapot' => $adat['allapot'], 'szereles' => $adat['szereles'], 'ellenorizve' => now()->toIso8601String()],
        ]);

        return $adat;
    }

    /** Csak a szabályokban felsorolt mezőket adja vissza, így ismeretlen mező nem kerülhet az adatbázisba. */
    private static function hivas(string $metodus, string $utvonal, ?array $adat, array $szabalyok): array
    {
        if (! self::beallitva()) {
            throw new RuntimeException('A tervező kapcsolata nincs beállítva.');
        }

        $utvonal = self::ALAP.$utvonal;
        $torzs = $adat === null ? '' : json_encode($adat, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $ido = (string) now()->timestamp;

        $keres = Http::timeout(self::TIMEOUT)->connectTimeout(4)->withOptions(['allow_redirects' => false])->acceptJson()->withHeaders(array_filter([
            'X-Triton-Timestamp' => $ido,
            'X-Triton-Signature' => self::alairas(config('services.tervezo.secret'), $ido, $metodus, $utvonal, $torzs),
            'CF-Access-Client-Id' => config('services.tervezo.access_id'),
            'CF-Access-Client-Secret' => config('services.tervezo.access_secret'),
        ]));
        if ($adat !== null) {
            $keres->withBody($torzs, 'application/json');
        }

        try {
            $valasz = $keres->send($metodus, rtrim(config('services.tervezo.url'), '/').$utvonal);
        } catch (ConnectionException) {
            throw new RuntimeException('A tervező most nem érhető el. A művelet később gond nélkül megismételhető.');
        }

        if (! $valasz->successful()) {
            throw new RuntimeException(self::hibauzenet($valasz));
        }

        $ellenorzo = Validator::make((array) $valasz->json(), $szabalyok);
        if ($ellenorzo->fails()) {
            throw new RuntimeException('A tervező válasza nem a várt alakú, ezért nem mentettem el.');
        }

        return $ellenorzo->validated();
    }

    private static function hibauzenet(Response $valasz): string
    {
        return match (true) {
            // A Cloudflare Access a belépőre irányít vagy 403-at ad, ha a service token hibás
            $valasz->redirect(), $valasz->status() === 403 => 'A Cloudflare-belépő elutasította a portált. Ellenőrizd a service tokent.',
            $valasz->status() === 401 => 'A tervező elutasította az aláírást. Ellenőrizd a közös titkot és a szerver óráját.',
            $valasz->status() === 404 => 'A tervezőben nincs ház ehhez a megrendeléshez. Küldd át újra.',
            $valasz->status() === 429 => 'Túl sok kérés ment a tervezőnek. Próbáld újra egy perc múlva.',
            default => "A tervező hibát jelzett (HTTP {$valasz->status()}). Próbáld újra később.",
        };
    }
}
