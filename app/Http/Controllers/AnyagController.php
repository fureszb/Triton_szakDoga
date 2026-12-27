<?php

namespace App\Http\Controllers;

use App\Models\Anyag;
use App\Models\FelhasznaltAnyag;
use Illuminate\Http\Request;

class AnyagController extends Controller
{
    public function index()
    {
        $anyagok = Anyag::paginate(10);

        return view('anyagok.index', compact('anyagok'));
    }

    public function show($id)
    {
        $anyag = Anyag::findOrFail($id);

        return view('anyagok.show', compact('anyag'));
    }

    public function edit($id)
    {
        $anyag = Anyag::findOrFail($id);

        return view('anyagok.edit', compact('anyag'));
    }

    public function update(Request $request, $id)
    {
        $request->validate([
            'nev' => 'required|string|max:255',
            'mertekegyseg' => 'required|string|max:20',
        ], [
            'nev.required' => 'A név megadása kötelező.',
            'mertekegyseg.required' => 'A mértékegység megadása kötelező.',
        ]);

        $anyag = Anyag::findOrFail($id);
        $anyag->nev = $request->nev;
        $anyag->mertekegyseg = $request->mertekegyseg;
        $anyag->save();

        return redirect()->route('anyagok.index')->with('success', 'Anyag sikeresen frissítve!');
    }

    public function destroy($id)
    {
        $anyag = Anyag::findOrFail($id);

        if (FelhasznaltAnyag::where('anyag_id', $anyag->id)->exists()) {
            return redirect()->route('anyagok.index')
                ->with('error', 'Az anyag nem törölhető, mert már felhasználták egy megrendelésnél.');
        }

        $anyag->delete();

        return redirect()->route('anyagok.index')->with('success', 'Anyag sikeresen törölve!');
    }

    public function create()
    {
        return view('anyagok.create');
    }

    public function store(Request $request)
    {
        $request->validate([
            'nev' => 'required|string|max:255',
            'mertekegyseg' => 'required|string|max:20',
        ], [
            'nev.required' => 'A név megadása kötelező.',
            'mertekegyseg.required' => 'A mértékegység megadása kötelező.',
        ]);

        $anyag = new Anyag();
        $anyag->nev = $request->nev;
        $anyag->mertekegyseg = $request->mertekegyseg;
        $anyag->save();

        return redirect()->route('anyagok.index')->with('success', 'Anyag sikeresen létrehozva!');
    }
}
