<?php

namespace App\Services;

use App\Models\Megrendeles;
use Illuminate\Http\Client\Response;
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
            $response = self::lekeres($url, '/api/', $plainToken);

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
            $response = self::lekeres($megrendeles->ha_url, '/api/states', $token);

            if ($response->successful()) {
                $megrendeles->updateQuietly(['ha_utolso_ellenorzes' => now()]);

                return [
                    'ok'       => true,
                    'allapotok' => array_filter((array) $response->json(), 'is_array'),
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
     * Kérés az ügyfél Home Assistantjéhez. Helyi hálózati cím megengedett, mert a HA gyakran ott fut,
     * de a felhőszolgáltatók belső metaadat-címe (169.254.x.x) nem, és átirányítást sem követünk oda.
     */
    private static function lekeres(string $url, string $utvonal, string $token): Response
    {
        $host = (string) parse_url($url, PHP_URL_HOST);
        $cimek = filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) ? [trim($host, '[]')] : (gethostbynamel($host) ?: []);

        foreach ($cimek as $cim) {
            if (preg_match('/^(169\.254\.|fe80:|::ffff:169\.254\.)/i', $cim)) {
                throw new \RuntimeException('Ez a cím nem engedélyezett.');
            }
        }

        return Http::timeout(self::TIMEOUT)
            ->withToken($token)
            ->withOptions(['verify' => config('services.ha.ssl_verify'), 'allow_redirects' => false])
            ->get(rtrim($url, '/').$utvonal);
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
