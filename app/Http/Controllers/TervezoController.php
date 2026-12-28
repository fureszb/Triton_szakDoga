<?php

namespace App\Http\Controllers;

use App\Models\Megrendeles;
use App\Services\EsemenyLogService;
use App\Services\TervezoService;
use Illuminate\Http\Request;
use RuntimeException;

/** Az okosotthon-tervező kapcsolata a megrendelés oldalán (Admin és Üzletkötő). */
class TervezoController extends Controller
{
    public function kuldes(Request $request, Megrendeles $megrendeles)
    {
        if ($megrendeles->tervezo_haz_id === null) {
            $megrendeles->update(['minta' => $request->boolean('minta')]);
        }

        return $this->futtat($megrendeles, 'tervezo_kuldes', function () use ($megrendeles) {
            return 'A ház elkészült a tervezőben (azonosító: '.TervezoService::kuldes($megrendeles).').';
        });
    }

    public function frissites(Megrendeles $megrendeles)
    {
        return $this->futtat($megrendeles, 'tervezo_frissites', function () use ($megrendeles) {
            $adat = TervezoService::frissites($megrendeles);

            return match ($adat['allapot']) {
                'nincs_jovahagyva' => 'A tervezőben még nincs jóváhagyott terv.',
                'modositva' => "A(z) {$adat['terv']['verzio']}. verzió az utolsó jóváhagyott, de a tervet azóta módosítják.",
                default => "A jóváhagyott terv megérkezett: {$adat['terv']['verzio']}. verzió.",
            };
        });
    }

    private function futtat(Megrendeles $megrendeles, string $esemeny, callable $muvelet)
    {
        $vissza = redirect()->to(route('megrendeles.show', $megrendeles->id).'#tervezo-panel');
        try {
            $uzenet = $muvelet();
        } catch (RuntimeException $e) {
            EsemenyLogService::log('tervezo', "{$esemeny}_hiba", $e->getMessage(), $megrendeles->id);

            return $vissza->with('tervezo_hiba', $e->getMessage());
        }
        EsemenyLogService::log('tervezo', $esemeny, $uzenet, $megrendeles->id);

        return $vissza->with('tervezo_siker', $uzenet);
    }
}
