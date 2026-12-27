<?php

namespace App\Services;

use App\Mail\SzamlaKiallitasMail;
use App\Models\Fizetes;
use App\Models\FizetesAuditLog;
use App\Models\Szamla;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Stripe\Checkout\Session as StripeSession;

/**
 * Minden beérkezett fizetés itt könyvelődik, akár munkatárs rögzíti, akár a Stripe igazolja.
 * A könyvelés egyetlen, zárolt tranzakció: vagy minden része megtörténik, vagy semmi.
 */
class FizetesService
{
    public function __construct(
        private BillingoService $billingo,
        private SzamlaService $szamlaService,
    ) {
    }

    /**
     * Munkatárs által fizetettnek jelölt számla vagy díjbekérő könyvelése.
     *
     * @return ?Szamla a végleges számla, vagy null, ha a bizonylat már le volt zárva
     */
    public function keziRogzites(Szamla $szamla, string $mod, ?string $hivatkozas = null): ?Szamla
    {
        $vegleges = DB::transaction(function () use ($szamla, $mod, $hivatkozas) {
            $bizonylat = Szamla::whereKey($szamla->szamla_id)->lockForUpdate()->firstOrFail();
            if (! $bizonylat->nyitott()) {
                return null;
            }

            $regiStatusz = $bizonylat->statusz;
            $bejelentett = $this->bejelentettUtalas($bizonylat);

            if ($bejelentett && $mod === 'banki_atutalas') {
                $bejelentett->update([
                    'statusz' => Fizetes::STATUSZ_FIZETVE,
                    'fizetes_idopontja' => now(),
                    'megjegyzes' => trim($bejelentett->megjegyzes.' – Munkatárs által jóváhagyva.'),
                ]);
                $fizetes = $bejelentett;
            } else {
                $bejelentett?->update(['statusz' => Fizetes::STATUSZ_SIKERTELEN]);
                $fizetes = Fizetes::create([
                    'szamla_id' => $bizonylat->szamla_id,
                    'megrendeles_id' => $bizonylat->megrendeles_id,
                    'ugyfel_id' => $bizonylat->ugyfel_id,
                    'fizetes_mod' => $mod,
                    'osszeg' => $bizonylat->brutto_osszeg,
                    'deviza' => 'HUF',
                    'statusz' => Fizetes::STATUSZ_FIZETVE,
                    'fizetes_idopontja' => now(),
                    'banki_hivatkozas' => $hivatkozas,
                    'megjegyzes' => 'Manuálisan rögzítve',
                ]);
            }

            FizetesAuditLog::naplo(
                $bizonylat->szamla_id,
                'manualis_fizetes',
                ['regi' => ['statusz' => $regiStatusz], 'uj' => ['statusz' => Szamla::STATUSZ_FIZETVE, 'mod' => $mod]],
                $fizetes->fizetes_id,
                $bizonylat->megrendeles_id
            );

            return $this->lezaras($bizonylat, $mod);
        });

        if ($vegleges) {
            $this->kiallitasEsErtesites($vegleges, 'kezi_rogzites');
        }

        return $vegleges;
    }

    /**
     * A Stripe-tól lekérdezett vagy aláírt webhookban érkezett session könyvelése.
     * A visszatérő oldal és a webhook is ezt hívja; ugyanaz a session csak egyszer könyvelődik.
     *
     * @return bool igaz, ha a fizetés igazoltan megtörtént és rögzítve van
     */
    public function stripeRogzites(StripeSession $session): bool
    {
        if ($session->payment_status !== 'paid') {
            return false;
        }

        $vegleges = null;

        $rogzitve = DB::transaction(function () use ($session, &$vegleges) {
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

            $nyitott = $bizonylat->nyitott();

            $fizetes = Fizetes::create([
                'szamla_id' => $bizonylat->szamla_id,
                'megrendeles_id' => $bizonylat->megrendeles_id,
                'ugyfel_id' => $bizonylat->ugyfel_id,
                'fizetes_mod' => 'stripe',
                'osszeg' => $bizonylat->brutto_osszeg,
                'deviza' => 'HUF',
                'statusz' => Fizetes::STATUSZ_FIZETVE,
                'stripe_session_id' => $session->id,
                'stripe_payment_intent_id' => $session->payment_intent,
                'fizetes_idopontja' => now(),
                'megjegyzes' => $nyitott ? null : 'Már lezárt számlára érkezett fizetés – visszatérítés szükséges lehet.',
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

            // Ha közben utalást is bejelentett, az ne maradjon függőben
            $this->bejelentettUtalas($bizonylat)?->update(['statusz' => Fizetes::STATUSZ_SIKERTELEN]);

            $vegleges = $this->lezaras($bizonylat, 'stripe');

            return true;
        });

        // Csak az a hívás jut ide számlával, amelyik ténylegesen könyvelt
        if ($vegleges) {
            $this->kiallitasEsErtesites($vegleges, 'stripe');
        }

        return $rogzitve;
    }

    private function bejelentettUtalas(Szamla $szamla): ?Fizetes
    {
        return $szamla->fizetesek()
            ->where('statusz', Fizetes::STATUSZ_FUGGOBEN)
            ->where('fizetes_mod', 'banki_atutalas')
            ->first();
    }

    /** Fizetettre állítja a bizonylatot; díjbekérőnél elkészíti a végleges számlát is. */
    private function lezaras(Szamla $bizonylat, string $mod): Szamla
    {
        $bizonylat->update(['statusz' => Szamla::STATUSZ_FIZETVE, 'fizetesi_mod' => $mod]);

        $vegleges = $bizonylat->szamla_tipus === Szamla::TIPUS_DIJBEKERO
            ? $this->szamlaService->dijbekerobolVeglesSzamla($bizonylat, $mod)
            : $bizonylat;

        $bizonylat->megrendeles->load('tobbSzamla')->frissitStatusz();

        return $vegleges;
    }

    /** Billingo-kiállítás és értesítő levél – a tranzakción kívül, hogy a hibájuk ne vonja vissza a fizetést. */
    private function kiallitasEsErtesites(Szamla $szamla, string $kivalto): void
    {
        if ($this->billingo->isConfigured()) {
            try {
                $this->billingo->kiallit($szamla);
            } catch (\Throwable $e) {
                Log::error("Billingo-kiállítás hiba ({$kivalto}, számla #{$szamla->szamla_id}): ".$e->getMessage());
            }
        }

        $email = $szamla->ugyfel?->email;
        if (! $email) {
            return;
        }

        try {
            Mail::to($email)->send(new SzamlaKiallitasMail($szamla->fresh()));
            FizetesAuditLog::naplo(
                $szamla->szamla_id,
                'ertesito_email_kuldve',
                ['uj' => ['email' => $email, 'tipus' => 'szamla_kiallitas', 'trigger' => $kivalto]],
                megrendelesId: $szamla->megrendeles_id
            );
        } catch (\Throwable $e) {
            Log::error("Számlaértesítő email hiba (számla #{$szamla->szamla_id}): ".$e->getMessage());
        }
    }
}
