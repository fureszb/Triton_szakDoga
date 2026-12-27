@extends('ujLayout')

@section('content')

<div class="page-header">
    <h1><i class="fas fa-plus-circle"></i> Új szervizbejelentés</h1>
    <a href="{{ route('szerviz.index') }}" class="btn-back">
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

<form action="{{ route('szerviz.store') }}" method="POST"
      style="max-width:680px;background:#fff;border-radius:12px;border:1px solid #e8edf2;box-shadow:0 1px 4px rgba(0,0,0,0.05);overflow:hidden;">
@csrf

    <div style="padding:16px 22px;border-bottom:1px solid #f1f5f9;background:linear-gradient(90deg,rgba(201,169,122,0.07) 0%,rgba(201,169,122,0.01) 100%);">
        <div style="font-size:14px;font-weight:700;color:#1e293b;display:flex;align-items:center;gap:8px;">
            <span style="width:32px;height:32px;border-radius:8px;background:rgba(201,169,122,0.15);color:#a07848;display:inline-flex;align-items:center;justify-content:center;font-size:13px;">
                <i class="fas fa-tools"></i>
            </span>
            Hibajelentés adatai
        </div>
    </div>

    <div style="padding:22px;display:flex;flex-direction:column;gap:18px;">

        <div style="display:flex;flex-direction:column;gap:5px;">
            <label class="f-label"><i class="fas fa-clipboard-list"></i> Megrendelés <span style="color:#ef4444;">*</span></label>
            <select name="megrendeles_id" class="f-select" required>
                <option value="">— Válassz megrendelést —</option>
                @foreach ($megrendelesek as $m)
                    <option value="{{ $m->id }}" {{ old('megrendeles_id') == $m->id ? 'selected' : '' }}>
                        #{{ str_pad($m->id, 5, '0', STR_PAD_LEFT) }} – {{ $m->megrendeles_nev }}
                    </option>
                @endforeach
            </select>
            <div class="f-hint">Melyik telepített rendszeredhez kapcsolódik a probléma?</div>
        </div>

        <div style="display:flex;flex-direction:column;gap:5px;">
            <label class="f-label"><i class="fas fa-heading"></i> Probléma rövid leírása <span style="color:#ef4444;">*</span></label>
            <input type="text" name="cim" class="f-input" maxlength="255"
                   value="{{ old('cim') }}" placeholder="pl. Mozgásérzékelő nem reagál" required>
        </div>

        <div style="display:flex;flex-direction:column;gap:5px;">
            <label class="f-label"><i class="fas fa-align-left"></i> Részletes leírás <span style="color:#ef4444;">*</span></label>
            <textarea name="leiras" class="f-textarea" rows="6" maxlength="3000" required
                      placeholder="Írd le részletesen: mikor kezdődött, mit tapasztaltál, milyen körülmények között...">{{ old('leiras') }}</textarea>
            <div class="f-hint">Minél részletesebb, annál gyorsabban tudjuk megoldani.</div>
        </div>

        <div style="display:flex;flex-direction:column;gap:5px;">
            <label class="f-label"><i class="fas fa-exclamation-circle"></i> Prioritás</label>
            <div style="display:flex;gap:12px;">
                <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-size:13px;color:#334155;padding:10px 16px;border-radius:8px;border:1.5px solid {{ old('prioritas','normal')==='normal' ? '#c9a97a' : '#e2e8f0' }};background:{{ old('prioritas','normal')==='normal' ? 'rgba(201,169,122,0.08)' : '#fff' }};" id="label-normal">
                    <input type="radio" name="prioritas" value="normal" {{ old('prioritas','normal')==='normal' ? 'checked' : '' }} onchange="highlightPrioritas(this)">
                    <span><i class="fas fa-circle" style="color:#64748b;font-size:10px;"></i> Normál</span>
                </label>
                <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-size:13px;color:#334155;padding:10px 16px;border-radius:8px;border:1.5px solid {{ old('prioritas')==='surgos' ? '#dc2626' : '#e2e8f0' }};background:{{ old('prioritas')==='surgos' ? 'rgba(239,68,68,0.07)' : '#fff' }};" id="label-surgos">
                    <input type="radio" name="prioritas" value="surgos" {{ old('prioritas')==='surgos' ? 'checked' : '' }} onchange="highlightPrioritas(this)">
                    <span><i class="fas fa-exclamation-circle" style="color:#dc2626;font-size:10px;"></i> Sürgős</span>
                </label>
            </div>
        </div>

    </div>

    <div style="padding:16px 22px;border-top:1px solid #f1f5f9;display:flex;gap:10px;">
        <button type="submit" class="btn-save">
            <i class="fas fa-paper-plane"></i> Bejelentés küldése
        </button>
        <a href="{{ route('szerviz.index') }}" class="btn-back">
            <i class="fas fa-times"></i> Mégsem
        </a>
    </div>
</form>

<script>
function highlightPrioritas(el) {
    document.getElementById('label-normal').style.borderColor = '#e2e8f0';
    document.getElementById('label-normal').style.background = '#fff';
    document.getElementById('label-surgos').style.borderColor = '#e2e8f0';
    document.getElementById('label-surgos').style.background = '#fff';
    if (el.value === 'normal') {
        document.getElementById('label-normal').style.borderColor = '#c9a97a';
        document.getElementById('label-normal').style.background = 'rgba(201,169,122,0.08)';
    } else {
        document.getElementById('label-surgos').style.borderColor = '#dc2626';
        document.getElementById('label-surgos').style.background = 'rgba(239,68,68,0.07)';
    }
}
</script>

@endsection
