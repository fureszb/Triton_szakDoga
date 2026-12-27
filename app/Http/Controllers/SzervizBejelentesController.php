<?php

namespace App\Http\Controllers;

use App\Models\Megrendeles;
use App\Models\SzervizBejelentes;
use App\Services\EsemenyLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SzervizBejelentesController extends Controller
{
    // ─── Ügyfél: saját bejelentések listája ───────────────────────────────────

    public function index()
    {
        $ugyfel = Auth::user()->ugyfel;

        if (! $ugyfel) {
            abort(403);
        }

        $bejelentesek = SzervizBejelentes::with('megrendeles')
            ->where('ugyfel_id', $ugyfel->id)
            ->orderByDesc('created_at')
            ->paginate(15);

        return view('szerviz.index', compact('bejelentesek'));
    }

    // ─── Admin: összes bejelentés ─────────────────────────────────────────────

    public function adminIndex()
    {
        $bejelentesek = SzervizBejelentes::with(['megrendeles', 'ugyfel'])
            ->orderByRaw("FIELD(prioritas, 'surgos', 'normal')")
            ->orderByRaw("FIELD(statusz, 'bekulve', 'visszaigazolva', 'folyamatban', 'megoldva', 'lezarva')")
            ->orderByDesc('created_at')
            ->paginate(20);

        return view('szerviz.admin_index', compact('bejelentesek'));
    }

    // ─── Ügyfél: új bejelentés form ───────────────────────────────────────────

    public function create()
    {
        $ugyfel = Auth::user()->ugyfel;

        if (! $ugyfel) {
            abort(403);
        }

        $megrendelesek = Megrendeles::where('ugyfel_id', $ugyfel->id)
            ->whereNotIn('statusz', ['Befejezve'])
            ->orderByDesc('created_at')
            ->get();

        return view('szerviz.create', compact('megrendelesek'));
    }

    // ─── Ügyfél: bejelentés mentése ───────────────────────────────────────────

    public function store(Request $request)
    {
        $ugyfel = Auth::user()->ugyfel;

        if (! $ugyfel) {
            abort(403);
        }

        $request->validate([
            'megrendeles_id' => 'required|exists:megrendeles,id',
            'cim'            => 'required|string|max:255',
            'leiras'         => 'required|string|max:3000',
            'prioritas'      => 'required|in:normal,surgos',
        ], [
            'megrendeles_id.required' => 'Válassz megrendelést.',
            'cim.required'            => 'A cím megadása kötelező.',
            'leiras.required'         => 'A leírás megadása kötelező.',
        ]);

        // Ellenőrzés: a megrendelés valóban az ügyfélé
        $megrendeles = Megrendeles::where('id', $request->megrendeles_id)
            ->where('ugyfel_id', $ugyfel->id)
            ->first();

        if (! $megrendeles) {
            abort(403);
        }

        $bejelentes = SzervizBejelentes::create([
            'megrendeles_id' => $megrendeles->id,
            'ugyfel_id'      => $ugyfel->id,
            'cim'            => $request->cim,
            'leiras'         => $request->leiras,
            'prioritas'      => $request->prioritas,
            'statusz'        => 'bekulve',
        ]);

        EsemenyLogService::szerviz(
            'szerviz_bejelentes_bekulde',
            "Új szervizbejelentés: {$bejelentes->cim}",
            $megrendeles->id,
            ['bejelentes_id' => $bejelentes->id, 'prioritas' => $bejelentes->prioritas]
        );

        return redirect()->route('szerviz.index')
            ->with('success', 'Szervizbejelentés sikeresen beküldve.');
    }

    // ─── Admin: státuszváltás ─────────────────────────────────────────────────

    public function adminUpdate(Request $request, int $id)
    {
        $bejelentes = SzervizBejelentes::findOrFail($id);

        $request->validate([
            'statusz'          => 'required|in:' . implode(',', SzervizBejelentes::STATUSZOK),
            'admin_megjegyzes' => 'nullable|string|max:2000',
        ]);

        $regiStatusz = $bejelentes->statusz;
        $ujStatusz   = $request->statusz;

        $frissites = [
            'statusz'          => $ujStatusz,
            'admin_megjegyzes' => $request->admin_megjegyzes,
        ];

        if ($ujStatusz === 'lezarva' && $regiStatusz !== 'lezarva') {
            $frissites['lezarva_at'] = now();
        }

        $bejelentes->update($frissites);

        EsemenyLogService::szerviz(
            'szerviz_statusz_valtozas',
            "Szervizbejelentés státusz: {$regiStatusz} → {$ujStatusz}",
            $bejelentes->megrendeles_id,
            [
                'bejelentes_id' => $bejelentes->id,
                'regi_statusz'  => $regiStatusz,
                'uj_statusz'    => $ujStatusz,
            ]
        );

        return redirect()->back()->with('success', 'Bejelentés frissítve.');
    }
}
