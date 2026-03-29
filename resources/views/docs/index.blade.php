@extends('ujlayout')

@section('content')
@include('breadcrumbs')

<style>
.docs-wrap { max-width: 900px; margin: 0 auto; }
.docs-hero {
    background: linear-gradient(135deg, #1e293b 0%, #0f172a 100%);
    border-radius: 14px; padding: 28px 32px; margin-bottom: 28px;
    display: flex; align-items: center; gap: 20px;
    border: 1px solid rgba(201,169,122,0.25);
}
.docs-hero-icon {
    width: 56px; height: 56px; border-radius: 12px;
    background: linear-gradient(135deg,#c9a97a,#8c6a3a);
    display: flex; align-items: center; justify-content: center;
    font-size: 24px; color: #fff; flex-shrink: 0;
}
.docs-hero h1 { font-size: 20px; font-weight: 800; color: #fff; margin: 0 0 4px; }
.docs-hero p  { font-size: 12px; color: rgba(255,255,255,0.5); margin: 0; }

.docs-toc {
    background: #fff; border-radius: 12px; border: 1px solid #e8edf2;
    padding: 20px 24px; margin-bottom: 24px;
}
.docs-toc-title { font-size: 11px; font-weight: 700; text-transform: uppercase;
    letter-spacing: 1.5px; color: #94a3b8; margin-bottom: 12px; }
.docs-toc ol { margin: 0; padding-left: 18px; }
.docs-toc li { margin-bottom: 5px; }
.docs-toc a { font-size: 13px; color: #c9a97a; text-decoration: none; font-weight: 500; }
.docs-toc a:hover { color: #8c6a3a; text-decoration: underline; }

.docs-section {
    background: #fff; border-radius: 12px; border: 1px solid #e8edf2;
    padding: 28px 32px; margin-bottom: 18px;
    box-shadow: 0 1px 4px rgba(0,0,0,0.04);
}
.docs-section h2 {
    font-size: 16px; font-weight: 700; color: #1e293b;
    margin: 0 0 16px; padding-bottom: 12px;
    border-bottom: 2px solid #f1f5f9;
    display: flex; align-items: center; gap: 10px;
}
.docs-section h2 i { color: #c9a97a; font-size: 14px; }
.docs-section h3 { font-size: 13px; font-weight: 700; color: #334155; margin: 18px 0 8px; }
.docs-section p, .docs-section li {
    font-size: 13px; color: #475569; line-height: 1.7; margin-bottom: 6px;
}
.docs-section ul, .docs-section ol { padding-left: 18px; }
.docs-section table { width: 100%; border-collapse: collapse; font-size: 12px; margin-top: 10px; }
.docs-section th {
    background: #f8fafc; font-weight: 600; color: #64748b;
    padding: 8px 12px; text-align: left; border-bottom: 1px solid #e2e8f0;
    text-transform: uppercase; font-size: 10px; letter-spacing: 0.5px;
}
.docs-section td { padding: 8px 12px; border-bottom: 1px solid #f1f5f9; color: #334155; }
.docs-section tr:last-child td { border-bottom: none; }

.badge-role {
    display: inline-block; font-size: 10px; font-weight: 700;
    padding: 2px 8px; border-radius: 4px;
}
.badge-role.admin  { background: rgba(239,68,68,0.1);  color: #dc2626; }
.badge-role.uzlet  { background: rgba(59,130,246,0.1); color: #2563eb; }
.badge-role.ugyfel { background: rgba(34,197,94,0.1);  color: #16a34a; }

.docs-callout {
    border-radius: 8px; padding: 12px 16px; margin: 14px 0;
    display: flex; gap: 10px; align-items: flex-start; font-size: 12px;
}
.docs-callout.info  { background: #eff6ff; border: 1px solid #bfdbfe; color: #1d4ed8; }
.docs-callout.warn  { background: #fffbeb; border: 1px solid #fde68a; color: #92400e; }
.docs-callout.green { background: #f0fdf4; border: 1px solid #bbf7d0; color: #166534; }
.docs-callout i { margin-top: 1px; flex-shrink: 0; }

.docs-flow {
    display: flex; gap: 0; align-items: center; flex-wrap: wrap;
    margin: 12px 0; font-size: 12px;
}
.docs-flow-step {
    background: #f8fafc; border: 1px solid #e2e8f0;
    border-radius: 7px; padding: 7px 14px; font-weight: 600; color: #334155;
}
.docs-flow-arrow { color: #c9a97a; font-size: 14px; margin: 0 8px; }

.docs-meta {
    font-size: 11px; color: #94a3b8; text-align: right;
    padding-top: 20px; border-top: 1px solid #f1f5f9; margin-top: 10px;
}
</style>

<div class="docs-wrap">

{{-- Hero --}}
<div class="docs-hero">
    <div class="docs-hero-icon"><i class="fas fa-book"></i></div>
    <div>
        <h1>TRITON SECURITY — Rendszer Dokumentáció</h1>
        <p>Belső adminisztrátori kézikönyv · Csak admin jogosultsággal megtekinthető · Utoljára frissítve: 2026. március</p>
    </div>
</div>

{{-- Tartalomjegyzék --}}
<div class="docs-toc">
    <div class="docs-toc-title">Tartalomjegyzék</div>
    <ol>
        <li><a href="#vallalkozas">Vállalkozás és rendszer áttekintése</a></li>
        <li><a href="#architektura">Technikai architektúra</a></li>
        <li><a href="#szerepkorok">Szerepkörök és jogosultságok</a></li>
        <li><a href="#modulok">Modulok részletes leírása</a></li>
        <li><a href="#szamlazas">Számlázási és fizetési folyamat</a></li>
        <li><a href="#homeassistant">Home Assistant integráció</a></li>
        <li><a href="#adatbazis">Adatbázis struktúra</a></li>
        <li><a href="#fejlesztes">Fejlesztési irányok</a></li>
    </ol>
</div>

{{-- 1. Vállalkozás --}}
<div class="docs-section" id="vallalkozas">
    <h2><i class="fas fa-shield-alt"></i> 1. Vállalkozás és rendszer áttekintése</h2>

    <p><strong>TRITON SECURITY</strong> egy okoseszközökre specializálódott IoT kiépítési és automatizációs vállalkozás. Fő tevékenységi köre: intelligens otthon- és épületautomatizációs rendszerek tervezése, telepítése és karbantartása.</p>

    <h3>Mit telepítünk?</h3>
    <ul>
        <li>Intelligens riasztó- és biztonsági rendszerek</li>
        <li>Okos világítás- és fűtésvezérlés</li>
        <li>IP kamera hálózatok és NVR rendszerek</li>
        <li>Hozzáférés-vezérlés (okoszárak, kaputelefonok)</li>
        <li>Érzékelő hálózatok (mozgás, hőmérséklet, páratartalom, füst)</li>
        <li>Energiamonitoring rendszerek</li>
        <li>Központi vezérlés: Home Assistant alapú hub</li>
    </ul>

    <h3>A webalkalmazás célja</h3>
    <p>Ez a Laravel-alapú rendszer a vállalkozás belső CRM és számlázási platformja. Kezeli az ügyfeleket, megrendeléseket, szerelők munkáit, felhasznált anyagokat, és a teljes számlázási-fizetési folyamatot. <strong>Nem maga az IoT vezérlőfelület</strong> — a telepített rendszerek kezeléséhez Home Assistant szolgál (lásd 6. fejezet).</p>

    <div class="docs-callout info">
        <i class="fas fa-info-circle"></i>
        <span>URL: <strong>http://127.0.0.1:8000</strong> · Stack: Laravel 10 + PHP 8.2 + MySQL + XAMPP</span>
    </div>
</div>

{{-- 2. Architektúra --}}
<div class="docs-section" id="architektura">
    <h2><i class="fas fa-sitemap"></i> 2. Technikai architektúra</h2>

    <table>
        <thead><tr><th>Réteg</th><th>Technológia</th><th>Megjegyzés</th></tr></thead>
        <tbody>
            <tr><td>Backend</td><td>Laravel 10 (PHP 8.2)</td><td>MVC, Eloquent ORM, Policy-alapú jogosultság</td></tr>
            <tr><td>Adatbázis</td><td>MySQL (XAMPP)</td><td>Foreign key-ek, soft delete, ENUM státuszok</td></tr>
            <tr><td>Frontend</td><td>Blade + CSS + JS (vanilla)</td><td>Nincs npm build – direct asset pipeline</td></tr>
            <tr><td>Email</td><td>Laravel Mail (SMTP)</td><td>SzamlaKiallitasMail + értesítők</td></tr>
            <tr><td>Fizetés</td><td>Stripe Checkout</td><td>Webhook + success URL dupla-védelem</td></tr>
            <tr><td>Számlázás</td><td>Billingo API + saját PDF</td><td>Automatikus kiállítás fizetés után</td></tr>
            <tr><td>Audit</td><td>fizetes_audit_log tábla</td><td>Minden státuszváltozás + email küldés logolva</td></tr>
        </tbody>
    </table>

    <h3>Fájlstruktúra (főbb helyek)</h3>
    <ul>
        <li><code>app/Http/Controllers/</code> – üzleti logika</li>
        <li><code>app/Models/</code> – Eloquent modellek, kapcsolatok, accessorok</li>
        <li><code>app/Services/</code> – BillingoService, StripeService, SzamlaService, SajatSzamlaService</li>
        <li><code>resources/views/</code> – Blade sablonok (ujLayout.blade.php a fő layout)</li>
        <li><code>public/css/ + public/style.css</code> – design system</li>
        <li><code>database/migrations/</code> – minden táblastruktúra verziókövetéssel</li>
    </ul>
</div>

{{-- 3. Szerepkörök --}}
<div class="docs-section" id="szerepkorok">
    <h2><i class="fas fa-users-cog"></i> 3. Szerepkörök és jogosultságok</h2>

    <table>
        <thead><tr><th>Szerepkör</th><th>Hozzáférés</th><th>Policy neve</th></tr></thead>
        <tbody>
            <tr>
                <td><span class="badge-role admin">Admin</span></td>
                <td>Minden modul: ügyfelek, megrendelések, számlák, fizetések, szerelők, anyagok, felhasználók, cégadatok, beállítások, dokumentáció</td>
                <td><code>access-admin</code></td>
            </tr>
            <tr>
                <td><span class="badge-role uzlet">Uzletkötő</span></td>
                <td>Ügyfelek, megrendelések, számlák, fizetések, emlékeztetők (olvasás + szerkesztés) – felhasználókat és rendszerbeállításokat nem lát</td>
                <td><code>access-admin-or-uzletkoto</code></td>
            </tr>
            <tr>
                <td><span class="badge-role ugyfel">Ügyfél</span></td>
                <td>Csak saját megrendelések és számlák megtekintése, online fizetés indítása</td>
                <td><code>access-ugyfel</code></td>
            </tr>
        </tbody>
    </table>

    <div class="docs-callout warn">
        <i class="fas fa-exclamation-triangle"></i>
        <span>Új felhasználó létrehozásakor az <code>Ugyfel_ID</code> mezőt kötelező kitölteni, ha az ügyfél online be tud majd lépni. Enélkül a fizetési és számlamegtekintő funkciók nem működnek.</span>
    </div>
</div>

{{-- 4. Modulok --}}
<div class="docs-section" id="modulok">
    <h2><i class="fas fa-cubes"></i> 4. Modulok részletes leírása</h2>

    <h3>Ügyfelek</h3>
    <p>Természetes vagy jogi személyek, akiknek rendszert telepítünk. Tárolt adatok: Név, Email, Telefonszám, Számlázási adatok, Város, Adószám. Egy ügyfélhez több megrendelés tartozhat.</p>

    <h3>Megrendelések</h3>
    <p>Egy telepítési projekt. Státuszai: <strong>Folyamatban → Számlára vár → Fizetésre vár → Befejezve</strong>. A státusz automatikusan frissül a számlák állapota alapján (<code>frissitStatusz()</code>). Egy megrendeléshez munkák, felhasznált anyagok és számlák tartoznak.</p>

    <h3>Munkák (Munka model)</h3>
    <p>Egy megrendelésen belül egy szerelő által elvégzett tevékenység. Tartalmazza a szolgáltatás típusát, leírást, kezdés és befejezés időpontját.</p>

    <h3>Szerelők</h3>
    <p>A telepítést végző technikusok nyilvántartása. Neve, telefonszáma és aláírt képe tárolódik.</p>

    <h3>Anyagok</h3>
    <p>Felhasznált IoT eszközök és anyagok katalógusa (pl. mozgásérzékelő, Zigbee hub, kábel). Mértékegységgel együtt tárolva.</p>

    <h3>Felhasználók</h3>
    <p>A rendszerbe belépő személyek (admin, üzletkötő, ügyfél). Kapcsolódnak egy Ugyfel rekordhoz (ha ügyfél szerepkörű).</p>
</div>

{{-- 5. Számlázás --}}
<div class="docs-section" id="szamlazas">
    <h2><i class="fas fa-file-invoice-dollar"></i> 5. Számlázási és fizetési folyamat</h2>

    <h3>Normál folyamat (díjbekérővel)</h3>
    <div class="docs-flow">
        <div class="docs-flow-step">Megrendelés létrehozva</div>
        <span class="docs-flow-arrow">→</span>
        <div class="docs-flow-step">Díjbekérő kiállítva</div>
        <span class="docs-flow-arrow">→</span>
        <div class="docs-flow-step">Ügyfél fizet (Stripe / átutalás)</div>
        <span class="docs-flow-arrow">→</span>
        <div class="docs-flow-step">Végleges számla auto-generálva</div>
        <span class="docs-flow-arrow">→</span>
        <div class="docs-flow-step">Billingo kiállítás (ha API konfigurált)</div>
        <span class="docs-flow-arrow">→</span>
        <div class="docs-flow-step">Email értesítő az ügyfélnek</div>
    </div>

    <h3>Státuszok (szamlak tábla)</h3>
    <table>
        <thead><tr><th>Státusz</th><th>Jelentés</th></tr></thead>
        <tbody>
            <tr><td><code>fuggoben</code></td><td>Kiállítva, fizetetlenül vár</td></tr>
            <tr><td><code>fizetve</code></td><td>Beérkezett a fizetés, lezárt</td></tr>
            <tr><td><code>kesedelmes</code></td><td>Határidő lejárt, még nem fizetve</td></tr>
            <tr><td><code>stornozva</code></td><td>Érvénytelen, stornó számla kiállítva</td></tr>
        </tbody>
    </table>

    <h3>Fizetési módok</h3>
    <ul>
        <li><strong>Stripe</strong> – online bankkártyás fizetés. A Stripe webhook + success URL dupla védelemmel gondoskodik az idempotens feldolgozásról.</li>
        <li><strong>Banki átutalás</strong> – az ügyfél bejelenti a közleményt, admin jóváhagyja manuálisan.</li>
        <li><strong>Készpénz</strong> – admin manuálisan jelöli fizettnek.</li>
    </ul>

    <div class="docs-callout green">
        <i class="fas fa-check-circle"></i>
        <span>Minden fizetési esemény, státuszváltozás és email küldés naplózásra kerül a <code>fizetes_audit_log</code> táblában – a teljes tranzakciós előzmény visszakereshető.</span>
    </div>
</div>

{{-- 6. Home Assistant --}}
<div class="docs-section" id="homeassistant">
    <h2><i class="fas fa-home"></i> 6. Home Assistant integráció</h2>

    <p>A jelenleg telepített rendszereket a TRITON SECURITY <strong>Home Assistant</strong> alapú hubokra építi. A HA egy nyílt forráskódú, helyi futású okosotthon-platform, amely MQTT, Zigbee, Z-Wave, és REST API-n keresztül vezérli az eszközöket.</p>

    <div class="docs-callout info">
        <i class="fas fa-info-circle"></i>
        <span>Ez a webalkalmazás jelenleg <strong>üzleti CRM/számlázó rendszer</strong>. A HA integráció a jövőbeli fejlesztési ütemterv része — az összekötés irányai:</span>
    </div>

    <h3>Tervezett integrációs pontok</h3>

    <table>
        <thead><tr><th>Funkció</th><th>Megvalósítás</th><th>Prioritás</th></tr></thead>
        <tbody>
            <tr>
                <td>Ügyfél HA instance tárolása</td>
                <td>Megrendelés rekordhoz <code>ha_url</code> és <code>ha_token</code> mező hozzáadása (migrációval)</td>
                <td>Magas</td>
            </tr>
            <tr>
                <td>Rendszer állapot-lekérdezés</td>
                <td>HA REST API: <code>GET /api/states</code> – az adminfelületen eszközállapot panel</td>
                <td>Közepes</td>
            </tr>
            <tr>
                <td>Automatikus telepítési riport</td>
                <td>Megrendelés lezárásakor HA webhook meghívása → automatizáció indítása</td>
                <td>Közepes</td>
            </tr>
            <tr>
                <td>Szerviz riasztás</td>
                <td>HA → webhook → Laravel → admin értesítés, ha ügyfél rendszere offline</td>
                <td>Magas</td>
            </tr>
            <tr>
                <td>Energiafogyasztás riporting</td>
                <td>HA energy API adatok lekérése, összesítés és PDF export az ügyfélnek</td>
                <td>Alacsony</td>
            </tr>
        </tbody>
    </table>

    <h3>HA REST API alapok</h3>
    <ul>
        <li>Alap URL: <code>http://&lt;ha-ip&gt;:8123/api/</code></li>
        <li>Autentikáció: <code>Authorization: Bearer &lt;long-lived-token&gt;</code></li>
        <li>Állapot lekérés: <code>GET /api/states/&lt;entity_id&gt;</code></li>
        <li>Szolgáltatás hívás: <code>POST /api/services/&lt;domain&gt;/&lt;service&gt;</code></li>
        <li>Webhook: <code>POST /api/webhook/&lt;webhook_id&gt;</code></li>
    </ul>

    <div class="docs-callout warn">
        <i class="fas fa-exclamation-triangle"></i>
        <span>A HA long-lived tokeneket soha ne tárold plain textben az adatbázisban. Titkosítva kell tárolni (Laravel <code>encrypt()</code> / <code>decrypt()</code>), vagy külső secret manager használandó.</span>
    </div>

    <h3>MQTT integráció (alternatíva)</h3>
    <p>Ha a HA MQTT Broker-rel van konfigurálva, a Laravel alkalmazásból közvetlenül is lehet üzeneteket küldeni a <code>php-mqtt/client</code> csomaggal. Például megrendelés befejezésekor automatikus "Rendszer aktiválva" MQTT üzenet küldhető az ügyfél hub-jára.</p>
</div>

{{-- 7. Adatbázis --}}
<div class="docs-section" id="adatbazis">
    <h2><i class="fas fa-database"></i> 7. Adatbázis struktúra</h2>

    <table>
        <thead><tr><th>Tábla</th><th>Leírás</th><th>Kulcsmezők</th></tr></thead>
        <tbody>
            <tr><td><code>ugyfel</code></td><td>Ügyféladatok</td><td>Ugyfel_ID, Nev, Email, Adoszam</td></tr>
            <tr><td><code>megrendeles</code></td><td>Telepítési projektek</td><td>id, ugyfel_id, statusz, pdf_eleresi_ut</td></tr>
            <tr><td><code>munka</code></td><td>Elvégzett munkák</td><td>Munka_ID, megrendeles_id, Szerelo_ID, Szolgaltatas_ID</td></tr>
            <tr><td><code>szerelo</code></td><td>Technikusok</td><td>Szerelo_ID, Nev, Telefonszam</td></tr>
            <tr><td><code>anyag</code></td><td>Eszközök/anyagok katalógusa</td><td>Anyag_ID, Nev, Mertekegyseg</td></tr>
            <tr><td><code>szamlak</code></td><td>Számlák és díjbekérők</td><td>szamla_id, statusz ENUM, szamla_tipus, brutto_osszeg</td></tr>
            <tr><td><code>szamla_tetelek</code></td><td>Számlasorok</td><td>szamla_id, nev, mennyiseg, afa_kulcs, brutto_osszeg</td></tr>
            <tr><td><code>fizetesek</code></td><td>Fizetési tranzakciók</td><td>fizetes_id, statusz ENUM, fizetes_mod, stripe_session_id</td></tr>
            <tr><td><code>fizetes_audit_log</code></td><td>Változásnapló (immutable)</td><td>esemeny ENUM, regi_ertek JSON, uj_ertek JSON</td></tr>
            <tr><td><code>fizetes_emlekeztetok</code></td><td>Fizetési emlékeztetők</td><td>szamla_id, kuldve_at</td></tr>
            <tr><td><code>users</code></td><td>Belépési fiókok</td><td>User_ID, role, Ugyfel_ID (FK)</td></tr>
            <tr><td><code>varos</code></td><td>Városok listája</td><td>Varos_ID, Nev</td></tr>
        </tbody>
    </table>

    <div class="docs-callout info">
        <i class="fas fa-info-circle"></i>
        <span>A <code>szamlak</code> tábla <strong>soft delete</strong>-et használ — számla fizikailag sosem törlődik. A <code>fizetes_audit_log</code> immutable: nincs <code>updated_at</code>, csak <code>created_at</code>.</span>
    </div>
</div>

{{-- 8. Fejlesztési irányok --}}
<div class="docs-section" id="fejlesztes">
    <h2><i class="fas fa-rocket"></i> 8. Fejlesztési irányok</h2>

    <h3>Rövid távon (1–3 hónap)</h3>
    <ul>
        <li>Home Assistant instance URL + token tárolása megrendelésenként (titkosítva)</li>
        <li>Ügyfél HA rendszer állapot-panel az admin nézetben</li>
        <li>Késedelmes számlák automatikus emlékeztető küldése (Laravel Scheduler)</li>
        <li>Megrendelés PDF összesítő (elvégzett munkák + felhasznált anyagok)</li>
    </ul>

    <h3>Közép távon (3–6 hónap)</h3>
    <ul>
        <li>Szervizbejelentő felület az ügyfélnek (megrendeléshez kapcsolt hibajelentés)</li>
        <li>HA webhook fogadás → admin riasztás, ha ügyfél rendszere offline</li>
        <li>Szerelői mobil nézetoptimalizálás (munkafelvétel helyszínen)</li>
        <li>Statisztikai dashboard bővítés (bevétel trend, legkeresettebb szolgáltatások)</li>
    </ul>

    <h3>Hosszú távon</h3>
    <ul>
        <li>Önálló ügyfélportál: saját HA dashboard megtekintése a webalkalmazásból (iframe / HA embed)</li>
        <li>Energiafogyasztás riporting HA energy API alapján</li>
        <li>AI-alapú prediktív karbantartás (eszközök állapotadata alapján)</li>
        <li>Mobilalkalmazás (React Native vagy PWA)</li>
    </ul>

    <div class="docs-callout green">
        <i class="fas fa-lightbulb"></i>
        <span>Minden fejlesztési feladathoz írj migrációt a DB változáshoz, és logold a kritikus eseményeket a <code>fizetes_audit_log</code> mintájára egy dedikált audit táblába.</span>
    </div>

    <div class="docs-meta">
        TRITON SECURITY · Belső rendszer dokumentáció · Csak admin megtekintésre · v1.0 – 2026. március
    </div>
</div>

</div>
@endsection
