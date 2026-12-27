<?php

namespace App\Providers;

use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Listeners\SendEmailVerificationNotification;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

class EventServiceProvider extends ServiceProvider
{
    protected $listen = [
        Registered::class => [
            SendEmailVerificationNotification::class,
        ],
    ];

    public function boot(): void
    {
        Event::listen(Login::class, function (Login $e) {
            $this->authLog('bejelentkezes', 'Sikeres bejelentkezés', $e->user);
        });

        Event::listen(Logout::class, function (Logout $e) {
            $this->authLog('kijelentkezes', 'Kijelentkezés', $e->user);
        });

        Event::listen(Failed::class, function (Failed $e) {
            $this->authLog('sikertelen_bejel', 'Sikertelen bejelentkezési kísérlet – ' . ($e->credentials['email'] ?? '?'), null);
        });
    }

    private function authLog(string $tipus, string $leiras, $user): void
    {
        try {
            DB::table('esemeny_log')->insert([
                'modul'         => 'auth',
                'esemeny_tipus' => $tipus,
                'leiras'        => $leiras,
                'user_id'       => $user?->id,
                'metadata'      => $user ? json_encode(['email' => $user->email, 'role' => $user->role]) : null,
                'ip_cim'        => request()?->ip(),
                'created_at'    => now(),
            ]);
        } catch (\Throwable) {}
    }

    /**
     * Determine if events and listeners should be automatically discovered.
     */
    public function shouldDiscoverEvents(): bool
    {
        return false;
    }
}
