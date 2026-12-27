@extends('ujlayout')

@section('content')

<style>
/* ── Form sections ──────────────────────────────────────── */
.form-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
    margin-bottom: 20px;
}
.form-card {
    background: #fff;
    border-radius: 12px;
    border: 1px solid #e8edf2;
    box-shadow: 0 1px 4px rgba(0,0,0,0.05);
    overflow: hidden;
}
.form-card-full { grid-column: 1 / -1; }
.form-card-header {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 14px 20px;
    border-bottom: 1px solid #f1f5f9;
    background: linear-gradient(90deg, rgba(201,169,122,0.07) 0%, rgba(201,169,122,0.01) 100%);
}
.form-card-header-icon {
    width: 32px;
    height: 32px;
    border-radius: 8px;
    background: rgba(201,169,122,0.15);
    color: #a07848;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 13px;
    flex-shrink: 0;
}
.form-card-title { font-size: 13px; font-weight: 700; color: #1e293b; }
.form-card-body {
    padding: 20px;
    display: flex;
    flex-direction: column;
    gap: 16px;
}

/* ── Status badge header ─────────────────────────────────── */
.edit-status-bar {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 10px 16px;
    background: rgba(201,169,122,0.06);
    border-radius: 10px;
    border: 1px solid rgba(201,169,122,0.2);
    font-size: 12px;
    color: #64748b;
    margin-bottom: 4px;
}
.edit-status-bar strong { color: #a07848; }

/* ── Field groups ───────────────────────────────────────── */
.f-group { display: flex; flex-direction: column; gap: 5px; }
.f-row { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
.f-label {
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.7px;
    color: #64748b;
    display: flex;
    align-items: center;
    gap: 5px;
}
.f-label i { color: #c9a97a; font-size: 10px; }
.f-label .req { color: #ef4444; }
.f-input, .f-select, .f-textarea {
    width: 100%;
    padding: 9px 12px;
    border: 1.5px solid #e2e8f0;
    border-radius: 8px;
    font-size: 13px;
    color: #334155;
    background: #fff;
    transition: border-color 0.15s, box-shadow 0.15s;
    font-family: inherit;
    outline: none;
    box-sizing: border-box;
}
.f-input:focus, .f-select:focus, .f-textarea:focus {
    border-color: #c9a97a;
    box-shadow: 0 0 0 3px rgba(201,169,122,0.15);
}
.f-textarea { resize: vertical; min-height: 80px; }
.f-hint { font-size: 11px; color: #94a3b8; margin-top: 1px; }

/* ── Status select ──────────────────────────────────────── */
.status-select-wrap { position: relative; }
.status-badge-folyamatban {
    display: inline-flex; align-items: center; gap: 5px;
    font-size: 11px; font-weight: 600; border-radius: 5px;
    padding: 3px 9px; background: rgba(59,130,246,0.1); color: #2563eb;
}
.status-badge-befejezve {
    display: inline-flex; align-items: center; gap: 5px;
    font-size: 11px; font-weight: 600; border-radius: 5px;
    padding: 3px 9px; background: rgba(34,197,94,0.1); color: #16a34a;
}

/* ── Anyag sor ──────────────────────────────────────────── */
.anyag-par {
    display: grid;
    grid-template-columns: 1fr auto auto;
    gap: 8px;
    align-items: center;
}
.btn-remove-anyag {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 34px;
    height: 34px;
    border-radius: 7px;
    border: 1.5px solid #fecaca;
    background: #fff5f5;
    color: #dc2626;
    font-size: 12px;
    cursor: pointer;
    transition: all 0.15s;
    flex-shrink: 0;
}
.btn-remove-anyag:hover { background: #fee2e2; }
.btn-add-anyag {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 8px 14px;
    border-radius: 8px;
    border: 1.5px dashed #c9a97a;
    background: rgba(201,169,122,0.05);
    color: #a07848;
    font-size: 12px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.15s;
    margin-top: 4px;
}
.btn-add-anyag:hover { background: rgba(201,169,122,0.12); }

/* ── Submit area ─────────────────────────────────────────── */
.form-submit-bar {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 16px 20px;
    background: #fff;
    border-radius: 12px;
    border: 1px solid #e8edf2;
    box-shadow: 0 1px 4px rgba(0,0,0,0.05);
}

/* ── Responsive ─────────────────────────────────────────── */
@media (max-width: 768px) {
    .form-grid { grid-template-columns: 1fr; }
    .form-card-full { grid-column: 1; }
    .f-row { grid-template-columns: 1fr; }
}
@media (max-width: 480px) {
    .form-card-body { padding: 14px; }
    .form-submit-bar { flex-direction: column; align-items: stretch; }
}
</style>

<div class="page-header">
    <h1><i class="fas fa-clipboard-check"></i> Megrendelés szerkesztése</h1>
    <a href="{{ route('megrendeles.show', ['id' => $megrendeles->id]) }}" class="btn-back">
        <i class="fas fa-arrow-left"></i> Vissza
    </a>
</div>

@if ($errors->any())
    <div style="margin-bottom:16px;">
        @foreach ($errors->all() as $error)
            <div class="alert alert-warning" style="margin-bottom:6px;">
                <i class="fas fa-exclamation-triangle"></i> {{ $error }}
            </div>
        @endforeach
    </div>
@endif

<form id="editForm" action="{{ route('megrendeles.update', $megrendeles->id) }}" method="POST">
@csrf
@method('PUT')
<input type="hidden" name="munka_id" value="{{ $munka?->id }}">

{{-- Azonosító sáv --}}
<div class="edit-status-bar" style="margin-bottom:20px;">
    <i class="fas fa-hashtag" style="color:#c9a97a;"></i>
    Megrendelés azonosítója: <strong>#{{ str_pad($megrendeles->id, 5, '0', STR_PAD_LEFT) }}</strong>
    &nbsp;|&nbsp;
    <i class="fas fa-user" style="color:#c9a97a;"></i>
    Ügyfél: <strong>{{ $megrendeles->ugyfel->nev ?? '—' }}</strong>
</div>

<div class="form-grid">

    {{-- Ügyfél + megrendelő --}}
    <div class="form-card">
        <div class="form-card-header">
            <div class="form-card-header-icon"><i class="fas fa-user"></i></div>
            <div class="form-card-title">Ügyfél adatai</div>
        </div>
        <div class="form-card-body">
            <div class="f-group">
                <div class="f-label"><i class="fas fa-user"></i> Ügyfél <span class="req">*</span></div>
                <select name="ugyfel_id" id="ugyfel_id" class="f-select">
                    <option value="">— Válassz ügyfelet —</option>
                    @foreach ($ugyfelek as $ugyfel)
                        <option value="{{ $ugyfel->id }}"
                                {{ $ugyfel->id == $megrendeles->ugyfel_id ? 'selected' : '' }}>
                            {{ $ugyfel->id }} – {{ $ugyfel->nev }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="f-group">
                <div class="f-label"><i class="fas fa-file-signature"></i> Megrendelő neve <span class="req">*</span></div>
                <input type="text" name="megrendeles_nev" id="megrendeles_nev"
                       class="f-input"
                       value="{{ old('megrendeles_nev', $megrendeles->megrendeles_nev) }}">
            </div>
            <div class="f-group">
                <div class="f-label"><i class="fas fa-toggle-on"></i> Státusz <span class="req">*</span></div>
                <select name="statusz" id="statusz" class="f-select">
                    @foreach(['Folyamatban', 'Számlára vár', 'Fizetésre vár', 'Befejezve'] as $opt)
                        <option value="{{ $opt }}" {{ old('statusz', $megrendeles->statusz) == $opt ? 'selected' : '' }}>
                            {{ $opt }}
                        </option>
                    @endforeach
                </select>
                <div class="f-hint">A „Fizetésre vár" és „Befejezve" státuszt a rendszer automatikusan állítja számla/fizetés alapján.</div>
            </div>

            {{-- Végösszeg és határidő a Számla rendszerben kezelendő --}}
            <div class="f-hint" style="margin-top:6px;padding:10px 14px;background:rgba(201,169,122,0.08);border-radius:8px;border:1px solid rgba(201,169,122,0.25);">
                <i class="fas fa-info-circle" style="color:#a07848;"></i>
                A fizetési összeg és határidő a <a href="{{ route('szamlak.index') }}" style="color:#a07848;font-weight:600;">Számlák</a> menüpontban kezelhető.
            </div>
        </div>
    </div>

    {{-- Helyszín --}}
    <div class="form-card">
        <div class="form-card-header">
            <div class="form-card-header-icon"><i class="fas fa-map-marker-alt"></i></div>
            <div class="form-card-title">Helyszín adatai</div>
        </div>
        <div class="form-card-body">
            <div class="f-group">
                <div class="f-label"><i class="fas fa-city"></i> Város <span class="req">*</span></div>
                <select name="varos_id" id="varos-select-megrendeles-edit" class="f-select varos-select">
                    <option value="">— Keressen irányítószámra vagy városra —</option>
                    @foreach ($varosok as $varos)
                        <option value="{{ $varos->id }}"
                                {{ $varos->id == $megrendeles->varos_id ? 'selected' : '' }}>
                            {{ $varos->Irny_szam }} {{ $varos->nev }}
                        </option>
                    @endforeach
                </select>
                <div class="varos-ujvaros-panel" data-for="varos-select-megrendeles-edit" style="display:none;">
                    <div class="varos-ujvaros-row">
                        <input type="text" class="varos-uj-irsz f-input" placeholder="Irányítószám (pl. 6000)" maxlength="4" style="width:130px;">
                        <input type="text" class="varos-uj-nev f-input" placeholder="Város neve (pl. Kecskemét)" style="flex:1;">
                        <button type="button" class="varos-uj-mentes btn btn-sm btn-primary">Mentés</button>
                        <button type="button" class="varos-uj-megsem btn btn-sm btn-secondary">Mégse</button>
                    </div>
                    <div class="varos-uj-hiba" style="display:none; color:#c0392b; font-size:.85em; margin-top:4px;"></div>
                </div>
            </div>
            <div class="f-group">
                <div class="f-label"><i class="fas fa-road"></i> Utca, házszám <span class="req">*</span></div>
                <input type="text" name="utca_hazszam" id="utca_hazszam"
                       class="f-input"
                       value="{{ old('utca_hazszam', $megrendeles->utca_hazszam) }}">
            </div>
            <div class="f-group">
                <div class="f-label"><i class="fas fa-file-pdf"></i> PDF elérési út</div>
                <input type="text" name="pdf_eleresi_ut" id="pdf_eleresi_ut"
                       class="f-input"
                       value="{{ old('pdf_eleresi_ut', $megrendeles->pdf_eleresi_ut) }}"
                       placeholder="pl. storage/app/public/doc.pdf">
                <div class="f-hint">Opcionális — ha létezik már feltöltött PDF.</div>
            </div>
        </div>
    </div>

    {{-- Munka adatai --}}
    <div class="form-card form-card-full">
        <div class="form-card-header">
            <div class="form-card-header-icon"><i class="fas fa-tools"></i></div>
            <div class="form-card-title">Munka adatai</div>
        </div>
        <div class="form-card-body">
            @unless ($munka)
                <div class="f-hint" style="margin-bottom:12px;">
                    Ehhez a megrendeléshez még nincs munka rögzítve. Üresen hagyva a megrendelés munka nélkül mentődik.
                </div>
            @endunless
            <div class="f-row">
                <div class="f-group">
                    <div class="f-label"><i class="fas fa-cogs"></i> Szolgáltatás <span class="req">*</span></div>
                    <select name="szolgaltatas_id" id="szolgaltatas_id" class="f-select">
                        <option value="">— Válassz szolgáltatást —</option>
                        @foreach ($szolgaltatasok as $szo)
                            <option value="{{ $szo->id }}"
                                    {{ old('szolgaltatas_id', $munka?->szolgaltatas_id) == $szo->id ? 'selected' : '' }}>
                                {{ $szo->tipus }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="f-group">
                    <div class="f-label"><i class="fas fa-hard-hat"></i> Szerelő <span class="req">*</span></div>
                    <select name="szerelo_id" id="szerelo_id" class="f-select">
                        <option value="">— Válassz szerelőt —</option>
                        @foreach ($szerelok as $szerelo)
                            <option value="{{ $szerelo->id }}"
                                    {{ old('szerelo_id', $munka?->szerelo_id) == $szerelo->id ? 'selected' : '' }}>
                                {{ $szerelo->nev }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="f-row">
                <div class="f-group">
                    <div class="f-label"><i class="fas fa-calendar-alt"></i> Munkakezdés <span class="req">*</span></div>
                    <input type="datetime-local" name="munkakezdes_idopontja" id="munkakezdes_idopontja"\n                           class="f-input"\n                           value="{{ old('munkakezdes_idopontja', isset($munka) ? date('Y-m-d\\TH:i', strtotime($munka->munkakezdes_idopontja)) : '') }}">
                </div>
                <div class="f-group">
                    <div class="f-label"><i class="fas fa-calendar-check"></i> Befejezés <span class="req">*</span></div>
                    <input type="datetime-local" name="munkabefejezes_idopontja" id="munkabefejezes_idopontja"\n                           class="f-input"\n                           value="{{ old('munkabefejezes_idopontja', isset($munka) ? date('Y-m-d\\TH:i', strtotime($munka->munkabefejezes_idopontja)) : '') }}">
                </div>
            </div>

            <div class="f-group">
                <div class="f-label"><i class="fas fa-align-left"></i> Munka leírása</div>
                <textarea name="leiras" id="leiras" class="f-textarea"
                          placeholder="Opcionális megjegyzés...">{{ old('leiras', $munka->leiras ?? '') }}</textarea>
            </div>
        </div>
    </div>

    {{-- Home Assistant kapcsolat --}}
    <div class="form-card form-card-full">
        <div class="form-card-header">
            <div class="form-card-header-icon"><i class="fas fa-home"></i></div>
            <div class="form-card-title">Home Assistant kapcsolat</div>
        </div>
        <div class="form-card-body">
            <div class="f-row">
                <div class="f-group">
                    <div class="f-label"><i class="fas fa-link"></i> HA Instance URL</div>
                    <input type="url" name="ha_url" class="f-input"
                           value="{{ old('ha_url', $megrendeles->ha_url) }}"
                           placeholder="pl. http://192.168.1.100:8123">
                    <div class="f-hint">Az ügyfél Home Assistant példányának elérési URL-je.</div>
                </div>
                <div class="f-group">
                    <div class="f-label"><i class="fas fa-key"></i> Long-lived Access Token</div>
                    <input type="password" name="ha_token" class="f-input" autocomplete="new-password"
                           placeholder="{{ $megrendeles->ha_token ? '••••••••  (meglévő token – csak ha módosítani akarod)' : 'Illeszd be az új tokent' }}">
                    <div class="f-hint">Ha üresen hagyod, a mentett token változatlan marad. A token titkosítva tárolódik.</div>
                </div>
            </div>
            <div class="f-group">
                <div class="f-label"><i class="fas fa-shield-alt"></i> Webhook-titok</div>
                <div style="display:flex;gap:8px;">
                    <input type="password" name="ha_webhook_secret" id="ha_webhook_secret" class="f-input"
                           autocomplete="new-password" minlength="32" maxlength="128" pattern="[A-Za-z0-9_\-]+"
                           title="Legalább 32 karakter: ékezet nélküli betű, szám, kötőjel vagy aláhúzás"
                           placeholder="{{ $megrendeles->ha_webhook_secret ? '••••••••  (meglévő titok – csak ha módosítani akarod)' : 'Generálj egy új titkot' }}">
                    <button type="button" id="haTitokGeneralas" class="btn-add-anyag" style="white-space:nowrap;">
                        <i class="fas fa-random"></i> Generálás
                    </button>
                </div>
                <div class="f-hint">
                    Ugyanezt az értéket írd a Home Assistant <code>secrets.yaml</code> fájljába:
                    <code>triton_webhook_secret</code>, a <code>triton_megrendeles_id</code> pedig <strong>{{ $megrendeles->id }}</strong> legyen.
                    Mentés előtt másold ki, mert később nem jelenik meg újra. Ha üresen hagyod, a mentett titok változatlan marad.
                </div>
                <script>
                    document.getElementById('haTitokGeneralas').addEventListener('click', function () {
                        const mezo = document.getElementById('ha_webhook_secret');
                        const bajtok = crypto.getRandomValues(new Uint8Array(32));
                        mezo.value = Array.from(bajtok, b => b.toString(16).padStart(2, '0')).join('');
                        mezo.type = 'text';
                        mezo.select();
                    });
                </script>
            </div>
            <div class="f-group">
                <label style="display:flex;align-items:center;gap:10px;cursor:pointer;font-size:13px;color:#334155;">
                    <input type="hidden" name="ha_aktiv" value="0">
                    <input type="checkbox" name="ha_aktiv" value="1"
                           {{ old('ha_aktiv', $megrendeles->ha_aktiv) ? 'checked' : '' }}
                           style="width:16px;height:16px;accent-color:#c9a97a;">
                    <span><strong>HA kapcsolat aktív</strong> – ha bejelölve, a rendszer lekérdezi az állapotokat és fogadja a webhookokat</span>
                </label>
                @if ($megrendeles->ha_utolso_ellenorzes)
                    <div class="f-hint" style="margin-top:6px;">
                        <i class="fas fa-clock" style="color:#c9a97a;"></i>
                        Utolsó állapotlekérés: {{ $megrendeles->ha_utolso_ellenorzes->format('Y-m-d H:i') }}
                    </div>
                @endif
            </div>
        </div>
    </div>

    {{-- Anyagok --}}
    <div class="form-card form-card-full">
        <div class="form-card-header">
            <div class="form-card-header-icon"><i class="fas fa-boxes"></i></div>
            <div class="form-card-title">Felhasznált anyagok</div>
        </div>
        <div class="form-card-body">
            <div id="anyagokContainer" style="display:flex;flex-direction:column;gap:8px;">
                @foreach ($megrendeles->felhasznaltAnyagok as $fa)
                    <div class="anyag-par">
                        <select name="anyag_id[]" class="anyagSelect f-select">
                            <option value="">— Válassz anyagot —</option>
                            @foreach ($anyagok as $anyag)
                                <option value="{{ $anyag->id }}"
                                        {{ $anyag->id == $fa->anyag_id ? 'selected' : '' }}>
                                    {{ $anyag->nev }} ({{ $anyag->mertekegyseg }})
                                </option>
                            @endforeach
                        </select>
                        <input type="number" name="mennyiseg[]" placeholder="db" min="1"
                               class="f-input" style="max-width:90px;"
                               value="{{ $fa->mennyiseg }}">
                        <button type="button" class="removeAnyag btn-remove-anyag" title="Eltávolítás">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                @endforeach
            </div>

            {{-- Üres sor template (rejtett) - klónozáshoz --}}
            <template id="anyagTemplate">
                <div class="anyag-par">
                    <select name="anyag_id[]" class="anyagSelect f-select">
                        <option value="">— Válassz anyagot —</option>
                        @foreach ($anyagok as $anyag)
                            <option value="{{ $anyag->id }}">
                                {{ $anyag->nev }} ({{ $anyag->mertekegyseg }})
                            </option>
                        @endforeach
                    </select>
                    <input type="number" name="mennyiseg[]" placeholder="db" min="1"
                           class="f-input" style="max-width:90px;">
                    <button type="button" class="removeAnyag btn-remove-anyag" title="Eltávolítás">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            </template>

            <button type="button" id="addAnyag" class="btn-add-anyag">
                <i class="fas fa-plus"></i> Anyag hozzáadása
            </button>
        </div>
    </div>

</div>

{{-- Submit --}}
<div class="form-submit-bar">
    <button type="submit" class="btn-save">
        <i class="fas fa-save"></i> Mentés
    </button>
    <a href="{{ route('megrendeles.show', ['id' => $megrendeles->id]) }}" class="btn-back">
        <i class="fas fa-times"></i> Mégsem
    </a>
</div>

</form>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const container = document.getElementById('anyagokContainer');
    const template  = document.getElementById('anyagTemplate');

    document.getElementById('addAnyag').addEventListener('click', function () {
        const clone = template.content.cloneNode(true);
        container.appendChild(clone);
    });

    container.addEventListener('click', function (e) {
        const btn = e.target.closest('.removeAnyag');
        if (!btn) return;
        const rows = container.querySelectorAll('.anyag-par');
        if (rows.length > 1) {
            btn.closest('.anyag-par').remove();
        } else {
            btn.closest('.anyag-par').querySelector('.anyagSelect').selectedIndex = 0;
            btn.closest('.anyag-par').querySelector('input[type=number]').value = '';
        }
    });
});
</script>

@endsection
