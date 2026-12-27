<?php

namespace App\Http\Controllers;

use App\Models\Fizetes;
use App\Models\Megrendeles;
use App\Models\Szamla;
use App\Models\Ugyfel;
use App\Models\User;
use App\Models\Varos;
use App\Notifications\FiokLetrehozvaNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UgyfelController extends Controller
{
    public function index()
    {
        // Csak ismert oszlop és irány juthat a lekérdezésbe
        $sort_by = in_array(request()->query('sort_by'), ['nev', 'email', 'created_at'], true) ? request()->query('sort_by') : 'id';
        $sort_dir = request()->query('sort_dir') === 'desc' ? 'desc' : 'asc';
        $keyword = request()->input('search');

        $query = Ugyfel::orderBy($sort_by, $sort_dir);

        if ($keyword) {
            $query->where('nev', 'like', "%$keyword%")
                ->orWhere('id', 'like', "%$keyword%");
        }

        $ugyfel = $query->paginate(9);

        return view('ugyfel.index', compact('ugyfel'));
    }

    public function create()
    {
        $varosok = Varos::orderBy('Irny_szam')->get();

        return view('ugyfel.create', compact('varosok'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'nev' => ['required', 'string', 'regex:/^[\p{L} -]+$/u', 'min:3', 'max:255'],
            'email' => ['required', 'regex:/^\S+@\S+\.\S+$/', 'min:3', 'max:255', 'email', 'unique:users', 'unique:ugyfel'],
            'telefon' => ['required', 'regex:/^(\+36|06)?[0-9]{9}$/'],
            'szamnev' => ['required', 'string', 'min:3', 'max:255'],
            'szamcim' => ['required', 'string', 'min:3', 'max:255'],
            'adoszam' => ['nullable', Ugyfel::ADOSZAM_SZABALY],
            'varos_id' => ['required', 'exists:varos,id'],
        ], [
            'nev.required' => 'A név megadása kötelező.',
            'nev.regex' => 'A név csak betűket és szóközöket tartalmazhat.',
            'nev.min' => 'A név legalább 3 karakter hosszú legyen.',
            'email.required' => 'Az email megadása kötelező.',
            'email.email' => 'Az email legyen email formátumú.',
            'email.unique' => 'Az email cím már létezik a rendszerünkben.',
            'telefon.required' => 'A telefonszám megadása kötelező.',
            'telefon.regex' => 'A telefonszám formátuma érvénytelen.',
            'szamnev.required' => 'A számlázási név megadása kötelező.',
            'szamnev.min' => 'A számlázási név legalább 3 karakter.',
            'adoszam.regex' => Ugyfel::ADOSZAM_HIBA,
            'szamcim.required' => 'A számlázási cím megadása kötelező.',
            'szamcim.min' => 'A számlázási cím legalább 3 karakter.',
            'varos_id.required' => 'A város kiválasztása kötelező.',
            'varos_id.exists' => 'A kiválasztott város nem létezik.',
        ]);

        $user = DB::transaction(function () use ($request) {
            $user = User::create([
                'nev' => $request->nev,
                'email' => $request->email,
                'password' => Hash::make(Str::random(40)), // senki nem ismeri; az ügyfél a levélben kapott linken állít be sajátot
            ]);

            Ugyfel::create([
                'user_id' => $user->id,
                'nev' => $request->nev,
                'email' => $request->email,
                'telefonszam' => $request->telefon,
                'szamlazasi_nev' => $request->szamnev,
                'varos_id' => $request->varos_id,
                'szamlazasi_cim' => $request->szamcim,
                'adoszam' => $request->adoszam,
            ]);

            return $user;
        });

        try {
            $user->notify(new FiokLetrehozvaNotification(Password::createToken($user)));
        } catch (\Throwable $e) {
            Log::error('Fiókaktiváló email hiba: '.$e->getMessage());

            return redirect()->route('ugyfel.index')->with('error',
                'Az ügyfél létrejött, de a jelszóbeállító levelet nem sikerült elküldeni. Az ügyfél az „Elfelejtett jelszó" oldalon kérhet újat.');
        }

        return redirect()->route('ugyfel.index')->with('success', 'Ügyfél sikeresen létrehozva! A jelszóbeállító linket e-mailben elküldtük neki.');
    }

    public function show($id)
    {
        $ugyfel = Ugyfel::findOrFail($id);
        $varos = $ugyfel->varos;

        return view('ugyfel.show', compact('ugyfel', 'varos'));
    }

    public function edit($id)
    {
        $ugyfel = Ugyfel::findOrFail($id);
        $varosok = Varos::orderBy('Irny_szam')->get();

        return view('ugyfel.edit', compact('ugyfel', 'varosok'));
    }

    public function update(Request $request, string $id)
    {
        $ugyfel = Ugyfel::findOrFail($id);

        $request->validate([
            'nev' => ['required', 'string', 'regex:/^[\p{L} -]+$/u', 'min:3', 'max:255'],
            'email' => [
                'required', 'regex:/^\S+@\S+\.\S+$/', 'min:3', 'max:255', 'email',
                Rule::unique('ugyfel')->ignore($ugyfel->id),
                Rule::unique('users')->ignore($ugyfel->user_id),
            ],
            'telefon' => ['required', 'regex:/^(\+36|06)?[0-9]{9}$/'],
            'szamnev' => ['required', 'string', 'min:3', 'max:255'],
            'szamcim' => ['required', 'string', 'min:3', 'max:255'],
            'adoszam' => ['nullable', Ugyfel::ADOSZAM_SZABALY],
            'varos_id' => ['required', 'exists:varos,id'],
        ], [
            'email.unique' => 'Az email cím már létezik a rendszerünkben.',
            'adoszam.regex' => Ugyfel::ADOSZAM_HIBA,
        ]);

        $ugyfel->nev = $request->nev;
        $ugyfel->email = $request->email;
        $ugyfel->telefonszam = $request->telefon;
        $ugyfel->szamlazasi_nev = $request->szamnev;
        $ugyfel->szamlazasi_cim = $request->szamcim;
        $ugyfel->adoszam = $request->adoszam;
        $ugyfel->varos_id = $request->varos_id;

        DB::transaction(function () use ($ugyfel) {
            $ugyfel->save();
            // Belépési fiók nélküli ügyfél is lehet
            $ugyfel->user?->update(['nev' => $ugyfel->nev, 'email' => $ugyfel->email]);
        });

        return redirect()->route('ugyfel.index')->with('success', 'Ügyfél sikeresen módosítva!');
    }

    public function destroy($id)
    {
        $ugyfel = Ugyfel::findOrFail($id);

        $megrendelesek = $ugyfel->megrendelesek;

        if ($megrendelesek->contains(fn ($m) => $m->vanBizonylata())
            || Szamla::withTrashed()->where('ugyfel_id', $ugyfel->id)->exists()
            || Fizetes::where('ugyfel_id', $ugyfel->id)->exists()) {
            return redirect()->route('ugyfel.index')
                ->with('error', 'Az ügyfél nem törölhető, mert számla vagy fizetés tartozik hozzá.');
        }

        DB::transaction(function () use ($ugyfel, $megrendelesek) {
            $megrendelesek->each->torlesKapcsolatokkal();
            $ugyfel->delete();
        });
        Storage::delete($megrendelesek->flatMap(fn ($m) => [
            Megrendeles::alairasUtvonal($m->id), Megrendeles::szerzodesUtvonal($m->id),
        ])->all());

        return redirect()->route('ugyfel.index')->with('success', 'Ügyfél sikeresen törölve');
    }

    public function megrendelesek()
    {
        $ugyfelId = Auth::user()->ugyfel?->id;
        if (! $ugyfelId) {
            return redirect()->route('ugyfel.adataim');
        }

        $megrendelesek = Megrendeles::where('ugyfel_id', $ugyfelId)
            ->with([
                'munkak.szolgaltatas',
                'munkak.szerelo',
                'munkak.felhasznaltAnyagok.anyag',
                'varos',
                'ugyfel',
                // osszesSzamla.fizetesek KÖTELEZŐ: a getFizetveAttribute() és
                // getFuggobenFizetesAttribute() accessorok ezt a hasMany relation-t
                // használják – nélküle N+1 query keletkezik kártyánként
                'osszesSzamla.fizetesek',
            ])
            ->get();

        return view('ugyfel.megrendelesek', compact('megrendelesek'));
    }

    public function szamlak()
    {
        $ugyfelId = Auth::user()->ugyfel?->id;
        if (! $ugyfelId) {
            return redirect()->route('ugyfel.adataim');
        }

        $szamlak = Szamla::where('ugyfel_id', $ugyfelId)
            ->whereIn('szamla_tipus', ['szamla', 'dijbekero'])
            ->whereIn('statusz', ['fizetve', 'fuggoben', 'kesedelmes'])
            ->with(['megrendeles.varos', 'fizetesek'])
            ->orderBy('kiallitas_datum', 'desc')
            ->get();

        return view('ugyfel.szamlak', compact('szamlak'));
    }

    public function adataim()
    {
        $ugyfel = Auth::user()->ugyfel()->with('varos')->first();
        $varosok = Varos::orderBy('Irny_szam')->get();

        // Aki maga regisztrált, annak itt kell először megadnia az ügyféladatait
        if (! $ugyfel) {
            return view('ugyfel.adataim_uj', compact('varosok'));
        }

        return view('ugyfel.adataim', compact('ugyfel', 'varosok'));
    }

    public function updateAdataim(Request $request)
    {
        $section = $request->input('section');
        $ugyfel = Auth::user()->ugyfel;

        $szemelyesSzabalyok = [
            'nev' => ['required', 'string', 'regex:/^[\p{L} \-]+$/u', 'min:3', 'max:255'],
            'szamlazasi_nev' => ['required', 'string', 'min:3', 'max:255'],
            'szamlazasi_cim' => ['required', 'string', 'min:3', 'max:255'],
            'adoszam' => ['nullable', Ugyfel::ADOSZAM_SZABALY],
            'varos_id' => ['required', 'exists:varos,id'],
        ];
        $telefonSzabaly = ['telefonszam' => ['required', 'regex:/^(\+36|06)?[0-9]{9}$/']];
        $uzenetek = [
            'nev.required' => 'A név megadása kötelező.',
            'nev.regex' => 'A név csak betűket, szóközt és kötőjelet tartalmazhat.',
            'szamlazasi_nev.required' => 'A számlázási név megadása kötelező.',
            'szamlazasi_cim.required' => 'A számlázási cím megadása kötelező.',
            'adoszam.regex' => Ugyfel::ADOSZAM_HIBA,
            'varos_id.required' => 'A város kiválasztása kötelező.',
            'telefonszam.required' => 'A telefonszám megadása kötelező.',
            'telefonszam.regex' => 'A telefonszám formátuma érvénytelen.',
        ];

        if (! $ugyfel) {
            $adatok = $request->validate($szemelyesSzabalyok + $telefonSzabaly, $uzenetek);
            $user = Auth::user();

            // Az email nincs megerősítve, ezért meglévő ügyfélhez nem kapcsoljuk automatikusan
            if (Ugyfel::where('email', $user->email)->exists()) {
                return back()->withInput()->withErrors([
                    'email' => 'Ezzel az email címmel már van ügyfelünk. Kérjük, keresse ügyfélszolgálatunkat.',
                ]);
            }

            Ugyfel::create($adatok + ['user_id' => $user->id, 'email' => $user->email]);
            $user->update(['nev' => $adatok['nev']]);

            return redirect()->route('ugyfel.adataim')->with('success', 'Adataid sikeresen rögzítve!');
        }

        if ($section === 'szemelyes') {
            $request->validate($szemelyesSzabalyok, $uzenetek);

            $ugyfel->nev = $request->nev;
            $ugyfel->szamlazasi_nev = $request->szamlazasi_nev;
            $ugyfel->szamlazasi_cim = $request->szamlazasi_cim;
            $ugyfel->adoszam = $request->adoszam;
            $ugyfel->varos_id = $request->varos_id;
            $ugyfel->save();

            $ugyfel->user->update(['nev' => $request->nev]);
        } elseif ($section === 'kapcsolat') {
            $request->validate($telefonSzabaly, $uzenetek);

            $ugyfel->telefonszam = $request->telefonszam;
            $ugyfel->save();
        }

        return redirect()->route('ugyfel.adataim')->with('success', 'Adataid sikeresen frissítve!');
    }
}
