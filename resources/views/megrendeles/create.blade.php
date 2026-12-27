@extends('ujLayout')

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
.form-card-full {
    grid-column: 1 / -1;
}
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
.form-card-title {
    font-size: 13px;
    font-weight: 700;
    color: #1e293b;
}
.form-card-body {
    padding: 20px;
    display: flex;
    flex-direction: column;
    gap: 16px;
}

/* ── Field groups ───────────────────────────────────────── */
.f-group {
    display: flex;
    flex-direction: column;
    gap: 5px;
}
.f-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 14px;
}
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
.f-input,
.f-select,
.f-textarea {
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
.f-input:focus,
.f-select:focus,
.f-textarea:focus {
    border-color: #c9a97a;
    box-shadow: 0 0 0 3px rgba(201,169,122,0.15);
}
.f-textarea {
    resize: vertical;
    min-height: 80px;
}
.f-hint {
    font-size: 11px;
    color: #94a3b8;
    margin-top: 1px;
}

/* ── Checkbox ───────────────────────────────────────────── */
.f-checkbox-row {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 9px 12px;
    background: rgba(201,169,122,0.06);
    border: 1px solid rgba(201,169,122,0.2);
    border-radius: 8px;
    cursor: pointer;
}
.f-checkbox-row input[type="checkbox"] {
    width: 15px;
    height: 15px;
    accent-color: #c9a97a;
    cursor: pointer;
    flex-shrink: 0;
}
.f-checkbox-row label {
    font-size: 12px;
    color: #475569;
    cursor: pointer;
    font-weight: 500;
    margin: 0;
}

/* ── Anyag sor ──────────────────────────────────────────── */
.anyag-par {
    display: grid;
    grid-template-columns: 1fr auto auto;
    gap: 8px;
    align-items: center;
}
.anyag-par .f-input { min-width: 80px; }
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

/* ── Submit area ────────────────────────────────────────── */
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

/* ── Signature pad override ─────────────────────────────── */
.sig-wrap {
    margin-top: 4px;
}
.sig-wrap .signature-pad {
    border: 1.5px solid #e2e8f0;
    border-radius: 10px;
    overflow: hidden;
}
.sig-wrap .signature-pad--body canvas {
    border-radius: 0;
}

/* ── Responsive ─────────────────────────────────────────── */
@media (max-width: 768px) {
    .form-grid { grid-template-columns: 1fr; }
    .form-card-full { grid-column: 1; }
    .f-row { grid-template-columns: 1fr; }
    .anyag-par { grid-template-columns: 1fr auto auto; }
}
@media (max-width: 480px) {
    .form-card-body { padding: 14px; }
    .form-submit-bar { flex-direction: column; align-items: stretch; }
}
</style>

<div class="page-header">
    <h1><i class="fas fa-clipboard-plus"></i> Új megrendelés</h1>
    <a href="{{ route('megrendeles.index') }}" class="btn-back">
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

<form id="createForm" action="{{ route('megrendeles.store') }}" method="POST">
@csrf

{{-- ── ROW 1: Ügyfél adatok + Helyszín ── --}}
<div class="form-grid">

    {{-- Ügyfél --}}
    <div class="form-card">
        <div class="form-card-header">
            <div class="form-card-header-icon"><i class="fas fa-user"></i></div>
            <div class="form-card-title">Ügyfél kiválasztása</div>
        </div>
        <div class="form-card-body">
            <div class="f-group">
                <div class="f-label"><i class="fas fa-user"></i> Ügyfél <span class="req">*</span></div>
                <select name="ugyfel_id" id="ugyfel_id" class="f-select ugyfel-select">
                    <option value="">— Keressen ügyfelet —</option>
                    @foreach ($ugyfelek as $ugyfel)
                        <option value="{{ $ugyfel->id }}"
                                data-nev="{{ $ugyfel->nev }}"
                                data-varos-id="{{ $ugyfel->varos_id }}"
                                data-utca="{{ $ugyfel->szamlazasi_cim }}"
                                {{ old('ugyfel_id') == $ugyfel->id ? 'selected' : '' }}>
                            #{{ $ugyfel->id }} – {{ $ugyfel->nev }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="f-checkbox-row">
                <input type="checkbox" id="ugyfelAdatokMatch" />
                <label for="ugyfelAdatokMatch">Az ügyfél adatai megegyeznek a megrendelésnél is</label>
            </div>

            <div class="f-row">
                <div class="f-group">
                    <div class="f-label"><i class="fas fa-file-signature"></i> Megrendelő neve <span class="req">*</span></div>
                    <input type="text" name="megrendeles_nev" id="megrendeles_nev"
                           class="f-input" value="{{ old('megrendeles_nev') }}"
                           placeholder="Megrendelő teljes neve">
                </div>
                <div class="f-group">
                    <div class="f-label"><i class="fas fa-toggle-on"></i> Státusz <span class="req">*</span></div>
                    <select name="statusz" id="statusz" class="f-select">
                        <option value="Folyamatban" {{ old('statusz', 'Folyamatban') == 'Folyamatban' ? 'selected' : '' }}>Folyamatban</option>
                        <option value="Számlára vár" {{ old('statusz') == 'Számlára vár' ? 'selected' : '' }}>Számlára vár</option>
                    </select>
                    <div class="f-hint">A „Fizetésre vár" és „Befejezve" státuszt a rendszer automatikusan állítja.</div>
                </div>
            </div>

            {{-- Végösszeg és határidő a Számla rendszerben kezelendő --}}
            <div class="f-hint" style="margin-top:6px;padding:10px 14px;background:rgba(201,169,122,0.08);border-radius:8px;border:1px solid rgba(201,169,122,0.25);">
                <i class="fas fa-info-circle" style="color:#a07848;"></i>
                A fizetési összeget és határidőt a megrendelés mentése után a <strong>Számla kiállítása</strong> funkcióban lehet megadni.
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
                <select name="varos_id" id="varos-select-megrendeles-create" class="f-select varos-select">
                    <option value="">— Keressen irányítószámra vagy városra —</option>
                    @foreach ($varosok as $varos)
                        <option value="{{ $varos->id }}"
                                {{ old('varos_id') == $varos->id ? 'selected' : '' }}>
                            {{ $varos->Irny_szam }} {{ $varos->nev }}
                        </option>
                    @endforeach
                </select>
                <div class="varos-ujvaros-panel" data-for="varos-select-megrendeles-create" style="display:none;">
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
                       class="f-input" value="{{ old('utca_hazszam') }}"
                       placeholder="pl. Kossuth utca 12.">
            </div>
        </div>
    </div>

    {{-- ── ROW 2: Munka adatai (full width) ── --}}
    <div class="form-card form-card-full">
        <div class="form-card-header">
            <div class="form-card-header-icon"><i class="fas fa-tools"></i></div>
            <div class="form-card-title">Munka adatai</div>
        </div>
        <div class="form-card-body">
            <div class="f-row">
                <div class="f-group">
                    <div class="f-label"><i class="fas fa-cogs"></i> Szolgáltatás <span class="req">*</span></div>
                    <select name="szolgaltatas_id" id="szolgaltatas_id" class="f-select">
                        <option value="">— Válassz szolgáltatást —</option>
                        @foreach ($szolgaltatasok as $szo)
                            <option value="{{ $szo->id }}"
                                    {{ old('szolgaltatas_id') == $szo->id ? 'selected' : '' }}>
                                {{ $szo->tipus }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="f-group">
                    <div class="f-label"><i class="fas fa-hard-hat"></i> Szerelő <span class="req">*</span></div>
                    <select name="szerelo_id" id="szerelo_id" class="f-select">
                        <option value="">— Előbb válassz szolgáltatást —</option>
                    </select>
                    <div class="f-hint">A szerelő lista a szolgáltatás alapján töltődik be.</div>
                </div>
            </div>

            <div class="f-row">
                <div class="f-group">
                    <div class="f-label"><i class="fas fa-calendar-alt"></i> Munkakezdés <span class="req">*</span></div>
                    <input type="datetime-local" name="munkakezdes_idopontja" id="munkakezdes_idopontja"
                           class="f-input" value="{{ old('munkakezdes_idopontja') }}">
                </div>
                <div class="f-group">
                    <div class="f-label"><i class="fas fa-calendar-check"></i> Befejezés <span class="req">*</span></div>
                    <input type="datetime-local" name="munkabefejezes_idopontja" id="munkabefejezes_idopontja"
                           class="f-input" value="{{ old('munkabefejezes_idopontja') }}">
                </div>
            </div>

            <div class="f-group">
                <div class="f-label"><i class="fas fa-align-left"></i> Munka leírása</div>
                <textarea name="leiras" id="leiras" class="f-textarea"
                          placeholder="Opcionális megjegyzés a munkáról...">{{ old('leiras') }}</textarea>
            </div>
        </div>
    </div>

    {{-- ── Anyagok ── --}}
    <div class="form-card form-card-full">
        <div class="form-card-header">
            <div class="form-card-header-icon"><i class="fas fa-boxes"></i></div>
            <div class="form-card-title">Felhasznált anyagok</div>
        </div>
        <div class="form-card-body">
            <div id="anyagokContainer" style="display:flex;flex-direction:column;gap:8px;">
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
            </div>
            <button type="button" id="addAnyag" class="btn-add-anyag">
                <i class="fas fa-plus"></i> Anyag hozzáadása
            </button>
        </div>
    </div>

    {{-- ── Aláírás ── --}}
    <div class="form-card form-card-full">
        <div class="form-card-header">
            <div class="form-card-header-icon"><i class="fas fa-pen-nib"></i></div>
            <div class="form-card-title">Ügyfél aláírása</div>
        </div>
        <div class="form-card-body">
            <div class="sig-wrap">
                @include('signaturePad')
                <input type="hidden" name="alairas" id="alairas">
            </div>
        </div>
    </div>

</div>

{{-- ── Submit ── --}}
<div class="form-submit-bar">
    <button id="saveButton" type="submit" data-action="save-png" class="btn-save">
        <i class="fas fa-save"></i> Mentés új megrendelésként
    </button>
    <a href="{{ route('megrendeles.index') }}" class="btn-back">
        <i class="fas fa-times"></i> Mégsem
    </a>
</div>

</form>

<script>
$(function () {

    // ── Select2: Ügyfél ──
    $('#ugyfel_id').select2({
        placeholder: '— Keressen ügyfelet —',
        allowClear: true,
        width: '100%',
    });

    // ── Select2: Anyagok (segédfüggvény, dinamikus sorokhoz is) ──
    function initAnyagSelect2($el) {
        $el.select2({
            placeholder: '— Válassz anyagot —',
            allowClear: true,
            width: '100%',
        });
    }
    initAnyagSelect2($('.anyagSelect'));

    // ── Ügyfél adatok átvitele ──
    const matchCheckbox = document.getElementById('ugyfelAdatokMatch');
    const nevInput      = document.getElementById('megrendeles_nev');
    const $varosSelect  = $('#varos-select-megrendeles-create');
    const utcaInput     = document.getElementById('utca_hazszam');

    function fillCustomerData() {
        const $opt = $('#ugyfel_id option:selected');
        if ($opt.val() && matchCheckbox.checked) {
            nevInput.value  = $opt.data('nev') || '';
            utcaInput.value = $opt.data('utca') || '';
            $varosSelect.val($opt.data('varos-id')).trigger('change');
        } else {
            nevInput.value  = '';
            utcaInput.value = '';
            $varosSelect.val(null).trigger('change');
        }
    }
    $('#ugyfel_id').on('change', fillCustomerData);
    matchCheckbox.addEventListener('change', fillCustomerData);

    // ── Szerelők betöltése ──
    const szolgaltatasSelect = document.getElementById('szolgaltatas_id');
    const szereloSelect      = document.getElementById('szerelo_id');

    szolgaltatasSelect.addEventListener('change', function () {
        const id = this.value;
        szereloSelect.innerHTML = '<option value="">Betöltés...</option>';
        fetch(`/szolgaltatas-szerelok/${id}`)
            .then(r => r.json())
            .then(data => {
                szereloSelect.innerHTML = '<option value="">— Válassz szerelőt —</option>';
                data.forEach(s => {
                    szereloSelect.innerHTML += `<option value="${s.id}">${s.nev}</option>`;
                });
            })
            .catch(() => {
                szereloSelect.innerHTML = '<option value="">Hiba a betöltésnél</option>';
            });
    });

    // ── Anyag sor klónozás ──
    const container = document.getElementById('anyagokContainer');

    document.getElementById('addAnyag').addEventListener('click', function () {
        const firstRow   = container.firstElementChild;
        const $firstSel  = $(firstRow).find('.anyagSelect');

        // Select2 destroy a template-en, hogy a clone ne vigye magával
        $firstSel.select2('destroy');
        const newRow = firstRow.cloneNode(true);
        // Visszaállítjuk Select2-t az eredetin
        initAnyagSelect2($firstSel);

        // Új sor nullázása + Select2 init
        const $newSel = $(newRow).find('.anyagSelect');
        $newSel.val('');
        $(newRow).find('input[type=number]').val('');
        container.appendChild(newRow);
        initAnyagSelect2($newSel);
    });

    container.addEventListener('click', function (e) {
        const btn = e.target.closest('.removeAnyag');
        if (!btn) return;
        const rows = container.querySelectorAll('.anyag-par');
        if (rows.length > 1) {
            const row = btn.closest('.anyag-par');
            $(row).find('.anyagSelect').select2('destroy');
            row.remove();
        } else {
            const row = btn.closest('.anyag-par');
            $(row).find('.anyagSelect').val(null).trigger('change');
            row.querySelector('input[type=number]').value = '';
        }
    });
});
</script>

@endsection
