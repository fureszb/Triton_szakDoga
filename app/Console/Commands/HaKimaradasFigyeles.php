<?php

namespace App\Console\Commands;

use App\Models\EsemenyLog;
use App\Models\Megrendeles;
use App\Models\User;
use App\Notifications\HaOfflineNotification;
use App\Services\EsemenyLogService;
use Illuminate\Console\Command;

/**
 * Jelzi, ha egy ház központja egy ideje nem jelentkezett.
 *
 * A központ a triton_laravel komponenssel öt percenként lekéri az összefoglalót, ez az életjel.
 * Kimaradásonként egy értesítés megy; amíg a központ egyszer sem jelentkezett, nincs riasztás.
 */
class HaKimaradasFigyeles extends Command
{
    protected $signature = 'ha:kimaradas {--perc=60 : Ennyi perc csend után jelez}';

    protected $description = 'Értesítés, ha egy bekapcsolt Home Assistant központ nem jelentkezik';

    public function handle(): int
    {
        $jelezve = 0;
        $kimaradtak = Megrendeles::where('ha_aktiv', true)
            ->where('ha_utolso_ellenorzes', '<', now()->subMinutes(max(1, (int) $this->option('perc'))))
            ->get();

        foreach ($kimaradtak as $megrendeles) {
            $marJelezve = EsemenyLog::where('megrendeles_id', $megrendeles->id)
                ->where('esemeny_tipus', 'ha_kozpont_kiesett')
                ->where('created_at', '>=', $megrendeles->ha_utolso_ellenorzes)
                ->exists();
            if ($marJelezve) {
                continue;
            }

            EsemenyLogService::ha(
                'ha_kozpont_kiesett',
                'A ház központja nem jelentkezik, utoljára: '.$megrendeles->ha_utolso_ellenorzes->format('Y-m-d H:i'),
                $megrendeles->id
            );
            foreach (User::where('role', 'Admin')->get() as $admin) {
                $admin->notify(new HaOfflineNotification($megrendeles, 'a ház központja', 'nem jelentkezik'));
            }
            $jelezve++;
        }

        $this->info("Kiesett központ: {$kimaradtak->count()}, új jelzés: {$jelezve}");

        return self::SUCCESS;
    }
}
