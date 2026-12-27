<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BiztonsagiFejlecek
{
    public function handle(Request $request, Closure $next): Response
    {
        $valasz = $next($request);

        $valasz->headers->add([
            'X-Frame-Options' => 'SAMEORIGIN',
            'X-Content-Type-Options' => 'nosniff',
            // Az emailben küldött jelszóbeállító linkek tokenje ne jusson ki más oldalra
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Content-Security-Policy' => "frame-ancestors 'self'; base-uri 'self'; object-src 'none'",
        ]);

        if ($request->isSecure()) {
            $valasz->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        // Bejelentkezve látott személyes adat ne maradjon a böngésző gyorsítótárában
        if ($request->user()) {
            $valasz->headers->set('Cache-Control', 'no-store, private');
        }

        return $valasz;
    }
}
