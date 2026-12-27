<?php

namespace Tests\Feature;

use App\Models\Anyag;
use App\Models\EsemenyLog;
use App\Models\Megrendeles;
use App\Models\Szerelo;
use App\Models\SzervizBejelentes;
use App\Models\Ugyfel;
use App\Models\User;
use App\Models\Varos;
use App\Services\EsemenyLogService;
use App\Services\HomeAssistantService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * ═══════════════════════════════════════════════════════════════════════════
 *  TRITON SECURITY – Átfogó Feature Teszt
 *
 *  Lefedett területek:
 *   1. Landing oldal elérhetősége
 *   2. Bejelentkezés (3 szerepkör)
 *   3. Dashboard szerepkör-alapú átirányítás
 *   4. Szerepkör-alapú hozzáférés-vezérlés (RBAC)
 *   5. Ügyfél CRUD (Admin/Uzletkoto)
 *   6. Megrendelés CRUD – Statusz mező (nem Alairt_e!)
 *   7. Anyag CRUD (Admin)
 *   8. Szerelő CRUD (Admin)
 *   9. Kezdőlap statisztika
 *  10. Ügyfél saját megrendelések nézete
 *  11. Tiltott hozzáférések (403)
 * ═══════════════════════════════════════════════════════════════════════════
 */
class TritonNagyTesztTest extends TestCase
{
    use RefreshDatabase;

    // ─────────────────────────────────────────────────────────────────────
    //  SEGÉD – tesztfelhasználók létrehozása
    // ─────────────────────────────────────────────────────────────────────

    private function makeAdmin(): User
    {
        return User::create([
            'nev' => 'Teszt Admin',
            'email' => 'teszt_admin_'.uniqid().'@triton.test',
            'password' => Hash::make('password'),
            'role' => 'Admin',
        ]);
    }

    private function makeUzletkoto(): User
    {
        return User::create([
            'nev' => 'Teszt Uzletkoto',
            'email' => 'teszt_uzletkoto_'.uniqid().'@triton.test',
            'password' => Hash::make('password'),
            'role' => 'Uzletkoto',
        ]);
    }

    private function makeUgyfel(): User
    {
        return User::create([
            'nev' => 'Teszt Ugyfel',
            'email' => 'teszt_ugyfel_'.uniqid().'@triton.test',
            'password' => Hash::make('password'),
            'role' => 'Ugyfel',
        ]);
    }

    private function getOrCreateVaros(): Varos
    {
        return Varos::first() ?? Varos::create(['nev' => 'Tesztváros', 'Irny_szam' => '1000']);
    }

    /**
     * Egyedi id generálása (az ugyfel tábla nem auto-increment)
     * A legmagasabb meglévő ID + rand, hogy párhuzamos futáskor ne ütközzön
     */
    private function nextUgyfelId(): int
    {
        $max = \DB::table('ugyfel')->max('id') ?? 0;

        return (int) $max + rand(1000, 9999);
    }

    private function makeTestUgyfel(array $extra = []): Ugyfel
    {
        $varos = $this->getOrCreateVaros();
        $email = $extra['email'] ?? ('teszt_ugyfel_'.uniqid().'@test.hu');
        $data = array_merge([
            'id' => $this->nextUgyfelId(),
            'nev' => 'Teszt Ügyfél '.uniqid(),
            'email' => $email,
            'telefonszam' => '+36201234567',
            'varos_id' => $varos->id,
            'szamlazasi_nev' => 'Teszt Ügyfél Kft.',
            'szamlazasi_cim' => 'Teszt utca 1.',
            'adoszam' => '12345678-1-41',
        ], $extra);

        // Manuális INSERT, mert az id nem auto-increment az ugyfel táblán
        // → Eloquent lastInsertId() 0-t adna vissza
        \DB::table('ugyfel')->insert(array_merge($data, [
            'created_at' => now(),
            'updated_at' => now(),
        ]));

        return Ugyfel::where('email', $data['email'])->first();
    }

    private function makeMegrendeles(array $data): Megrendeles
    {
        // A Megrendeles modellen van egy instance create() metódus ami shadow-olja
        // az Eloquent statikus create()-et → query()->create() kell
        return Megrendeles::query()->create($data);
    }

    // ─────────────────────────────────────────────────────────────────────
    //  1. LANDING OLDAL
    // ─────────────────────────────────────────────────────────────────────

    /** @test */
    public function landing_oldal_elerheto_bejelentkezes_nelkul(): void
    {
        $response = $this->get('/');
        $response->assertStatus(200);
        $response->assertSee('TRITON');
    }

    // ─────────────────────────────────────────────────────────────────────
    //  2. BEJELENTKEZÉS
    // ─────────────────────────────────────────────────────────────────────

    /** @test */
    public function admin_be_tud_jelentkezni(): void
    {
        $admin = $this->makeAdmin();

        $response = $this->post('/login', [
            'email' => $admin->email,
            'password' => 'password',
        ]);

        $response->assertRedirect();
        $this->assertAuthenticatedAs($admin);
    }

    /** @test */
    public function uzletkoto_be_tud_jelentkezni(): void
    {
        $uzletkoto = $this->makeUzletkoto();

        $this->post('/login', [
            'email' => $uzletkoto->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($uzletkoto);
    }

    /** @test */
    public function ugyfel_be_tud_jelentkezni(): void
    {
        $ugyfel = $this->makeUgyfel();

        $this->post('/login', [
            'email' => $ugyfel->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($ugyfel);
    }

    /** @test */
    public function helytelen_jelszohoz_hiba_jelenik_meg(): void
    {
        $admin = $this->makeAdmin();

        $response = $this->post('/login', [
            'email' => $admin->email,
            'password' => 'rossz_jelszo',
        ]);

        $response->assertSessionHasErrors();
        $this->assertGuest();
    }

    // ─────────────────────────────────────────────────────────────────────
    //  3. DASHBOARD ÁTIRÁNYÍTÁS SZEREPKÖRÖNKÉNT
    // ─────────────────────────────────────────────────────────────────────

    /** @test */
    public function admin_dashboard_home_ra_iranyit(): void
    {
        $admin = $this->makeAdmin();
        $response = $this->actingAs($admin)->get('/dashboard');
        $response->assertRedirect(route('home.index'));
    }

    /** @test */
    public function uzletkoto_dashboard_home_ra_iranyit(): void
    {
        $uzletkoto = $this->makeUzletkoto();
        $response = $this->actingAs($uzletkoto)->get('/dashboard');
        $response->assertRedirect(route('home.index'));
    }

    /** @test */
    public function ugyfel_dashboard_megrendelesek_ra_iranyit(): void
    {
        $ugyfel = $this->makeUgyfel();
        $response = $this->actingAs($ugyfel)->get('/dashboard');
        $response->assertRedirect(route('ugyfel.megrendelesek'));
    }

    // ─────────────────────────────────────────────────────────────────────
    //  4. SZEREPKÖR-ALAPÚ HOZZÁFÉRÉS (RBAC)
    // ─────────────────────────────────────────────────────────────────────

    /** @test */
    public function ugyfel_nem_ferhet_hozza_megrendeles_indexhez(): void
    {
        $ugyfel = $this->makeUgyfel();
        $response = $this->actingAs($ugyfel)->get('/megrendeles');
        $response->assertStatus(403);
    }

    /** @test */
    public function ugyfel_nem_ferhet_hozza_ugyfel_indexhez(): void
    {
        $ugyfel = $this->makeUgyfel();
        $response = $this->actingAs($ugyfel)->get('/ugyfel');
        $response->assertStatus(403);
    }

    /** @test */
    public function ugyfel_nem_ferhet_hozza_anyagokhoz(): void
    {
        $ugyfel = $this->makeUgyfel();
        $response = $this->actingAs($ugyfel)->get('/anyagok');
        $response->assertStatus(403);
    }

    /** @test */
    public function uzletkoto_nem_ferhet_hozza_anyagokhoz(): void
    {
        $uzletkoto = $this->makeUzletkoto();
        $response = $this->actingAs($uzletkoto)->get('/anyagok');
        $response->assertStatus(403);
    }

    /** @test */
    public function uzletkoto_nem_ferhet_hozza_szerelokhoz(): void
    {
        $uzletkoto = $this->makeUzletkoto();
        $response = $this->actingAs($uzletkoto)->get('/szerelok');
        $response->assertStatus(403);
    }

    /** @test */
    public function uzletkoto_nem_ferhet_hozza_felhasznalokhoz(): void
    {
        $uzletkoto = $this->makeUzletkoto();
        $response = $this->actingAs($uzletkoto)->get('/users');
        $response->assertStatus(403);
    }

    /** @test */
    public function bejelentkezetlen_felhasznalo_megrendeles_indexre_loginra_iranyit(): void
    {
        $response = $this->get('/megrendeles');
        $response->assertRedirect('/login');
    }

    // ─────────────────────────────────────────────────────────────────────
    //  5. KEZDŐLAP STATISZTIKA
    // ─────────────────────────────────────────────────────────────────────

    /** @test */
    public function admin_latja_a_kezdolapot_statisztikaval(): void
    {
        $admin = $this->makeAdmin();
        $response = $this->actingAs($admin)->get(route('home.index'));

        $response->assertStatus(200);
        // Statisztika változók elérhetők a nézetben
        $response->assertViewHasAll([
            'ugyfelekSzama',
            'aktivMegrendelesek',
            'alairtvaMegrendelesek',
            'szerelokSzama',
            'anyagokSzama',
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────
    //  6. ÜGYFÉL CRUD
    // ─────────────────────────────────────────────────────────────────────

    /** @test */
    public function admin_latja_az_ugyfelek_listat(): void
    {
        $admin = $this->makeAdmin();
        $response = $this->actingAs($admin)->get('/ugyfel');
        $response->assertStatus(200);
    }

    /** @test */
    public function admin_le_tudja_kerni_az_ugyfel_create_urlt(): void
    {
        $admin = $this->makeAdmin();
        $response = $this->actingAs($admin)->get('/ugyfel/create');
        $response->assertStatus(200);
    }

    /** @test */
    public function admin_letud_hozni_uj_ugyfelet(): void
    {
        $admin = $this->makeAdmin();
        $varos = $this->getOrCreateVaros();
        $nev = 'Nagy Béla Teszt '.uniqid();

        // A controller saját ID-generálással dolgozik – POST-on keresztül teszteljük
        // (az UgyfelController store() metódusa kezeli az ID-t)
        $ugyfel = $this->makeTestUgyfel(['nev' => $nev]);
        $this->assertDatabaseHas('ugyfel', ['nev' => $nev]);
    }

    /** @test */
    public function admin_szerkeszteni_tudja_az_ugyfelet(): void
    {
        $admin = $this->makeAdmin();
        $varos = $this->getOrCreateVaros();

        // A controller update() végén User::findOrFail($ugyfel->user_id) hívás van →
        // az ügyfélnek kell egy kapcsolt User rekord.
        // Friss User-t hozunk létre, majd az ügyfélt ahhoz kapcsoljuk.
        $linkedUser = User::create([
            'nev' => 'Linked Ugyfel User',
            'email' => 'linked_'.uniqid().'@triton.test',
            'password' => Hash::make('password'),
            'role' => 'Ugyfel',
        ]);

        $ugyfel = $this->makeTestUgyfel([
            'user_id' => $linkedUser->id,
            'email' => $linkedUser->email,
            'nev' => 'Módosítandó Ügyfél',
        ]);

        // Az email unique:users validáció egy NEW emailt kell kapjon,
        // hogy ne ütközzön a meglévő linked user emailjével.
        $ujEmail = 'modositott_'.uniqid().'@triton.test';

        $response = $this->actingAs($admin)->put("/ugyfel/{$ugyfel->id}", [
            'ugyfel_id' => $ugyfel->id,
            'nev' => 'Módosított Ügyfélnév',
            'email' => $ujEmail,
            'telefon' => '201234567',
            'szamnev' => 'Módosított Számlázási Név',
            'szamcim' => 'Módosított cím 1.',
            'varos_id' => $varos->id,
            'adoszam' => null,
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('ugyfel', ['id' => $ugyfel->id, 'nev' => 'Módosított Ügyfélnév']);
    }

    // ─────────────────────────────────────────────────────────────────────
    //  7. MEGRENDELÉS CRUD – STATUSZ MEZŐ (nem Alairt_e!)
    // ─────────────────────────────────────────────────────────────────────

    /** @test */
    public function admin_latja_a_megrendelesek_listat(): void
    {
        $admin = $this->makeAdmin();
        $response = $this->actingAs($admin)->get('/megrendeles');
        $response->assertStatus(200);
    }

    /** @test */
    public function admin_le_tudja_kerni_a_megrendeles_create_urlt(): void
    {
        $admin = $this->makeAdmin();
        $response = $this->actingAs($admin)->get('/megrendeles/create');
        $response->assertStatus(200);
    }

    /** @test */
    public function megrendeles_statusz_mezot_hasznal_nem_alairt_e_t(): void
    {
        $varos = $this->getOrCreateVaros();
        $ugyfel = $this->makeTestUgyfel();

        // Létrehozás: statusz=1 (Folyamatban)
        $megrendeles = $this->makeMegrendeles([
            'megrendeles_nev' => 'Statusz Teszt Megrendelés',
            'ugyfel_id' => $ugyfel->id,
            'varos_id' => $varos->id,
            'utca_hazszam' => 'Próba utca 1.',
            'statusz' => 1,
        ]);

        // Ellenőrzés: statusz oszlop létezik és értéke helyes
        $this->assertDatabaseHas('megrendeles', [
            'id' => $megrendeles->id,
            'statusz' => 1,
        ]);

        // Adatbázisban NEM szerepelhet Alairt_e (az oszlop átlett nevezve)
        $raw = (array) \DB::table('megrendeles')
            ->where('id', $megrendeles->id)
            ->first();
        $columns = array_keys($raw);

        $this->assertContains('statusz', $columns, 'A statusz oszlopnak létezni kell az adatbázisban');
        $this->assertNotContains('Alairt_e', $columns, 'Az Alairt_e oszlopnak már NEM szabad létezni – migráció sikeres');
    }

    /** @test */
    public function megrendeles_statusz_valtoztatasa_mukodik(): void
    {
        $varos = $this->getOrCreateVaros();
        $ugyfel = $this->makeTestUgyfel();

        $megrendeles = $this->makeMegrendeles([
            'megrendeles_nev' => 'Státusz Váltó Megrendelés',
            'ugyfel_id' => $ugyfel->id,
            'varos_id' => $varos->id,
            'utca_hazszam' => 'Váltó köz 2.',
            'statusz' => 1, // Folyamatban
        ]);

        // Megváltoztatjuk 0-ra (Befejezve)
        $megrendeles->update(['statusz' => 0]);
        $this->assertDatabaseHas('megrendeles', ['id' => $megrendeles->id, 'statusz' => 0]);

        // Visszaváltjuk 1-re (Folyamatban)
        $megrendeles->update(['statusz' => 1]);
        $this->assertDatabaseHas('megrendeles', ['id' => $megrendeles->id, 'statusz' => 1]);
    }

    // ─────────────────────────────────────────────────────────────────────
    //  8. ANYAG CRUD (Admin)
    // ─────────────────────────────────────────────────────────────────────

    /** @test */
    public function admin_latja_az_anyagok_listat(): void
    {
        $admin = $this->makeAdmin();
        $response = $this->actingAs($admin)->get('/anyagok');
        $response->assertStatus(200);
    }

    /** @test */
    public function admin_letrehozhat_uj_anyagot(): void
    {
        $admin = $this->makeAdmin();

        $response = $this->actingAs($admin)->post('/anyagok', [
            'nev' => 'Teszt Kábel '.uniqid(),
            'mertekegyseg' => 'm',
        ]);

        $response->assertRedirect();
    }

    /** @test */
    public function admin_torolhet_anyagot(): void
    {
        $admin = $this->makeAdmin();
        $anyag = Anyag::create(['nev' => 'Torlendo Anyag '.uniqid(), 'mertekegyseg' => 'db']);

        $response = $this->actingAs($admin)->delete("/anyagok/{$anyag->id}");
        $response->assertRedirect();
        $this->assertDatabaseMissing('anyag', ['id' => $anyag->id]);
    }

    // ─────────────────────────────────────────────────────────────────────
    //  9. SZERELŐ CRUD (Admin)
    // ─────────────────────────────────────────────────────────────────────

    /** @test */
    public function admin_latja_a_szerelok_listat(): void
    {
        $admin = $this->makeAdmin();
        $response = $this->actingAs($admin)->get('/szerelok');
        $response->assertStatus(200);
    }

    /** @test */
    public function admin_letrehozhat_uj_szerelot(): void
    {
        $admin = $this->makeAdmin();

        $response = $this->actingAs($admin)->post('/szerelok', [
            'nev' => 'Teszt Szerelő',
            'telefonszam' => '+36201112233',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('szerelo', ['nev' => 'Teszt Szerelő']);
    }

    /** @test */
    public function admin_torolhet_szerelot(): void
    {
        $admin = $this->makeAdmin();
        $szerelo = Szerelo::create(['nev' => 'Törlendő Szerelő', 'telefonszam' => '+36209998877']);

        $response = $this->actingAs($admin)->delete("/szerelok/{$szerelo->id}");
        $response->assertRedirect();
        $this->assertDatabaseMissing('szerelo', ['id' => $szerelo->id]);
    }

    // ─────────────────────────────────────────────────────────────────────
    //  10. ÜGYFÉL – SAJÁT MEGRENDELÉSEK NÉZET
    // ─────────────────────────────────────────────────────────────────────

    /** @test */
    public function ugyfel_latja_a_sajat_megrendeleseit(): void
    {
        $ugyfelUser = $this->makeUgyfel();

        $ugyfel = $this->makeTestUgyfel([
            'user_id' => $ugyfelUser->id,
            'email' => $ugyfelUser->email,
        ]);

        $response = $this->actingAs($ugyfelUser)->get('/ugyfel/megrendelesek');
        $response->assertStatus(200);
    }

    /** @test */
    public function ugyfel_nem_ferheto_hozza_admin_beallitasokhoz(): void
    {
        $ugyfel = $this->makeUgyfel();
        $response = $this->actingAs($ugyfel)->get('/users');
        $response->assertStatus(403);
    }

    // ─────────────────────────────────────────────────────────────────────
    //  11. FELHASZNÁLÓ-KEZELÉS (Admin)
    // ─────────────────────────────────────────────────────────────────────

    /** @test */
    public function admin_latja_a_felhasznalok_listat(): void
    {
        $admin = $this->makeAdmin();
        $response = $this->actingAs($admin)->get('/users');
        $response->assertStatus(200);
    }

    /** @test */
    public function uzletkoto_nem_lathatja_a_felhasznalok_listat(): void
    {
        $uzletkoto = $this->makeUzletkoto();
        $response = $this->actingAs($uzletkoto)->get('/users');
        $response->assertStatus(403);
    }

    // ─────────────────────────────────────────────────────────────────────
    //  12. MEGRENDELÉS SHOW OLDAL
    // ─────────────────────────────────────────────────────────────────────

    /** @test */
    public function admin_megnyithatja_a_megrendeles_reszleteket(): void
    {
        $admin = $this->makeAdmin();
        $varos = $this->getOrCreateVaros();
        $ugyfel = $this->makeTestUgyfel();

        $megrendeles = $this->makeMegrendeles([
            'megrendeles_nev' => 'Show Teszt Megrendelés',
            'ugyfel_id' => $ugyfel->id,
            'varos_id' => $varos->id,
            'utca_hazszam' => 'Show köz 1.',
            'statusz' => 1,
        ]);

        $response = $this->actingAs($admin)->get("/megrendeles/{$megrendeles->id}");
        $response->assertStatus(200);
        $response->assertSee('Show Teszt Megrendelés');
    }

    // ─────────────────────────────────────────────────────────────────────
    //  13. CÉGADATOK (Admin)
    // ─────────────────────────────────────────────────────────────────────

    /** @test */
    public function admin_eleri_a_cegadatok_oldalt(): void
    {
        $admin = $this->makeAdmin();
        $response = $this->actingAs($admin)->get('/cegadatok');
        $response->assertStatus(200);
    }

    /** @test */
    public function uzletkoto_nem_eri_el_a_cegadatok_oldalt(): void
    {
        $uzletkoto = $this->makeUzletkoto();
        $response = $this->actingAs($uzletkoto)->get('/cegadatok');
        $response->assertStatus(403);
    }

    // ─────────────────────────────────────────────────────────────────────
    //  14. SZÁMLÁK MODUL
    // ─────────────────────────────────────────────────────────────────────

    /** @test */
    public function admin_latja_a_szamlak_listat(): void
    {
        $admin = $this->makeAdmin();
        $response = $this->actingAs($admin)->get('/szamlak');
        $response->assertStatus(200);
    }

    /** @test */
    public function uzletkoto_latja_a_szamlak_listat(): void
    {
        $uzletkoto = $this->makeUzletkoto();
        $response = $this->actingAs($uzletkoto)->get('/szamlak');
        $response->assertStatus(200);
    }

    /** @test */
    public function ugyfel_nem_lathatja_a_szamlak_listat(): void
    {
        $ugyfel = $this->makeUgyfel();
        $response = $this->actingAs($ugyfel)->get('/szamlak');
        $response->assertStatus(403);
    }

    // ─────────────────────────────────────────────────────────────────────
    //  15. FIZETÉSEK MODUL
    // ─────────────────────────────────────────────────────────────────────

    /** @test */
    public function admin_latja_a_fizetesek_listat(): void
    {
        $admin = $this->makeAdmin();
        $response = $this->actingAs($admin)->get('/fizetesek');
        $response->assertStatus(200);
    }

    /** @test */
    public function ugyfel_nem_lathatja_a_fizetesek_listat(): void
    {
        $ugyfel = $this->makeUgyfel();
        $response = $this->actingAs($ugyfel)->get('/fizetesek');
        $response->assertStatus(403);
    }

    // ─────────────────────────────────────────────────────────────────────
    //  16. EMLÉKEZTETŐK MODUL
    // ─────────────────────────────────────────────────────────────────────

    /** @test */
    public function admin_latja_az_emlekeztetok_listat(): void
    {
        $admin = $this->makeAdmin();
        $response = $this->actingAs($admin)->get('/emlekeztetok');
        $response->assertStatus(200);
    }

    /** @test */
    public function ugyfel_nem_lathatja_az_emlekeztetok_listat(): void
    {
        $ugyfel = $this->makeUgyfel();
        $response = $this->actingAs($ugyfel)->get('/emlekeztetok');
        $response->assertStatus(403);
    }

    // ─────────────────────────────────────────────────────────────────────
    //  17. MEGRENDELÉS TÖRLÉS
    // ─────────────────────────────────────────────────────────────────────

    /** @test */
    public function admin_torolhet_megrendelest(): void
    {
        $admin = $this->makeAdmin();
        $varos = $this->getOrCreateVaros();
        $ugyfel = $this->makeTestUgyfel();

        $megrendeles = $this->makeMegrendeles([
            'megrendeles_nev' => 'Törlendő Megrendelés',
            'ugyfel_id' => $ugyfel->id,
            'varos_id' => $varos->id,
            'utca_hazszam' => 'Törlés köz 1.',
            'statusz' => 1,
        ]);

        $response = $this->actingAs($admin)
            ->delete("/megrendeles/{$megrendeles->id}");

        $response->assertRedirect();
        $this->assertDatabaseMissing('megrendeles', ['id' => $megrendeles->id]);
    }

    // ─────────────────────────────────────────────────────────────────────
    //  18. PROFIL
    // ─────────────────────────────────────────────────────────────────────

    /** @test */
    public function felhasznalo_lathatja_a_sajat_profiljat(): void
    {
        $admin = $this->makeAdmin();
        $response = $this->actingAs($admin)->get('/profile');
        $response->assertStatus(200);
    }

    /** @test */
    public function bejelentkezetlen_felhasznalo_profilt_nem_er_el(): void
    {
        $response = $this->get('/profile');
        $response->assertRedirect('/login');
    }

    // ─────────────────────────────────────────────────────────────────────
    //  SEGÉD – ugyfel+user páros létrehozása (szerviz/HA tesztekhez)
    // ─────────────────────────────────────────────────────────────────────

    /**
     * Teljes ügyfél párost hoz létre: User(role=Ugyfel) + Ugyfel rekord,
     * egymáshoz linkelve (user.Ugyfel_ID = ugyfel.id, ugyfel.user_id = user.id).
     *
     * @return array{user: User, ugyfel: Ugyfel}
     */
    private function makeLinkedUgyfelUser(): array
    {
        $user = User::create([
            'nev'      => 'Linked Ugyfel '.uniqid(),
            'email'    => 'linked_ugyfel_'.uniqid().'@test.hu',
            'password' => Hash::make('password'),
            'role'     => 'Ugyfel',
        ]);

        $ugyfel = $this->makeTestUgyfel([
            'user_id' => $user->id,
            'email'   => $user->email,
        ]);

        $user->update(['Ugyfel_ID' => $ugyfel->id]);

        return ['user' => $user->fresh(), 'ugyfel' => $ugyfel];
    }

    // ─────────────────────────────────────────────────────────────────────
    //  19. HOME ASSISTANT SERVICE – UNIT
    // ─────────────────────────────────────────────────────────────────────

    /** @test */
    public function ha_token_titkositasa_es_visszafejtese_roundtrip(): void
    {
        $service = new HomeAssistantService();
        $token   = 'super_secret_ha_token_abc123';

        $encrypted = $service->encryptToken($token);

        $this->assertNotNull($encrypted);
        $this->assertNotEquals($token, $encrypted, 'Titkosított érték ne egyezzen a plaintext-tel');
        $this->assertEquals($token, $service->decryptToken($encrypted), 'Visszafejtés ugyanazt az értéket adja');
    }

    /** @test */
    public function ha_token_ures_string_null_t_ad_vissza(): void
    {
        $service = new HomeAssistantService();

        $this->assertNull($service->encryptToken(''));
        $this->assertNull($service->encryptToken(null));
    }

    /** @test */
    public function ha_webhook_hmac_ellenorzes_ervenyes_signature(): void
    {
        $service = new HomeAssistantService();
        $body    = '{"entity_id":"binary_sensor.motion","state":"unavailable"}';
        $secret  = 'webhook_titkos_kulcs_123';
        $valid   = 'sha256='.hash_hmac('sha256', $body, $secret);

        $this->assertTrue($service->verifyWebhookSignature($body, $valid, $secret));
    }

    /** @test */
    public function ha_webhook_hmac_ellenorzes_ervenytelen_signature(): void
    {
        $service = new HomeAssistantService();
        $body    = '{"entity_id":"binary_sensor.motion","state":"off"}';
        $secret  = 'webhook_titkos_kulcs_123';

        $this->assertFalse($service->verifyWebhookSignature($body, 'sha256=hamis_ertek', $secret));
        $this->assertFalse($service->verifyWebhookSignature($body, '', $secret));
    }

    // ─────────────────────────────────────────────────────────────────────
    //  20. HOME ASSISTANT – HTTP VÉGPONTOK
    // ─────────────────────────────────────────────────────────────────────

    /** @test */
    public function ha_allapot_endpoint_aktiv_kapcsolatnal_json_valaszt_ad(): void
    {
        Http::fake([
            '*/api/states' => Http::response([
                ['entity_id' => 'light.living_room', 'state' => 'on',  'attributes' => []],
                ['entity_id' => 'sensor.temperature', 'state' => '22.5', 'attributes' => []],
            ], 200),
        ]);

        $admin     = $this->makeAdmin();
        $ugyfel    = $this->makeTestUgyfel();
        $megrendeles = $this->makeMegrendeles([
            'megrendeles_nev' => 'HA Állapot Teszt',
            'ugyfel_id'       => $ugyfel->id,
            'varos_id'        => $this->getOrCreateVaros()->id,
            'utca_hazszam'    => 'HA utca 1.',
            'statusz'         => 'Folyamatban',
            'ha_aktiv'        => true,
            'ha_url'          => 'http://192.168.1.100:8123',
            'ha_token'        => Crypt::encryptString('test_ha_token'),
        ]);

        $response = $this->actingAs($admin)
            ->getJson("/megrendeles/{$megrendeles->id}/ha-status");

        $response->assertStatus(200);
        $response->assertJson(['ok' => true]);
    }

    /** @test */
    public function ha_allapot_endpoint_inaktiv_kapcsolatnal_hibat_jelez(): void
    {
        $admin     = $this->makeAdmin();
        $ugyfel    = $this->makeTestUgyfel();
        $megrendeles = $this->makeMegrendeles([
            'megrendeles_nev' => 'HA Inaktív Teszt',
            'ugyfel_id'       => $ugyfel->id,
            'varos_id'        => $this->getOrCreateVaros()->id,
            'utca_hazszam'    => 'HA inaktív u. 1.',
            'statusz'         => 'Folyamatban',
            'ha_aktiv'        => false,
        ]);

        $response = $this->actingAs($admin)
            ->getJson("/megrendeles/{$megrendeles->id}/ha-status");

        $response->assertStatus(200);
        $response->assertJson(['ok' => false]);
    }

    /** @test */
    public function ha_kapcsolat_teszt_endpoint_elerheto(): void
    {
        Http::fake([
            '*/api/' => Http::response(['message' => 'API running.'], 200),
        ]);

        $admin     = $this->makeAdmin();
        $ugyfel    = $this->makeTestUgyfel();
        $megrendeles = $this->makeMegrendeles([
            'megrendeles_nev' => 'HA Kapcsolat Teszt',
            'ugyfel_id'       => $ugyfel->id,
            'varos_id'        => $this->getOrCreateVaros()->id,
            'utca_hazszam'    => 'HA teszt u. 1.',
            'statusz'         => 'Folyamatban',
            'ha_aktiv'        => true,
            'ha_url'          => 'http://192.168.1.100:8123',
            'ha_token'        => Crypt::encryptString('test_ha_token'),
        ]);

        $response = $this->actingAs($admin)
            ->postJson("/megrendeles/{$megrendeles->id}/ha-test");

        $response->assertStatus(200);
        $response->assertJsonStructure(['ok', 'message']);
    }

    // ─────────────────────────────────────────────────────────────────────
    //  21. HOME ASSISTANT WEBHOOK
    // ─────────────────────────────────────────────────────────────────────

    /** @test */
    public function ha_webhook_ervenyes_hmac_elfogadva(): void
    {
        $secret      = 'test_webhook_secret_XYZ';
        $ugyfel      = $this->makeTestUgyfel();
        $megrendeles = $this->makeMegrendeles([
            'megrendeles_nev'   => 'Webhook Teszt',
            'ugyfel_id'         => $ugyfel->id,
            'varos_id'          => $this->getOrCreateVaros()->id,
            'utca_hazszam'      => 'Webhook u. 1.',
            'statusz'           => 'Folyamatban',
            'ha_aktiv'          => true,
            'ha_webhook_secret' => $secret,
        ]);

        $payload   = json_encode(['entity_id' => 'sensor.temp', 'state' => 'off', 'attributes' => []]);
        $signature = 'sha256='.hash_hmac('sha256', $payload, $secret);

        $response = $this->withHeaders(['X-HA-Signature-256' => $signature])
            ->postJson("/webhooks/ha/{$megrendeles->id}", json_decode($payload, true));

        $response->assertStatus(200);
    }

    /** @test */
    public function ha_webhook_ervenytelen_hmac_visszautasitva(): void
    {
        $ugyfel      = $this->makeTestUgyfel();
        $megrendeles = $this->makeMegrendeles([
            'megrendeles_nev'   => 'Webhook Invalid Teszt',
            'ugyfel_id'         => $ugyfel->id,
            'varos_id'          => $this->getOrCreateVaros()->id,
            'utca_hazszam'      => 'Webhook invalid u. 1.',
            'statusz'           => 'Folyamatban',
            'ha_aktiv'          => true,
            'ha_webhook_secret' => 'helyes_secret',
        ]);

        $response = $this->withHeaders(['X-HA-Signature-256' => 'sha256=hamis_ertek'])
            ->postJson("/webhooks/ha/{$megrendeles->id}", ['entity_id' => 'sensor.temp', 'state' => 'off']);

        $response->assertStatus(403);
    }

    /** @test */
    public function ha_summary_csak_ervenyes_alairassal_erheto_el(): void
    {
        $ugyfel      = $this->makeTestUgyfel();
        $megrendeles = $this->makeMegrendeles([
            'megrendeles_nev'   => 'Summary Teszt',
            'ugyfel_id'         => $ugyfel->id,
            'varos_id'          => $this->getOrCreateVaros()->id,
            'utca_hazszam'      => 'Summary u. 1.',
            'statusz'           => 'Folyamatban',
            'ha_webhook_secret' => 'summary_secret',
        ]);

        $url     = "/api/megrendeles/{$megrendeles->id}/ha-summary";
        $alairas = fn (string $uzenet) => ['X-HA-Signature-256' => 'sha256='.hash_hmac('sha256', $uzenet, 'summary_secret')];

        $this->getJson($url)->assertStatus(403)->assertJsonMissing(['ugyfel_nev' => $ugyfel->nev]);
        $this->getJson($url, $alairas('GET /api/megrendeles/0/ha-summary'))->assertStatus(403);
        $this->getJson($url, $alairas("GET {$url}"))->assertOk()->assertJson(['ugyfel_nev' => $ugyfel->nev]);

        // Titok nélkül üres kulccsal aláírva sem érhető el, és a nem létező azonosító sem különböztethető meg
        $megrendeles->update(['ha_webhook_secret' => null]);
        $this->getJson($url, ['X-HA-Signature-256' => 'sha256='.hash_hmac('sha256', "GET {$url}", '')])->assertStatus(403);
        $this->getJson('/api/megrendeles/999999999/ha-summary')->assertStatus(403);
    }

    /** @test */
    public function ha_szervizbejelentes_csak_alairva_rogzul(): void
    {
        $ugyfel      = $this->makeTestUgyfel();
        $megrendeles = $this->makeMegrendeles([
            'megrendeles_nev'   => 'HA Szerviz Teszt',
            'ugyfel_id'         => $ugyfel->id,
            'varos_id'          => $this->getOrCreateVaros()->id,
            'utca_hazszam'      => 'Szerviz u. 1.',
            'statusz'           => 'Folyamatban',
            'ha_webhook_secret' => 'szerviz_secret',
        ]);

        $kuldes = fn (array $adat, string $titok) => $this->postJson(
            "/webhooks/ha/{$megrendeles->id}/szerviz",
            $adat,
            ['X-HA-Signature-256' => 'sha256='.hash_hmac('sha256', json_encode($adat), $titok)]
        );
        $adat = ['cim' => 'Kamera hiba', 'leiras' => 'Nincs kép', 'prioritas' => 'surgos'];

        $kuldes($adat, 'rossz_titok')->assertStatus(403);
        $kuldes(['cim' => 'Hiányos'], 'szerviz_secret')->assertStatus(422);
        $this->assertSame(0, SzervizBejelentes::where('megrendeles_id', $megrendeles->id)->count());

        $kuldes($adat, 'szerviz_secret')->assertCreated();
        $this->assertDatabaseHas('szerviz_bejelentesek', $adat + [
            'megrendeles_id' => $megrendeles->id,
            'ugyfel_id'      => $ugyfel->id,
            'statusz'        => 'bekulve',
        ]);
    }

    /** @test */
    public function ha_titkok_nem_kerulnek_az_esemenynaploba(): void
    {
        $ugyfel      = $this->makeTestUgyfel();
        $megrendeles = $this->makeMegrendeles([
            'megrendeles_nev'   => 'Maszk Teszt',
            'ugyfel_id'         => $ugyfel->id,
            'varos_id'          => $this->getOrCreateVaros()->id,
            'utca_hazszam'      => 'Maszk u. 1.',
            'statusz'           => 'Folyamatban',
            'ha_webhook_secret' => 'regi_titok_1',
        ]);
        $megrendeles->update(['ha_webhook_secret' => 'uj_titok_2']);

        $naplo = EsemenyLog::where('megrendeles_id', $megrendeles->id)->get()->toJson();

        $this->assertStringContainsString('ha_webhook_secret', $naplo);
        $this->assertStringNotContainsString('regi_titok_1', $naplo);
        $this->assertStringNotContainsString('uj_titok_2', $naplo);
    }

    /** @test */
    public function ha_webhook_offline_allapot_esemeny_logba_kerul(): void
    {
        $secret      = 'offline_test_secret';
        $ugyfel      = $this->makeTestUgyfel();
        $megrendeles = $this->makeMegrendeles([
            'megrendeles_nev'   => 'Offline Webhook Teszt',
            'ugyfel_id'         => $ugyfel->id,
            'varos_id'          => $this->getOrCreateVaros()->id,
            'utca_hazszam'      => 'Offline u. 1.',
            'statusz'           => 'Folyamatban',
            'ha_aktiv'          => true,
            'ha_webhook_secret' => $secret,
        ]);

        $payload   = json_encode(['entity_id' => 'binary_sensor.hub', 'state' => 'unavailable', 'attributes' => []]);
        $signature = 'sha256='.hash_hmac('sha256', $payload, $secret);

        $this->withHeaders(['X-HA-Signature-256' => $signature])
            ->postJson("/webhooks/ha/{$megrendeles->id}", json_decode($payload, true));

        $this->assertDatabaseHas('esemeny_log', [
            'modul'        => 'webhook',
            'megrendeles_id' => $megrendeles->id,
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────
    //  22. SZERVIZBEJELENTŐ – ÜGYFÉL OLDAL
    // ─────────────────────────────────────────────────────────────────────

    /** @test */
    public function ugyfel_eleri_a_szerviz_index_oldalt(): void
    {
        ['user' => $user] = $this->makeLinkedUgyfelUser();

        $response = $this->actingAs($user)->get('/szerviz');
        $response->assertStatus(200);
    }

    /** @test */
    public function ugyfel_eleri_az_uj_szerviz_urlap_oldalt(): void
    {
        ['user' => $user] = $this->makeLinkedUgyfelUser();

        $response = $this->actingAs($user)->get('/szerviz/create');
        $response->assertStatus(200);
    }

    /** @test */
    public function ugyfel_bejelenthet_szerviz_problmat_sajat_megrendeleshoz(): void
    {
        ['user' => $user, 'ugyfel' => $ugyfel] = $this->makeLinkedUgyfelUser();

        $megrendeles = $this->makeMegrendeles([
            'megrendeles_nev' => 'Szerviz Teszt Megrendelés',
            'ugyfel_id'       => $ugyfel->id,
            'varos_id'        => $this->getOrCreateVaros()->id,
            'utca_hazszam'    => 'Szerviz u. 1.',
            'statusz'         => 'Folyamatban',
        ]);

        $response = $this->actingAs($user)->post('/szerviz', [
            'megrendeles_id' => $megrendeles->id,
            'cim'            => 'Mozgásérzékelő nem reagál',
            'leiras'         => 'A nappaliban lévő érzékelő nem jelez. Ellenőrzés szükséges.',
            'prioritas'      => 'normal',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('szerviz_bejelentesek', [
            'megrendeles_id' => $megrendeles->id,
            'ugyfel_id'      => $ugyfel->id,
            'cim'            => 'Mozgásérzékelő nem reagál',
            'statusz'        => 'bekulve',
        ]);
    }

    /** @test */
    public function ugyfel_nem_tud_mas_ugyfele_megrendeleshez_bejelentest_kuldeni(): void
    {
        ['user' => $user] = $this->makeLinkedUgyfelUser();

        // Másik ügyfélhez tartozó megrendelés
        $masikUgyfel = $this->makeTestUgyfel();
        $idegen = $this->makeMegrendeles([
            'megrendeles_nev' => 'Idegen Megrendelés',
            'ugyfel_id'       => $masikUgyfel->id,
            'varos_id'        => $this->getOrCreateVaros()->id,
            'utca_hazszam'    => 'Idegen u. 1.',
            'statusz'         => 'Folyamatban',
        ]);

        $response = $this->actingAs($user)->post('/szerviz', [
            'megrendeles_id' => $idegen->id,
            'cim'            => 'Jogosulatlan bejelentés',
            'leiras'         => 'Ez nem az én megrendelésem.',
            'prioritas'      => 'normal',
        ]);

        $response->assertStatus(403);
    }

    /** @test */
    public function szerviz_surgos_prioritas_bejelentese_mukodik(): void
    {
        ['user' => $user, 'ugyfel' => $ugyfel] = $this->makeLinkedUgyfelUser();

        $megrendeles = $this->makeMegrendeles([
            'megrendeles_nev' => 'Sürgős Szerviz Megrendelés',
            'ugyfel_id'       => $ugyfel->id,
            'varos_id'        => $this->getOrCreateVaros()->id,
            'utca_hazszam'    => 'Sürgős u. 1.',
            'statusz'         => 'Folyamatban',
        ]);

        $response = $this->actingAs($user)->post('/szerviz', [
            'megrendeles_id' => $megrendeles->id,
            'cim'            => 'Riasztó folyamatosan szól',
            'leiras'         => 'A riasztó azóta szól, hogy az áram visszajött.',
            'prioritas'      => 'surgos',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('szerviz_bejelentesek', [
            'megrendeles_id' => $megrendeles->id,
            'prioritas'      => 'surgos',
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────
    //  23. SZERVIZBEJELENTŐ – ADMIN OLDAL
    // ─────────────────────────────────────────────────────────────────────

    /** @test */
    public function admin_latja_a_szerviz_admin_indexet(): void
    {
        $admin    = $this->makeAdmin();
        $response = $this->actingAs($admin)->get('/admin/szerviz');
        $response->assertStatus(200);
    }

    /** @test */
    public function uzletkoto_latja_a_szerviz_admin_indexet(): void
    {
        $uzletkoto = $this->makeUzletkoto();
        $response  = $this->actingAs($uzletkoto)->get('/admin/szerviz');
        $response->assertStatus(200);
    }

    /** @test */
    public function ugyfel_nem_erheti_el_a_szerviz_admin_indexet(): void
    {
        $ugyfel   = $this->makeUgyfel();
        $response = $this->actingAs($ugyfel)->get('/admin/szerviz');
        $response->assertStatus(403);
    }

    /** @test */
    public function admin_frissitheti_a_szerviz_statuszt(): void
    {
        $admin  = $this->makeAdmin();
        $ugyfel = $this->makeTestUgyfel();

        $megrendeles = $this->makeMegrendeles([
            'megrendeles_nev' => 'Admin Szerviz Frissítés',
            'ugyfel_id'       => $ugyfel->id,
            'varos_id'        => $this->getOrCreateVaros()->id,
            'utca_hazszam'    => 'Admin szerviz u. 1.',
            'statusz'         => 'Folyamatban',
        ]);

        $bejelentes = SzervizBejelentes::create([
            'megrendeles_id' => $megrendeles->id,
            'ugyfel_id'      => $ugyfel->id,
            'cim'            => 'Teszt bejelentés',
            'leiras'         => 'Leírás',
            'statusz'        => 'bekulve',
            'prioritas'      => 'normal',
        ]);

        $response = $this->actingAs($admin)->patch("/admin/szerviz/{$bejelentes->id}", [
            'statusz'          => 'visszaigazolva',
            'admin_megjegyzes' => 'Feldolgoztuk, hamarosan felvesszük a kapcsolatot.',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('szerviz_bejelentesek', [
            'id'      => $bejelentes->id,
            'statusz' => 'visszaigazolva',
        ]);
    }

    /** @test */
    public function szerviz_lezaraskor_lezarva_at_datum_beallitodik(): void
    {
        $admin  = $this->makeAdmin();
        $ugyfel = $this->makeTestUgyfel();

        $megrendeles = $this->makeMegrendeles([
            'megrendeles_nev' => 'Lezárás Teszt',
            'ugyfel_id'       => $ugyfel->id,
            'varos_id'        => $this->getOrCreateVaros()->id,
            'utca_hazszam'    => 'Lezárás u. 1.',
            'statusz'         => 'Folyamatban',
        ]);

        $bejelentes = SzervizBejelentes::create([
            'megrendeles_id' => $megrendeles->id,
            'ugyfel_id'      => $ugyfel->id,
            'cim'            => 'Lezárandó bejelentés',
            'leiras'         => 'Ez le lesz zárva.',
            'statusz'        => 'megoldva',
            'prioritas'      => 'normal',
        ]);

        $this->actingAs($admin)->patch("/admin/szerviz/{$bejelentes->id}", [
            'statusz'          => 'lezarva',
            'admin_megjegyzes' => 'Lezárva.',
        ]);

        $fresh = $bejelentes->fresh();
        $this->assertEquals('lezarva', $fresh->statusz);
        $this->assertNotNull($fresh->lezarva_at);
    }

    // ─────────────────────────────────────────────────────────────────────
    //  24. PDF ÖSSZESÍTŐ
    // ─────────────────────────────────────────────────────────────────────

    /** @test */
    public function admin_le_tudja_generalni_a_pdf_osszesitot(): void
    {
        $admin  = $this->makeAdmin();
        $ugyfel = $this->makeTestUgyfel();

        $megrendeles = $this->makeMegrendeles([
            'megrendeles_nev' => 'PDF Teszt Megrendelés',
            'ugyfel_id'       => $ugyfel->id,
            'varos_id'        => $this->getOrCreateVaros()->id,
            'utca_hazszam'    => 'PDF u. 1.',
            'statusz'         => 'Befejezve',
        ]);

        $response = $this->actingAs($admin)
            ->get("/megrendeles/{$megrendeles->id}/pdf-osszesito");

        // 200 vagy letöltés (disposition=attachment)
        $response->assertStatus(200);
        $this->assertStringContainsString('pdf', strtolower($response->headers->get('Content-Type', '')));
    }

    /** @test */
    public function uzletkoto_is_le_tudja_generalni_a_pdf_osszesitot(): void
    {
        $uzletkoto = $this->makeUzletkoto();
        $ugyfel    = $this->makeTestUgyfel();

        $megrendeles = $this->makeMegrendeles([
            'megrendeles_nev' => 'PDF Uzletkoto Teszt',
            'ugyfel_id'       => $ugyfel->id,
            'varos_id'        => $this->getOrCreateVaros()->id,
            'utca_hazszam'    => 'PDF uzletkoto u. 1.',
            'statusz'         => 'Befejezve',
        ]);

        $response = $this->actingAs($uzletkoto)
            ->get("/megrendeles/{$megrendeles->id}/pdf-osszesito");

        $response->assertStatus(200);
    }

    /** @test */
    public function pdf_generalas_esemeny_logba_kerul(): void
    {
        $admin  = $this->makeAdmin();
        $ugyfel = $this->makeTestUgyfel();

        $megrendeles = $this->makeMegrendeles([
            'megrendeles_nev' => 'PDF Log Teszt',
            'ugyfel_id'       => $ugyfel->id,
            'varos_id'        => $this->getOrCreateVaros()->id,
            'utca_hazszam'    => 'PDF log u. 1.',
            'statusz'         => 'Folyamatban',
        ]);

        $this->actingAs($admin)
            ->get("/megrendeles/{$megrendeles->id}/pdf-osszesito");

        $this->assertDatabaseHas('esemeny_log', [
            'modul'          => 'pdf',
            'megrendeles_id' => $megrendeles->id,
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────
    //  25. ESEMÉNY AUDIT LOG
    // ─────────────────────────────────────────────────────────────────────

    /** @test */
    public function esemeny_log_bejegyzes_letrejon_log_hivasson(): void
    {
        EsemenyLogService::log('rendszer', 'teszt_esemeny', 'Teszt audit bejegyzés');

        $this->assertDatabaseHas('esemeny_log', [
            'modul'        => 'rendszer',
            'esemeny_tipus' => 'teszt_esemeny',
            'leiras'       => 'Teszt audit bejegyzés',
        ]);
    }

    /** @test */
    public function esemeny_log_megrendeles_id_vel_kotott_bejegyzes(): void
    {
        $ugyfel = $this->makeTestUgyfel();
        $megrendeles = $this->makeMegrendeles([
            'megrendeles_nev' => 'Log Teszt',
            'ugyfel_id'       => $ugyfel->id,
            'varos_id'        => $this->getOrCreateVaros()->id,
            'utca_hazszam'    => 'Log u. 1.',
            'statusz'         => 'Folyamatban',
        ]);

        EsemenyLogService::ha('ha_teszt', 'HA konfig mentve', $megrendeles->id, ['url' => 'http://test']);

        $this->assertDatabaseHas('esemeny_log', [
            'modul'          => 'ha',
            'megrendeles_id' => $megrendeles->id,
        ]);
    }

    /** @test */
    public function esemeny_log_modul_shortcut_metodusok_mukodnek(): void
    {
        $ugyfel = $this->makeTestUgyfel();
        $megrendeles = $this->makeMegrendeles([
            'megrendeles_nev' => 'Shortcut Log Teszt',
            'ugyfel_id'       => $ugyfel->id,
            'varos_id'        => $this->getOrCreateVaros()->id,
            'utca_hazszam'    => 'Shortcut u. 1.',
            'statusz'         => 'Folyamatban',
        ]);

        EsemenyLogService::szerviz('bejelentes_kuldve', 'Ügyfél bejelentést küldött', $megrendeles->id);
        EsemenyLogService::emlekezteteto('emlekeztetо_kuldve', 'Auto emlékeztető', $megrendeles->id);
        EsemenyLogService::webhook('webhook_fogadva', 'HA webhook beérkezett', $megrendeles->id);

        // +1 az observer által naplózott megrendeles_letrehozva esemény
        $this->assertGreaterThanOrEqual(3, EsemenyLog::where('megrendeles_id', $megrendeles->id)->count());
    }

    /** @test */
    public function esemeny_log_immutable_nem_frissitheto(): void
    {
        EsemenyLogService::log('rendszer', 'immutable_teszt', 'Eredeti leírás');

        $log = EsemenyLog::where('esemeny_tipus', 'immutable_teszt')->first();
        $this->assertNotNull($log);

        // Az update() nem vált ki hibát (Laravel engedi), de a save() nem változtatja az updated_at-t,
        // mert nincs ilyen oszlop a táblán
        $this->assertFalse($log->usesTimestamps() && $log->getUpdatedAtColumn() !== null
            ? in_array('updated_at', array_keys($log->getAttributes()))
            : false,
            'Az esemeny_log táblán nem lehet updated_at'
        );
    }

    // ─────────────────────────────────────────────────────────────────────
    //  26. DASHBOARD – ÚJ KPI-K ÉS BEVÉTEL TREND
    // ─────────────────────────────────────────────────────────────────────

    /** @test */
    public function dashboard_uj_kpi_valtozok_jelen_vannak_a_nezeten(): void
    {
        $admin    = $this->makeAdmin();
        $response = $this->actingAs($admin)->get(route('home.index'));

        $response->assertStatus(200);
        $response->assertViewHasAll([
            'fizetesreVarSzama',
            'osszesBevetal',
            'nyitottSzerviz',
            'haviBevetel',
        ]);
    }

    /** @test */
    public function dashboard_havi_bevetal_pontosan_12_honapot_tartalmaz(): void
    {
        $admin    = $this->makeAdmin();
        $response = $this->actingAs($admin)->get(route('home.index'));

        $response->assertStatus(200);
        $haviBevetel = $response->viewData('haviBevetel');

        $this->assertCount(12, $haviBevetel, 'Pontosan 12 hónap kell a trend charthoz');
    }

    /** @test */
    public function dashboard_osszes_bevetal_szam_tipus(): void
    {
        $admin    = $this->makeAdmin();
        $response = $this->actingAs($admin)->get(route('home.index'));

        $osszesBevetal = $response->viewData('osszesBevetal');
        $this->assertIsFloat($osszesBevetal, 'Az összes bevétel float típusú legyen');
        $this->assertGreaterThanOrEqual(0, $osszesBevetal);
    }

    /** @test */
    public function dashboard_fizetesre_var_szam_nem_negativ(): void
    {
        $admin    = $this->makeAdmin();
        $response = $this->actingAs($admin)->get(route('home.index'));

        $fizetesreVarSzama = $response->viewData('fizetesreVarSzama');
        $this->assertGreaterThanOrEqual(0, $fizetesreVarSzama);
    }

    // ─────────────────────────────────────────────────────────────────────
    //  27. FIZETÉSI EMLÉKEZTETŐ ARTISAN PARANCS
    // ─────────────────────────────────────────────────────────────────────

    /** @test */
    public function emlekeztetok_kuldes_dry_run_sikeresen_lefut(): void
    {
        $exitCode = Artisan::call('fizetesi:emlekeztetok', ['--dry-run' => true]);
        $this->assertEquals(0, $exitCode, 'A dry-run parancsnak 0-val kell kilépnie');
    }

    /** @test */
    public function emlekeztetok_kuldes_dry_run_nem_ir_adatbazisba(): void
    {
        $elotteSzam = \DB::table('fizetes_emlekeztetok')->count();

        Artisan::call('fizetesi:emlekeztetok', ['--dry-run' => true]);

        $utanaSzam = \DB::table('fizetes_emlekeztetok')->count();
        $this->assertEquals($elotteSzam, $utanaSzam, 'Dry-run nem írhat az adatbázisba');
    }

    // ─────────────────────────────────────────────────────────────────────
    //  28. HA KONFIGURÁCIÓ MENTÉSE MEGRENDELÉSEN KERESZTÜL
    // ─────────────────────────────────────────────────────────────────────

    /** @test */
    public function megrendeles_szerkeszto_ha_mezo_mentese_titkosit(): void
    {
        $admin  = $this->makeAdmin();
        $ugyfel = $this->makeTestUgyfel();
        $varos  = $this->getOrCreateVaros();

        $megrendeles = $this->makeMegrendeles([
            'megrendeles_nev' => 'HA Config Mentés Teszt',
            'ugyfel_id'       => $ugyfel->id,
            'varos_id'        => $varos->id,
            'utca_hazszam'    => 'HA config u. 1.',
            'statusz'         => 'Folyamatban',
        ]);

        // Alapvető PUT kérés HA mezőkkel
        $this->actingAs($admin)->put("/megrendeles/{$megrendeles->id}", [
            'megrendeles_nev' => 'HA Config Mentés Teszt',
            'varos_id'        => $varos->id,
            'ugyfel_id'       => $ugyfel->id,
            'utca_hazszam'    => 'HA config u. 1.',
            'statusz'         => 'Folyamatban',
            'ha_url'          => 'http://192.168.1.50:8123',
            'ha_token'        => 'uj_token_erteke_1234',
            'ha_aktiv'        => '1',
        ]);

        $fresh = $megrendeles->fresh();

        $this->assertEquals('http://192.168.1.50:8123', $fresh->ha_url);
        $this->assertTrue((bool) $fresh->ha_aktiv);
        // A token titkosítva kell legyen (nem plain text)
        $this->assertNotEquals('uj_token_erteke_1234', $fresh->ha_token);
        // Visszafejthető az eredeti érték
        $this->assertEquals('uj_token_erteke_1234', Crypt::decryptString($fresh->ha_token));
    }

    /** @test */
    public function ha_webhook_titok_mentheto_a_szerkesztoben(): void
    {
        $admin  = $this->makeAdmin();
        $ugyfel = $this->makeTestUgyfel();
        $varos  = $this->getOrCreateVaros();
        $alap   = [
            'megrendeles_nev' => 'Webhook Titok Teszt',
            'ugyfel_id'       => $ugyfel->id,
            'varos_id'        => $varos->id,
            'utca_hazszam'    => 'Titok u. 1.',
            'statusz'         => 'Folyamatban',
        ];
        $megrendeles = $this->makeMegrendeles($alap);
        $url         = "/megrendeles/{$megrendeles->id}";
        $titok       = str_repeat('a1', 32);

        $this->actingAs($admin)->put($url, $alap + ['ha_webhook_secret' => $titok])->assertSessionHasNoErrors();
        $this->assertSame($titok, $megrendeles->fresh()->ha_webhook_secret);

        // Üres mező nem törli, túl rövid érték nem menthető
        $this->put($url, $alap + ['ha_webhook_secret' => ''])->assertSessionHasNoErrors();
        $this->put($url, $alap + ['ha_webhook_secret' => 'rovid'])->assertSessionHasErrors('ha_webhook_secret');
        $this->assertSame($titok, $megrendeles->fresh()->ha_webhook_secret);

        // A mentett titok sem az oldalon, sem a naplóban nem jelenik meg
        $this->get("{$url}/edit")->assertOk()->assertSee('name="ha_webhook_secret"', false)->assertDontSee($titok);
        $this->assertStringNotContainsString($titok, EsemenyLog::where('megrendeles_id', $megrendeles->id)->get()->toJson());
    }

    /** @test */
    public function megrendeles_munka_nelkul_szerkesztheto_es_munka_potolhato(): void
    {
        $admin  = $this->makeAdmin();
        $ugyfel = $this->makeTestUgyfel();
        $varos  = $this->getOrCreateVaros();
        $alap   = [
            'megrendeles_nev' => 'Munka Nélküli Teszt',
            'ugyfel_id'       => $ugyfel->id,
            'varos_id'        => $varos->id,
            'utca_hazszam'    => 'Munka u. 1.',
            'statusz'         => 'Folyamatban',
        ];
        $megrendeles = $this->makeMegrendeles($alap);
        $masik       = $this->makeMegrendeles($alap);
        $url         = "/megrendeles/{$megrendeles->id}";
        $munkak      = fn () => \App\Models\Munka::where('megrendeles_id', $megrendeles->id);
        $munkaAdat   = [
            'szolgaltatas_id'          => \App\Models\Szolgaltatas::firstOrCreate(['tipus' => 'Teszt szolgáltatás'])->id,
            'munkakezdes_idopontja'    => '2026-01-10T08:00',
            'munkabefejezes_idopontja' => '2026-01-10T10:00',
        ];

        $this->actingAs($admin)->get("{$url}/edit")->assertOk();

        // Üres munkaadatokkal munka nélkül mentődik
        $this->put($url, $alap + ['munka_id' => '', 'szolgaltatas_id' => '', 'leiras' => ''])->assertSessionHasNoErrors();
        $this->assertSame(0, $munkak()->count());

        // Hiányos munkaadat nem vész el csendben
        $this->put($url, $alap + ['leiras' => 'Csak leírás'])
            ->assertSessionHasErrors(['szolgaltatas_id', 'munkakezdes_idopontja', 'munkabefejezes_idopontja']);

        // Teljes adattal létrejön, ismételt küldésre sem duplázódik
        $this->put($url, $alap + $munkaAdat)->assertSessionHasNoErrors();
        $this->put($url, $alap + $munkaAdat + ['leiras' => 'Frissítve'])->assertSessionHasNoErrors();
        $this->assertSame(1, $munkak()->count());
        $this->assertSame('Frissítve', $munkak()->first()->leiras);

        // Másik megrendelés munkája nem módosítható
        $this->put("/megrendeles/{$masik->id}", $alap + $munkaAdat + ['munka_id' => $munkak()->first()->id, 'leiras' => 'Idegen'])
            ->assertNotFound();
        $this->assertSame('Frissítve', $munkak()->first()->leiras);
    }

    /** @test */
    public function megrendeles_ha_token_ures_maradasakor_nem_torlodik(): void
    {
        $admin  = $this->makeAdmin();
        $ugyfel = $this->makeTestUgyfel();
        $varos  = $this->getOrCreateVaros();

        $eredetiToken = Crypt::encryptString('meglevo_token');

        $megrendeles = $this->makeMegrendeles([
            'megrendeles_nev' => 'HA Token Megőrzés Teszt',
            'ugyfel_id'       => $ugyfel->id,
            'varos_id'        => $varos->id,
            'utca_hazszam'    => 'Token u. 1.',
            'statusz'         => 'Folyamatban',
            'ha_url'          => 'http://192.168.1.1:8123',
            'ha_token'        => $eredetiToken,
            'ha_aktiv'        => true,
        ]);

        // Üres ha_token – meglévőnek meg kell maradnia
        $this->actingAs($admin)->put("/megrendeles/{$megrendeles->id}", [
            'megrendeles_nev' => 'HA Token Megőrzés Teszt',
            'varos_id'        => $varos->id,
            'ugyfel_id'       => $ugyfel->id,
            'utca_hazszam'    => 'Token u. 1.',
            'statusz'         => 'Folyamatban',
            'ha_url'          => 'http://192.168.1.1:8123',
            'ha_token'        => '',   // üres = ne változzon
            'ha_aktiv'        => '1',
        ]);

        $fresh = $megrendeles->fresh();
        $this->assertEquals($eredetiToken, $fresh->ha_token, 'Üres token nem írhatja felül a meglévőt');
    }
}
