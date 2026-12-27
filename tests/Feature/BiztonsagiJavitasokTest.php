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
use PHPUnit\Framework\Attributes\Test;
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
        config(['services.billingo.api_key' => '', 'services.stripe.webhook_secret' => 'whsec_teszt']);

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

    #[Test]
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

    #[Test]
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

    #[Test]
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

    #[Test]
    public function lezart_szamlara_erkezo_fizetes_rogzul_de_nem_nyitja_ujra(): void
    {
        config(['services.stripe.webhook_secret' => 'whsec_teszt']);
        $szamla = $this->szamla($this->megrendeles($this->ugyfel()), 'szamla', 'stornozva');

        $this->webhook($this->stripeSession($szamla))->assertOk();

        $this->assertSame('stornozva', $szamla->fresh()->statusz);
        $this->assertStringContainsString('visszatérítés', Fizetes::sole()->megjegyzes);
        Mail::assertNothingSent();
    }

    #[Test]
    public function stripe_fizetes_inditasa_ervenyes_keressel_tovabbit(): void
    {
        config(['services.stripe.secret' => 'sk_test_teszt']);
        $ugyfel = $this->ugyfel();
        $szamla = $this->szamla($this->megrendeles($ugyfel));

        $kliens = new class implements \Stripe\HttpClient\ClientInterface
        {
            public array $params = [];

            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
            {
                $this->params = $params;

                return [json_encode(['id' => 'cs_1', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.test/cs_1']), 200, []];
            }
        };
        \Stripe\ApiRequestor::setHttpClient($kliens);

        try {
            $url = app(StripeService::class)->createCheckoutSession(
                $szamla->megrendeles, $szamla, 'https://triton.test/siker', 'https://triton.test/megsem'
            );
        } finally {
            \Stripe\ApiRequestor::setHttpClient(null);
        }

        $this->assertSame('https://checkout.stripe.test/cs_1', $url);
        $this->assertSame(1270000, $kliens->params['line_items'][0]['price_data']['unit_amount']);
        $this->assertSame(['card'], $kliens->params['allowed_payment_method_types']);
        // A Stripe 2026-09-30-as API-ja ezt a paramétert már elutasítja
        $this->assertArrayNotHasKey('payment_method_types', $kliens->params);
    }

    // ─── 3. Kezdőjelszó ───────────────────────────────────────────────────────

    #[Test]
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

    #[Test]
    public function szerzodest_csak_a_tulajdonos_es_a_munkatars_nyithat_meg(): void
    {
        $ugyfel = $this->ugyfel();
        $megrendeles = $this->megrendeles($ugyfel);
        $idegen = $this->ugyfel('Idegen Béla');
        Storage::put(Megrendeles::szerzodesUtvonal($megrendeles->id), '%PDF-teszt');

        foreach (['', '?letoltes=1'] as $mod) {
            $url = "/megrendeles/{$megrendeles->id}/szerzodes{$mod}";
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

    #[Test]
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
        $html = fn ($m) => view('mail', ['megrendeles' => $m, 'cegadat' => $cegadat, 'szereloAlairas' => null])->render();
        $this->assertStringContainsString(self::PNG, $html($alairt));
        $this->assertStringNotContainsString('alt="Megrendelő aláírása"', $html(Megrendeles::find($minta->megrendeles_id)));

        $this->delete("/megrendeles/{$alairt->id}");
        Storage::assertMissing(Megrendeles::alairasUtvonal($alairt->id));
    }

    #[Test]
    public function regi_alairt_szerzodes_ujrakuldeskor_nem_irodik_felul(): void
    {
        $ugyfel = $this->ugyfel();
        $megrendeles = $this->megrendeles($ugyfel);
        $this->munka($megrendeles);
        $pdf = Megrendeles::szerzodesUtvonal($megrendeles->id);
        Storage::put($pdf, '%PDF-regi-alairt');
        $this->actingAs($this->user('Uzletkoto'));

        $this->post("/megrendeles/{$megrendeles->id}/email-ujra")->assertSessionHas('success');
        $this->assertSame('%PDF-regi-alairt', Storage::get($pdf));

        Storage::put(Megrendeles::alairasUtvonal($megrendeles->id), base64_decode(self::PNG));
        $this->post("/megrendeles/{$megrendeles->id}/email-ujra")->assertSessionHas('success');
        $this->assertNotSame('%PDF-regi-alairt', Storage::get($pdf));
    }

    // ─── 6. Billingo-összeg ───────────────────────────────────────────────────

    private function billingoBekapcsolas(array $valaszok = []): void
    {
        config(['services.billingo.api_key' => 'teszt', 'services.billingo.block_id' => '1']);
        $this->app->forgetInstance(BillingoService::class);
        Http::fake($valaszok + [
            '*/documents/1/public-url' => Http::response(['public_url' => 'https://pelda.test/1.pdf']),
            '*/partners' => Http::response(['id' => 55], 201),
            '*/documents' => Http::response(['id' => 1, 'invoice_number' => 'T-1', 'gross_total' => 12700], 201),
        ]);
    }

    #[Test]
    public function billingo_szamla_az_api_leiras_szerint_keszul(): void
    {
        $this->billingoBekapcsolas();
        $ugyfel = $this->ugyfel();
        $szamla = $this->szamla($this->megrendeles($ugyfel), 'szamla', 'fizetve');
        $szamla->update(['fizetesi_mod' => 'banki_atutalas']);
        $this->actingAs($this->user('Admin'));

        $this->post("/szamlak/{$szamla->szamla_id}/billingo")->assertSessionHas('success');

        Http::assertSent(function ($keres) {
            if (! str_ends_with($keres->url(), '/documents')) {
                return false;
            }
            $tetel = $keres['items'][0];

            return $keres['partner_id'] === 55 && $keres['payment_method'] === 'wire_transfer' && $keres['paid'] === true
                && count($keres['items']) === 1 && $tetel['unit_price_type'] === 'net'
                && $tetel['unit_price'] == 1000 && $tetel['quantity'] == 10 && $tetel['vat'] === '27%';
        });
        Http::assertSent(fn ($k) => str_ends_with($k->url(), '/partners') && $k['address']['city'] === $ugyfel->varos->nev);
        $this->assertSame('https://pelda.test/1.pdf', $szamla->fresh()->billingo_pdf_url);
        $this->get("/szamlak/{$szamla->szamla_id}/letoltes")->assertRedirect('https://pelda.test/1.pdf');

        // Másodszorra nem készül új számla, a partnert pedig adatváltozásig újrahasználjuk
        $this->post("/szamlak/{$szamla->szamla_id}/billingo")->assertSessionHas('info');
        Http::assertSentCount(3);
        $this->assertSame(55, (int) $ugyfel->fresh()->billingo_partner_id);
        $ugyfel->fresh()->update(['szamlazasi_nev' => 'Új Név Kft.']);
        $this->assertNull($ugyfel->fresh()->billingo_partner_id);
    }

    #[Test]
    public function billingo_szam_nem_vesz_el_ha_a_pdf_link_hibas(): void
    {
        $this->billingoBekapcsolas(['*/documents/1/public-url' => Http::response('hiba', 500)]);
        $szamla = $this->szamla($this->megrendeles($this->ugyfel()));

        $this->actingAs($this->user('Admin'))->post("/szamlak/{$szamla->szamla_id}/billingo")->assertSessionHas('success');

        $this->assertSame(1, $szamla->fresh()->billingo_id);
        $this->put("/szamlak/{$szamla->szamla_id}", ['megjegyzes' => 'x'])->assertSessionHas('error');
        $this->post(route('szamlak.sajat', $szamla))->assertSessionHas('error');

        $sajat = $this->szamla($this->megrendeles($this->ugyfel()));
        $this->post(route('szamlak.sajat', $sajat))->assertSessionHas('success');
        $this->put("/szamlak/{$sajat->szamla_id}", ['fizetesi_hatarido' => '2030-01-01'])->assertSessionHas('error');
    }

    #[Test]
    public function dijbekerobol_nem_allithato_ki_szamla_a_billingoban(): void
    {
        $this->billingoBekapcsolas();
        $dijbekero = $this->szamla($this->megrendeles($this->ugyfel()), 'dijbekero');

        $this->actingAs($this->user('Admin'))->post("/szamlak/{$dijbekero->szamla_id}/billingo")->assertSessionHas('error');
        Http::assertNothingSent();

        // Kifizetéskor viszont a belőle készült végleges számla megy ki
        $this->post("/szamlak/{$dijbekero->szamla_id}/fizetve", ['mod' => 'keszpenz'])->assertSessionHas('success');
        $vegleges = Szamla::where('dijbekero_szamla_id', $dijbekero->szamla_id)->sole();
        $this->assertSame(1, $vegleges->billingo_id);
        $this->assertNull($dijbekero->fresh()->billingo_id);
        $this->assertSame('keszpenz', Fizetes::sole()->fizetes_mod);
    }

    // ─── Fizetések és számlák egységessége ────────────────────────────────────

    #[Test]
    public function fizetes_konyvelese_mindent_vagy_semmit(): void
    {
        $dijbekero = $this->szamla($this->megrendeles($this->ugyfel()), 'dijbekero');
        $this->actingAs($this->user('Admin'));
        $this->partialMock(\App\Services\SzamlaService::class)
            ->shouldReceive('dijbekerobolVeglesSzamla')->andThrow(new \RuntimeException('hiba'));

        $this->post("/szamlak/{$dijbekero->szamla_id}/fizetve")->assertSessionHas('error');
        $this->post("/megrendeles/{$dijbekero->megrendeles_id}/fizetve")->assertSessionHas('error');
        $this->webhook($this->stripeSession($dijbekero))->assertStatus(500); // a Stripe így újraküldi

        $this->assertSame('fuggoben', $dijbekero->fresh()->statusz);
        $this->assertSame(0, Fizetes::count());
    }

    #[Test]
    public function fizetesi_mod_csak_ismert_ertek_lehet(): void
    {
        $szamla = $this->szamla($this->megrendeles($this->ugyfel()));

        $this->actingAs($this->user('Admin'))->post("/szamlak/{$szamla->szamla_id}/fizetve", ['mod' => 'bitcoin'])
            ->assertSessionHasErrors('mod');
        $this->assertSame('fuggoben', $szamla->fresh()->statusz);
    }

    #[Test]
    public function bejelentett_utalas_mellett_nem_indul_masik_fizetes(): void
    {
        $ugyfel = $this->ugyfel();
        $szamla = $this->szamla($this->megrendeles($ugyfel));
        $url = "/megrendeles/{$szamla->megrendeles_id}/fizet";
        $this->actingAs($ugyfel->user);

        $this->post("{$url}/atutalas", ['kozlemeny' => 'TR-0001'])->assertOk();
        $this->post("{$url}/atutalas", ['kozlemeny' => 'TR-0001'])->assertSessionHas('info');
        $this->post("{$url}/stripe")->assertSessionHas('error');
        $this->assertSame(1, Fizetes::count());

        // A munkatárs nem az ügyfelek listájára kerül, ahova nincs joga
        $this->actingAs($this->user('Uzletkoto'))->get($url)->assertRedirect(route('megrendeles.index'));

        // Ha közben mégis kártyával fizetett, az utalás nem marad függőben
        $this->webhook($this->stripeSession($szamla))->assertOk();
        $this->assertSame(['fizetve', 'sikertelen'], Fizetes::orderBy('statusz')->pluck('statusz')->all());
    }

    #[Test]
    public function egy_megrendeleshez_egy_ervenyes_szamla_allithato_ki(): void
    {
        $megrendeles = $this->megrendeles($this->ugyfel());
        $adatok = fn ($tipus) => [
            'megrendeles_id' => $megrendeles->id, 'szamla_tipus' => $tipus, 'kiallitas_datum' => '2026-01-01',
            'teljesites_datum' => '2026-01-01', 'fizetesi_hatarido' => '2026-01-09',
            'tetelek' => [['tetel_tipus' => 'anyag', 'nev' => 'Kábel', 'mennyiseg' => 1, 'mertekegyseg' => 'm', 'egyseg_netto_ar' => 1000, 'afa_kulcs' => 27]],
        ];
        $this->actingAs($this->user('Admin'));

        $this->post('/szamlak', $adatok('dijbekero'))->assertSessionHasNoErrors();
        $this->post('/szamlak', $adatok('dijbekero'))->assertSessionHasErrors('megrendeles_id');
        $this->post('/szamlak', $adatok('szamla'))->assertSessionHasErrors('megrendeles_id');

        // Stornó után újra kiállítható, és az űrlapon is választható
        $dijbekero = Szamla::sole();
        $this->get("/szamlak/{$dijbekero->szamla_id}")->assertSee('Stornó kiállítása');
        $this->post("/szamlak/{$dijbekero->szamla_id}/storno")->assertSessionHas('success');
        $this->get('/szamlak/create')->assertSee("<option value=\"{$megrendeles->id}\"", false);
        $this->post('/szamlak', $adatok('szamla'))->assertSessionHasNoErrors();
        $this->post('/szamlak', $adatok('szamla'))->assertSessionHasErrors('megrendeles_id');
    }

    #[Test]
    public function fizetett_szamlahoz_nem_megy_emlekezteto(): void
    {
        $szamla = $this->szamla($this->megrendeles($this->ugyfel()), 'szamla', 'fizetve');

        $this->actingAs($this->user('Admin'))->post("/emlekeztetok/{$szamla->szamla_id}/kuldes")->assertSessionHas('error');
        Mail::assertNothingSent();
    }

    #[Test]
    public function hatarido_napja_meg_nem_lejart(): void
    {
        $this->travelTo('2026-06-10 23:30');
        $szamla = $this->szamla($this->megrendeles($this->ugyfel()));

        foreach (['2026-06-10' => 0, '2026-06-09' => -1, '2026-06-13' => 3, '2026-11-10' => 153] as $datum => $nap) {
            $szamla->update(['fizetesi_hatarido' => $datum]);
            $this->assertSame($nap, $szamla->fresh()->hatarido_napok);
        }
        $szamla->update(['fizetesi_hatarido' => '2026-06-10']);
        $this->actingAs($this->user('Admin'))->get("/megrendeles/{$szamla->megrendeles_id}")->assertOk()->assertDontSee('(lejárt)');
    }

    #[Test]
    public function szamla_pdf_es_a_levelek_minden_allapotban_elkeszulnek(): void
    {
        $ugyfel = $this->ugyfel();
        $idegen = $this->ugyfel('Idegen Béla');
        $megrendeles = $this->megrendeles($ugyfel);

        foreach (['dijbekero' => 'fuggoben', 'szamla' => 'fizetve', 'storno' => 'stornozva'] as $tipus => $statusz) {
            $szamla = $this->szamla($megrendeles, $tipus, $statusz);
            $szamla->update(['fizetesi_hatarido' => now()->subDays(3)]);
            $url = "/szamlak/{$szamla->szamla_id}/sajat/letoltes";

            $this->actingAs($ugyfel->user)->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->actingAs($idegen->user)->get($url)->assertForbidden();
            $this->actingAs($this->user('Admin'))->get("/szamlak/{$szamla->szamla_id}/teszt")
                ->assertOk()->assertHeader('Content-Type', 'application/pdf');

            foreach ([-3, 0, 3] as $nap) {
                $this->assertNotEmpty((new \App\Mail\FizetesiEmlekeztetoMail($szamla, $nap))->render());
            }
            $this->assertNotEmpty((new \App\Mail\ManualisEmlekeztetoMail($szamla, 'Üzenet'))->render());
            $this->assertNotEmpty((new SzamlaKiallitasMail($szamla))->render());
        }
    }

    // ─── Személyes adatok, belépés, űrlapok ───────────────────────────────────

    #[Test]
    public function szerelo_alairasa_nem_nyilvanos_es_nem_irhat_mas_fajlt(): void
    {
        $this->actingAs($this->user('Admin'));
        $this->get('/szerelok/create')->assertOk()->assertSee('name="nev"', false)->assertSee('name="telefonszam"', false)->assertSee('name="alairas"', false);
        $this->post('/save-image2', ['szereloNev' => '../index', 'signatureDataURL' => 'x'])->assertNotFound();
        $adatok = ['nev' => '../../Kovács', 'telefonszam' => '+36301234567'];

        $this->post('/szerelok', $adatok + ['alairas' => 'data:image/png;base64,'.base64_encode('<?php')])->assertSessionHasErrors('alairas');
        $this->post('/szerelok', $adatok + ['alairas' => 'data:image/png;base64,'.self::PNG])->assertSessionHas('success');

        $szerelo = Szerelo::where('nev', $adatok['nev'])->sole();
        Storage::assertExists("alairasok/szerelok/{$szerelo->id}.png");
        $this->delete("/szerelok/{$szerelo->id}")->assertSessionHas('success');
        Storage::assertMissing("alairasok/szerelok/{$szerelo->id}.png");
    }

    #[Test]
    public function felhasznalt_anyag_nem_torolheto(): void
    {
        $anyag = (new \App\Models\Anyag)->forceFill(['nev' => 'Kábel', 'mertekegyseg' => 'm']);
        $anyag->save();
        $munka = $this->munka($this->megrendeles($this->ugyfel()));
        \App\Models\FelhasznaltAnyag::create(['munka_id' => $munka->id, 'anyag_id' => $anyag->id, 'mennyiseg' => 2]);
        $this->actingAs($this->user('Admin'));

        $this->delete("/anyagok/{$anyag->id}")->assertRedirect(route('anyagok.index'))->assertSessionHas('error');
        $this->get('/anyagok/create')->assertSee('name="nev"', false)->assertSee('name="mertekegyseg"', false);
        $this->get("/megrendeles/{$munka->megrendeles_id}/pdf-osszesito")->assertOk();
    }

    #[Test]
    public function regi_szerzodesek_atkoltoznek_es_semmi_sem_vesz_el(): void
    {
        $ugyfel = $this->ugyfel();
        $megrendeles = $this->megrendeles($ugyfel);
        $munka = $this->munka($megrendeles);
        $jo = "{$ugyfel->id}_{$ugyfel->nev}_{$munka->szolgaltatas_id}_{$megrendeles->id}.pdf";
        $regi = "2002_Régi Név_1_{$megrendeles->id}.pdf";
        file_put_contents(storage_path("app/public/{$jo}"), 'jo');
        file_put_contents(storage_path("app/public/{$regi}"), 'regi');
        $this->app->usePublicPath($this->tarolo);

        $this->artisan('triton:fajlok-privatba')->assertSuccessful();

        $this->assertSame('jo', Storage::get(Megrendeles::szerzodesUtvonal($megrendeles->id)));
        $this->assertSame('regi', Storage::get("szerzodesek/regi/{$regi}"));
        $this->assertSame([], glob(storage_path('app/public/*.pdf')));
    }

    #[Test]
    public function ugyfel_azonositoja_es_mas_fiokja_nem_irhato_at(): void
    {
        $ugyfel = $this->ugyfel();
        $masik = $this->ugyfel('Nagy Béla');
        $admin = $this->user('Admin');
        $this->actingAs($admin);

        $this->put("/ugyfel/{$ugyfel->id}", [
            'ugyfel_id' => 99999, 'nev' => 'Kiss Anna', 'email' => $ugyfel->email, 'telefon' => '+36201234567',
            'szamnev' => 'Kiss Anna', 'szamcim' => 'Fő utca 1.', 'varos_id' => $ugyfel->varos_id,
        ])->assertSessionHas('success');
        $this->assertNotNull($ugyfel->fresh());
        $this->get('/ugyfel/99999')->assertNotFound();
        $this->get('/ugyfel?sort_by=jelszo&sort_dir=x')->assertOk();

        $this->put("/users/{$ugyfel->user_id}", ['nev' => 'X', 'email' => $ugyfel->email, 'role' => 'Ugyfel', 'ugyfel_id' => $masik->id])
            ->assertSessionHasErrors('ugyfel_id');
        $this->assertSame($masik->user_id, $masik->fresh()->user_id);

        $this->put("/users/{$admin->id}", ['nev' => 'X', 'email' => $admin->email, 'role' => 'Ugyfel'])->assertSessionHasErrors('role');
        $this->delete("/users/{$admin->id}")->assertSessionHas('error');
        $this->assertSame('Admin', $admin->fresh()->role);
    }

    #[Test]
    public function jelszocsere_a_tobbi_eszkozon_kilepteti_a_felhasznalot(): void
    {
        $user = $this->user('Uzletkoto');
        $this->actingAs($user)->get('/profile')->assertOk();

        // Mintha közben egy másik eszközön cseréltek volna jelszót
        $user->forceFill(['password' => Hash::make('masik-eros-jelszo')])->save();

        $this->get('/profile')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    #[Test]
    public function jelszokeres_nem_arulja_el_kinek_van_fiokja_es_korlatozott(): void
    {
        $user = $this->user('Ugyfel');

        $van = $this->post('/forgot-password', ['email' => $user->email])->assertSessionHasNoErrors();
        $uzenet = session('status');
        $this->post('/forgot-password', ['email' => 'nincs@triton.test'])->assertSessionHasNoErrors();
        $this->assertSame($uzenet, session('status'));

        foreach (range(1, 3) as $_) {
            $this->post('/forgot-password', ['email' => 'nincs@triton.test'])->assertRedirect();
        }
        $this->post('/forgot-password', ['email' => 'nincs@triton.test'])->assertTooManyRequests();
    }

    #[Test]
    public function biztonsagi_fejlecek_minden_oldalon_ott_vannak(): void
    {
        $this->get('/login')->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('X-Content-Type-Options', 'nosniff');
        $valasz = $this->actingAs($this->user('Admin'))->get('/ugyfel')->assertOk();
        $this->assertStringContainsString('no-store', $valasz->headers->get('Cache-Control'));
    }

    #[Test]
    public function ha_kapcsolat_nem_er_el_belso_metaadat_cimet(): void
    {
        Http::fake();
        $token = 'titok';

        $this->assertFalse(\App\Services\HomeAssistantService::testConnection('http://169.254.169.254', $token)['ok']);
        Http::assertNothingSent();
        $this->assertTrue(\App\Services\HomeAssistantService::testConnection('http://192.168.1.10:8123', $token)['ok']);
    }

    #[Test]
    public function ha_webhook_nem_arulja_el_letezik_e_a_megrendeles(): void
    {
        $megrendeles = $this->megrendeles($this->ugyfel());

        $letezo = $this->postJson("/webhooks/ha/{$megrendeles->id}", [])->assertForbidden()->getContent();
        $this->assertSame($letezo, $this->postJson('/webhooks/ha/99999', [])->assertForbidden()->getContent());
    }

    // ─── 7. Stornózott számla ─────────────────────────────────────────────────

    #[Test]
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

    #[Test]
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

    #[Test]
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

    #[Test]
    public function billingos_szamla_nem_stornozhato_billingo_kapcsolat_nelkul(): void
    {
        $szamla = $this->szamla($this->megrendeles($this->ugyfel()));
        $szamla->update(['billingo_id' => 77]);

        $this->actingAs($this->user('Admin'))->post("/szamlak/{$szamla->szamla_id}/storno")->assertSessionHas('error');
        $this->assertSame('fuggoben', $szamla->fresh()->statusz);
    }

    // ─── Törlések ─────────────────────────────────────────────────────────────

    #[Test]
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

    #[Test]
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

    #[Test]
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
    }
}
