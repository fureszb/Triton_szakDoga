<?php

namespace Tests\Feature;

use App\Models\EsemenyLog;
use App\Models\Megrendeles;
use App\Models\TervezoTerv;
use App\Models\Ugyfel;
use App\Models\User;
use App\Models\Varos;
use App\Services\TervezoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TervezoKapcsolatTest extends TestCase
{
    use RefreshDatabase;

    private array $minta;

    private Megrendeles $megrendeles;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        // Ugyanaz a mintafájl, mint a tervező demo/portal-api.json fájlja
        $this->minta = json_decode(file_get_contents(base_path('tests/Fixtures/tervezo-api.json')), true, flags: JSON_THROW_ON_ERROR);
        config(['services.tervezo' => ['url' => 'https://tervezo.test', 'secret' => $this->minta['titok'], 'access_id' => 'azonosito', 'access_secret' => 'access-titok']]);

        $varos = Varos::create(['nev' => 'Mintafalva', 'Irny_szam' => 9999]);
        $ugyfel = Ugyfel::create([
            'user_id' => $this->user('Ugyfel')->id, 'varos_id' => $varos->id, 'nev' => 'Titkos Ügyfélnév', 'email' => 'titkos@pelda.test',
            'telefonszam' => '+36201234567', 'szamlazasi_nev' => 'Titkos Ügyfélnév', 'szamlazasi_cim' => 'Titkos számlázási cím',
        ]);
        $this->megrendeles = new Megrendeles([
            'ugyfel_id' => $ugyfel->id, 'varos_id' => $varos->id, 'megrendeles_nev' => 'MINTA – Kétszintes családi ház',
            'utca_hazszam' => 'Példa utca 1.', 'statusz' => 'Folyamatban',
        ]);
        $this->megrendeles->id = $this->minta['megrendelesId'];
        $this->megrendeles->save();
    }

    private function user(string $role): User
    {
        return User::create(['nev' => "Teszt {$role}", 'email' => uniqid().'@triton.test', 'password' => Hash::make('password'), 'role' => $role]);
    }

    private function valasz(string $nev, array $eltero = []): array
    {
        return array_replace_recursive($this->minta['valaszok'][$nev], $eltero);
    }

    private function gomb(string $utvonal = '/frissites', array $adat = [])
    {
        return $this->actingAs($this->user('Admin'))->post("/megrendeles/{$this->megrendeles->id}/tervezo{$utvonal}", $adat);
    }

    #[Test]
    public function a_kozos_minta_alairasai_egyeznek(): void
    {
        $ido = (string) $this->minta['idobelyeg'];
        $ut = '/api/portal/v1/megrendelesek/9001';
        $this->assertSame($this->minta['alairas']['PUT'], TervezoService::alairas($this->minta['titok'], $ido, 'PUT', $ut, $this->minta['keres']));
        $this->assertSame($this->minta['alairas']['GET'], TervezoService::alairas($this->minta['titok'], $ido, 'GET', "{$ut}/terv", ''));
    }

    #[Test]
    public function a_kuldes_bajtra_a_mintakerest_adja_ervenyes_alairassal_es_szemelyes_adat_nelkul(): void
    {
        $this->travelTo(\Carbon\Carbon::createFromTimestamp($this->minta['idobelyeg']));
        Http::fake(['tervezo.test/*' => Http::response(['hazId' => 12, 'letrejott' => true], 201)]);

        $this->gomb('', ['minta' => 1])->assertSessionHas('tervezo_siker');

        Http::assertSent(fn (Request $k) => $k->method() === 'PUT' && $k->url() === 'https://tervezo.test/api/portal/v1/megrendelesek/9001'
            && $k->body() === $this->minta['keres'] && $k->hasHeader('X-Triton-Signature', $this->minta['alairas']['PUT'])
            && $k->hasHeader('CF-Access-Client-Id', 'azonosito') && ! str_contains($k->body(), 'Titkos'));
        $this->assertSame(12, $this->megrendeles->refresh()->tervezo_haz_id);
        $this->assertTrue($this->megrendeles->minta);
    }

    #[Test]
    public function idotullepes_utan_az_ismetles_sikerul_es_a_megrendeles_oldala_addig_is_megnyilik(): void
    {
        Http::fake(['tervezo.test/*' => Http::sequence()->pushFailedConnection()->push(['hazId' => 12, 'letrejott' => false], 200)]);

        $this->gomb('')->assertRedirect()->assertSessionHas('tervezo_hiba');
        $this->assertNull($this->megrendeles->refresh()->tervezo_haz_id);
        $this->get("/megrendeles/{$this->megrendeles->id}")->assertOk()->assertSee('nem érhető el');

        $this->gomb('')->assertSessionHas('tervezo_siker');
        $this->assertSame(12, $this->megrendeles->refresh()->tervezo_haz_id);
    }

    #[Test]
    public function a_jovahagyott_terv_egyszer_tarolodik_es_a_regi_verzio_nem_irodik_felul(): void
    {
        $elso = $this->valasz('jovahagyva');
        Http::fake(['tervezo.test/*' => Http::sequence()
            ->push($elso)
            ->push($this->valasz('modositva', ['terv' => ['netto' => 1]]))
            ->push($this->valasz('jovahagyva', ['terv' => ['verzio' => 2, 'netto' => 200000]]))
            ->push($this->valasz('nincs_jovahagyva', ['hazId' => 13]))
            ->push($this->valasz('jovahagyva', ['hazId' => 13]))]);

        $this->gomb();
        $this->gomb();
        $this->assertSame(1, TervezoTerv::count());
        $this->assertEquals($elso['terv'], TervezoTerv::first()->terv);
        $this->get("/megrendeles/{$this->megrendeles->id}")->assertSee('1. jóváhagyott verzió')->assertSee('1/6 lépés')->assertSee('módosítják')->assertSee('MINTA vezérlő');

        $this->gomb();
        $this->get("/megrendeles/{$this->megrendeles->id}")->assertSee('2. jóváhagyott verzió')->assertDontSee('óta módosítják');

        // Törölt és újraküldött ház: a régi terv nem látszhat a mostani ház terveként
        $this->gomb();
        $this->get("/megrendeles/{$this->megrendeles->id}")->assertSee('korábbi házhoz tartozik')->assertDontSee('Szerelési készültség');

        // A számozás elölről indul, mégsem ütközik
        $this->gomb()->assertSessionHas('tervezo_siker');
        $this->assertSame(3, TervezoTerv::count());
    }

    #[Test]
    public function jovahagyas_nelkul_nem_tarol_tervet(): void
    {
        Http::fake(['tervezo.test/*' => Http::response($this->valasz('nincs_jovahagyva'))]);
        $this->gomb()->assertSessionHas('tervezo_siker', 'A tervezőben még nincs jóváhagyott terv.');
        $this->assertSame(0, TervezoTerv::count());
    }

    #[Test]
    public function hibas_valasz_es_elutasitas_nem_valtoztat_adatot_a_titok_nem_kerul_a_naploba(): void
    {
        Http::fake(['tervezo.test/*' => Http::sequence()
            ->push($this->minta['valaszok']['hiba'], 401)
            ->push('', 302, ['Location' => 'https://belepo.test'])
            ->push(['allapot' => 'jovahagyva'], 200)
            ->push($this->valasz('jovahagyva', ['terv' => ['netto' => 'ingyen']]), 200)]);
        for ($i = 0; $i < 4; $i++) {
            $this->gomb()->assertSessionHas('tervezo_hiba');
        }
        $this->assertSame(0, TervezoTerv::count());
        $this->assertNull($this->megrendeles->refresh()->tervezo_allapot);
        $naplo = EsemenyLog::where('modul', 'tervezo')->get()->toJson();
        $this->assertStringNotContainsString($this->minta['titok'], $naplo);
        $this->assertStringNotContainsString('access-titok', $naplo);
    }

    #[Test]
    public function ismeretlen_valaszmezo_nem_kerul_az_adatbazisba(): void
    {
        Http::fake(['tervezo.test/*' => Http::response($this->valasz('jovahagyva', ['terv' => ['beszerzesi' => 4321]]))]);
        $this->gomb()->assertSessionHas('tervezo_siker');
        $this->assertArrayNotHasKey('beszerzesi', TervezoTerv::first()->terv);
    }

    #[Test]
    public function ugyfel_nem_latja_es_nem_hivhatja(): void
    {
        foreach (['', '/frissites'] as $ut) {
            $this->actingAs($this->user('Ugyfel'))->post("/megrendeles/{$this->megrendeles->id}/tervezo{$ut}")->assertForbidden();
        }
        Http::assertNothingSent();
    }

    #[Test]
    public function beallitas_nelkul_nincs_hivas_es_az_oldal_mukodik(): void
    {
        config(['services.tervezo.secret' => null]);
        $this->gomb('')->assertSessionHas('tervezo_hiba');
        $this->get("/megrendeles/{$this->megrendeles->id}")->assertOk()->assertSee('nincs beállítva');
        Http::assertNothingSent();
    }
}
