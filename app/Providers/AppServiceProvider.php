<?php

namespace App\Providers;

use App\Observers\ModelAuditObserver;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        Password::defaults(fn () => Password::min(10));

        $modelek = [
            \App\Models\Ugyfel::class,
            \App\Models\Megrendeles::class,
            \App\Models\Munka::class,
            \App\Models\FelhasznaltAnyag::class,
            \App\Models\Szerelo::class,
            \App\Models\Anyag::class,
            \App\Models\Szolgaltatas::class,
            \App\Models\Szamla::class,
            \App\Models\SzamlaTetel::class,
            \App\Models\SzervizBejelentes::class,
            \App\Models\Fizetes::class,
            \App\Models\FizetesEmlekeztetok::class,
            \App\Models\Cegadat::class,
            \App\Models\User::class,
        ];

        foreach ($modelek as $model) {
            $model::observe(ModelAuditObserver::class);
        }
    }
}
