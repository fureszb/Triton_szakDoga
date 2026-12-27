<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;

class HomeController extends Controller
{
    public function index()
    {
        // ── Meglévő statisztikák (javított lekérdezések) ──────────────────────
        $szolgaltatasokKereslete = DB::table('szolgaltatas as S')
            ->join('munka as M', 'S.id', '=', 'M.szolgaltatas_id')
            ->select('S.id', 'S.tipus', DB::raw('COUNT(M.szolgaltatas_id) AS Kereslet'))
            ->groupBy('S.id', 'S.tipus')
            ->orderBy('Kereslet', 'desc')
            ->get();

        $results = DB::table('varos as V')
            ->join('megrendeles as M', 'V.id', '=', 'M.varos_id')
            ->select('V.id', 'V.nev', DB::raw('COUNT(M.id) as MegrendelesekSzama'))
            ->groupBy('V.id', 'V.nev')
            ->get();

        $ugyfelekSzama        = DB::table('ugyfel')->count();
        $aktivMegrendelesek   = DB::table('megrendeles')->where('statusz', 'Folyamatban')->count();
        $alairtvaMegrendelesek = DB::table('megrendeles')->where('statusz', 'Befejezve')->count();
        $szerelokSzama        = DB::table('szerelo')->count();
        $anyagokSzama         = DB::table('anyag')->count();

        // ── Új KPI-k ──────────────────────────────────────────────────────────
        $fizetesreVarSzama = DB::table('megrendeles')->where('statusz', 'Fizetésre vár')->count();

        $osszesBevetal = (float) DB::table('szamlak')
            ->where('statusz', 'fizetve')
            ->whereNotIn('szamla_tipus', ['storno', 'dijbekero'])
            ->sum('brutto_osszeg');

        // Nyitott szervizbejelentések (beküldve / visszaigazolva / folyamatban)
        $nyitottSzerviz = 0;
        if (\Illuminate\Support\Facades\Schema::hasTable('szerviz_bejelentesek')) {
            $nyitottSzerviz = DB::table('szerviz_bejelentesek')
                ->whereNotIn('statusz', ['megoldva', 'lezarva'])
                ->count();
        }

        // ── Havi bevétel trend – utolsó 12 hónap ─────────────────────────────
        $baseDate = now()->startOfMonth();

        $haviBevetel = DB::table('szamlak')
            ->where('statusz', 'fizetve')
            ->whereNotIn('szamla_tipus', ['storno', 'dijbekero'])
            ->whereNotNull('teljesites_datum')
            ->where('teljesites_datum', '>=', $baseDate->copy()->subMonths(11))
            ->select(
                DB::raw("DATE_FORMAT(teljesites_datum, '%Y-%m') AS honap"),
                DB::raw('SUM(brutto_osszeg) AS osszeg')
            )
            ->groupBy('honap')
            ->orderBy('honap')
            ->get()
            ->keyBy('honap');

        // 12 hónap sorba rendezve – hiányzó hónapok 0-val kitöltve
        $honapok = collect();
        for ($i = 11; $i >= 0; $i--) {
            $kulcs = $baseDate->copy()->subMonths($i)->format('Y-m');
            $honapok->put($kulcs, (float) ($haviBevetel->get($kulcs)?->osszeg ?? 0));
        }

        return view('home.index', [
            'szolgaltatasokKereslete'  => $szolgaltatasokKereslete,
            'statistics'               => $results,
            'ugyfelekSzama'            => $ugyfelekSzama,
            'aktivMegrendelesek'       => $aktivMegrendelesek,
            'alairtvaMegrendelesek'    => $alairtvaMegrendelesek,
            'szerelokSzama'            => $szerelokSzama,
            'anyagokSzama'             => $anyagokSzama,
            'fizetesreVarSzama'        => $fizetesreVarSzama,
            'osszesBevetal'            => $osszesBevetal,
            'nyitottSzerviz'           => $nyitottSzerviz,
            'haviBevetel'              => $honapok,
        ]);
    }
}
