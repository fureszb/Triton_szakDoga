<?php

namespace App\Http\Controllers;

use App\Models\Fizetes;
use App\Models\FizetesAuditLog;
use App\Models\Megrendeles;
use App\Models\Szamla;
use App\Models\User;
use App\Notifications\AtutalasBejelentveNotification;
use App\Services\FizetesService;
use App\Services\StripeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PaymentController extends Controller
{
    public function __construct(
        protected StripeService $stripe,
        protected FizetesService $fizetesek,
    ) {
    }

    // ─────────────────────────────────────────────────────────────────────────
    // FIZETÉSI MÓD VÁLASZTÓ – Megjelenítés
    // ─────────────────────────────────────────────────────────────────────────
    public function checkout(Megrendeles $megrendeles)
    {
        $this->ellenorizHozzaferes($megrendeles);

        if ($megrendeles->vanBejelentettUtalas()) {
            return redirect()->route($this->listaRoute())
                ->with('info', 'Az átutalás bejelentése már megtörtént. Várj az admin jóváhagyására.');
        }

        $szamla = $megrendeles->fizetendoBizonylat();

        if (! $szamla) {
            $vanBarmilyen = $megrendeles->osszesSzamla()->whereNotIn('szamla_tipus', ['storno'])->exists();
            if ($vanBarmilyen) {
                return redirect()->route($this->listaRoute())
                    ->with('info', 'Ehhez a megrendeléshez minden számla ki van fizetve.');
            }
            return redirect()->route($this->listaRoute())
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

        $szamla = $megrendeles->fizetendoBizonylat();

        if (! $szamla || $megrendeles->vanBejelentettUtalas()) {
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
        $szamla = null;
        $dupla  = false;

        DB::transaction(function () use ($megrendeles, $request, &$szamla, &$dupla) {

            // A megrendelés sorát zároljuk: még nem létező fizetésre nem lehet zárat tenni
            Megrendeles::whereKey($megrendeles->id)->lockForUpdate()->first();

            if ($megrendeles->vanBejelentettUtalas()) {
                $dupla = true;
                return;
            }

            $szamla = $megrendeles->fizetendoBizonylat(zarolva: true);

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
            return redirect()->route($this->listaRoute())
                ->with('info', 'Az átutalás bejelentése már korábban megtörtént. Várj az admin jóváhagyására.');
        }

        // Ha nem volt fizethető számla
        if (! $szamla) {
            return redirect()->route('payment.checkout', $megrendeles->id)
                ->with('error', 'A fizetés már rögzítve van vagy a számla nem található.');
        }

        // Admin értesítés küldése minden Admin szerepkörű felhasználónak
        $ugyfelNev = $megrendeles->ugyfel?->nev ?? auth()->user()->nev;
        $notification = new AtutalasBejelentveNotification(
            $megrendeles,
            $request->kozlemeny,
            (float) $szamla->brutto_osszeg,
            $ugyfelNev,
        );

        // A bejelentés már rögzítve van; levelezési hiba miatt ne kapjon hibaoldalt az ügyfél
        try {
            User::where('role', 'Admin')->get()->each(fn ($admin) => $admin->notify($notification));
        } catch (\Throwable $e) {
            Log::error('Átutalás-értesítő hiba: '.$e->getMessage());
        }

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

        if ((int) ($session->metadata->megrendeles_id ?? 0) !== $megrendeles->id) {
            return $this->fizetesNemIgazolt('A Stripe nem igazolta vissza a fizetést.');
        }

        try {
            $rogzitve = $this->fizetesek->stripeRogzites($session);
        } catch (\Throwable $e) {
            Log::error('Stripe-fizetés könyvelési hiba: '.$e->getMessage());

            return $this->fizetesNemIgazolt('A fizetést megkaptuk, de a könyvelése még folyamatban van. A számla állapota hamarosan frissül.');
        }

        if (! $rogzitve) {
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
        $sigHeader = (string) $request->header('Stripe-Signature');

        try {
            $event = $this->stripe->constructWebhookEvent($payload, $sigHeader);
        } catch (\Throwable $e) {
            Log::error('Stripe webhook hiba: '.$e->getMessage());

            return response('Webhook error', 400);
        }

        if (in_array($event->type, ['checkout.session.completed', 'checkout.session.async_payment_succeeded'], true)) {
            // Könyvelési hibánál a kivétel 500-as választ ad, így a Stripe később újraküldi az eseményt
            $this->fizetesek->stripeRogzites($event->data->object);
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
        return redirect()->route($this->listaRoute())->with('error', $uzenet);
    }

    private function listaRoute(): string
    {
        return auth()->user()->role === 'Ugyfel' ? 'ugyfel.megrendelesek' : 'megrendeles.index';
    }

    // ─────────────────────────────────────────────────────────────────────────
    // MANUÁLIS MEGJELÖLÉS – Admin jelöli fizetve (pl. átutalás esetén)
    // ─────────────────────────────────────────────────────────────────────────
    public function manualMarkPaid(Request $request, Megrendeles $megrendeles)
    {
        $bizonylat = $megrendeles->fizetendoBizonylat();

        if (! $bizonylat) {
            return $megrendeles->osszesSzamla()->where('statusz', Szamla::STATUSZ_FIZETVE)->exists()
                ? back()->with('info', 'Ez a megrendelés már fizetve van jelölve.')
                : back()->with('error', 'Ehhez a megrendeléshez nincs fizethető számla vagy díjbekérő.');
        }

        try {
            $vegleges = $this->fizetesek->keziRogzites($bizonylat, 'banki_atutalas');
        } catch (\Throwable $e) {
            Log::error("Kézi fizetésrögzítés hiba (számla #{$bizonylat->szamla_id}): ".$e->getMessage());

            return back()->with('error', 'A fizetés rögzítése nem sikerült, semmi sem változott. Kérjük, próbáld újra.');
        }

        if (! $vegleges) {
            return back()->with('info', 'Ez a megrendelés már fizetve van jelölve.');
        }

        return back()->with('success', 'Megrendelés sikeresen megjelölve fizetve. Számla automatikusan kiállítva.');
    }
}
