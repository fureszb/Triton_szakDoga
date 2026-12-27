<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyCsrfToken;
use App\Mail\FizetesiEmlekeztetoMail;
use App\Mail\ManualisEmlekeztetoMail;
use App\Models\Megrendeles;
use App\Models\Szamla;
use App\Models\Ugyfel;
use App\Models\User;
use App\Models\Varos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class LogikaiJavitasokTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Notification::fake();
    }

    private function user(string $role): User
    {
        return User::create([
            'nev' => 'Teszt Elek', 'email' => uniqid().'@triton.test',
            'password' => Hash::make('password'), 'role' => $role,
        ]);
    }

    private function varosId(): int
    {
        return (Varos::first() ?? Varos::create(['nev' => 'Tesztváros', 'Irny_szam' => 1000]))->id;
    }

    private function ugyfel(array $extra = []): Ugyfel
    {
        return Ugyfel::create($extra + [
            'varos_id' => $this->varosId(), 'nev' => 'Kiss Anna', 'email' => uniqid().'@triton.test',
            'telefonszam' => '+36201234567', 'szamlazasi_nev' => 'Kiss Anna', 'szamlazasi_cim' => 'Fő utca 1.',
        ]);
    }

    private function megrendeles(): Megrendeles
    {
        // A modell korábban saját create() metódussal takarta el az Eloquentét
        return Megrendeles::create([
            'ugyfel_id' => $this->ugyfel()->id, 'varos_id' => $this->varosId(), 'megrendeles_nev' => 'Teszt',
            'utca_hazszam' => 'Fő utca 1.', 'statusz' => 'Folyamatban',
        ]);
    }

    private function szamla(Megrendeles $megrendeles, array $extra = []): Szamla
    {
        return Szamla::create($extra + [
            'megrendeles_id' => $megrendeles->id, 'ugyfel_id' => $megrendeles->ugyfel_id, 'szamla_tipus' => 'szamla',
            'kiallitas_datum' => now(), 'teljesites_datum' => now(), 'fizetesi_hatarido' => now()->addDays(8),
            'netto_osszeg' => 10000, 'afa_osszeg' => 2700, 'brutto_osszeg' => 12700, 'statusz' => 'fuggoben',
        ]);
    }

    /** @test */
    public function regisztralt_felhasznalo_megadja_az_adatait_es_hasznalhatja_az_oldalakat(): void
    {
        $user = $this->user('Ugyfel');
        $this->actingAs($user);

        foreach (['/ugyfel/megrendelesek', '/ugyfel/szamlak', '/szerviz', '/szerviz/create'] as $oldal) {
            $this->get($oldal)->assertRedirect(route('ugyfel.adataim'));
        }
        $this->get('/ugyfel/adataim')->assertOk()->assertSee('Ügyféladatok megadása');

        $adatok = [
            'nev' => 'Teszt Elek', 'telefonszam' => '+36201234567', 'varos_id' => $this->varosId(),
            'szamlazasi_nev' => 'Teszt Kft. 2', 'szamlazasi_cim' => 'Fő utca 1.', 'adoszam' => '12345678-1-41',
        ];
        $this->put('/ugyfel/adataim', ['telefonszam' => ''] + $adatok)->assertSessionHasErrors('telefonszam');
        $this->put('/ugyfel/adataim', $adatok)->assertSessionHas('success');

        $this->actingAs($user->fresh());
        foreach (['/ugyfel/megrendelesek', '/ugyfel/szamlak', '/ugyfel/adataim', '/szerviz', '/szerviz/create'] as $oldal) {
            $this->get($oldal)->assertOk();
        }
    }

    /** @test */
    public function regisztralt_felhasznalo_nem_veheti_at_mas_ugyfel_adatait(): void
    {
        $user = $this->user('Ugyfel');
        $meglevo = $this->ugyfel(['email' => $user->email]);

        $this->actingAs($user)->put('/ugyfel/adataim', [
            'nev' => 'Teszt Elek', 'telefonszam' => '+36201234567', 'varos_id' => $this->varosId(),
            'szamlazasi_nev' => 'Teszt Elek', 'szamlazasi_cim' => 'Fő utca 1.',
        ])->assertSessionHasErrors('email');

        $this->assertNull($meglevo->fresh()->user_id);
    }

    /** @test */
    public function ugyfel_urlap_elfogadja_a_szabalyos_adoszamot_es_cegnevet(): void
    {
        $this->actingAs($this->user('Admin'));
        $adatok = fn (string $email, string $adoszam) => [
            'nev' => 'Teszt Elek', 'email' => $email, 'telefon' => '+36201234567', 'szamnev' => 'Teszt Kft. 2',
            'szamcim' => 'Fő utca 1.', 'varos_id' => $this->varosId(), 'adoszam' => $adoszam,
        ];

        foreach (['12345678-1-41', '12345678141', '12345678', 'HU12345678'] as $i => $adoszam) {
            $this->post('/ugyfel', $adatok("jo{$i}@triton.test", $adoszam))->assertSessionHasNoErrors();
        }
        foreach (['1234', '12345678-1', 'nem-adoszam'] as $adoszam) {
            $this->post('/ugyfel', $adatok('rossz@triton.test', $adoszam))->assertSessionHasErrors('adoszam');
        }

        $egyik = Ugyfel::where('email', 'jo0@triton.test')->sole();
        $url = "/ugyfel/{$egyik->id}";
        $this->put($url, ['ugyfel_id' => $egyik->id] + $adatok('jo0@triton.test', '12345678-1-41'))->assertSessionHasNoErrors();
        $this->put($url, ['ugyfel_id' => $egyik->id] + $adatok('jo1@triton.test', '12345678-1-41'))->assertSessionHasErrors('email');
    }

    /** @test */
    public function emlekezteto_a_szamla_hataridejet_es_osszeget_irja(): void
    {
        $megrendeles = $this->megrendeles();
        $this->szamla($megrendeles, ['brutto_osszeg' => 99900]);
        $lejart = $this->szamla($megrendeles, ['fizetesi_hatarido' => today()->subDays(7)]);

        $this->artisan('fizetesi:emlekeztetok')->assertSuccessful();

        Mail::assertSent(FizetesiEmlekeztetoMail::class, 1);
        Mail::assertSent(FizetesiEmlekeztetoMail::class, function ($level) use ($lejart) {
            $level->assertHasSubject('Fizetési emlékeztető – a határidő 7 napja lejárt');
            $level->assertSeeInHtml($lejart->fizetesi_hatarido->format('Y. m. d.'));
            $level->assertSeeInHtml('12 700 Ft');
            $level->assertDontSeeInHtml('-7');

            return true;
        });

        (new FizetesiEmlekeztetoMail($lejart, 1))->assertHasSubject('Fizetési emlékeztető – a határidő holnap jár le');
        (new FizetesiEmlekeztetoMail($lejart, 3))->assertHasSubject('Fizetési emlékeztető – a határidő 3 nap múlva jár le');
        $this->assertNotEmpty((new ManualisEmlekeztetoMail($lejart, ''))->render());
    }

    /** @test */
    public function fizetettseg_nem_szamolja_a_stornozott_bizonylatot(): void
    {
        $megrendeles = $this->megrendeles();
        $fizetve = fn () => $megrendeles->fresh()->Fizetve;

        $this->assertFalse($fizetve());
        $dijbekero = $this->szamla($megrendeles, ['szamla_tipus' => 'dijbekero', 'statusz' => 'fizetve']);
        $this->assertTrue($fizetve());

        $vegleges = $this->szamla($megrendeles, ['statusz' => 'fizetve', 'dijbekero_szamla_id' => $dijbekero->szamla_id]);
        $this->assertTrue($fizetve());

        $vegleges->update(['statusz' => 'stornozva']);
        $this->assertFalse($fizetve());

        $uj = $this->szamla($megrendeles);
        $this->assertFalse($fizetve());

        $uj->update(['statusz' => 'fizetve']);
        $this->assertTrue($fizetve());
    }

    /** @test */
    public function felhasznalo_urlap_mezoi_egyeznek_a_feldolgozassal(): void
    {
        $this->actingAs($this->user('Admin'));

        $html = $this->get('/users/create')->assertOk()->getContent();
        foreach (['nev', 'email', 'password', 'role', 'ugyfel_id'] as $mezo) {
            $this->assertStringContainsString("name=\"{$mezo}\"", $html);
        }

        $jo = ['nev' => 'Új Kolléga', 'email' => 'uj@triton.test', 'password' => 'eros-jelszo-1', 'role' => 'Uzletkoto', 'ugyfel_id' => ''];
        $this->post('/users', ['role' => 'Kamu', 'password' => '1'] + $jo)->assertSessionHasErrors(['role', 'password']);
        $this->post('/users', $jo)->assertRedirect(route('users.index'))->assertSessionHasNoErrors();
        $this->post('/users', $jo)->assertSessionHasErrors('email');

        $uj = User::where('email', 'uj@triton.test')->sole();
        $this->assertTrue(Hash::check('eros-jelszo-1', $uj->password));

        $this->put("/users/{$uj->id}", ['role' => 'Kamu'] + $jo)->assertSessionHasErrors('role');
        $this->put("/users/{$uj->id}", ['email' => $this->user('Ugyfel')->email] + $jo)->assertSessionHasErrors('email');
        $this->put("/users/{$uj->id}", ['nev' => 'Átnevezett'] + $jo)->assertSessionHasNoErrors();
        $this->assertSame('Átnevezett', $uj->fresh()->nev);

        // Hozzárendelt ügyfélnél az ő neve és emailje számít
        $ugyfel = $this->ugyfel();
        $this->post('/users', ['nev' => '', 'email' => '', 'role' => 'Ugyfel', 'ugyfel_id' => $ugyfel->id] + $jo)->assertSessionHasNoErrors();
        $this->assertSame($ugyfel->email, $ugyfel->fresh()->user->email);
    }

    /** @test */
    public function anyag_mentes_utan_az_anyagokhoz_ter_vissza(): void
    {
        $this->actingAs($this->user('Admin'))
            ->post('/anyagok', ['nev' => 'Kábel', 'mertekegyseg' => 'm'])
            ->assertRedirect(route('anyagok.index'));
    }

    /** @test */
    public function ugyfel_felvetele_csrf_vedett(): void
    {
        $kivetel = new \ReflectionMethod(VerifyCsrfToken::class, 'inExceptArray');
        $kivett = fn (string $url) => $kivetel->invoke($this->app->make(VerifyCsrfToken::class), Request::create($url, 'POST'));

        $this->assertFalse($kivett('/ugyfel'));
        $this->assertTrue($kivett('/stripe/webhook'));
    }

    /** @test */
    public function nezetek_kis_nagybetu_helyesen_hivatkoznak(): void
    {
        $nevek = collect(File::allFiles(resource_path('views')))
            ->map(fn ($f) => str_replace(['\\', '/', '.blade.php'], ['.', '.', ''], $f->getRelativePathname()));

        foreach (File::allFiles(resource_path('views')) as $fajl) {
            $this->assertMatchesRegularExpression('/^[\x20-\x7E]+$/', $fajl->getRelativePathname());
            preg_match_all("/@(?:extends|include)\('([^':]+)'/", $fajl->getContents(), $talalatok);
            foreach ($talalatok[1] as $hivatkozas) {
                $this->assertContains($hivatkozas, $nevek, $fajl->getRelativePathname());
            }
        }
    }
}
