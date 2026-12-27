<?php

namespace App\Services;

use App\Models\EsemenyLog;

/**
 * Általános eseménynapló helper.
 *
 * Használat:
 *   EsemenyLogService::log('ha', 'ha_token_mentve', 'HA token elmentve', $megrendelesId, ['ha_url' => $url]);
 *   EsemenyLogService::log('szerviz', 'statusz_valtozas', 'Bejelentés lezárva', $megrendelesId);
 *   EsemenyLogService::log('rendszer', 'scheduler_futott', 'Emlékeztető scheduler lefutott');
 */
class EsemenyLogService
{
    /**
     * Esemény naplózása.
     *
     * @param string   $modul          ha | szerviz | pdf | emlekezteteto | fizetes | rendszer | webhook
     * @param string   $esemenyTipus   Szabad szöveges eseményazonosító (pl. 'ha_token_mentve')
     * @param string|null $leiras      Emberi olvasásra szánt leírás
     * @param int|null $megrendelesId  Érintett megrendelés azonosítója (nullable)
     * @param array    $metadata       Tetszőleges struktúrált adat JSON-ként tárolva
     */
    public static function log(
        string $modul,
        string $esemenyTipus,
        ?string $leiras = null,
        ?int $megrendelesId = null,
        array $metadata = []
    ): EsemenyLog {
        return EsemenyLog::create([
            'modul'          => $modul,
            'esemeny_tipus'  => $esemenyTipus,
            'leiras'         => $leiras,
            'user_id'        => auth()->id(),
            'megrendeles_id' => $megrendelesId,
            'metadata'       => empty($metadata) ? null : $metadata,
            'ip_cim'         => request()->ip(),
        ]);
    }

    /**
     * Kényelmi metódusok modulonként – olvashatóbb hívások a controllerekben.
     */
    public static function ha(string $tipus, ?string $leiras = null, ?int $megrendelesId = null, array $meta = []): EsemenyLog
    {
        return static::log('ha', $tipus, $leiras, $megrendelesId, $meta);
    }

    public static function szerviz(string $tipus, ?string $leiras = null, ?int $megrendelesId = null, array $meta = []): EsemenyLog
    {
        return static::log('szerviz', $tipus, $leiras, $megrendelesId, $meta);
    }

    public static function pdf(string $tipus, ?string $leiras = null, ?int $megrendelesId = null, array $meta = []): EsemenyLog
    {
        return static::log('pdf', $tipus, $leiras, $megrendelesId, $meta);
    }

    public static function emlekezteteto(string $tipus, ?string $leiras = null, ?int $megrendelesId = null, array $meta = []): EsemenyLog
    {
        return static::log('emlekezteteto', $tipus, $leiras, $megrendelesId, $meta);
    }

    public static function rendszer(string $tipus, ?string $leiras = null, ?int $megrendelesId = null, array $meta = []): EsemenyLog
    {
        return static::log('rendszer', $tipus, $leiras, $megrendelesId, $meta);
    }

    public static function webhook(string $tipus, ?string $leiras = null, ?int $megrendelesId = null, array $meta = []): EsemenyLog
    {
        return static::log('webhook', $tipus, $leiras, $megrendelesId, $meta);
    }

    public static function auth(string $tipus, ?string $leiras = null, array $meta = []): EsemenyLog
    {
        return static::log('auth', $tipus, $leiras, null, $meta);
    }

    public static function adat(string $tipus, ?string $leiras = null, ?int $megrendelesId = null, array $meta = []): EsemenyLog
    {
        return static::log('adat', $tipus, $leiras, $megrendelesId, $meta);
    }
}
