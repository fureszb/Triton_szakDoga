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

.badge-done {
    display: inline-block; font-size: 10px; font-weight: 700;
    padding: 2px 8px; border-radius: 4px;
    background: rgba(34,197,94,0.1); color: #16a34a;
}
.badge-wip {
    display: inline-block; font-size: 10px; font-weight: 700;
    padding: 2px 8px; border-radius: 4px;
    background: rgba(234,179,8,0.12); color: #ca8a04;
}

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
        <p>Belső adminisztrátori kézikönyv · Csak admin jogosultsággal megtekinthető · Utoljára frissítve: 2026. március (v2.0)</p>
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
        <li><a href="#szerviz">Szervizbejelentő rendszer</a></li>
        <li><a href="#pdf">PDF összesítő és dokumentumok</a></li>
        <li><a href="#emlekeztetok">Fizetési emlékeztetők</a></li>
        <li><a href="#auditlog">Esemény audit log</a></li>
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
    <p>Ez a Laravel-alapú rendszer a vállalkozás belső CRM és számlázási platformja. Kezeli az ügyfeleket, megrendeléseket, szerelők munkáit, felhasznált anyagokat, a teljes számlázási-fizetési folyamatot, a telepített HA rendszerek állapotát, és a szervizbejelentéseket. <strong>Nem maga az IoT vezérlőfelület</strong> — a telepített rendszerek részletes kezeléséhez Home Assistant szolgál (lásd 6. fejezet).</p>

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
            <tr><td>Email</td><td>Laravel Mail (SMTP)</td><td>Számlakiállítás, fizetési értesítő, emlékeztetők, HA offline riasztás</td></tr>
            <tr><td>Értesítések</td><td>Laravel Notifications (DB + Mail)</td><td>In-app értesítések (harang ikon) + email csatornán</td></tr>
            <tr><td>Fizetés</td><td>Stripe Checkout</td><td>Webhook + success URL dupla-védelem, idempotens feldolgozás</td></tr>
            <tr><td>Számlázás</td><td>Billingo API + saját PDF (DomPDF)</td><td>Automatikus kiállítás fizetés után; saját Triton sablonnal is</td></tr>
            <tr><td>HA integráció</td><td>Laravel HTTP Client → HA REST API</td><td>Backend proxy – token soha nem kerül frontendjre</td></tr>
            <tr><td>HA webhook</td><td>HMAC-SHA256 aláírás-ellenőrzés</td><td>Auth nélküli route, X-HA-Signature-256 fejléccel védve</td></tr>
            <tr><td>Audit log</td><td>fizetes_audit_log + esemeny_log táblák</td><td>Immutable naplók minden kritikus eseményhez</td></tr>
            <tr><td>Scheduler</td><td>Laravel Console (Kernel.php)</td><td>Fizetési emlékeztető automatikus küldés naponta</td></tr>
            <tr><td>PDF generálás</td><td>barryvdh/laravel-dompdf</td><td>Megrendelés összesítő + számla PDF; DejaVu font (ékezetek)</td></tr>
        </tbody>
    </table>

    <h3>Fájlstruktúra (főbb helyek)</h3>
    <ul>
        <li><code>app/Http/Controllers/</code> – üzleti logika (HaController, SzervizBejelentesController, MegrendelesPdfController is itt)</li>
        <li><code>app/Models/</code> – Eloquent modellek (EsemenyLog, SzervizBejelentes, FizetesEmlekeztetok stb.)</li>
        <li><code>app/Services/</code> – BillingoService, StripeService, SzamlaService, SajatSzamlaService, <strong>HomeAssistantService</strong>, <strong>EsemenyLogService</strong></li>
        <li><code>app/Notifications/</code> – HaOfflineNotification (DB + mail csatorna)</li>
        <li><code>app/Console/Commands/</code> – FizetesiEmlekeztetoKuldes (scheduler parancs)</li>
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
                <td>Minden modul: ügyfelek, megrendelések, számlák, fizetések, szerelők, anyagok, felhasználók, cégadatok, beállítások, dokumentáció, szerviz admin nézet</td>
                <td><code>access-admin</code></td>
            </tr>
            <tr>
                <td><span class="badge-role uzlet">Uzletkötő</span></td>
                <td>Ügyfelek, megrendelések, számlák, fizetések, emlékeztetők, szerviz admin nézet – felhasználókat és rendszerbeállításokat nem lát</td>
                <td><code>access-admin-or-uzletkoto</code></td>
            </tr>
            <tr>
                <td><span class="badge-role ugyfel">Ügyfél</span></td>
                <td>Saját megrendelések és számlák megtekintése, online fizetés indítása, szervizbejelentés küldése és követése</td>
                <td><code>access-ugyfel</code></td>
            </tr>
        </tbody>
    </table>

    <div class="docs-callout warn">
        <i class="fas fa-exclamation-triangle"></i>
        <span>Új felhasználó létrehozásakor az <code>Ugyfel_ID</code> mezőt kötelező kitölteni, ha az ügyfél online be tud majd lépni. Enélkül a fizetési, számlamegtekintő és szervizbejelentő funkciók nem működnek.</span>
    </div>
</div>

{{-- 4. Modulok --}}
<div class="docs-section" id="modulok">
    <h2><i class="fas fa-cubes"></i> 4. Modulok részletes leírása</h2>

    <h3>Ügyfelek</h3>
    <p>Természetes vagy jogi személyek, akiknek rendszert telepítünk. Tárolt adatok: Név, Email, Telefonszám, Számlázási adatok, Város, Adószám. Egy ügyfélhez több megrendelés tartozhat.</p>

    <h3>Megrendelések</h3>
    <p>Egy telepítési projekt. Státuszai: <strong>Folyamatban → Számlára vár → Fizetésre vár → Befejezve</strong>. A státusz automatikusan frissül a számlák állapota alapján (<code>frissitStatusz()</code>). Egy megrendeléshez munkák, felhasznált anyagok, számlák és HA instance konfiguráció tartozik.</p>

    <h3>Munkák (Munka model)</h3>
    <p>Egy megrendelésen belül egy szerelő által elvégzett tevékenység. Tartalmazza a szolgáltatás típusát, leírást, kezdés és befejezés időpontját.</p>

    <h3>Szerelők</h3>
    <p>A telepítést végző technikusok nyilvántartása. Neve, telefonszáma és aláírt képe tárolódik.</p>

    <h3>Anyagok</h3>
    <p>Felhasznált IoT eszközök és anyagok katalógusa (pl. mozgásérzékelő, Zigbee hub, kábel). Mértékegységgel együtt tárolva.</p>

    <h3>Felhasználók</h3>
    <p>A rendszerbe belépő személyek (admin, üzletkötő, ügyfél). Kapcsolódnak egy Ugyfel rekordhoz (ha ügyfél szerepkörű).</p>

    <h3>Statisztikai dashboard</h3>
    <p>A főoldalon (<code>/home</code>) az alábbi KPI-k és diagramok láthatók:</p>
    <ul>
        <li>Ügyfelek száma, aktív és befejezett megrendelések, szerelők, anyagok száma</li>
        <li>Összes bevétel (fizetett, nem stornó/díjbekérő számlák bruttó összege)</li>
        <li>Fizetésre váró megrendelések és nyitott szervizbejelentések száma</li>
        <li>Havi bevétel trend (Google Charts line chart) – utolsó 12 hónap, hiányzó hónapok nullával kitöltve</li>
        <li>Megrendelések városonként (oszlopdiagram) és szolgáltatások megoszlása (kördiagram)</li>
    </ul>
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
    <h2><i class="fas fa-home"></i> 6. Home Assistant integráció <span class="badge-done" style="font-size:11px;margin-left:6px;">Megvalósítva</span></h2>

    <p>Minden megrendeléshez megadható az ügyfél Home Assistant instance-ének URL-je és long-lived tokenje. Az adatokat a rendszer <strong>AES-256-CBC titkosítással</strong> (<code>Crypt::encryptString()</code>) tárolja az adatbázisban – plain text token sosem kerül mentésre.</p>

    <div class="docs-callout green">
        <i class="fas fa-check-circle"></i>
        <span>A token kezelése backend proxy mintán alapul: a frontend csak a megjelenítendő állapotadatokat kapja meg, a HA hívásokat a <code>HomeAssistantService</code> végzi szerveroldalon.</span>
    </div>

    <h3>Konfiguráció (megrendelés szerkesztő)</h3>
    <ul>
        <li><strong>HA URL</strong> – pl. <code>http://192.168.1.100:8123</code></li>
        <li><strong>HA Token</strong> – long-lived access token. Ha a jelszó mező üresen marad mentéskor, a meglévő token megmarad (nem törlődik).</li>
        <li><strong>Aktív kapcsolat</strong> – checkbox: csak aktívnál töltődik be az állapot panel</li>
    </ul>

    <h3>Állapot panel (megrendelés részletek)</h3>
    <p>A megrendelés show oldalán HA panel jelenik meg, amely AJAX-szal tölti be az eszközállapotokat. Elérhető gombok:</p>
    <ul>
        <li><strong>Frissítés</strong> – eszközállapotok újralekérése a HA REST API-tól (<code>GET /api/states</code>)</li>
        <li><strong>Kapcsolat teszt</strong> – ellenőrzi, hogy a megadott URL és token érvényes-e</li>
    </ul>

    <h3>Webhook (offline riasztás)</h3>
    <p>A HA instance konfigurálható úgy, hogy offline állapot esetén webhook POST kérést küld a rendszernek. A route: <code>POST /webhooks/ha/{megrendeles_id}</code>.</p>
    <ul>
        <li>Autentikáció: <strong>HMAC-SHA256</strong> aláírás (<code>X-HA-Signature-256</code> fejléc) – a secret a megrendelés <code>ha_webhook_secret</code> mezőjéből</li>
        <li>Ha az entity state <code>unavailable</code> vagy <code>unknown</code> → minden admin kap <strong>in-app + email értesítést</strong> (<code>HaOfflineNotification</code>)</li>
        <li>Az esemény az <code>esemeny_log</code> táblába kerül (<code>modul = webhook</code>)</li>
        <li>A route CSRF ellenőrzés alól ki van véve (<code>VerifyCsrfToken::$except</code>)</li>
    </ul>

    <h3>HA REST API alapok</h3>
    <ul>
        <li>Alap URL: <code>http://&lt;ha-ip&gt;:8123/api/</code></li>
        <li>Autentikáció: <code>Authorization: Bearer &lt;long-lived-token&gt;</code></li>
        <li>Állapot lekérés: <code>GET /api/states</code> (összes entitás)</li>
        <li>Webhook: <code>POST /api/webhook/&lt;webhook_id&gt;</code></li>
    </ul>
</div>

{{-- 7. Szervizbejelentő --}}
<div class="docs-section" id="szerviz">
    <h2><i class="fas fa-tools"></i> 7. Szervizbejelentő rendszer <span class="badge-done" style="font-size:11px;margin-left:6px;">Megvalósítva</span></h2>

    <p>Az ügyfelek a saját megrendeléseikhez szervizbejelentéseket küldhetnek (hibajelentés, karbantartási igény). Az admin/üzletkötő kezeli és frissíti az életciklust.</p>

    <h3>Életciklus</h3>
    <div class="docs-flow">
        <div class="docs-flow-step">Beküldve</div>
        <span class="docs-flow-arrow">→</span>
        <div class="docs-flow-step">Visszaigazolva</div>
        <span class="docs-flow-arrow">→</span>
        <div class="docs-flow-step">Folyamatban</div>
        <span class="docs-flow-arrow">→</span>
        <div class="docs-flow-step">Megoldva</div>
        <span class="docs-flow-arrow">→</span>
        <div class="docs-flow-step">Lezárva</div>
    </div>

    <h3>Prioritások</h3>
    <ul>
        <li><strong>Normál</strong> – nem sürgős probléma</li>
        <li><strong>Sürgős</strong> – az admin listán felül jelenik meg, külön vizuális kiemelés</li>
    </ul>

    <h3>Routes és jogosultságok</h3>
    <table>
        <thead><tr><th>Route</th><th>Szerepkör</th><th>Leírás</th></tr></thead>
        <tbody>
            <tr><td><code>GET /szerviz</code></td><td><span class="badge-role ugyfel">Ügyfél</span></td><td>Saját bejelentések listája</td></tr>
            <tr><td><code>GET /szerviz/create</code></td><td><span class="badge-role ugyfel">Ügyfél</span></td><td>Új bejelentés űrlap</td></tr>
            <tr><td><code>POST /szerviz</code></td><td><span class="badge-role ugyfel">Ügyfél</span></td><td>Bejelentés mentése</td></tr>
            <tr><td><code>GET /admin/szerviz</code></td><td><span class="badge-role admin">Admin</span> / <span class="badge-role uzlet">Üzletkötő</span></td><td>Összes bejelentés kezelése</td></tr>
            <tr><td><code>PATCH /admin/szerviz/{id}</code></td><td><span class="badge-role admin">Admin</span> / <span class="badge-role uzlet">Üzletkötő</span></td><td>Státusz + megjegyzés frissítése</td></tr>
        </tbody>
    </table>

    <div class="docs-callout info">
        <i class="fas fa-info-circle"></i>
        <span>Az ügyfél csak a saját megrendeléseihez nyithat bejelentést – a <code>store()</code> ellenőrzi az ownership-et. Minden változás naplózódik az <code>esemeny_log</code>-ban (<code>modul = szerviz</code>).</span>
    </div>
</div>

{{-- 8. PDF --}}
<div class="docs-section" id="pdf">
    <h2><i class="fas fa-file-pdf"></i> 8. PDF összesítő és dokumentumok <span class="badge-done" style="font-size:11px;margin-left:6px;">Megvalósítva</span></h2>

    <h3>Megrendelés összesítő PDF</h3>
    <p>A megrendelés show oldalán elérhető a „PDF összesítő letöltése" gomb (<code>GET /megrendeles/{id}/pdf-osszesito</code>). A generált PDF tartalmazza:</p>
    <ul>
        <li>Megrendelés fejléc (azonosító, dátum, státusz)</li>
        <li>Kiállító adatai (TRITON SECURITY cégadatok)</li>
        <li>Ügyfél adatai (naam, számlázási cím, adószám)</li>
        <li>Elvégzett munkák táblázata (szerelő, szolgáltatás, időszak, munkaórák, leírás)</li>
        <li>Felhasznált anyagok táblázata</li>
        <li>Összesítő (munkák db, összes munkaóra, anyag sorok száma)</li>
    </ul>

    <h3>Számla PDF</h3>
    <p>A számlák letölthetők saját DomPDF sablonnal (<code>/szamlak/{id}/sajat/letoltes</code>) vagy Billingo által generált PDF-ként (<code>/szamlak/{id}/letoltes</code>). Az ügyfél a saját számláit letöltheti, az ownership-et a controller ellenőrzi.</p>

    <div class="docs-callout warn">
        <i class="fas fa-exclamation-triangle"></i>
        <span>A DomPDF ékezetes karaktereket csak DejaVu fonttal jelenít meg helyesen. Ha a PDF-ben kérdőjelek látszanak betűk helyett, ellenőrizd, hogy a <code>config/dompdf.php</code>-ban a <code>default_font</code> értéke <code>DejaVu Sans</code>.</span>
    </div>
</div>

{{-- 9. Emlékeztetők --}}
<div class="docs-section" id="emlekeztetok">
    <h2><i class="fas fa-bell"></i> 9. Fizetési emlékeztetők <span class="badge-done" style="font-size:11px;margin-left:6px;">Megvalósítva</span></h2>

    <p>A rendszer automatikusan küld fizetési emlékeztetőket lejárat előtt és után. Az emlékeztetők a <code>FizetesiEmlekeztetoKuldes</code> Artisan parancs által futnak, amelyet a Laravel Scheduler naponta egyszer hív meg.</p>

    <h3>Konfiguráció (.env)</h3>
    <table>
        <thead><tr><th>Env változó</th><th>Alapértelmezett</th><th>Leírás</th></tr></thead>
        <tbody>
            <tr><td><code>EMLEKEZTETOK_NAPOK_ELOTTE</code></td><td>7,3,1</td><td>Hány nappal lejárat előtt küldjön (vesszővel elválasztva)</td></tr>
            <tr><td><code>EMLEKEZTETOK_NAPOK_UTANA</code></td><td>1,3,7,14</td><td>Hány nappal lejárat után küldjön (késedelmes)</td></tr>
        </tbody>
    </table>

    <h3>Manuális emlékeztető</h3>
    <p>Az <code>/emlekeztetok</code> oldalon az admin/üzletkötő manuálisan is küldhet emlékeztetőt bármely nyitott számlához.</p>

    <h3>Duplikáció-védelem</h3>
    <p>A parancs naponta csak egyszer küld egy adott számlához + napokHatra kombináció esetén – az előző küldést a <code>fizetes_emlekeztetok</code> tábla <code>kuldesi_mod</code> és <code>napok_hatra</code> mezői alapján ellenőrzi.</p>

    <h3>Futtatás manuálisan</h3>
    <ul>
        <li>Éles: <code>php artisan emlekeztetok:kuldes</code></li>
        <li>Teszt (tényleges küldés nélkül): <code>php artisan emlekeztetok:kuldes --dry-run</code></li>
    </ul>
</div>

{{-- 10. Audit log --}}
<div class="docs-section" id="auditlog">
    <h2><i class="fas fa-clipboard-list"></i> 10. Esemény audit log <span class="badge-done" style="font-size:11px;margin-left:6px;">Megvalósítva</span></h2>

    <p>Az <code>esemeny_log</code> tábla általános, immutable auditnapló az összes kritikus rendszereseményhez. A <code>EsemenyLogService</code> statikus helper osztályon keresztül érhető el.</p>

    <h3>Modulok (modul ENUM)</h3>
    <table>
        <thead><tr><th>Modul</th><th>Mikor naplózódik</th></tr></thead>
        <tbody>
            <tr><td><code>ha</code></td><td>HA konfiguráció mentés, kapcsolat teszt</td></tr>
            <tr><td><code>szerviz</code></td><td>Szervizbejelentés létrehozása, státusz frissítés</td></tr>
            <tr><td><code>pdf</code></td><td>PDF összesítő letöltése</td></tr>
            <tr><td><code>emlekezteteto</code></td><td>Fizetési emlékeztető küldés (auto + manuális)</td></tr>
            <tr><td><code>fizetes</code></td><td>Fizetési státuszváltozások (kiegészíti a fizetes_audit_log-ot)</td></tr>
            <tr><td><code>rendszer</code></td><td>Általános rendszer események</td></tr>
            <tr><td><code>webhook</code></td><td>Beérkező HA webhook (sikeres + sikertelen)</td></tr>
        </tbody>
    </table>

    <h3>Naplózott adatok</h3>
    <ul>
        <li><code>modul</code> + <code>esemeny_tipus</code> (szabad szöveges esemény neve)</li>
        <li><code>leiras</code> – olvasható szöveges leírás</li>
        <li><code>user_id</code> – ki végezte a műveletet (null = rendszer)</li>
        <li><code>megrendeles_id</code> – érintett megrendelés (ha releváns)</li>
        <li><code>metadata</code> – JSON extra adatok (pl. entity_id, state)</li>
        <li><code>ip_cim</code> – kérés forrása</li>
    </ul>

    <div class="docs-callout info">
        <i class="fas fa-info-circle"></i>
        <span>A tábla immutable: nincs <code>updated_at</code>, csak <code>created_at</code>. Bejegyzést módosítani vagy törölni nem lehet – ez szándékos audit követelmény. A <code>fizetes_audit_log</code> tábla a fizetési specifikus eseményeket külön is tárolja.</span>
    </div>
</div>

{{-- 11. Adatbázis --}}
<div class="docs-section" id="adatbazis">
    <h2><i class="fas fa-database"></i> 11. Adatbázis struktúra</h2>

    <table>
        <thead><tr><th>Tábla</th><th>Leírás</th><th>Kulcsmezők</th></tr></thead>
        <tbody>
            <tr><td><code>ugyfel</code></td><td>Ügyféladatok</td><td>Ugyfel_ID, Nev, Email, Adoszam</td></tr>
            <tr><td><code>megrendeles</code></td><td>Telepítési projektek</td><td>id, ugyfel_id, statusz, ha_url, ha_token (enc.), ha_aktiv, ha_webhook_secret</td></tr>
            <tr><td><code>munka</code></td><td>Elvégzett munkák</td><td>Munka_ID, megrendeles_id, Szerelo_ID, Szolgaltatas_ID</td></tr>
            <tr><td><code>szerelo</code></td><td>Technikusok</td><td>Szerelo_ID, Nev, Telefonszam</td></tr>
            <tr><td><code>anyag</code></td><td>Eszközök/anyagok katalógusa</td><td>Anyag_ID, Nev, Mertekegyseg</td></tr>
            <tr><td><code>szamlak</code></td><td>Számlák és díjbekérők</td><td>szamla_id, statusz ENUM, szamla_tipus, brutto_osszeg, teljesites_datum</td></tr>
            <tr><td><code>szamla_tetelek</code></td><td>Számlasorok</td><td>szamla_id, nev, mennyiseg, afa_kulcs, brutto_osszeg</td></tr>
            <tr><td><code>fizetesek</code></td><td>Fizetési tranzakciók</td><td>fizetes_id, statusz ENUM, fizetes_mod, stripe_session_id</td></tr>
            <tr><td><code>fizetes_audit_log</code></td><td>Fizetési változásnapló (immutable)</td><td>esemeny ENUM, regi_ertek JSON, uj_ertek JSON</td></tr>
            <tr><td><code>fizetes_emlekeztetok</code></td><td>Fizetési emlékeztetők</td><td>szamla_id, kuldva_at, kuldesi_mod ENUM, napok_hatra</td></tr>
            <tr><td><code>esemeny_log</code></td><td>Általános audit napló (immutable)</td><td>modul ENUM, esemeny_tipus, user_id, megrendeles_id, metadata JSON</td></tr>
            <tr><td><code>szerviz_bejelentesek</code></td><td>Szervizbejelentések</td><td>megrendeles_id, ugyfel_id, cim, statusz ENUM, prioritas ENUM, lezarva_at</td></tr>
            <tr><td><code>notifications</code></td><td>Laravel in-app értesítések</td><td>type, notifiable_id, data JSON, read_at</td></tr>
            <tr><td><code>users</code></td><td>Belépési fiókok</td><td>User_ID, role, Ugyfel_ID (FK)</td></tr>
            <tr><td><code>varos</code></td><td>Városok listája</td><td>Varos_ID, Nev</td></tr>
        </tbody>
    </table>

    <div class="docs-callout info">
        <i class="fas fa-info-circle"></i>
        <span>A <code>szamlak</code> tábla <strong>soft delete</strong>-et használ — számla fizikailag sosem törlődik. A <code>fizetes_audit_log</code> és <code>esemeny_log</code> táblák immutable-ek: nincs <code>updated_at</code>, csak <code>created_at</code>.</span>
    </div>
</div>

{{-- 12. Fejlesztési irányok --}}
<div class="docs-section" id="fejlesztes">
    <h2><i class="fas fa-rocket"></i> 12. Fejlesztési irányok</h2>

    <h3>Megvalósított funkciók (v2.0 – 2026. március)</h3>
    <ul>
        <li><span class="badge-done">Kész</span> Home Assistant instance URL + titkosított token tárolása megrendelésenként</li>
        <li><span class="badge-done">Kész</span> HA rendszer állapot-panel az admin nézetben (AJAX, proxy backend)</li>
        <li><span class="badge-done">Kész</span> HA webhook fogadás HMAC-SHA256 aláírással + admin offline riasztás (DB + email)</li>
        <li><span class="badge-done">Kész</span> Megrendelés PDF összesítő (DomPDF, Triton design, munkák + anyagok)</li>
        <li><span class="badge-done">Kész</span> Szervizbejelentő felület (ügyfél + admin nézet, prioritás, életciklus)</li>
        <li><span class="badge-done">Kész</span> Általános esemény audit log (<code>esemeny_log</code> tábla + <code>EsemenyLogService</code>)</li>
        <li><span class="badge-done">Kész</span> Fizetési emlékeztető újraírva (dry-run, env konfig, duplikáció-védelem)</li>
        <li><span class="badge-done">Kész</span> Szerelői mobil nézetoptimalizálás (480px breakpoint)</li>
        <li><span class="badge-done">Kész</span> Statisztikai dashboard bővítés (bevétel KPI-k, havi trend chart)</li>
    </ul>

    <h3>Tervezett – hosszú táv</h3>
    <ul>
        <li>Önálló ügyfélportál: saját HA dashboard megtekintése a webalkalmazásból (iframe / HA embed)</li>
        <li>Energiafogyasztás riporting HA energy API alapján, PDF export az ügyfélnek</li>
        <li>AI-alapú prediktív karbantartás (eszközök állapotadata alapján)</li>
        <li>Mobilalkalmazás (React Native vagy PWA)</li>
        <li>MQTT integráció: megrendelés lezárásakor automatikus „Rendszer aktiválva" üzenet az ügyfél hub-jára</li>
    </ul>

    <div class="docs-callout green">
        <i class="fas fa-lightbulb"></i>
        <span>Minden fejlesztési feladathoz írj migrációt a DB változáshoz, és logold a kritikus eseményeket az <code>EsemenyLogService</code>-en keresztül (<code>modul</code> ENUM bővíthető új értékkel).</span>
    </div>

    <div class="docs-meta">
        TRITON SECURITY · Belső rendszer dokumentáció · Csak admin megtekintésre · v2.0 – 2026. március
    </div>
</div>

</div>
@endsection
