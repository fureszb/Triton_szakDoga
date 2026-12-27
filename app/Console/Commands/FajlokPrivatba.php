<?php

namespace App\Console\Commands;

use App\Models\Megrendeles;
use App\Models\Szerelo;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * A régi, nyilvános mappákban tárolt szerződések és szerelői aláírások átköltöztetése.
 * Semmit nem töröl: ami nem köthető egyértelműen megrendeléshez, a szerzodesek/regi mappába kerül.
 */
class FajlokPrivatba extends Command
{
    protected $signature = 'triton:fajlok-privatba';

    protected $description = 'Régi szerződések és szerelői aláírások átköltöztetése nem nyilvános helyre';

    public function handle(): int
    {
        foreach (File::glob(storage_path('app/public/*.pdf')) as $fajl) {
            $this->koltoztet($fajl, $this->szerzodesCel(basename($fajl)));
        }

        foreach (File::glob(public_path('alaIrasokSzerelok/*.png')) as $fajl) {
            $id = (int) basename($fajl);
            if ($id && Szerelo::whereKey($id)->exists()) {
                $this->koltoztet($fajl, Szerelo::alairasUtvonal($id));
            } else {
                $this->warn('Kihagyva, nincs ilyen szerelő: '.basename($fajl));
            }
        }

        return self::SUCCESS;
    }

    /** Régi név: {ügyfél}_{név}_{szolgáltatás}_{megrendelés}.pdf – csak a megrendelés mai adataival egyező az érvényes */
    private function szerzodesCel(string $nev): string
    {
        if (preg_match('/_(\d+)\.pdf$/', $nev, $talalat)) {
            $m = Megrendeles::with(['ugyfel', 'munkak'])->find((int) $talalat[1]);
            $vart = $m ? "{$m->ugyfel_id}_{$m->ugyfel?->nev}_{$m->munkak->first()?->szolgaltatas_id}_{$m->id}.pdf" : null;

            if ($nev === $vart) {
                return Megrendeles::szerzodesUtvonal($m->id);
            }
        }

        return 'szerzodesek/regi/'.$nev;
    }

    private function koltoztet(string $fajl, string $cel): void
    {
        if (Storage::exists($cel)) {
            $this->warn("Kihagyva, a cél már létezik: {$cel}");

            return;
        }

        Storage::put($cel, File::get($fajl));
        if (Storage::size($cel) === File::size($fajl)) {
            File::delete($fajl);
            $this->line(basename($fajl)." → {$cel}");
        }
    }
}
