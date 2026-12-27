<?php

namespace App\Services;

use App\Models\Megrendeles;
use App\Models\Szamla;
use Stripe\Checkout\Session as StripeSession;
use Stripe\Stripe;
use Stripe\Webhook;

class StripeService
{
    public function __construct()
    {
        Stripe::setApiKey(config('services.stripe.secret'));
    }

    /** Ellenőrzi, hogy Stripe be van-e konfigurálva */
    public function isConfigured(): bool
    {
        $key = config('services.stripe.secret', '');

        return ! empty($key) && ! str_starts_with($key, 'REPLACE_');
    }

    /**
     * Stripe Checkout Session létrehozása.
     *
     * @return string  Stripe checkout URL
     */
    public function createCheckoutSession(
        Megrendeles $megrendeles,
        Szamla $szamla,
        string $successUrl,
        string $cancelUrl
    ): string {
        $osszegFiller = self::fillerben((float) $szamla->brutto_osszeg);

        $session = StripeSession::create([
            'allowed_payment_method_types' => ['card'],
            'line_items' => [[
                'price_data' => [
                    'currency' => 'huf',
                    'unit_amount' => $osszegFiller,
                    'product_data' => [
                        'name' => 'Megrendelés #'.str_pad($megrendeles->id, 5, '0', STR_PAD_LEFT)
                                  .' – '.$megrendeles->megrendeles_nev,
                        'description' => 'TRITON SECURITY – Számlázási összeg',
                    ],
                ],
                'quantity' => 1,
            ]],
            'mode' => 'payment',
            'success_url' => $successUrl.'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => $cancelUrl,
            'metadata' => [
                'megrendeles_id' => $megrendeles->id,
                'szamla_id' => $szamla->szamla_id,
            ],
            'customer_email' => $megrendeles->ugyfel?->email ?? null,
        ]);

        return $session->url;
    }

    /** A Stripe a forintot is fillérben várja */
    public static function fillerben(float $osszeg): int
    {
        return (int) round($osszeg * 100);
    }

    /**
     * Stripe Webhook esemény feldolgozása.
     * Visszaadja az esemény típusát és adatát.
     */
    public function constructWebhookEvent(string $payload, string $sigHeader): \Stripe\Event
    {
        // Üres titokkal bárki érvényes aláírást tudna készíteni
        $secret = (string) config('services.stripe.webhook_secret');
        if (! str_starts_with($secret, 'whsec_')) {
            throw new \RuntimeException('A STRIPE_WEBHOOK_SECRET nincs beállítva.');
        }

        return Webhook::constructEvent($payload, $sigHeader, $secret);
    }

    /** Checkout Session lekérése session_id alapján */
    public function retrieveSession(string $sessionId): StripeSession
    {
        return StripeSession::retrieve($sessionId);
    }
}
