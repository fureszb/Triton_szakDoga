<?php

namespace App\Http\Controllers;

use App\Mail\SzamlaKiallitasMail;
use App\Models\Fizetes;
use App\Models\FizetesAuditLog;
use App\Models\Megrendeles;
use App\Models\Szamla;
use App\Models\SzamlaTetel;
use App\Services\BillingoService;
use App\Services\FizetesService;
use App\Services\SajatSzamlaService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class SzamlaController extends Controller
{
    public function __construct(
        protected BillingoService $billingo,
        protected SajatSzamlaService $sajatPdf,
        protected FizetesService $fizetesek,
    ) {
    }

    // ─── Index ────────────────────────────────────────────────────────────────

    public function index(Request $request)
    {
        $filter = $request->get('filter', 'osszes');
        $tipus = $request->get('tipus', 'szamla');
        $ma = Carbon::today();

        $query = Szamla::with(['megrendeles.ugyfel', 'megrendeles.varos'])
            ->where('szamla_tipus', $tipus);

        switch ($filter) {
            case 'fizetve':
                $query->where('statusz', 'fizetve');
                break;
            case 'varakozik':
                $query->where('statusz', 'fuggoben')
                    ->whereDate('fizetesi_hatarido', '>=', $ma);
                break;
            case 'kesedelmes':
                $query->where(function ($q) use ($ma) {
                    $q->where('statusz', 'kesedelmes')
                        ->orWhere(function ($q2) use ($ma) {
                            $q2->where('statusz', 'fuggoben')
                                ->whereDate('fizetesi_hatarido', '<', $ma);
                        });
                });
                break;
            case 'stornozva':
                $query->where('statusz', 'stornozva');
                break;
        }

        $szamlak = $query->orderBy('kiallitas_datum', 'desc')->get();

        // KPI – mindig az összes 'szamla' típusú
        $osszes = Szamla::where('szamla_tipus', 'szamla')->get();
        $kpiFizetve = $osszes->where('statusz', 'fizetve')->count();
        $kpiFuggoben = $osszes->where('statusz', 'fuggoben')->count();
        $kpiKesedelmes = $osszes->filter(fn ($s) => $s->statusz === 'kesedelmes' ||
            ($s->statusz === 'fuggoben' && $s->fizetesi_hatarido && $s->fizetesi_hatarido->lt($ma))
        )->count();
        $kpiBevertel = $osszes->where('statusz', 'fizetve')->sum('brutto_osszeg');
        $kpiVaro = $osszes->whereIn('statusz', ['fuggoben', 'kesedelmes'])->sum('brutto_osszeg');
        $dijbekeroDB = Szamla::where('szamla_tipus', 'dijbekero')->count();
        $stornoDB = Szamla::where('szamla_tipus', 'storno')->count();

        return view('szamlak.index', compact(
            'szamlak', 'filter', 'tipus', 'ma',
            'kpiFizetve', 'kpiFuggoben', 'kpiKesedelmes', 'kpiBevertel', 'kpiVaro',
            'dijbekeroDB', 'stornoDB'
        ));
    }

    // ─── Show ─────────────────────────────────────────────────────────────────

    public function show(Szamla $szamla)
    {
        $szamla->load([
            'tetelek',
            'fizetesek',
            'megrendeles.ugyfel',
            'megrendeles.varos',
            'auditLog.user',
            'stornoEredeti',
            'stornoSzamla',
            'dijbekero',
        ]);

        return view('szamlak.show', compact('szamla'));
    }

    // ─── Create form ──────────────────────────────────────────────────────────

    public function createForm(Request $request)
    {
        $megrendeles = null;
        if ($request->has('megrendeles_id')) {
            $megrendeles = Megrendeles::with(['ugyfel', 'felhasznaltAnyagok.anyag'])
                ->find($request->megrendeles_id);
        }

        $megrendelesek = Megrendeles::with('ugyfel')
            // Ugyanaz a feltétel, mint a Megrendeles::szamlazasiAkadaly() számlára
            ->whereDoesntHave('tobbSzamla', fn ($q) => $q->where('statusz', '!=', 'stornozva'))
            ->whereDoesntHave('tobbDijbekero', fn ($q) => $q->whereNotIn('statusz', ['fizetve', 'stornozva']))
            ->orderBy('id', 'desc')
            ->get();

        return view('szamlak.create', compact('megrendelesek', 'megrendeles'));
    }

    // ─── Store ────────────────────────────────────────────────────────────────

    public function store(Request $request)
    {
        $request->validate([
            'megrendeles_id' => 'required|exists:megrendeles,id',
            'szamla_tipus' => 'required|in:dijbekero,szamla',
            'kiallitas_datum' => 'required|date',
            'teljesites_datum' => 'required|date',
            'fizetesi_hatarido' => 'required|date|after_or_equal:kiallitas_datum',
            'megjegyzes' => 'nullable|string|max:1000',
            'tetelek' => 'required|array|min:1',
            'tetelek.*.tetel_tipus' => 'required|in:anyag,munkaora,egyeb',
            'tetelek.*.nev' => 'required|string|max:255',
            'tetelek.*.mennyiseg' => 'required|numeric|min:0.001|max:999999',
            'tetelek.*.mertekegyseg' => 'required|string|max:20',
            'tetelek.*.egyseg_netto_ar' => 'required|numeric|min:0|max:99999999',
            'tetelek.*.afa_kulcs' => 'required|in:0,5,27',
        ], [
            'megrendeles_id.required' => 'A megrendelés kiválasztása kötelező.',
            'tetelek.required' => 'Legalább egy tételt meg kell adni.',
            'tetelek.*.nev.required' => 'Minden tétel neve kötelező.',
            'tetelek.*.mennyiseg.required' => 'Minden tétel mennyisége kötelező.',
            'tetelek.*.egyseg_netto_ar.required' => 'Minden egységár megadása kötelező.',
            'fizetesi_hatarido.after_or_equal' => 'A fizetési határidő nem lehet korábbi a kiállítás dátumánál.',
        ]);

        $megrendeles = Megrendeles::findOrFail($request->megrendeles_id);

        $szamla = DB::transaction(function () use ($request, $megrendeles) {
            // Zárolva ellenőrizzük, hogy dupla kattintásra se készüljön két számla
            Megrendeles::whereKey($megrendeles->id)->lockForUpdate()->first();
            if ($akadaly = $megrendeles->szamlazasiAkadaly($request->szamla_tipus)) {
                throw ValidationException::withMessages(['megrendeles_id' => $akadaly]);
            }

            $szamla = Szamla::create([
                'megrendeles_id' => $megrendeles->id,
                'ugyfel_id' => $megrendeles->ugyfel_id,
                'szamla_tipus' => $request->szamla_tipus,
                'kiallitas_datum' => $request->kiallitas_datum,
                'teljesites_datum' => $request->teljesites_datum,
                'fizetesi_hatarido' => $request->fizetesi_hatarido,
                'fizetesi_mod' => null,
                'megjegyzes' => $request->megjegyzes,
                'statusz' => 'fuggoben',
            ]);

            foreach ($request->tetelek as $i => $tetel) {
                SzamlaTetel::create(array_merge(
                    SzamlaTetel::szamitOsszegek($tetel),
                    ['szamla_id' => $szamla->szamla_id, 'sorrend' => $i]
                ));
            }

            $szamla->osszegekUjraszamit();

            FizetesAuditLog::naplo(
                $szamla->szamla_id,
                $request->szamla_tipus === 'dijbekero' ? 'dijbekero_kiallitva' : 'szamla_kiallitva',
                ['uj' => ['statusz' => 'fuggoben', 'brutto' => $szamla->brutto_osszeg]],
                megrendelesId: $megrendeles->id
            );

            return $szamla;
        });

        $megrendeles->load('tobbSzamla')->frissitStatusz();

        return redirect()->route('szamlak.show', $szamla)
            ->with('success', 'Számla sikeresen létrehozva.');
    }

    // ─── Edit ─────────────────────────────────────────────────────────────────

    public function edit(Szamla $szamla)
    {
        if (! $szamla->szerkesztheto()) {
            return back()->with('error', 'Lezárt vagy már kiállított számla nem módosítható.');
        }
        $szamla->load('tetelek');

        return view('szamlak.edit', compact('szamla'));
    }

    // ─── Update ───────────────────────────────────────────────────────────────

    public function update(Request $request, Szamla $szamla)
    {
        if (! $szamla->szerkesztheto()) {
            return back()->with('error', 'Lezárt vagy már kiállított számla nem módosítható.');
        }

        $request->validate([
            'teljesites_datum' => 'sometimes|required|date',
            'fizetesi_hatarido' => 'sometimes|required|date',
            'fizetesi_mod' => 'nullable|in:stripe,banki_atutalas,keszpenz',
            'megjegyzes' => 'nullable|string|max:1000',
        ]);

        $fields = ['teljesites_datum', 'fizetesi_hatarido', 'fizetesi_mod', 'megjegyzes'];
        $regi = $szamla->only($fields);
        $szamla->update($request->only($fields));

        FizetesAuditLog::naplo(
            $szamla->szamla_id,
            'statusz_valtozas',
            ['regi' => $regi, 'uj' => $szamla->fresh()->only($fields), 'megjegyzes' => 'Számla adatai frissítve'],
            megrendelesId: $szamla->megrendeles_id
        );

        return redirect()->route('szamlak.show', $szamla)
            ->with('success', 'Számla sikeresen frissítve.');
    }

    // ─── Manuális fizetve jelölés ──────────────────────────────────────────────

    public function markAsPaid(Request $request, Szamla $szamla)
    {
        $adat = $request->validate([
            'mod' => 'nullable|in:stripe,banki_atutalas,keszpenz',
            'hivatkozas' => 'nullable|string|max:100',
        ]);

        if ($szamla->statusz === 'stornozva' || $szamla->szamla_tipus === 'storno') {
            return back()->with('error', 'Stornózott számla nem jelölhető fizetettnek.');
        }

        try {
            $vegleges = $this->fizetesek->keziRogzites($szamla, $adat['mod'] ?? 'banki_atutalas', $adat['hivatkozas'] ?? null);
        } catch (\Throwable $e) {
            Log::error("Kézi fizetésrögzítés hiba (számla #{$szamla->szamla_id}): ".$e->getMessage());

            return back()->with('error', 'A fizetés rögzítése nem sikerült, semmi sem változott. Kérjük, próbáld újra.');
        }

        if (! $vegleges) {
            return back()->with('info', 'A számla már fizetve van.');
        }

        $uzenet = $szamla->szamla_tipus === Szamla::TIPUS_DIJBEKERO
            ? 'Díjbekérő fizetve jelölve és végleges számla automatikusan kiállítva.'
            : 'Számla megjelölve fizettként.';

        return back()->with('success', $uzenet);
    }

    // ─── Stornó ────────────────────────────────────────────────────────────────

    public function storno(Szamla $szamla)
    {
        if ($szamla->statusz === 'stornozva' || $szamla->szamla_tipus === 'storno') {
            return back()->with('error', 'Ez a számla már stornózva van.');
        }

        if ($szamla->billingo_id && ! $this->billingo->isConfigured()) {
            return back()->with('error', 'A számla Billingóban is ki van állítva, de a Billingo API nincs konfigurálva, ezért nem stornózható.');
        }

        $zar = $this->billingo->zar($szamla);
        if (! $zar->get()) {
            return back()->with('error', 'A számla kiállítása vagy stornózása már folyamatban van.');
        }

        try {
            $stornozva = $this->stornoVegrehajtasa($szamla);
        } catch (\Throwable $e) {
            Log::error('Stornó hiba (#'.$szamla->szamla_id.'): '.$e->getMessage());

            return back()->with('error', 'A stornózás nem sikerült, a számla változatlan maradt: '.$e->getMessage());
        } finally {
            $zar->release();
        }

        if (! $stornozva) {
            return back()->with('error', 'Ez a számla már stornózva van.');
        }

        $szamla->megrendeles->load('tobbSzamla')->frissitStatusz();

        return back()->with('success', 'Stornó számla sikeresen kiállítva.');
    }

    /** @return bool hamis, ha közben más már stornózta */
    private function stornoVegrehajtasa(Szamla $szamla): bool
    {
        return DB::transaction(function () use ($szamla) {
            $regiStatusz = Szamla::whereKey($szamla->szamla_id)->lockForUpdate()->value('statusz');
            if ($regiStatusz === 'stornozva') {
                return false;
            }

            $szamla->refresh()->load('tetelek');
            $szamla->update(['statusz' => 'stornozva']);

            // A stornózott számlára bejelentett átutalás ne blokkolja az új számla fizetését
            $szamla->fizetesek()->where('statusz', Fizetes::STATUSZ_FUGGOBEN)
                ->update(['statusz' => Fizetes::STATUSZ_SIKERTELEN]);

            $storno = Szamla::create([
                'megrendeles_id' => $szamla->megrendeles_id,
                'ugyfel_id' => $szamla->ugyfel_id,
                'szamla_tipus' => 'storno',
                'storno_eredeti_id' => $szamla->szamla_id,
                'kiallitas_datum' => now()->toDateString(),
                'teljesites_datum' => now()->toDateString(),
                'fizetesi_hatarido' => now()->toDateString(),
                'fizetesi_mod' => $szamla->fizetesi_mod,
                'netto_osszeg' => -abs($szamla->netto_osszeg),
                'afa_osszeg' => -abs($szamla->afa_osszeg),
                'brutto_osszeg' => -abs($szamla->brutto_osszeg),
                'statusz' => 'stornozva',
                'megjegyzes' => 'Stornó – eredeti számla #'.$szamla->szamla_id,
            ]);

            foreach ($szamla->tetelek as $t) {
                SzamlaTetel::create([
                    'szamla_id' => $storno->szamla_id,
                    'tetel_tipus' => $t->tetel_tipus,
                    'nev' => $t->nev.' (stornó)',
                    'mennyiseg' => -abs($t->mennyiseg),
                    'mertekegyseg' => $t->mertekegyseg,
                    'egyseg_netto_ar' => $t->egyseg_netto_ar,
                    'afa_kulcs' => $t->afa_kulcs,
                    'netto_osszeg' => -abs($t->netto_osszeg),
                    'afa_osszeg' => -abs($t->afa_osszeg),
                    'brutto_osszeg' => -abs($t->brutto_osszeg),
                    'sorrend' => $t->sorrend,
                ]);
            }

            FizetesAuditLog::naplo(
                $szamla->szamla_id,
                'storno_kiallitva',
                ['regi' => ['statusz' => $regiStatusz], 'uj' => ['statusz' => 'stornozva', 'storno_id' => $storno->szamla_id]],
                megrendelesId: $szamla->megrendeles_id
            );

            // Utolsó lépés: ha a Billingo elutasítja, a helyi változások is visszavonódnak
            if ($szamla->billingo_id) {
                $adatok = $this->billingo->cancelInvoice($szamla->billingo_id);
                $storno->update(['billingo_id' => $adatok['id'], 'billingo_szam' => $adatok['invoice_number']]);
            }

            return true;
        });
    }

    // ─── Billingo kiállítás ────────────────────────────────────────────────────

    public function billingoKiallitas(Szamla $szamla)
    {
        if (! $this->billingo->isConfigured()) {
            return back()->with('error', 'Billingo API nincs konfigurálva.');
        }

        if ($szamla->statusz === 'stornozva' || $szamla->szamla_tipus === 'storno') {
            return back()->with('error', 'Stornózott számla nem állítható ki Billingóban.');
        }

        if ($szamla->szamla_tipus !== 'szamla') {
            return back()->with('error', 'Díjbekérőből nem állítható ki számla Billingóban; a végleges számla a kifizetéskor készül el.');
        }

        if ($szamla->billingo_id) {
            return back()->with('info', 'Már ki van állítva Billingo számla ('.$szamla->billingo_szam.').');
        }

        try {
            $this->billingo->kiallit($szamla);

            $email = $szamla->ugyfel?->email;
            if ($email) {
                try {
                    Mail::to($email)->send(new SzamlaKiallitasMail($szamla->fresh()));
                } catch (\Throwable $e) {
                    Log::error('Számla email hiba: '.$e->getMessage());
                }
            }

            return back()->with('success', 'Billingo számla kiállítva: '.$szamla->billingo_szam);
        } catch (\Throwable $e) {
            Log::error('Billingo hiba: '.$e->getMessage());

            return back()->with('error', 'Billingo kiállítás sikertelen: '.$e->getMessage());
        }
    }

    // ─── PDF letöltés ─────────────────────────────────────────────────────────

    public function download(Szamla $szamla)
    {
        // Ügyfél csak a saját számláját töltheti le
        $this->authorizeUgyfelDownload($szamla);

        if (! $szamla->billingo_pdf_url && $szamla->billingo_id) {
            $szamla->update(['billingo_pdf_url' => $this->billingo->nyilvanosLink($szamla->billingo_id)]);
        }

        if ($szamla->billingo_pdf_url) {
            return redirect($szamla->billingo_pdf_url);
        }

        return back()->with('error', 'A számla PDF nem elérhető jelenleg.');
    }

    // ─── Saját PDF kiállítás ───────────────────────────────────────────────────

    public function sajatKiallitas(Szamla $szamla)
    {
        if ($szamla->billingo_id) {
            return back()->with('error', 'Ez a számla a Billingóban már elkészült, saját sablonnal nem állítható ki még egyszer.');
        }

        if ($szamla->sajat_pdf_path && Storage::exists($szamla->sajat_pdf_path)) {
            return back()->with('info', 'Saját számla már ki van állítva. Töltsd le, vagy állíts ki újat.');
        }

        try {
            $path = $this->sajatPdf->generate($szamla);

            $szamla->update(['sajat_pdf_path' => $path]);

            FizetesAuditLog::naplo(
                $szamla->szamla_id,
                'billingo_szinkron',
                ['uj' => ['sajat_pdf' => $path, 'forrás' => 'saját sablon']],
                megrendelesId: $szamla->megrendeles_id
            );

            return back()->with('success', 'Saját számla sikeresen legenerálva. Letöltheted az alábbi gombbal.');
        } catch (\Throwable $e) {
            Log::error('Saját PDF hiba: '.$e->getMessage());

            return back()->with('error', 'PDF generálás sikertelen: '.$e->getMessage());
        }
    }

    // ─── Saját PDF letöltés ────────────────────────────────────────────────────

    public function sajatLetoltes(Szamla $szamla)
    {
        // Ügyfél csak a saját számláját töltheti le
        $this->authorizeUgyfelDownload($szamla);

        if ($szamla->sajat_pdf_path && Storage::exists($szamla->sajat_pdf_path)) {
            return Storage::download(
                $szamla->sajat_pdf_path,
                'szamla-'.str_pad($szamla->szamla_id, 5, '0', STR_PAD_LEFT).'.pdf',
                ['Content-Type' => 'application/pdf']
            );
        }

        // Ha nincs mentett, generáljuk menet közben
        return $this->sajatPdf->stream($szamla);
    }

    // ─── Segéd: ügyfél-letöltés jogosultság-ellenőrzés ───────────────────────

    private function authorizeUgyfelDownload(Szamla $szamla): void
    {
        $user = Auth::user();
        if (in_array($user->role, ['Admin', 'Uzletkoto'])) {
            return; // Admin és Uzletkoto bármit letölthet
        }
        // Ügyfél csak a saját számláját töltheti le
        $ugyfelId = $user->ugyfel?->id;
        if (! $ugyfelId || $szamla->ugyfel_id !== $ugyfelId) {
            abort(403, 'Nincs jogosultságod ehhez a számlához.');
        }
    }

    // ─── Teszt PDF letöltés (mentés nélkül, vízjellel) ────────────────────────

    public function tesztLetoltes(Szamla $szamla)
    {
        try {
            return $this->sajatPdf->tesztStream($szamla);
        } catch (\Throwable $e) {
            Log::error('Teszt PDF hiba: '.$e->getMessage());

            return back()->with('error', 'Teszt PDF generálás sikertelen: '.$e->getMessage());
        }
    }
}
