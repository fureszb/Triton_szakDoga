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
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Storage;

class MegrendelesController extends Controller
{
    public function index()
    {
        $sort_by = request()->query('sort_by', 'id');
        $sort_dir = request()->query('sort_dir', 'asc');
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

        $munkaIDs = Munka::where('megrendeles_id', $megrendeles->id)->pluck('id');

        foreach ($munkaIDs as $munkaID) {
            FelhasznaltAnyag::where('munka_id', $munkaID)->delete();
        }

        Munka::where('megrendeles_id', $megrendeles->id)->delete();
        $megrendeles->delete();
        Storage::delete(Megrendeles::alairasUtvonal($megrendeles->id));

        return redirect()->route('megrendeles.index')->with('success', 'Megrendelés sikeresen törölve');
    }

    public function store(Request $request)
    {
        $request->validate([
            'megrendeles_nev' => 'required',
            'varos_id' => 'required|exists:varos,id',
            'utca_hazszam' => 'required',
            'ugyfel_id' => 'required|exists:ugyfel,id',
            'szolgaltatas_id' => 'required|exists:szolgaltatas,id',
            'szerelo_id' => 'required|exists:szerelo,id',
            'leiras' => 'nullable',
            'munkakezdes_idopontja' => 'required|date',
            'munkabefejezes_idopontja' => 'required|date|after:munkakezdes_idopontja',
            'anyag_id' => 'nullable|array',
            'anyag_id.*' => 'nullable|exists:anyag,id',
            'mennyiseg' => 'nullable|array',
            'alairas' => ['bail', 'nullable', 'string', 'max:3000000', function ($mezo, $ertek, $hiba) {
                if ($this->alairasKep($ertek) === null) {
                    $hiba('Az aláírás képe érvénytelen.');
                }
            }],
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

        $megrendeles = new Megrendeles([
            'megrendeles_nev' => $request->input('megrendeles_nev'),
            'ugyfel_id' => $request->ugyfel_id,
            'utca_hazszam' => $request->input('utca_hazszam'),
            'varos_id' => $request->input('varos_id'),
            'statusz' => $request->input('statusz', 'Folyamatban'),
        ]);
        $megrendeles->save();

        if ($request->filled('alairas')) {
            Storage::put(Megrendeles::alairasUtvonal($megrendeles->id), $this->alairasKep($request->input('alairas')));
        }

        $ugyfel = Ugyfel::find($request->ugyfel_id);
        Session::put('ugyfelData', [
            'ugyfel_id' => $ugyfel->id,
            'nev' => $ugyfel->nev,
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

        $szerelo = Szerelo::find($request->szerelo_id);
        Session::put('szereloData', [
            'szerelo_id' => $szerelo->id,
            'nev' => $szerelo->nev,
            'szolgaltatas_id' => $request->szolgaltatas_id,
        ]);

        $anyagok = $request->input('anyag_id');
        $mennyisegek = $request->input('mennyiseg');

        if (is_array($anyagok) && is_array($mennyisegek)) {
            foreach ($anyagok as $index => $anyagId) {
                if (!empty($anyagId) && isset($mennyisegek[$index]) && $mennyisegek[$index] > 0) {
                    FelhasznaltAnyag::create([
                        'munka_id' => $munka->id,
                        'anyag_id' => $anyagId,
                        'mennyiseg' => $mennyisegek[$index],
                    ]);
                }
            }
        }

        return redirect('/send-mail')->with('success', 'Az email sikeresen el lett küldve!');
    }

    public function update(Request $request, $id)
    {
        // Munka nélküli megrendelés is menthető, de megkezdett munkaadatok csak teljesen kitöltve
        $vanMunkaAdat = $request->filled('munka_id')
            || $request->anyFilled(['szolgaltatas_id', 'szerelo_id', 'leiras', 'munkakezdes_idopontja', 'munkabefejezes_idopontja'])
            || array_filter((array) $request->input('anyag_id', []));
        $munkaKotelezo = Rule::requiredIf((bool) $vanMunkaAdat);

        $request->validate([
            'megrendeles_nev' => 'required',
            'munka_id' => 'nullable',
            'utca_hazszam' => 'required',
            'varos_id' => 'required|exists:varos,id',
            'ugyfel_id' => 'required|exists:ugyfel,id',
            'szolgaltatas_id' => [$munkaKotelezo, 'nullable', 'exists:szolgaltatas,id'],
            'szerelo_id' => 'nullable|exists:szerelo,id',
            'leiras' => 'nullable',
            'munkakezdes_idopontja' => [$munkaKotelezo, 'nullable', 'date'],
            'munkabefejezes_idopontja' => [$munkaKotelezo, 'nullable', 'date', 'after_or_equal:munkakezdes_idopontja'],
            'statusz' => 'required|in:Folyamatban,Számlára vár,Fizetésre vár,Befejezve',
            'pdf_eleresi_ut' => 'nullable',
            'ha_url'         => 'nullable|url|max:500',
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
            'megrendeles_nev', 'ugyfel_id', 'varos_id', 'utca_hazszam', 'statusz', 'pdf_eleresi_ut',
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

        $megrendeles->update($alapAdatok);

        if ($vanMunkaAdat) {
            $munka = $request->filled('munka_id')
                ? Munka::where('megrendeles_id', $megrendeles->id)->findOrFail($request->input('munka_id'))
                : Munka::firstOrNew(['megrendeles_id' => $megrendeles->id]);
            $munka->fill($request->only([
                'szerelo_id', 'szolgaltatas_id', 'leiras', 'munkakezdes_idopontja', 'munkabefejezes_idopontja',
            ]))->save();

            FelhasznaltAnyag::where('munka_id', $munka->id)->delete();

            $anyagok = $request->input('anyag_id', []);
            $mennyisegek = $request->input('mennyiseg', []);
            foreach ($anyagok as $index => $anyagId) {
                if (! empty($anyagId) && isset($mennyisegek[$index])) {
                    FelhasznaltAnyag::create([
                        'munka_id' => $munka->id,
                        'anyag_id' => $anyagId,
                        'mennyiseg' => $mennyisegek[$index],
                    ]);
                }
            }
        }

        return redirect()->route('megrendeles.index')->with('success', 'Megrendelés sikeresen frissítve.');
    }

    /** Az aláírópad PNG data URL-jéből a kép bájtjai, vagy null, ha nem valódi PNG. */
    private function alairasKep(string $dataUrl): ?string
    {
        $elotag = 'data:image/png;base64,';
        if (! str_starts_with($dataUrl, $elotag)) {
            return null;
        }

        $kep = base64_decode(substr($dataUrl, strlen($elotag)), true);
        $info = $kep ? @getimagesizefromstring($kep) : false;

        return $info && $info[2] === IMAGETYPE_PNG ? $kep : null;
    }

    public function getSzerelokBySzolgaltatas($szolgaltatasId)
    {
        $szerelok = Szerelo::whereHas('szolgaltatasok', function ($query) use ($szolgaltatasId) {
            $query->where('szolgaltatas.id', $szolgaltatasId);
        })->get(['id', 'nev']);

        return response()->json($szerelok);
    }

    public function downloadPdf(Request $request, $ugyfelId, $ugyfelNev, $szolgaltatasId, $megrendelesId)
    {
        $pdfFilePath = $this->szerzodesPdf($request, $ugyfelId, $ugyfelNev, $szolgaltatasId, $megrendelesId);

        return $pdfFilePath
            ? response()->download($pdfFilePath)
            : response()->json(['error' => 'A dokumentum nem található.'], 404);
    }

    public function viewPdf(Request $request, $ugyfelId, $ugyfelNev, $szolgaltatasId, $megrendelesId)
    {
        $pdfFilePath = $this->szerzodesPdf($request, $ugyfelId, $ugyfelNev, $szolgaltatasId, $megrendelesId);

        return $pdfFilePath
            ? response()->file($pdfFilePath, ['Content-Type' => 'application/pdf'])
            : response()->json(['error' => 'A dokumentum nem található.'], 404);
    }

    /** A szerződés fájlja, ha létezik és a felhasználó láthatja; ügyfél csak a sajátját. */
    private function szerzodesPdf(Request $request, $ugyfelId, $ugyfelNev, $szolgaltatasId, $megrendelesId): ?string
    {
        $user = $request->user();

        $letezik = Megrendeles::whereKey($megrendelesId)
            ->whereHas('ugyfel', function ($query) use ($user, $ugyfelId, $ugyfelNev) {
                $query->where('id', $ugyfelId)->where('nev', $ugyfelNev);
                if (! in_array($user->role, ['Admin', 'Uzletkoto'], true)) {
                    $query->where('user_id', $user->id);
                }
            })
            ->whereHas('munkak', fn ($query) => $query->where('szolgaltatas_id', $szolgaltatasId))
            ->exists();

        $utvonal = storage_path('app/public/'.$ugyfelId.'_'.$ugyfelNev.'_'.$szolgaltatasId.'_'.$megrendelesId.'.pdf');

        return $letezik && File::exists($utvonal) ? $utvonal : null;
    }
}
