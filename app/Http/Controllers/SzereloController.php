<?php

namespace App\Http\Controllers;

use App\Models\Szerelo;
use App\Models\Szolgaltatas;
use App\Support\Alairas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class SzereloController extends Controller
{
    public function index()
    {
        $szerelok = Szerelo::paginate(5);

        return view('szerelok.index', compact('szerelok'));
    }

    public function create()
    {
        $szolgaltatasok = Szolgaltatas::all();

        return view('szerelok.create', compact('szolgaltatasok'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'nev' => 'required|string|max:255',
            'telefonszam' => 'required|string|max:30',
            'alairas' => Alairas::szabaly(),
        ], [
            'nev.required' => 'A név megadása kötelező.',
            'telefonszam.required' => 'A telefonszám megadása kötelező.',
        ]);

        $szerelo = new Szerelo();
        $szerelo->nev = $request->nev;
        $szerelo->telefonszam = $request->telefonszam;
        $szerelo->save();

        if ($request->filled('alairas')) {
            Storage::put(Szerelo::alairasUtvonal($szerelo->id), Alairas::kep($request->input('alairas')));
        }

        $szolgaltatasIds = Szolgaltatas::pluck('id')->toArray();
        $szerelo->szolgaltatasok()->sync($szolgaltatasIds);

        return redirect()->route('szerelok.index')->with('success', 'Szerelő sikeresen létrehozva!');
    }

    public function show($id)
    {
        $szerelo = Szerelo::findOrFail($id);

        return view('szerelok.show', compact('szerelo'));
    }

    public function edit($id)
    {
        $szerelo = Szerelo::findOrFail($id);
        $szolgaltatasok = Szolgaltatas::all();

        $selectedSzolgaltatasok = $szerelo->szolgaltatasok()->pluck('szolgaltatas.id')->toArray();

        return view('szerelok.edit', compact('szerelo', 'szolgaltatasok', 'selectedSzolgaltatasok'));
    }

    public function update(Request $request, $id)
    {
        $request->validate([
            'nev' => 'required|string|max:255',
            'telefonszam' => 'required|string|max:30',
        ], [
            'nev.required' => 'A név megadása kötelező.',
            'telefonszam.required' => 'A telefonszám megadása kötelező.',
        ]);

        $szerelo = Szerelo::findOrFail($id);
        $szerelo->nev = $request->nev;
        $szerelo->telefonszam = $request->telefonszam;
        $szerelo->save();

        $szolgaltatasIds = Szolgaltatas::pluck('id')->toArray();
        $szerelo->szolgaltatasok()->sync($szolgaltatasIds);

        return redirect()->route('szerelok.index')->with('success', 'Szerelő sikeresen frissítve!');
    }

    public function destroy($id)
    {
        $szerelo = Szerelo::findOrFail($id);
        DB::transaction(function () use ($szerelo) {
            $szerelo->szolgaltatasok()->detach();
            $szerelo->delete();
        });
        Storage::delete(Szerelo::alairasUtvonal($szerelo->id));

        return redirect()->route('szerelok.index')->with('success', 'Szerelő sikeresen törölve!');
    }
}
