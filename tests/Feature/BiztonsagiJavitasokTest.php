<?php

namespace Tests\Feature;

use App\Mail\SzamlaKiallitasMail;
use App\Models\Fizetes;
use App\Models\Megrendeles;
use App\Models\Munka;
use App\Models\Szamla;
use App\Models\SzamlaTetel;
use App\Models\Szerelo;
use App\Models\Szolgaltatas;
use App\Models\Ugyfel;
use App\Models\User;
use App\Models\Varos;
use App\Notifications\FiokLetrehozvaNotification;
use App\Services\BillingoService;
use App\Services\StripeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Stripe\Checkout\Session as StripeSession;
use Tests\TestCase;

class BiztonsagiJavitasokTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private string $tarolo;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Mail::fake();
        Notification::fake();
        Storage::fake(config('filesystems.default'));
        config(['services.billingo.api_key' => '']);

        // A szerződés-PDF-ek ne a valódi storage mappába kerüljenek
        $this->tarolo = sys_get_temp_dir().'/triton_teszt_'.uniqid();
        foreach (['app/public', 'framework/views', 'logs', 'fonts'] as $mappa) {
            mkdir("{$this->tarolo}/{$mappa}", 0777, true);
        }
        $this->app->useStoragePath($this->tarolo);
        config(['view.compiled' => "{$this->tarolo}/framework/views"]);
    }

    protected function tearDown(): void
    {
        (new \Illuminate\Filesystem\Filesystem)->deleteDirectory($this->tarolo);
        parent::tearDown();
    }

    private function user(string $role): User
    {
        return User::create([
            'nev' => "Teszt {$role}", 'email' => uniqid().'@triton.test',
            'password' => Hash::make('password'), 'role' => $role,
        ]);
    }

    private function ugyfel(string $nev = 'Kiss Anna'): Ugyfel
    {
        $user = $this->user('Ugyfel');

        return Ugyfel::create([
            'user_id' => $user->id, 'varos_id' => $this->varos()->id, 'nev' => $nev, 'email' => $user->email,
            'telefonszam' => '+36201234567', 'szamlazasi_nev' => $nev, 'szamlazasi_cim' => 'Fő utca 1.',
        ]);
    }

    private function varos(): Varos
    {
        return Varos::first() ?? Varos::create(['nev' => 'Tesztváros', 'Irny_szam' => 1000]);
    }

    private function megrendeles(Ugyfel $ugyfel): Megrendeles
    {
        $megrendeles = new Megrendeles([
            'ugyfel_id' => $ugyfel->id, 'varos_id' => $this->varos()->id, 'megrendeles_nev' => 'Teszt',
            'utca_hazszam' => 'Fő utca 1.', 'statusz' => 'Folyamatban',
        ]);
        $megrendeles->save();

        return $megrendeles;
    }

    private function szamla(Megrendeles $megrendeles, string $tipus = 'szamla', string $statusz = 'fuggoben'): Szamla
    {
        $szamla = Szamla::create([
            'megrendeles_id' => $megrendeles->id, 'ugyfel_id' => $megrendeles->ugyfel_id, 'szamla_tipus' => $tipus,
            'kiallitas_datum' => now(), 'teljesites_datum' => now(), 'fizetesi_hatarido' => now()->addDays(8),
            'netto_osszeg' => 10000, 'afa_osszeg' => 2700, 'brutto_osszeg' => 12700, 'statusz' => $statusz,
        ]);
        SzamlaTetel::create([
            'szamla_id' => $szamla->szamla_id, 'tetel_tipus' => 'anyag', 'nev' => 'Kábel', 'mennyiseg' => 10,
            'mertekegyseg' => 'm', 'egyseg_netto_ar' => 1000, 'afa_kulcs' => 27,
            'netto_osszeg' => 10000, 'afa_osszeg' => 2700, 'brutto_osszeg' => 12700, 'sorrend' => 0,
        ]);

        return $szamla;
    }

    private function stripeSession(Szamla $szamla, array $extra = []): array
    {
        return array_merge([
            'id' => 'cs_teszt', 'object' => 'checkout.session', 'payment_status' => 'paid', 'currency' => 'huf',
            'amount_total' => 1270000, 'payment_intent' => 'pi_teszt',
            'metadata' => ['megrendeles_id' => (string) $szamla->megrendeles_id, 'szamla_id' => (string) $szamla->szamla_id],
        ], $extra);
    }

    private function stripeValasz(array $session): void
    {
        $this->partialMock(StripeService::class)
            ->shouldReceive('retrieveSession')->andReturn(StripeSession::constructFrom($session));
    }

    private function webhook(array $session, string $titok = 'whsec_teszt', string $tipus = 'checkout.session.completed')
    {
        $torzs = json_encode(['id' => 'evt_1', 'object' => 'event', 'type' => $tipus, 'data' => ['object' => $session]]);
        $ido = time();

        return $this->call('POST', '/stripe/webhook', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t={$ido},v1=".hash_hmac('sha256', "{$ido}.{$torzs}", $titok),
        ], content: $torzs);
    }

    // ─── 1. Sikeres fizetés oldala ────────────────────────────────────────────

    /** @test */
    public function stripe_igazolas_nelkul_a_szamla_nyitott_marad(): void
    {
        $ugyfel = $this->ugyfel();
        $szamla = $this->szamla($this->megrendeles($ugyfel));
        $url = "/megrendeles/{$szamla->megrendeles_id}/fizet/siker";

        $this->actingAs($this->ugyfel('Idegen Béla')->user)->get("{$url}?session_id=x")->assertForbidden();
        $this->actingAs($ugyfel->user)->get($url)->assertRedirect(route('ugyfel.megrendelesek'));

        $masik = $this->szamla($this->megrendeles($ugyfel));
        foreach ([
            $this->stripeSession($szamla, ['payment_status' => 'unpaid']),
            $this->stripeSession($szamla, ['amount_total' => 100]),
            $this->stripeSession($masik),
        ] as $session) {
            $this->stripeValasz($session);
            $this->get("{$url}?session_id=cs_teszt")->assertRedirect()->assertSessionHas('error');
        }

        $this->assertSame('fuggoben', $szamla->fresh()->statusz);
        $this->assertSame(0, Fizetes::count());
    }

    /** @test */
    public function igazolt_fizetes_egyszer_konyvelodik_a_ket_csatornan(): void
    {
        config(['services.stripe.webhook_secret' => 'whsec_teszt']);
        $ugyfel = $this->ugyfel();
        $dijbekero = $this->szamla($this->megrendeles($ugyfel), 'dijbekero');
        $session = $this->stripeSession($dijbekero);
        $this->stripeValasz($session);

        $this->webhook($session)->assertOk();
        $this->webhook($session)->assertOk();
        $this->actingAs($ugyfel->user)
            ->get("/megrendeles/{$dijbekero->megrendeles_id}/fizet/siker?session_id=cs_teszt")->assertOk();

        $this->assertSame('fizetve', $dijbekero->fresh()->statusz);
        $this->assertSame(1, Fizetes::count());
        $this->assertSame(1, Szamla::where('dijbekero_szamla_id', $dijbekero->szamla_id)->count());
        $this->assertSame('Befejezve', $dijbekero->megrendeles->fresh()->statusz);
        Mail::assertSent(SzamlaKiallitasMail::class, 1);
    }

    // ─── 2. Stripe webhook ────────────────────────────────────────────────────

    /** @test */
    public function webhook_ervenytelen_alairast_es_hianyzo_titkot_elutasit(): void
    {
        $szamla = $this->szamla($this->megrendeles($this->ugyfel()));

        config(['services.stripe.webhook_secret' => 'whsec_teszt']);
        $this->webhook($this->stripeSession($szamla), 'whsec_rossz')->assertStatus(400);
        $this->post('/stripe/webhook')->assertStatus(400);

        config(['services.stripe.webhook_secret' => null]);
        $this->webhook($this->stripeSession($szamla), '')->assertStatus(400);

        $this->assertSame('fuggoben', $szamla->fresh()->statusz);
    }

    /** @test */
    public function lezart_szamlara_erkezo_fizetes_rogzul_de_nem_nyitja_ujra(): void
    {
        config(['services.stripe.webhook_secret' => 'whsec_teszt']);
        $szamla = $this->szamla($this->megrendeles($this->ugyfel()), 'szamla', 'stornozva');

        $this->webhook($this->stripeSession($szamla))->assertOk();

        $this->assertSame('stornozva', $szamla->fresh()->statusz);
        $this->assertStringContainsString('visszatérítés', Fizetes::sole()->megjegyzes);
        Mail::assertNothingSent();
    }

    // ─── 3. Kezdőjelszó ───────────────────────────────────────────────────────

    /** @test */
    public function uj_ugyfel_egyedi_linken_allit_be_jelszot(): void
    {
        $this->actingAs($this->user('Uzletkoto'))->post('/ugyfel', [
            'nev' => 'Teszt Elek', 'email' => 'elek@triton.test', 'telefon' => '+36201234567',
            'szamnev' => 'Teszt Elek', 'szamcim' => 'Fő utca 1.', 'varos_id' => $this->varos()->id,
        ])->assertSessionHas('success');

        $user = User::where('email', 'elek@triton.test')->sole();
        $this->assertFalse(Hash::check('1122', $user->password));

        auth()->logout();
        $url = null;
        Notification::assertSentTo($user, FiokLetrehozvaNotification::class, function ($ertesites) use ($user, &$url) {
            $url = $ertesites->toMail($user)->actionUrl;

            return true;
        });
        $this->get($url)->assertOk();
        $this->post('/reset-password', [
            'token' => basename(parse_url($url, PHP_URL_PATH)), 'email' => $user->email,
            'password' => 'sajat-jelszo-1', 'password_confirmation' => 'sajat-jelszo-1',
        ])->assertRedirect(route('login'));
        $this->assertTrue(Hash::check('sajat-jelszo-1', $user->fresh()->password));
    }

    // ─── 4. Szerződés letöltése ───────────────────────────────────────────────

    /** @test */
    public function szerzodest_csak_a_tulajdonos_es_a_munkatars_nyithat_meg(): void
    {
        $ugyfel = $this->ugyfel();
        $megrendeles = $this->megrendeles($ugyfel);
        $munka = $this->munka($megrendeles);
        $idegen = $this->ugyfel('Idegen Béla');

        $nev = "{$ugyfel->id}_{$ugyfel->nev}_{$munka->szolgaltatas_id}_{$megrendeles->id}";
        file_put_contents(storage_path("app/public/{$nev}.pdf"), '%PDF-teszt');

        foreach (['view-pdf', 'download-pdf'] as $utvonal) {
            $url = "/{$utvonal}/".rawurlencode($nev);
            $this->actingAs($idegen->user)->get($url)->assertNotFound();
            $this->actingAs($ugyfel->user)->get($url)->assertOk();
            $this->actingAs($this->user('Uzletkoto'))->get($url)->assertOk();
        }
    }

    private function munka(Megrendeles $megrendeles): Munka
    {
        $szolgaltatas = Szolgaltatas::first() ?? tap((new Szolgaltatas)->forceFill(['tipus' => 'Riasztó']))->save();
        $munka = (new Munka)->forceFill([
            'megrendeles_id' => $megrendeles->id, 'szolgaltatas_id' => $szolgaltatas->id, 'leiras' => 'x',
            'munkakezdes_idopontja' => now(), 'munkabefejezes_idopontja' => now()->addHour(),
        ]);
        $munka->save();

        return $munka;
    }

    // ─── 5. Aláírás ───────────────────────────────────────────────────────────

    /** @test */
    public function az_alairas_a_sajat_megrendelesehez_kerul(): void
    {
        $ugyfel = $this->ugyfel();
        $minta = $this->munka($this->megrendeles($ugyfel));
        $szerelo = (new Szerelo)->forceFill(['nev' => 'Teszt Szerelő', 'telefonszam' => '+36201234567']);
        $szerelo->save();
        $minta->forceFill(['szerelo_id' => $szerelo->id])->save();
        $adatok = [
            'megrendeles_nev' => 'Aláírt', 'varos_id' => $this->varos()->id, 'utca_hazszam' => 'Fő utca 1.',
            'ugyfel_id' => $ugyfel->id, 'szolgaltatas_id' => $minta->szolgaltatas_id, 'szerelo_id' => $szerelo->id,
            'munkakezdes_idopontja' => '2026-01-01 08:00', 'munkabefejezes_idopontja' => '2026-01-01 10:00',
        ];
        $this->actingAs($this->user('Uzletkoto'));

        foreach (['<?php', 'data:image/png;base64,'.base64_encode('<?php'), ['x']] as $hibas) {
            $this->post('/megrendeles', $adatok + ['alairas' => $hibas])->assertSessionHasErrors('alairas');
        }

        $this->post('/megrendeles', $adatok + ['alairas' => 'data:image/png;base64,'.self::PNG])->assertRedirect(route('megrendeles.index'))->assertSessionHas('success');
        $alairt = Megrendeles::where('megrendeles_nev', 'Aláírt')->sole();
        Storage::assertExists(Megrendeles::alairasUtvonal($alairt->id));

        $cegadat = \App\Models\Cegadat::get();
        $html = fn ($m) => view('mail', ['megrendeles' => $m, 'cegadat' => $cegadat, 'imgPathSzerelo' => 'nincs.png'])->render();
        $this->assertStringContainsString(self::PNG, $html($alairt));
        $this->assertStringNotContainsString('alt="Megrendelő aláírása"', $html(Megrendeles::find($minta->megrendeles_id)));

        $this->delete("/megrendeles/{$alairt->id}");
        Storage::assertMissing(Megrendeles::alairasUtvonal($alairt->id));
    }

    /** @test */
    public function regi_alairt_szerzodes_ujrakuldeskor_nem_irodik_felul(): void
    {
        $ugyfel = $this->ugyfel();
        $megrendeles = $this->megrendeles($ugyfel);
        $munka = $this->munka($megrendeles);
        $pdf = storage_path("app/public/{$ugyfel->id}_{$ugyfel->nev}_{$munka->szolgaltatas_id}_{$megrendeles->id}.pdf");
        file_put_contents($pdf, '%PDF-regi-alairt');
        $this->actingAs($this->user('Uzletkoto'));

        $this->post("/megrendeles/{$megrendeles->id}/email-ujra")->assertSessionHas('success');
        $this->assertSame('%PDF-regi-alairt', file_get_contents($pdf));

        Storage::put(Megrendeles::alairasUtvonal($megrendeles->id), base64_decode(self::PNG));
        $this->post("/megrendeles/{$megrendeles->id}/email-ujra")->assertSessionHas('success');
        $this->assertNotSame('%PDF-regi-alairt', file_get_contents($pdf));
    }

    // ─── 6. Billingo-összeg ───────────────────────────────────────────────────

    /** @test */
    public function billingo_a_netto_egysegarat_kapja_kifizetett_szamlanal_is(): void
    {
        config(['services.billingo.api_key' => 'teszt', 'services.billingo.block_id' => '1']);
        $this->app->forgetInstance(BillingoService::class);
        Http::fake([
            '*/download' => Http::response(['url' => 'https://pelda.test/1.pdf']),
            '*/documents' => Http::response(['id' => 1, 'invoice_number' => 'T-1']),
        ]);
        $szamla = $this->szamla($this->megrendeles($this->ugyfel()), 'szamla', 'fizetve');

        $this->actingAs($this->user('Admin'))->post("/szamlak/{$szamla->szamla_id}/billingo")->assertSessionHas('success');

        Http::assertSent(function ($keres) {
            if ($keres->method() !== 'POST') {
                return false;
            }
            $tetel = $keres['items'][0];

            return count($keres['items']) === 1 && $tetel['unit_price_type'] === 'net'
                && $tetel['unit_price'] == 1000 && $tetel['quantity'] == 10 && $tetel['vat'] === '27%';
        });
    }

    // ─── 7. Stornózott számla ─────────────────────────────────────────────────

    /** @test */
    public function stornozott_szamla_nem_teheto_fizetette(): void
    {
        $megrendeles = $this->megrendeles($this->ugyfel());
        $stornozott = $this->szamla($megrendeles, 'dijbekero', 'stornozva');
        $uj = $this->szamla($megrendeles, 'dijbekero');
        $this->actingAs($this->user('Admin'));

        $this->post("/szamlak/{$stornozott->szamla_id}/fizetve")->assertSessionHas('error');
        $this->post("/szamlak/{$stornozott->szamla_id}/billingo")->assertSessionHas('error');
        $this->post("/megrendeles/{$megrendeles->id}/fizetve")->assertSessionHas('success');

        $this->assertSame('stornozva', $stornozott->fresh()->statusz);
        $this->assertSame('fizetve', $uj->fresh()->statusz);

        $this->post("/megrendeles/{$megrendeles->id}/fizetve")->assertSessionHas('info');
        $this->assertSame(1, Fizetes::count());
    }

    /** @test */
    public function storno_utan_az_uj_szamla_fizetheto(): void
    {
        $ugyfel = $this->ugyfel();
        $megrendeles = $this->megrendeles($ugyfel);
        $regi = $this->szamla($megrendeles);
        $this->actingAs($ugyfel->user)->post("/megrendeles/{$megrendeles->id}/fizet/atutalas", ['kozlemeny' => 'teszt'])->assertOk();

        $this->actingAs($this->user('Admin'))->post("/szamlak/{$regi->szamla_id}/storno")->assertSessionHas('success');
        $this->szamla($megrendeles);

        $this->actingAs($ugyfel->user)->get("/megrendeles/{$megrendeles->id}/fizet")->assertOk();
        $this->get('/megrendeles/'.$this->megrendeles($this->ugyfel('Idegen Béla'))->id.'/fizet/megsem')->assertForbidden();
    }

    /** @test */
    public function storno_a_billingoban_is_ervenytelenit_es_hibanal_semmi_sem_valtozik(): void
    {
        config(['services.billingo.api_key' => 'teszt', 'services.billingo.block_id' => '1']);
        $this->app->forgetInstance(BillingoService::class);
        Http::fake(['*/documents/77/cancel' => Http::sequence()
            ->push(['error' => ['message' => 'hiba']], 422)
            ->push(['id' => 78, 'invoice_number' => 'T-78'])]);
        $szamla = $this->szamla($this->megrendeles($this->ugyfel()));
        $szamla->update(['billingo_id' => 77, 'billingo_szam' => 'T-77']);
        $this->actingAs($this->user('Admin'));

        $this->post("/szamlak/{$szamla->szamla_id}/storno")->assertSessionHas('error');
        $this->assertSame('fuggoben', $szamla->fresh()->statusz);
        $this->assertSame(1, Szamla::count());

        $this->post("/szamlak/{$szamla->szamla_id}/storno")->assertSessionHas('success');
        $this->assertSame('stornozva', $szamla->fresh()->statusz);
        $this->assertSame('T-78', Szamla::where('szamla_tipus', 'storno')->sole()->billingo_szam);

        $this->post("/szamlak/{$szamla->szamla_id}/storno")->assertSessionHas('error');
        Http::assertSentCount(2);
    }

    /** @test */
    public function billingos_szamla_nem_stornozhato_billingo_kapcsolat_nelkul(): void
    {
        $szamla = $this->szamla($this->megrendeles($this->ugyfel()));
        $szamla->update(['billingo_id' => 77]);

        $this->actingAs($this->user('Admin'))->post("/szamlak/{$szamla->szamla_id}/storno")->assertSessionHas('error');
        $this->assertSame('fuggoben', $szamla->fresh()->statusz);
    }

    // ─── Törlések ─────────────────────────────────────────────────────────────

    /** @test */
    public function szamlazott_megrendeles_es_ugyfel_torlese_semmit_sem_torol(): void
    {
        $ugyfel = $this->ugyfel();
        $szamlazatlan = $this->munka($this->megrendeles($ugyfel));
        $megrendeles = $this->megrendeles($ugyfel);
        $munka = $this->munka($megrendeles);
        $this->szamla($megrendeles)->delete(); // a puhán törölt számla is számít
        $this->actingAs($this->user('Admin'));

        $this->delete("/megrendeles/{$megrendeles->id}")->assertSessionHas('error');
        $this->delete("/ugyfel/{$ugyfel->id}")->assertSessionHas('error');
        $this->delete("/users/{$ugyfel->user_id}")->assertSessionHas('error');

        $this->assertNotNull($munka->fresh());
        $this->assertNotNull($szamlazatlan->fresh());
        $this->assertNotNull($ugyfel->fresh()?->user);
    }

    /** @test */
    public function szamla_nelkuli_ugyfel_es_felhasznalo_torolheto(): void
    {
        $ugyfel = $this->ugyfel();
        $munka = $this->munka($this->megrendeles($ugyfel));
        $alairas = Megrendeles::alairasUtvonal($munka->megrendeles_id);
        Storage::put($alairas, 'x');
        $masik = $this->ugyfel('Nagy Béla');
        $this->actingAs($this->user('Admin'));

        $this->delete("/ugyfel/{$ugyfel->id}")->assertSessionHas('success');
        $this->delete("/users/{$masik->user_id}")->assertSessionHas('success');

        $this->assertNull($ugyfel->fresh());
        $this->assertNull($munka->fresh());
        $this->assertNull($masik->fresh());
        Storage::assertMissing($alairas);
    }

    // ─── Szerződéslevél ───────────────────────────────────────────────────────

    /** @test */
    public function szerzodeslevel_a_megadott_megrendeles_ugyfelehez_megy(): void
    {
        Mail::swap(new \Illuminate\Mail\MailManager($this->app));
        config(['mail.default' => 'array']);
        $ugyfel = $this->ugyfel();
        $megrendeles = $this->megrendeles($ugyfel);
        $this->munka($megrendeles);
        $kesobbi = $this->megrendeles($this->ugyfel('Idegen Béla'));
        $kesobbi->forceFill(['created_at' => now()->addHour()])->save();

        $this->app->make(\App\Http\Controllers\MailController::class)->ujMegrendelesLevele($megrendeles);

        $levelek = Mail::mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(1, $levelek);
        $level = $levelek->first()->getOriginalMessage();
        $this->assertSame($ugyfel->email, $level->getTo()[0]->getAddress());
        $this->assertCount(1, $level->getAttachments());

        $this->actingAs($this->user('Admin'))->get('/send-mail')->assertNotFound();
        $this->get('/preview-pdf')->assertOk();
    }
}
