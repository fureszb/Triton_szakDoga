<?php

namespace App\Services;

use App\Models\Megrendeles;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Contracts\Encryption\DecryptException;

/**
 * Home Assistant REST API kommunikáció.
 *
 * Biztonsági elvek:
 *  - A token SOHA nem kerül a frontendre; csak ez a service fér hozzá
 *  - Minden kérés szerver oldalon fut (backend proxy pattern)
 *  - Timeout: 5s – HA instance lassú/offline esetén nem blokkol
 *  - SSL verify: production-ban true, fejlesztéshez .env-ből kapcsolható ki
 */
class HomeAssistantService
{
    private const TIMEOUT = 5;

    // ─── Token kezelés ────────────────────────────────────────────────────────

    /**
     * Token titkosítva mentése a megrendeléshez.
     * Ha a token üres, töröljük a mezőt.
     */
    public static function encryptToken(?string $plainToken): ?string
    {
        if (empty($plainToken)) {
            return null;
        }
        return Crypt::encryptString($plainToken);
    }

    /**
     * Token visszafejtése. Hibás/sérült adat esetén null-t ad vissza.
     */
    public static function decryptToken(?string $encryptedToken): ?string
    {
        if (empty($encryptedToken)) {
            return null;
        }
        try {
            return Crypt::decryptString($encryptedToken);
        } catch (DecryptException) {
            return null;
        }
    }

    // ─── HA API hívások ───────────────────────────────────────────────────────

    /**
     * Kapcsolat tesztelése – visszaadja az alap HA API info-t.
     *
     * @return array ['ok' => bool, 'version' => string|null, 'hiba' => string|null]
     */
    public static function testConnection(string $url, string $plainToken): array
    {
        try {
            $response = Http::timeout(self::TIMEOUT)
                ->withToken($plainToken)
                ->withOptions(['verify' => config('services.ha.ssl_verify', true)])
                ->get(rtrim($url, '/') . '/api/');

            if ($response->successful()) {
                $data = $response->json();
                return [
                    'ok'      => true,
                    'version' => $data['version'] ?? null,
                    'hiba'    => null,
                ];
            }

            return [
                'ok'   => false,
                'version' => null,
                'hiba' => 'HTTP ' . $response->status() . ' – ellenőrizd a tokent és az URL-t.',
            ];
        } catch (\Exception $e) {
            return [
                'ok'      => false,
                'version' => null,
                'hiba'    => 'Kapcsolat sikertelen: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Egy megrendeléshez tartozó HA instance összes entitásállapotának lekérése.
     *
     * @return array ['ok' => bool, 'allapotok' => array, 'hiba' => string|null]
     */
    public static function getStates(Megrendeles $megrendeles): array
    {
        if (! $megrendeles->ha_aktiv || empty($megrendeles->ha_url)) {
            return ['ok' => false, 'allapotok' => [], 'hiba' => 'HA kapcsolat nem aktív ehhez a megrendeléshez.'];
        }

        $token = static::decryptToken($megrendeles->ha_token);
        if (! $token) {
            return ['ok' => false, 'allapotok' => [], 'hiba' => 'HA token nem olvasható vagy sérült.'];
        }

        try {
            $response = Http::timeout(self::TIMEOUT)
                ->withToken($token)
                ->withOptions(['verify' => config('services.ha.ssl_verify', true)])
                ->get(rtrim($megrendeles->ha_url, '/') . '/api/states');

            if ($response->successful()) {
                $megrendeles->updateQuietly(['ha_utolso_ellenorzes' => now()]);

                return [
                    'ok'       => true,
                    'allapotok' => $response->json(),
                    'hiba'     => null,
                ];
            }

            return [
                'ok'       => false,
                'allapotok' => [],
                'hiba'     => 'HA API hiba: HTTP ' . $response->status(),
            ];
        } catch (\Exception $e) {
            return [
                'ok'       => false,
                'allapotok' => [],
                'hiba'     => 'HA instance nem elérhető: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * HMAC-SHA256 signature ellenőrzés bejövő HA webhook-hoz.
     *
     * @param string $rawBody   A request body nyers tartalma
     * @param string $signature Az X-HA-Signature-256 header értéke (pl. "sha256=abc123")
     * @param string $secret    A megrendeléshez tárolt webhook secret
     */
    public static function verifyWebhookSignature(string $rawBody, string $signature, string $secret): bool
    {
        if (! str_starts_with($signature, 'sha256=')) {
            return false;
        }

        $expected = 'sha256=' . hash_hmac('sha256', $rawBody, $secret);

        return hash_equals($expected, $signature);
    }
}
