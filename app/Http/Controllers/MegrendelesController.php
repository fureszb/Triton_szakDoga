<?php

namespace App\Http\Controllers;

use App\Models\Anyag;
use App\Models\FelhasznaltAnyag;
use App\Models\Megrendeles;
use App\Models\Munka;
use App\Models\Szerelo;
use App\Models\Szolgaltatas;
use App\Models\Ugyfel;
use App\Models\Varos;
use App\Support\Alairas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class MegrendelesController extends Controller
{
    public function index()
    {
        // Csak ismert oszlop és irány juthat a lekérdezésbe
        $sort_by = in_array(request()->query('sort_by'), ['megrendeles_nev', 'statusz', 'created_at'], true) ? request()->query('sort_by') : 'id';
        $sort_dir = request()->query('sort_dir') === 'desc' ? 'desc' : 'asc';
        $keyword = request()->input('search');

        $query = Megrendeles::with(['ugyfel', 'varos', 'tobbSzamla', 'tobbDijbekero'])->orderBy($sort_by, $sort_dir);

        if ($keyword) {
            $query->where('megrendeles_nev', 'like', "%$keyword%")
                ->orWhere('id', 'like', "%$keyword%");
        }

        $megrendelesek = $query->paginate(9);

        return view('megrendeles.index', compact('megrendelesek'));
    }

    public function create()
    {
        $ugyfelek = Ugyfel::all();
        $szolgaltatasok = Szolgaltatas::all();
        $szerelok = Szerelo::all();
        $anyagok = Anyag::all();
        $varosok = Varos::orderBy('Irny_szam')->get();

        return view('megrendeles.create', compact('ugyfelek', 'varosok', 'szolgaltatasok', 'szerelok', 'anyagok'));
    }

    public function show($id)
    {
        $megrendeles = Megrendeles::with([
            'ugyfel',
            'felhasznaltAnyagok', 'felhasznaltAnyagok.anyag',
            'szamla.fizetesek',
        ])->find($id);

        if (! $megrendeles) {
            return redirect()->route('megrendeles.index')->with('error', 'A megrendelés nem található.');
        }

        $munkak = Munka::where('megrendeles_id', $megrendeles->id)->get();
        $felhasznaltAnyagok = [];
        foreach ($munkak as $munka) {
            $fa = FelhasznaltAnyag::where('munka_id', $munka->id)->get();
            foreach ($fa as $anyag) {
                $felhasznaltAnyagok[] = $anyag;
            }
        }

        return view('megrendeles.show', compact('megrendeles', 'munkak', 'felhasznaltAnyagok'));
    }

    public function edit($id)
    {
        $megrendeles = Megrendeles::with('felhasznaltAnyagok')->findOrFail($id);
        $ugyfelek = Ugyfel::all();
        $szolgaltatasok = Szolgaltatas::all();
        $szerelok = Szerelo::all();
        $anyagok = Anyag::all();
        $varosok = Varos::orderBy('Irny_szam')->get();
        $munka = Munka::where('megrendeles_id', $megrendeles->id)->first();

        return view('megrendeles.edit', compact(
            'megrendeles', 'ugyfelek', 'szolgaltatasok', 'szerelok', 'anyagok', 'varosok', 'munka'
        ));
    }

    public function destroy($id)
    {
        $megrendeles = Megrendeles::findOrFail($id);

        if ($megrendeles->vanBizonylata()) {
            return redirect()->route('megrendeles.index')
                ->with('error', 'A megrendelés nem törölhető, mert számla vagy fizetés tartozik hozzá.');
        }

        $megrendeles->torlesKapcsolatokkal();
        Storage::delete([Megrendeles::alairasUtvonal($megrendeles->id), Megrendeles::szerzodesUtvonal($megrendeles->id)]);

        return redirect()->route('megrendeles.index')->with('success', 'Megrendelés sikeresen törölve');
    }

    public function store(Request $request, MailController $level)
    {
        $request->validate([
            'megrendeles_nev' => 'required|string|max:255',
            'varos_id' => 'required|exists:varos,id',
            'utca_hazszam' => 'required|string|max:255',
            'ugyfel_id' => 'required|exists:ugyfel,id',
            'szolgaltatas_id' => 'required|exists:szolgaltatas,id',
            'szerelo_id' => 'required|exists:szerelo,id',
            'leiras' => 'nullable|string|max:5000',
            'munkakezdes_idopontja' => 'required|date',
            'munkabefejezes_idopontja' => 'required|date|after:munkakezdes_idopontja',
            'anyag_id' => 'nullable|array',
            'anyag_id.*' => 'nullable|exists:anyag,id',
            'mennyiseg' => 'nullable|array',
            'statusz' => 'nullable|in:Folyamatban,Számlára vár,Fizetésre vár,Befejezve',
            'mennyiseg.*' => 'nullable|numeric|min:0|max:999999',
            'alairas' => Alairas::szabaly(),
        ], [
            'megrendeles_nev.required' => 'A megrendelés nevének megadása kötelező.',
            'varos_id.required' => 'A város kiválasztása kötelező.',
            'varos_id.exists' => 'A kiválasztott város nem létezik az adatbázisban.',
            'utca_hazszam.required' => 'Az utca és házszám megadása kötelező.',
            'ugyfel_id.required' => 'Az ügyfél azonosítójának megadása kötelező.',
            'ugyfel_id.exists' => 'A megadott ügyfél azonosító nem létezik az adatbázisban.',
            'szolgaltatas_id.required' => 'A szolgáltatás kiválasztása kötelező.',
            'szolgaltatas_id.exists' => 'A kiválasztott szolgáltatás nem létezik az adatbázisban.',
            'szerelo_id.required' => 'A szerelő kiválasztása kötelező.',
            'szerelo_id.exists' => 'A kiválasztott szerelő nem létezik az adatbázisban.',
            'munkakezdes_idopontja.required' => 'A munkakezdés időpontjának megadása kötelező.',
            'munkakezdes_idopontja.date' => 'A munkakezdés időpontja dátum formátumú kell legyen.',
            'munkabefejezes_idopontja.required' => 'A munka befejezésének időpontja kötelező.',
            'munkabefejezes_idopontja.date' => 'A munka befejezésének időpontja dátum formátumú kell legyen.',
            'munkabefejezes_idopontja.after' => 'A munka befejezés időpontja nem lehet korábbi, mint a munkakezdés.',
        ]);

        $megrendeles = DB::transaction(function () use ($request) {
            $megrendeles = Megrendeles::create([
                'megrendeles_nev' => $request->input('megrendeles_nev'),
                'ugyfel_id' => $request->ugyfel_id,
                'utca_hazszam' => $request->input('utca_hazszam'),
                'varos_id' => $request->input('varos_id'),
                'statusz' => $request->input('statusz') ?: 'Folyamatban',
            ]);

            $munka = new Munka([
                'megrendeles_id' => $megrendeles->id,
                'szerelo_id' => $request->szerelo_id,
                'szolgaltatas_id' => $request->szolgaltatas_id,
                'leiras' => $request->leiras,
                'munkakezdes_idopontja' => $request->munkakezdes_idopontja,
                'munkabefejezes_idopontja' => $request->munkabefejezes_idopontja,
            ]);
            $munka->save();

            $this->anyagokMentese($munka, $request);

            return $megrendeles;
        });

        if ($request->filled('alairas')) {
            Storage::put(Megrendeles::alairasUtvonal($megrendeles->id), Alairas::kep($request->input('alairas')));
        }

        return $level->ujMegrendelesLevele($megrendeles);
    }

    public function update(Request $request, $id)
    {
        // Munka nélküli megrendelés is menthető, de megkezdett munkaadatok csak teljesen kitöltve
        $vanMunkaAdat = $request->filled('munka_id')
            || $request->anyFilled(['szolgaltatas_id', 'szerelo_id', 'leiras', 'munkakezdes_idopontja', 'munkabefejezes_idopontja'])
            || array_filter((array) $request->input('anyag_id', []));
        $munkaKotelezo = Rule::requiredIf((bool) $vanMunkaAdat);

        $request->validate([
            'megrendeles_nev' => 'required|string|max:255',
            'munka_id' => 'nullable',
            'utca_hazszam' => 'required|string|max:255',
            'varos_id' => 'required|exists:varos,id',
            'ugyfel_id' => 'required|exists:ugyfel,id',
            'szolgaltatas_id' => [$munkaKotelezo, 'nullable', 'exists:szolgaltatas,id'],
            'szerelo_id' => 'nullable|exists:szerelo,id',
            'leiras' => 'nullable|string|max:5000',
            'munkakezdes_idopontja' => [$munkaKotelezo, 'nullable', 'date'],
            'munkabefejezes_idopontja' => [$munkaKotelezo, 'nullable', 'date', 'after_or_equal:munkakezdes_idopontja'],
            'statusz' => 'required|in:Folyamatban,Számlára vár,Fizetésre vár,Befejezve',
            'mennyiseg.*' => 'nullable|numeric|min:0|max:999999',
            'ha_url'         => 'nullable|url:http,https|max:500',
            'ha_token'       => 'nullable|string|max:500',
            'ha_webhook_secret' => ['nullable', 'string', 'min:32', 'max:128', 'regex:/^[A-Za-z0-9_-]+$/'],
            'ha_aktiv'       => 'nullable|boolean',
            'anyag_id' => 'nullable|array',
            'anyag_id.*' => 'nullable|exists:anyag,id',
            'mennyiseg' => 'nullable|array',
        ], [
            'megrendeles_nev.required' => 'A megrendelés nevének megadása kötelező.',
            'varos_id.required' => 'A város kiválasztása kötelező.',
            'utca_hazszam.required' => 'Az utca és házszám megadása kötelező.',
            'ugyfel_id.required' => 'Az ügyfél azonosítójának megadása kötelező.',
            'szolgaltatas_id.required' => 'A munkához a szolgáltatás kiválasztása kötelező.',
            'munkakezdes_idopontja.required' => 'A munkához a munkakezdés időpontja kötelező.',
            'munkabefejezes_idopontja.required' => 'A munkához a befejezés időpontja kötelező.',
            'szolgaltatas_id.exists' => 'A kiválasztott szolgáltatás nem létezik.',
            'szerelo_id.exists' => 'A kiválasztott szerelő nem létezik.',
            'ha_webhook_secret.min' => 'A webhook-titok legalább 32 karakter legyen.',
            'ha_webhook_secret.max' => 'A webhook-titok legfeljebb 128 karakter lehet.',
            'ha_webhook_secret.regex' => 'A webhook-titok csak ékezet nélküli betűt, számot, kötőjelet és aláhúzást tartalmazhat.',
        ]);

        $megrendeles = Megrendeles::findOrFail($id);

        $alapAdatok = $request->only([
            'megrendeles_nev', 'ugyfel_id', 'varos_id', 'utca_hazszam', 'statusz',
        ]);

        // HA token csak akkor frissül, ha a felhasználó új értéket adott meg
        // (üres form mező = token változatlan marad)
        $alapAdatok['ha_url']    = $request->input('ha_url') ?: null;
        $alapAdatok['ha_aktiv']  = $request->boolean('ha_aktiv');

        if ($request->filled('ha_token')) {
            $alapAdatok['ha_token'] = \App\Services\HomeAssistantService::encryptToken($request->input('ha_token'));
            \App\Services\EsemenyLogService::ha('ha_token_mentve', 'HA token frissítve', $megrendeles->id, ['ha_url' => $alapAdatok['ha_url']]);
        }

        if ($request->filled('ha_webhook_secret')) {
            $alapAdatok['ha_webhook_secret'] = $request->input('ha_webhook_secret');
            \App\Services\EsemenyLogService::ha('ha_webhook_secret_mentve', 'HA webhook-titok frissítve', $megrendeles->id);
        }

        DB::transaction(function () use ($request, $megrendeles, $alapAdatok, $vanMunkaAdat) {
            $megrendeles->update($alapAdatok);

            if (! $vanMunkaAdat) {
                return;
            }

            $munka = $request->filled('munka_id')
                ? Munka::where('megrendeles_id', $megrendeles->id)->findOrFail($request->input('munka_id'))
                : Munka::firstOrNew(['megrendeles_id' => $megrendeles->id]);
            $munka->fill($request->only([
                'szerelo_id', 'szolgaltatas_id', 'leiras', 'munkakezdes_idopontja', 'munkabefejezes_idopontja',
            ]))->save();

            FelhasznaltAnyag::where('munka_id', $munka->id)->delete();
            $this->anyagokMentese($munka, $request);
        });

        return redirect()->route('megrendeles.index')->with('success', 'Megrendelés sikeresen frissítve.');
    }

    private function anyagokMentese(Munka $munka, Request $request): void
    {
        $mennyisegek = (array) $request->input('mennyiseg', []);

        foreach ((array) $request->input('anyag_id', []) as $index => $anyagId) {
            if (! empty($anyagId) && ($mennyisegek[$index] ?? 0) > 0) {
                FelhasznaltAnyag::create([
                    'munka_id' => $munka->id,
                    'anyag_id' => $anyagId,
                    'mennyiseg' => $mennyisegek[$index],
                ]);
            }
        }
    }

    public function getSzerelokBySzolgaltatas($szolgaltatasId)
    {
        $szerelok = Szerelo::whereHas('szolgaltatasok', function ($query) use ($szolgaltatasId) {
            $query->where('szolgaltatas.id', $szolgaltatasId);
        })->get(['id', 'nev']);

        return response()->json($szerelok);
    }

    /** Szerződés megnyitása (vagy ?letoltes=1 esetén letöltése); ügyfél csak a sajátját láthatja. */
    public function szerzodes(Request $request, Megrendeles $megrendeles)
    {
        $user = $request->user();
        $sajat = $user->ugyfel && $user->ugyfel->id === $megrendeles->ugyfel_id;
        abort_unless($sajat || in_array($user->role, ['Admin', 'Uzletkoto'], true), 404);

        $utvonal = Megrendeles::szerzodesUtvonal($megrendeles->id);
        abort_unless(Storage::exists($utvonal), 404);

        $fajlnev = 'szerzodes-'.str_pad($megrendeles->id, 5, '0', STR_PAD_LEFT).'.pdf';

        return $request->boolean('letoltes')
            ? Storage::download($utvonal, $fajlnev)
            : Storage::response($utvonal, $fajlnev);
    }
}
