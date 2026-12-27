<?php

namespace App\Observers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Generikus audit observer – minden regisztrált modellen automatikusan logolja
 * a created / updated / deleted eseményeket az esemeny_log táblába.
 *
 * Regisztráció: AppServiceProvider::boot()
 */
class ModelAuditObserver
{
    /** Ezek az értékek sosem kerülnek plaintext-ben a logba. */
    private const MASZK = ['password', 'remember_token', 'ha_token', 'ha_webhook_secret', 'api_token'];

    /** Ezek a modellek ki vannak zárva (önmaga + más audit táblák). */
    private const KIZART = [
        \App\Models\EsemenyLog::class,
        \App\Models\FizetesAuditLog::class,
    ];

    // ──────────────────────────────────────────────────────────────────────────

    public function created(Model $model): void
    {
        if ($this->kizart($model)) return;

        $this->ment($model, 'letrehozva', [
            'adatok' => $this->maszkal($model->getAttributes()),
        ]);
    }

    public function updated(Model $model): void
    {
        if ($this->kizart($model)) return;

        $dirty    = $model->getDirty();
        $original = array_intersect_key($model->getOriginal(), $dirty);

        if (empty($dirty)) return;

        $this->ment($model, 'modositva', [
            'elotte' => $this->maszkal($original),
            'utana'  => $this->maszkal($dirty),
        ]);
    }

    public function deleted(Model $model): void
    {
        if ($this->kizart($model)) return;

        $this->ment($model, 'torolve', [
            'adatok' => $this->maszkal($model->getAttributes()),
        ]);
    }

    // ──────────────────────────────────────────────────────────────────────────

    private function ment(Model $model, string $akcio, array $meta): void
    {
        try {
            DB::table('esemeny_log')->insert([
                'modul'          => 'adat',
                'esemeny_tipus'  => strtolower(class_basename($model)) . '_' . $akcio,
                'leiras'         => $this->leiras($model, $akcio),
                'user_id'        => auth()->id(),
                'megrendeles_id' => $this->megrendelesId($model),
                'metadata'       => json_encode(array_merge(
                    ['tabla' => $model->getTable(), 'id' => $model->getKey()],
                    $meta
                ), JSON_UNESCAPED_UNICODE),
                'ip_cim'         => request()?->ip(),
                'created_at'     => now(),
            ]);
        } catch (\Throwable) {
            // Logging soha nem törheti meg az alkalmazást
        }
    }

    private function leiras(Model $model, string $akcio): string
    {
        $nev  = class_basename($model);
        $id   = $model->getKey() ?? '?';
        $verb = match ($akcio) {
            'letrehozva' => 'létrehozva',
            'modositva'  => 'módosítva',
            'torolve'    => 'törölve',
            default      => $akcio,
        };

        // Emberi olvashatóság: ha van 'nev' vagy 'megrendeles_nev' mező, azt is mutassuk
        $nev_mezo = $model->getAttribute('nev')
            ?? $model->getAttribute('megrendeles_nev')
            ?? $model->getAttribute('tipus')
            ?? null;

        return $nev_mezo
            ? "{$nev} #{$id} {$verb}: {$nev_mezo}"
            : "{$nev} #{$id} {$verb}";
    }

    private function megrendelesId(Model $model): ?int
    {
        if ($model instanceof \App\Models\Megrendeles) {
            return $model->getKey();
        }
        return $model->getAttribute('megrendeles_id');
    }

    private function maszkal(array $attrs): array
    {
        foreach (self::MASZK as $mezo) {
            if (array_key_exists($mezo, $attrs) && $attrs[$mezo] !== null) {
                $attrs[$mezo] = '***';
            }
        }
        return $attrs;
    }

    private function kizart(Model $model): bool
    {
        foreach (self::KIZART as $osztaly) {
            if ($model instanceof $osztaly) return true;
        }
        return false;
    }
}
