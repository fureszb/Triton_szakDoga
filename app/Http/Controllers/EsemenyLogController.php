<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EsemenyLogController extends Controller
{
    public function index(Request $request)
    {
        $query = DB::table('esemeny_log as el')
            ->leftJoin('users as u', 'el.user_id', '=', 'u.id')
            ->leftJoin('megrendeles as m', 'el.megrendeles_id', '=', 'm.id')
            ->select(
                'el.log_id',
                'el.modul',
                'el.esemeny_tipus',
                'el.leiras',
                'el.metadata',
                'el.ip_cim',
                'el.created_at',
                'el.user_id',
                'el.megrendeles_id',
                'u.nev as user_nev',
                'm.megrendeles_nev'
            );

        if ($request->filled('modul')) {
            $query->where('el.modul', $request->modul);
        }

        if ($request->filled('user_id')) {
            $query->where('el.user_id', $request->user_id);
        }

        if ($request->filled('datum_tol')) {
            $query->where('el.created_at', '>=', $request->datum_tol . ' 00:00:00');
        }

        if ($request->filled('datum_ig')) {
            $query->where('el.created_at', '<=', $request->datum_ig . ' 23:59:59');
        }

        if ($request->filled('kereses')) {
            $k = '%' . $request->kereses . '%';
            $query->where(function ($q) use ($k) {
                $q->where('el.leiras', 'like', $k)
                  ->orWhere('el.esemeny_tipus', 'like', $k);
            });
        }

        $logok = $query->orderByDesc('el.created_at')->paginate(30)->withQueryString();

        $modulok = ['auth', 'adat', 'ha', 'szerviz', 'pdf', 'emlekezteteto', 'fizetes', 'rendszer', 'webhook'];

        $felhasznalok = DB::table('users')->select('id', 'nev')->orderBy('nev')->get();

        return view('esemeny_log.index', compact('logok', 'modulok', 'felhasznalok'));
    }
}
