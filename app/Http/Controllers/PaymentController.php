<?php

namespace App\Http\Controllers;

use App\Mail\SzamlaKiallitasMail;
use App\Models\Fizetes;
use App\Models\FizetesAuditLog;
use App\Models\Megrendeles;
use App\Models\Szamla;
use App\Models\User;
use App\Notifications\AtutalasBejelentveNotification;
use App\Services\BillingoService;
use App\Services\StripeService;
use App\Services\SzamlaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Stripe\Checkout\Session as StripeSession;

class PaymentController extends Controller
{
    public function __construct(
        protected StripeService $stripe,
        protected BillingoService $billingo,
        protected SzamlaService $szamlaService,
    ) {
    }

    // ─────────────────────────────────────────────────────────────────────────
    // FIZETÉSI MÓD VÁLASZTÓ – Megjelenítés
    // ─────────────────────────────────────────────────────────────────────────
    public function checkout(Megrendeles $megrendeles)
    {
        $this->ellenorizHozzaferes($megrendeles);

        // Ha már van függőben lévő átutalás bejelentés, blokkoljuk az újabb fizetést
        $fuggobenFizetes = $megrendeles->fizetesek()
            ->where('statusz', Fizetes::STATUSZ_FUGGOBEN)
            ->where('fizetes_mod', 'banki_atutalas')
            ->first();

        if ($fuggobenFizetes) {
            // Loop-kockázat megelőzése: ha az előző URL maga a checkout oldal, menj a megrendelesekre
            $prevUrl   = url()->previous();
            $checkoutUrl = route('payment.checkout', $megrendeles->id);
            $safeRedirect = ($prevUrl === $checkoutUrl || empty($prevUrl))
                ? redirect()->route('ugyfel.megrendelesek')
                : back();
            return $safeRedirect->with('info', 'Az átutalás bejelentése már megtörtént. Várj az admin jóváhagyására.');
        }

        $szamla = $megrendeles->tobbDijbekero()->whereNotIn('statusz', ['fizetve', 'stornozva'])->first()
               ?? $megrendeles->tobbSzamla()->whereNotIn('statusz', ['fizetve', 'stornozva'])->first();

        if (! $szamla) {
            $vanBarmilyen = $megrendeles->osszesSzamla()->whereNotIn('szamla_tipus', ['storno'])->exists();
            if ($vanBarmilyen) {
                return redirect()->route('ugyfel.megrendelesek')
                    ->with('info', 'Ehhez a megrendeléshez minden számla ki van fizetve.');
            }
            return redirect()->route('ugyfel.megrendelesek')
                ->with('error', 'Ehhez a megrendeléshez még nincs kiállított számla.');
        }

        $stripeErheto = $this->stripe->isConfigured();

        return view('megrendeles.fizetes_valasztas', compact('megrendeles', 'szamla', 'stripeErheto'));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // STRIPE CHECKOUT – Online fizetés indítása
    // ─────────────────────────────────────────────────────────────────────────
    public function stripeCheckout(Megrendeles $megrendeles)
    {
        $this->ellenorizHozzaferes($megrendeles);

        $szamla = $megrendeles->tobbDijbekero()->whereNotIn('statusz', ['fizetve', 'stornozva'])->first()
               ?? $megrendeles->tobbSzamla()->whereNotIn('statusz', ['fizetve', 'stornozva'])->first();

        if (! $szamla) {
            return redirect()->route('payment.checkout', $megrendeles->id)
                ->with('error', 'A fizetés nem indítható.');
        }

        if (! $this->stripe->isConfigured()) {
            return redirect()->route('payment.checkout', $megrendeles->id)
                ->with('error', 'Online fizetés jelenleg nem érhető el.');
        }

        $successUrl = route('payment.success', $megrendeles->id);
        $cancelUrl  = route('payment.cancel', $megrendeles->id);

        try {
            $checkoutUrl = $this->stripe->createCheckoutSession(
                $megrendeles,
                $szamla,
                $successUrl,
                $cancelUrl
            );

            return redirect($checkoutUrl);
        } catch (\Throwable $e) {
            Log::error('Stripe checkout hiba: '.$e->getMessage());

            return redirect()->route('payment.checkout', $megrendeles->id)
                ->with('error', 'Fizetési munkamenet indítása sikertelen. Kérjük próbálja újra.');
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // BANKI ÁTUTALÁS – Szándék rögzítése
    // ─────────────────────────────────────────────────────────────────────────
    public function bankTransfer(Request $request, Megrendeles $megrendeles)
    {
        $this->ellenorizHozzaferes($megrendeles);

        $request->validate([
            'kozlemeny' => ['required', 'string', 'min:4', 'max:100'],
        ], [
            'kozlemeny.required' => 'A közlemény megadása kötelező.',
            'kozlemeny.min'      => 'A közlemény legalább 4 karakter legyen.',
        ]);

        // Dupla bejelentés blokkolása + Fizetes létrehozása DB tranzakcióban
        // lockForUpdate() megakadályozza hogy két párhuzamos POST kérés
        // egyszerre hozzon létre két fuggoben rekordot (race condition)
        $szamla = null;
        $dupla  = false;

        DB::transaction(function () use ($megrendeles, $request, &$szamla, &$dupla) {

            // Zárolás: ha valaki más is bejelentene most, várakozni fog
            $fuggobenFizetes = $megrendeles->fizetesek()
                ->where('statusz', Fizetes::STATUSZ_FUGGOBEN)
                ->where('fizetes_mod', 'banki_atutalas')
                ->lockForUpdate()
                ->first();

            if ($fuggobenFizetes) {
                $dupla = true;
                return;
            }

            $szamla = $megrendeles->tobbDijbekero()
                          ->whereNotIn('statusz', ['fizetve', 'stornozva'])
                          ->lockForUpdate()
                          ->first()
                   ?? $megrendeles->tobbSzamla()
                          ->whereNotIn('statusz', ['fizetve', 'stornozva'])
                          ->lockForUpdate()
                          ->first();

            if (! $szamla) {
                return;
            }

            Fizetes::create([
                'szamla_id'         => $szamla->szamla_id,
                'megrendeles_id'    => $megrendeles->id,
                'ugyfel_id'         => $megrendeles->ugyfel_id,
                'fizetes_mod'       => 'banki_atutalas',
                'osszeg'            => $szamla->brutto_osszeg,
                'deviza'            => 'HUF',
                'statusz'           => Fizetes::STATUSZ_FUGGOBEN,
                'banki_hivatkozas'  => $request->kozlemeny,
                'fizetes_idopontja' => now(),
                'megjegyzes'        => 'Ügyfél által bejelentett átutalás – manuális jóváhagyás szükséges.',
            ]);

            $szamla->update(['fizetesi_mod' => 'banki_atutalas']);

            FizetesAuditLog::naplo(
                $szamla->szamla_id,
                'fizetes_rogzitve',
                ['uj' => ['mod' => 'banki_atutalas', 'kozlemeny' => $request->kozlemeny, 'statusz' => 'fuggoben', 'megjegyzes' => 'Ügyfél által bejelentett átutalás']],
                megrendelesId: $megrendeles->id
            );
        });

        // Dupla bejelentés esetén visszairányítás
        if ($dupla) {
            return redirect()->route('ugyfel.megrendelesek')
                ->with('info', 'Az átutalás bejelentése már korábban megtörtént. Várj az admin jóváhagyására.');
        }

        // Ha nem volt fizethető számla
        if (! $szamla) {
            return redirect()->route('payment.checkout', $megrendeles->id)
                ->with('error', 'A fizetés már rögzítve van vagy a számla nem található.');
        }

        // Admin értesítés küldése minden Admin szerepkörű felhasználónak
        $ugyfelNev = $megrendeles->ugyfel?->nev ?? auth()->user()->name ?? 'Ismeretlen ügyfél';
        $notification = new AtutalasBejelentveNotification(
            $megrendeles,
            $request->kozlemeny,
            (float) $szamla->brutto_osszeg,
            $ugyfelNev,
        );

        User::where('role', 'Admin')->get()->each(
            fn($admin) => $admin->notify($notification)
        );

        return view('megrendeles.fizetes_sikeres', [
            'megrendeles' => $megrendeles,
            'atutalas'    => true,
            'kozlemeny'   => $request->kozlemeny,
            'osszeg'      => $szamla->brutto_osszeg,
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // STRIPE VISSZATÉRÉS – Sikeres fizetés
    // ─────────────────────────────────────────────────────────────────────────
    public function success(Request $request, Megrendeles $megrendeles)
    {
        $this->ellenorizHozzaferes($megrendeles);

        $sessionId = $request->query('session_id');
        if (! is_string($sessionId) || $sessionId === '') {
            return $this->fizetesNemIgazolt('A fizetés nem igazolható: hiányzik a tranzakció azonosítója.');
        }

        try {
            $session = $this->stripe->retrieveSession($sessionId);
        } catch (\Throwable $e) {
            Log::error('Stripe session lekérdezési hiba: '.$e->getMessage());

            return $this->fizetesNemIgazolt('A fizetést most nem tudtuk ellenőrizni. Ha a terhelés megtörtént, a számla állapota hamarosan frissül.');
        }

        if ((int) ($session->metadata->megrendeles_id ?? 0) !== $megrendeles->id
            || ! $this->stripeFizetesFeldolgozasa($session)) {
            return $this->fizetesNemIgazolt('A Stripe nem igazolta vissza a fizetést.');
        }

        return view('megrendeles.fizetes_sikeres', compact('megrendeles'));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // STRIPE VISSZATÉRÉS – Megszakított / sikertelen fizetés
    // ─────────────────────────────────────────────────────────────────────────
    public function cancel(Megrendeles $megrendeles)
    {
        $this->ellenorizHozzaferes($megrendeles);

        return view('megrendeles.fizetes_megsem', compact('megrendeles'));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // STRIPE WEBHOOK – Háttérben érkező megerősítés
    // ─────────────────────────────────────────────────────────────────────────
    public function webhook(Request $request)
    {
        $payload = $request->getContent();
        $sigHeader = $request->header('Stripe-Signature');

        try {
            $event = $this->stripe->constructWebhookEvent($payload, $sigHeader);
        } catch (\Throwable $e) {
            Log::error('Stripe webhook hiba: '.$e->getMessage());

            return response('Webhook error', 400);
        }

        if (in_array($event->type, ['checkout.session.completed', 'checkout.session.async_payment_succeeded'], true)) {
            $this->stripeFizetesFeldolgozasa($event->data->object);
        }

        return response('OK', 200);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // KÖZÖS SEGÉDEK
    // ─────────────────────────────────────────────────────────────────────────

    /** Ügyfél csak a saját megrendelését fizetheti; munkatárs bármelyiket kezelheti. */
    private function ellenorizHozzaferes(Megrendeles $megrendeles): void
    {
        $user = auth()->user();
        if (in_array($user->role, ['Admin', 'Uzletkoto'], true)) {
            return;
        }

        abort_unless($user->ugyfel && $user->ugyfel->id === $megrendeles->ugyfel_id, 403);
    }

    private function fizetesNemIgazolt(string $uzenet)
    {
        $route = auth()->user()->role === 'Ugyfel' ? 'ugyfel.megrendelesek' : 'megrendeles.index';

        return redirect()->route($route)->with('error', $uzenet);
    }

    /**
     * A Stripe-tól kapott (lekérdezett vagy aláírt webhookban érkezett) session könyvelése.
     * A visszatérő oldal és a webhook is ezt hívja; ugyanaz a session csak egyszer könyvelődik.
     *
     * @return bool igaz, ha a fizetés igazoltan megtörtént és rögzítve van
     */
    private function stripeFizetesFeldolgozasa(StripeSession $session): bool
    {
        if ($session->payment_status !== 'paid') {
            return false;
        }

        $veglegSzamla = null;

        $rogzitve = DB::transaction(function () use ($session, &$veglegSzamla) {
            $bizonylat = Szamla::where('szamla_id', $session->metadata->szamla_id ?? null)
                ->where('megrendeles_id', $session->metadata->megrendeles_id ?? null)
                ->lockForUpdate()
                ->first();

            if (! $bizonylat) {
                Log::error('Stripe fizetés számla nélkül érkezett.', ['session' => $session->id]);

                return false;
            }

            if (Fizetes::where('stripe_session_id', $session->id)->exists()) {
                return true;
            }

            if ($session->currency !== 'huf'
                || (int) $session->amount_total !== StripeService::fillerben((float) $bizonylat->brutto_osszeg)) {
                Log::error('A Stripe-fizetés összege nem egyezik a számláéval.', [
                    'session' => $session->id, 'szamla_id' => $bizonylat->szamla_id,
                ]);

                return false;
            }

            $nyitott = ! in_array($bizonylat->statusz, [Szamla::STATUSZ_FIZETVE, Szamla::STATUSZ_STORNOZVA], true);

            $fizetes = Fizetes::create([
                'szamla_id'                => $bizonylat->szamla_id,
                'megrendeles_id'           => $bizonylat->megrendeles_id,
                'ugyfel_id'                => $bizonylat->ugyfel_id,
                'fizetes_mod'              => 'stripe',
                'osszeg'                   => $bizonylat->brutto_osszeg,
                'deviza'                   => 'HUF',
                'statusz'                  => Fizetes::STATUSZ_FIZETVE,
                'stripe_session_id'        => $session->id,
                'stripe_payment_intent_id' => $session->payment_intent,
                'fizetes_idopontja'        => now(),
                'megjegyzes'               => $nyitott ? null : 'Már lezárt számlára érkezett fizetés – visszatérítés szükséges lehet.',
            ]);

            FizetesAuditLog::naplo(
                $bizonylat->szamla_id,
                'fizetes_teljesult',
                ['uj' => ['mod' => 'stripe', 'session' => $session->id], 'megjegyzes' => $fizetes->megjegyzes],
                $fizetes->fizetes_id,
                $bizonylat->megrendeles_id
            );

            if (! $nyitott) {
                Log::warning('Stripe-fizetés érkezett már lezárt számlára.', [
                    'session' => $session->id, 'szamla_id' => $bizonylat->szamla_id,
                ]);

                return true;
            }

            $bizonylat->update(['statusz' => Szamla::STATUSZ_FIZETVE, 'fizetesi_mod' => 'stripe']);

            if ($bizonylat->szamla_tipus === Szamla::TIPUS_DIJBEKERO) {
                try {
                    $veglegSzamla = $this->szamlaService->dijbekerobolVeglesSzamla($bizonylat, 'stripe');
                } catch (\Throwable $e) {
                    Log::error('Végleges számla generálás hiba (Stripe): '.$e->getMessage());
                }
            } else {
                $veglegSzamla = $bizonylat;
            }

            return true;
        });

        // Csak az a hívás jut ide számlával, amelyik ténylegesen könyvelt
        if ($veglegSzamla) {
            $this->stripeUtomunkak($veglegSzamla);
        }

        return $rogzitve;
    }

    /** Billingo-kiállítás és értesítő levél – a tranzakción kívül, hogy hibájuk ne vonja vissza a fizetést. */
    private function stripeUtomunkak(Szamla $szamla): void
    {
        $szamla->megrendeles->frissitStatusz();

        if (! $szamla->billingo_id && $this->billingo->isConfigured()) {
            try {
                $adatok = $this->billingo->createInvoiceFromSzamla($szamla->fresh());
                $szamla->update([
                    'billingo_id' => $adatok['id'],
                    'billingo_szam' => $adatok['invoice_number'],
                    'billingo_pdf_url' => $adatok['pdf_url'],
                ]);
            } catch (\Throwable $e) {
                Log::error('Billingo auto-számla hiba (Stripe): '.$e->getMessage());
            }
        }

        $email = $szamla->megrendeles->ugyfel?->email;
        if (! $email) {
            return;
        }

        try {
            Mail::to($email)->send(new SzamlaKiallitasMail($szamla->fresh()));
            FizetesAuditLog::naplo(
                $szamla->szamla_id,
                'ertesito_email_kuldve',
                ['uj' => ['email' => $email, 'tipus' => 'szamla_kiallitas', 'trigger' => 'stripe']],
                megrendelesId: $szamla->megrendeles_id
            );
        } catch (\Throwable $e) {
            Log::error('Számla értesítő email hiba: '.$e->getMessage());
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // MANUÁLIS MEGJELÖLÉS – Admin jelöli fizetve (pl. átutalás esetén)
    // ─────────────────────────────────────────────────────────────────────────
    public function manualMarkPaid(Request $request, Megrendeles $megrendeles)
    {
        // Fizetendő bizonylat: nyitott díjbekérő ha van, egyébként nyitott végleges számla
        $lezart = [Szamla::STATUSZ_FIZETVE, Szamla::STATUSZ_STORNOZVA];
        $fizetetBizonylat = $megrendeles->tobbDijbekero()->whereNotIn('statusz', $lezart)->with('tetelek')->first()
                         ?? $megrendeles->tobbSzamla()->whereNotIn('statusz', $lezart)->with('tetelek')->first();

        if (! $fizetetBizonylat) {
            return $megrendeles->osszesSzamla()->where('statusz', Szamla::STATUSZ_FIZETVE)->exists()
                ? back()->with('info', 'Ez a megrendelés már fizetve van jelölve.')
                : back()->with('error', 'Ehhez a megrendeléshez nincs fizethető számla vagy díjbekérő.');
        }

        $veglegSzamla = null;

        DB::transaction(function () use ($megrendeles, $fizetetBizonylat, &$veglegSzamla) {

            // Ha az ügyfél korábban bejelentett átutalást (fuggoben rekord), azt frissítjük
            // fizettévé ahelyett, hogy új rekordot hoznánk létre – így nincs árva rekord az adatbázisban
            $meglevoFuggoben = $megrendeles->fizetesek()
                ->where('szamla_id', $fizetetBizonylat->szamla_id)
                ->where('statusz', Fizetes::STATUSZ_FUGGOBEN)
                ->where('fizetes_mod', 'banki_atutalas')
                ->first();

            if ($meglevoFuggoben) {
                $meglevoFuggoben->update([
                    'statusz'           => Fizetes::STATUSZ_FIZETVE,
                    'fizetes_idopontja' => now(),
                    'megjegyzes'        => trim($meglevoFuggoben->megjegyzes . ' – Admin által jóváhagyva.'),
                ]);
                $fizetes = $meglevoFuggoben->fresh();
            } else {
                $fizetes = Fizetes::create([
                    'szamla_id'         => $fizetetBizonylat->szamla_id,
                    'megrendeles_id'    => $megrendeles->id,
                    'ugyfel_id'         => $megrendeles->ugyfel_id,
                    'fizetes_mod'       => 'banki_atutalas',
                    'osszeg'            => $fizetetBizonylat->brutto_osszeg,
                    'deviza'            => 'HUF',
                    'statusz'           => Fizetes::STATUSZ_FIZETVE,
                    'fizetes_idopontja' => now(),
                    'megjegyzes'        => 'Manuálisan rögzítve',
                ]);
            }

            $fizetetBizonylat->update(['statusz' => 'fizetve', 'fizetesi_mod' => 'banki_atutalas']);

            FizetesAuditLog::naplo(
                $fizetetBizonylat->szamla_id,
                'manualis_fizetes',
                ['uj' => ['statusz' => 'fizetve', 'mod' => 'banki_atutalas']],
                $fizetes->fizetes_id,
                $megrendeles->id
            );

            // Ha díjbekérő: automatikus végleges számla generálás
            if ($fizetetBizonylat->szamla_tipus === Szamla::TIPUS_DIJBEKERO) {
                try {
                    $veglegSzamla = $this->szamlaService->dijbekerobolVeglesSzamla(
                        $fizetetBizonylat, 'banki_atutalas'
                    );
                } catch (\Throwable $e) {
                    Log::error('Végleges számla generálás hiba (manualMarkPaid): '.$e->getMessage());
                }
            } else {
                $veglegSzamla = $fizetetBizonylat;
            }

            // Billingo kiállítás a végleges számlára
            if ($veglegSzamla && ! $veglegSzamla->billingo_id && $this->billingo->isConfigured()) {
                try {
                    $adatok = $this->billingo->createInvoiceFromSzamla($veglegSzamla->fresh());
                    $veglegSzamla->update([
                        'billingo_id' => $adatok['id'],
                        'billingo_szam' => $adatok['invoice_number'],
                        'billingo_pdf_url' => $adatok['pdf_url'],
                    ]);
                } catch (\Throwable $e) {
                    Log::error('Billingo manuális számla hiba: '.$e->getMessage());
                }
            }
        });

        $megrendeles->load('tobbSzamla')->frissitStatusz();

        // Email az ügyfélnek a végleges számlával
        $email = $megrendeles->ugyfel?->email;
        if ($email && $veglegSzamla) {
            try {
                Mail::to($email)->send(new SzamlaKiallitasMail($veglegSzamla->fresh()));
                FizetesAuditLog::naplo(
                    $veglegSzamla->szamla_id,
                    'ertesito_email_kuldve',
                    ['uj' => ['email' => $email, 'tipus' => 'szamla_kiallitas', 'trigger' => 'manual_mark_paid']],
                    megrendelesId: $megrendeles->id
                );
            } catch (\Throwable $e) {
                Log::error('Email hiba (manualMarkPaid): '.$e->getMessage());
            }
        }

        return back()->with('success', 'Megrendelés sikeresen megjelölve fizetve. Számla automatikusan kiállítva.');
    }
}
