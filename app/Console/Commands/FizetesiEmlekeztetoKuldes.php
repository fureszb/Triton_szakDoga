<?php

namespace App\Console\Commands;

use App\Mail\FizetesiEmlekeztetoMail;
use App\Models\FizetesEmlekeztetok;
use App\Models\Szamla;
use App\Services\EsemenyLogService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Automatikus fizetési emlékeztető küldés.
 *
 * Konfiguráció (.env):
 *   EMLEKEZTETOK_NAPOK_ELOTTE=3,1     → ennyi nappal határidő ELŐTT küld
 *   EMLEKEZTETOK_NAPOK_UTANA=1,7,14   → ennyi nappal határidő UTÁN küld (késedelmes)
 *
 * Futtatás:
 *   php artisan fizetesi:emlekeztetok
 *   php artisan fizetesi:emlekeztetok --dry-run   (csak kiírja, nem küld)
 */
class FizetesiEmlekeztetoKuldes extends Command
{
    protected $signature = 'fizetesi:emlekeztetok
                            {--dry-run : Csak listázza a küldendőket, nem küld emailt}';

    protected $description = 'Fizetési emlékeztető emailek automatikus küldése határidő előtt és késedelmes esetén';

    public function handle(): int
    {
        $dryRun = $this->option('dry-run');

        if ($dryRun) {
            $this->warn('[DRY-RUN mód] Nem kerül email kiküldésre.');
        }

        // ── Konfiguráció ──────────────────────────────────────────────────────
        $napokElotte = $this->parseNapok(env('EMLEKEZTETOK_NAPOK_ELOTTE', '3,1'));
        $napokUtana  = $this->parseNapok(env('EMLEKEZTETOK_NAPOK_UTANA', '1,7,14'));

        $ma = Carbon::today();

        // ── Érintett számlák: nem fizetve, van határidő ───────────────────────
        $szamlak = Szamla::with(['megrendeles.ugyfel'])
            ->whereIn('statusz', ['fuggoben', 'kesedelmes'])
            ->whereNotNull('fizetesi_hatarido')
            ->whereNotNull('megrendeles_id')
            ->get();

        if ($szamlak->isEmpty()) {
            $this->info('Nincs nyitott számla – nincs küldendő emlékeztető.');
            return self::SUCCESS;
        }

        $kuldve = 0;
        $kihagyva = 0;

        foreach ($szamlak as $szamla) {
            $megrendeles = $szamla->megrendeles;
            $ugyfel      = $megrendeles?->ugyfel;
            $email       = $ugyfel?->email;

            if (! $email) {
                $this->warn("Számla #{$szamla->szamla_id}: nincs email cím, kihagyva.");
                $kihagyva++;
                continue;
            }

            $hatarido   = Carbon::parse($szamla->fizetesi_hatarido)->startOfDay();
            $napokHatra = (int) $ma->diffInDays($hatarido, false); // pozitív=előtte, negatív=utána

            // ── Határidő előtti emlékeztetők ──────────────────────────────────
            if ($napokHatra > 0 && in_array($napokHatra, $napokElotte)) {
                $tipus = $napokHatra === 1 ? 'egy_napos' : 'harom_napos';
                if ($this->kuldottEMar($szamla->szamla_id, $napokHatra)) {
                    $kihagyva++;
                    continue;
                }
                $this->kuldjEl($szamla, $megrendeles, $ugyfel, $email, $napokHatra, $tipus, $dryRun);
                $kuldve++;
            }

            // ── Késedelmes emlékeztetők ───────────────────────────────────────
            if ($napokHatra < 0) {
                $napjaKesedelmes = abs($napokHatra);
                if (in_array($napjaKesedelmes, $napokUtana)) {
                    if ($this->kuldottEMar($szamla->szamla_id, -$napjaKesedelmes)) {
                        $kihagyva++;
                        continue;
                    }
                    $this->kuldjEl($szamla, $megrendeles, $ugyfel, $email, -$napjaKesedelmes, 'lejart', $dryRun);
                    $kuldve++;
                }
            }
        }

        $this->info("Kész. Elküldve: {$kuldve} | Kihagyva: {$kihagyva}");

        if (! $dryRun) {
            EsemenyLogService::emlekezteteto(
                'scheduler_futott',
                "Automatikus emlékeztető scheduler lefutott. Elküldve: {$kuldve}, kihagyva: {$kihagyva}.",
                null,
                ['kuldve' => $kuldve, 'kihagyva' => $kihagyva]
            );
        }

        return self::SUCCESS;
    }

    // ─── Segédmetódusok ───────────────────────────────────────────────────────

    private function kuldjEl(
        Szamla $szamla,
        $megrendeles,
        $ugyfel,
        string $email,
        int $napokHatra,
        string $tipus,
        bool $dryRun
    ): void {
        if ($dryRun) {
            $this->line("  [DRY-RUN] Küldene: {$email} | Számla #{$szamla->szamla_id} | {$napokHatra} nap");
            return;
        }

        try {
            Mail::to($email)->send(new FizetesiEmlekeztetoMail($megrendeles, $napokHatra));

            FizetesEmlekeztetok::create([
                'szamla_id'      => $szamla->szamla_id,
                'megrendeles_id' => $megrendeles->id,
                'ugyfel_id'      => $ugyfel->id,
                'email_cim'      => $email,
                'tipus'          => $tipus,
                'kuldesi_mod'    => 'auto',
                'napok_hatra'    => $napokHatra,
                'statusz'        => 'sikeres',
            ]);

            EsemenyLogService::emlekezteteto(
                'emlekeztetokuldve',
                "Automatikus emlékeztető kiküldve: {$email} | {$napokHatra} nap",
                $megrendeles->id,
                ['szamla_id' => $szamla->szamla_id, 'email' => $email, 'napok_hatra' => $napokHatra]
            );

            $this->info("Elküldve: {$email} (Számla #{$szamla->szamla_id}, {$napokHatra} nap)");
        } catch (\Exception $e) {
            FizetesEmlekeztetok::create([
                'szamla_id'      => $szamla->szamla_id,
                'megrendeles_id' => $megrendeles->id,
                'ugyfel_id'      => $ugyfel->id,
                'email_cim'      => $email,
                'tipus'          => $tipus,
                'kuldesi_mod'    => 'auto',
                'napok_hatra'    => $napokHatra,
                'statusz'        => 'sikertelen',
                'hiba_uzenet'    => $e->getMessage(),
            ]);

            EsemenyLogService::emlekezteteto(
                'emlekeztetokuldve_hiba',
                "Emlékeztető küldési hiba: {$email} | " . $e->getMessage(),
                $megrendeles->id,
                ['szamla_id' => $szamla->szamla_id, 'hiba' => $e->getMessage()]
            );

            $this->error("Hiba ({$email}): " . $e->getMessage());
        }
    }

    private function kuldottEMar(int $szamlaId, int $napokHatra): bool
    {
        return FizetesEmlekeztetok::where('szamla_id', $szamlaId)
            ->where('napok_hatra', $napokHatra)
            ->where('statusz', 'sikeres')
            ->whereDate('kuldes_idopontja', today())
            ->exists();
    }

    private function parseNapok(string $env): array
    {
        return array_map('intval', array_filter(explode(',', $env)));
    }
}
