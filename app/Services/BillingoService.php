<?php

namespace App\Services;

use App\Models\FizetesAuditLog;
use App\Models\Szamla;
use App\Models\Ugyfel;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Billingo API v3 – https://app.swaggerhub.com/apis/Billingo/Billingo */
class BillingoService
{
    private string $apiKey;

    private string $blockId;

    public function __construct()
    {
        $this->apiKey = (string) config('services.billingo.api_key');
        $this->blockId = (string) config('services.billingo.block_id');
    }

    public function isConfigured(): bool
    {
        return $this->apiKey !== ''
            && ! str_starts_with($this->apiKey, 'REPLACE_')
            && ctype_digit($this->blockId);
    }

    /**
     * Számla kiállítása Billingóban. Egy számla csak egyszer állítható ki: a zárolás a
     * párhuzamos kéréseket, a billingo_id a későbbieket állítja meg.
     *
     * @throws \RuntimeException
     */
    public function kiallit(Szamla $szamla): void
    {
        $zar = $this->zar($szamla);
        if (! $zar->get()) {
            throw new \RuntimeException('A számla kiállítása már folyamatban van.');
        }

        try {
            $szamla->refresh();
            if ($szamla->billingo_id) {
                return;
            }
            if ($szamla->szamla_tipus !== Szamla::TIPUS_SZAMLA || $szamla->statusz === Szamla::STATUSZ_STORNOZVA) {
                throw new \RuntimeException('Csak érvényes végleges számla állítható ki.');
            }

            $szamla->load(['megrendeles', 'ugyfel.varos', 'tetelek']);
            $valasz = $this->ellenoriz($this->kliens()->post('/documents', $this->szamlaAdatok($szamla)), 'számlakiállítás');

            // Azonnal mentjük: ha később bármi hibázik, akkor se állíthassuk ki még egyszer
            $szamla->update([
                'billingo_id' => $valasz->json('id'),
                'billingo_szam' => $valasz->json('invoice_number'),
            ]);
            FizetesAuditLog::naplo(
                $szamla->szamla_id,
                'billingo_szinkron',
                ['uj' => ['billingo_szam' => $szamla->billingo_szam]],
                megrendelesId: $szamla->megrendeles_id
            );

            if (abs((float) $valasz->json('gross_total') - (float) $szamla->brutto_osszeg) >= 1) {
                Log::error('A Billingo-számla végösszege eltér a helyi számláétól.', [
                    'szamla_id' => $szamla->szamla_id,
                    'billingo' => $valasz->json('gross_total'),
                    'helyi' => $szamla->brutto_osszeg,
                ]);
            }

            $szamla->update(['billingo_pdf_url' => $this->nyilvanosLink($szamla->billingo_id)]);
        } finally {
            $zar->release();
        }
    }

    /** Kiállítás és stornózás ugyanazon a számlán nem futhat egyszerre. */
    public function zar(Szamla $szamla): Lock
    {
        return Cache::lock('billingo-szamla-'.$szamla->szamla_id, 180);
    }

    /**
     * Kiállított Billingo-számla érvénytelenítése.
     *
     * @return array{id: ?int, invoice_number: ?string} a Billingo által készített stornó számla
     *
     * @throws \RuntimeException
     */
    public function cancelInvoice(int $billingoId): array
    {
        $valasz = $this->ellenoriz(
            $this->kliens()->post("/documents/{$billingoId}/cancel", ['cancellation_reason' => 'Stornó']),
            'stornózás'
        );

        return ['id' => $valasz->json('id'), 'invoice_number' => $valasz->json('invoice_number')];
    }

    /** A számla nyilvános letöltési linkje, vagy null, ha most nem érhető el. */
    public function nyilvanosLink(int $billingoId): ?string
    {
        try {
            $valasz = $this->kliens()->get("/documents/{$billingoId}/public-url");
        } catch (\Throwable $e) {
            Log::warning('Billingo letöltési link hiba: '.$e->getMessage());

            return null;
        }

        $url = $valasz->successful() ? $valasz->json('public_url') : null;

        return is_string($url) && str_starts_with($url, 'https://') ? $url : null;
    }

    private function szamlaAdatok(Szamla $szamla): array
    {
        if ($szamla->tetelek->isEmpty()) {
            throw new \RuntimeException('A számlának nincs tétele.');
        }

        return [
            'partner_id' => $this->partnerId($szamla->ugyfel),
            'block_id' => (int) $this->blockId,
            'type' => 'invoice',
            'fulfillment_date' => $szamla->teljesites_datum->format('Y-m-d'),
            'due_date' => $szamla->fizetesi_hatarido->format('Y-m-d'),
            'payment_method' => match ($szamla->fizetesi_mod) {
                'stripe' => 'online_bankcard',
                'keszpenz' => 'cash',
                default => 'wire_transfer',
            },
            'language' => 'hu',
            'currency' => 'HUF',
            'paid' => $szamla->statusz === Szamla::STATUSZ_FIZETVE,
            'items' => $szamla->tetelek->map(fn ($tetel) => [
                'name' => $tetel->nev,
                'unit_price' => (float) $tetel->egyseg_netto_ar,
                'unit_price_type' => 'net',
                'quantity' => (float) $tetel->mennyiseg,
                'unit' => $tetel->mertekegyseg,
                'vat' => $tetel->afa_kulcs.'%',
            ])->values()->all(),
        ];
    }

    /** Az ügyfél Billingo-partnere; adatváltozáskor az Ugyfel modell törli az azonosítót, és új partner készül. */
    private function partnerId(?Ugyfel $ugyfel): int
    {
        if (! $ugyfel) {
            throw new \RuntimeException('A számlához nem tartozik ügyfél.');
        }

        if ($ugyfel->billingo_partner_id) {
            return $ugyfel->billingo_partner_id;
        }

        $valasz = $this->ellenoriz($this->kliens()->post('/partners', array_filter([
            'name' => $ugyfel->szamlazasi_nev,
            'address' => [
                'country_code' => 'HU',
                'post_code' => (string) $ugyfel->varos?->Irny_szam,
                'city' => (string) $ugyfel->varos?->nev,
                'address' => $ugyfel->szamlazasi_cim,
            ],
            'emails' => [$ugyfel->email],
            ...$this->adoAdatok($ugyfel->adoszam),
            'phone' => $ugyfel->telefonszam,
        ])), 'partner létrehozása');

        $ugyfel->update(['billingo_partner_id' => $valasz->json('id')]);

        return $ugyfel->billingo_partner_id;
    }

    private function adoAdatok(?string $adoszam): array
    {
        // A 10 jegyű szám magánszemély adóazonosító jele, az nem kerülhet a számlára adószámként
        if (! $adoszam || preg_match('/^\d{10}$/', $adoszam)) {
            return ['tax_type' => 'NO_TAX_NUMBER'];
        }

        return [
            'taxcode' => $adoszam,
            'tax_type' => preg_match('/^(?!HU)[A-Z]{2}/', $adoszam) ? 'FOREIGN' : 'HAS_TAX_NUMBER',
        ];
    }

    private function kliens(): PendingRequest
    {
        return Http::baseUrl('https://api.billingo.hu/v3')
            ->withHeaders(['X-API-KEY' => $this->apiKey])
            ->acceptJson()
            ->connectTimeout(5)
            ->timeout(30);
    }

    /** @throws \RuntimeException */
    private function ellenoriz(Response $valasz, string $muvelet): Response
    {
        if ($valasz->successful() && $valasz->json('id')) {
            return $valasz;
        }

        $uzenet = $valasz->json('error.message') ?? $valasz->json('message');
        throw new \RuntimeException("Billingo {$muvelet} sikertelen (HTTP {$valasz->status()})".(is_string($uzenet) ? ': '.$uzenet : ''));
    }
}
