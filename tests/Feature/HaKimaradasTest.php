<?php

namespace Tests\Feature;

use App\Models\Megrendeles;
use App\Models\Ugyfel;
use App\Models\User;
use App\Models\Varos;
use App\Notifications\HaOfflineNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class HaKimaradasTest extends TestCase
{
    use RefreshDatabase;

    private const TITOK = 'csak-a-teszthez-hasznalt-webhook-titok-1234';

    private Megrendeles $megrendeles;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->admin = $this->user('Admin');
        $varos = Varos::create(['nev' => 'Mintafalva', 'Irny_szam' => 9999]);
        $ugyfel = Ugyfel::create(['user_id' => $this->user('Ugyfel')->id, 'varos_id' => $varos->id, 'nev' => 'Minta', 'email' => 'minta@pelda.test', 'telefonszam' => '+36201234567', 'szamlazasi_nev' => 'Minta', 'szamlazasi_cim' => 'Minta']);
        $this->megrendeles = Megrendeles::create(['ugyfel_id' => $ugyfel->id, 'varos_id' => $varos->id, 'megrendeles_nev' => 'MINTA ház', 'utca_hazszam' => 'Példa utca 1.', 'statusz' => 'Folyamatban', 'ha_aktiv' => true, 'ha_webhook_secret' => self::TITOK]);
    }

    private function user(string $role): User
    {
        return User::create(['nev' => "Teszt {$role}", 'email' => uniqid().'@triton.test', 'password' => Hash::make('password'), 'role' => $role]);
    }

    private function eletjel(string $titok = self::TITOK)
    {
        $utvonal = "/api/megrendeles/{$this->megrendeles->id}/ha-summary";

        return $this->withHeader('X-HA-Signature-256', 'sha256='.hash_hmac('sha256', "GET {$utvonal}", $titok))->getJson($utvonal);
    }

    /** Az ütemező negyedóránként futtatja. */
    private function telik(int $perc): void
    {
        for ($i = 0; $i < $perc; $i += 15) {
            $this->travel(15)->minutes();
            $this->artisan('ha:kimaradas')->assertSuccessful();
        }
    }

    #[Test]
    public function a_portal_sajat_leallasa_utan_nem_jelez_tevesen(): void
    {
        $this->eletjel();
        $this->artisan('ha:kimaradas');
        $this->travel(3)->hours();
        $this->artisan('ha:kimaradas');
        $this->eletjel();
        $this->telik(15);
        Notification::assertNothingSent();
        $this->telik(75);
        Notification::assertSentToTimes($this->admin, HaOfflineNotification::class, 1);
    }

    #[Test]
    public function csak_az_alairt_lekeres_szamit_eletjelnek(): void
    {
        $this->eletjel('rossz')->assertForbidden();
        $this->assertNull($this->megrendeles->fresh()->ha_utolso_ellenorzes);
        $this->eletjel()->assertOk();
        $this->assertNotNull($this->megrendeles->fresh()->ha_utolso_ellenorzes);
    }

    #[Test]
    public function kimaradasonkent_egyszer_jelez_es_visszateres_utan_ujra(): void
    {
        $this->artisan('ha:kimaradas')->assertSuccessful();
        Notification::assertNothingSent();

        $this->eletjel();
        $this->artisan('ha:kimaradas');
        Notification::assertNothingSent();

        $this->telik(90);
        Notification::assertSentToTimes($this->admin, HaOfflineNotification::class, 1);

        $this->eletjel();
        $this->telik(75);
        Notification::assertSentToTimes($this->admin, HaOfflineNotification::class, 2);
    }

    #[Test]
    public function kikapcsolt_kapcsolatnal_nem_jelez(): void
    {
        $this->eletjel();
        $this->megrendeles->update(['ha_aktiv' => false]);
        $this->artisan('ha:kimaradas');
        $this->telik(120);
        Notification::assertNothingSent();
    }
}
