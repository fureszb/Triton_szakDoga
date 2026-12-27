@extends('ujLayout')

@section('content')

<div class="page-header">
    <h1><i class="fas fa-tools"></i> Szervizbejelentések kezelése</h1>
    <div style="display:flex;gap:8px;align-items:center;">
        @php $nyitott = $bejelentesek->where('statusz', '!=', 'lezarva')->where('statusz', '!=', 'megoldva')->count(); @endphp
        @if($nyitott > 0)
        <span style="display:inline-flex;align-items:center;gap:5px;font-size:12px;font-weight:700;padding:4px 12px;border-radius:6px;background:rgba(239,68,68,0.1);color:#dc2626;border:1px solid rgba(239,68,68,0.25);">
            <i class="fas fa-bell"></i> {{ $nyitott }} nyitott
        </span>
        @endif
    </div>
</div>

@if (session('success'))
    <div class="alert alert-success" style="margin-bottom:16px;">
        <i class="fas fa-check-circle"></i> {{ session('success') }}
    </div>
@endif

@if ($bejelentesek->isEmpty())
    <div class="empty-state">
        <i class="fas fa-tools"></i>
        <p>Nincs szervizbejelentés.</p>
    </div>
@else

<div style="display:flex;flex-direction:column;gap:14px;">
@foreach ($bejelentesek as $b)
@php
    $colors = \App\Models\SzervizBejelentes::STATUSZ_COLOR;
    $labels = \App\Models\SzervizBejelentes::STATUSZ_LABEL;
    $statuszok = \App\Models\SzervizBejelentes::STATUSZOK;
    $c = $colors[$b->statusz] ?? '#64748b';
    $lezart = in_array($b->statusz, ['megoldva', 'lezarva']);
@endphp
<div style="background:#fff;border-radius:12px;border:1px solid {{ $b->prioritas === 'surgos' ? 'rgba(239,68,68,0.3)' : '#e8edf2' }};box-shadow:0 1px 4px rgba(0,0,0,0.05);overflow:hidden;">

    {{-- Fejléc --}}
    <div style="padding:14px 20px;border-bottom:1px solid #f1f5f9;display:flex;align-items:center;gap:12px;flex-wrap:wrap;background:{{ $b->prioritas === 'surgos' ? 'rgba(239,68,68,0.04)' : 'rgba(201,169,122,0.04)' }};">
        <div style="flex:1;min-width:0;">
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                <span style="font-size:14px;font-weight:700;color:#1e293b;">{{ $b->cim }}</span>
                @if($b->prioritas === 'surgos')
                    <span style="font-size:10px;font-weight:700;padding:2px 8px;border-radius:4px;background:rgba(239,68,68,0.1);color:#dc2626;border:1px solid rgba(239,68,68,0.25);text-transform:uppercase;letter-spacing:0.5px;">
                        <i class="fas fa-exclamation-circle"></i> Sürgős
                    </span>
                @endif
                <span style="font-size:10px;font-weight:700;padding:2px 8px;border-radius:4px;border:1px solid;text-transform:uppercase;letter-spacing:0.5px;color:{{ $c }};border-color:{{ $c }}30;background:{{ $c }}15;">
                    {{ $labels[$b->statusz] ?? $b->statusz }}
                </span>
            </div>
            <div style="font-size:11px;color:#64748b;margin-top:4px;display:flex;gap:14px;flex-wrap:wrap;">
                <span><i class="fas fa-user" style="color:#c9a97a;"></i> {{ $b->ugyfel?->nev ?? '—' }}</span>
                <span><i class="fas fa-clipboard-list" style="color:#c9a97a;"></i> {{ $b->megrendeles?->megrendeles_nev ?? '—' }}</span>
                <span><i class="fas fa-clock" style="color:#c9a97a;"></i> {{ $b->created_at->format('Y. m. d. H:i') }}</span>
                @if($b->lezarva_at)
                    <span><i class="fas fa-check-circle" style="color:#16a34a;"></i> Lezárva: {{ $b->lezarva_at->format('Y. m. d.') }}</span>
                @endif
            </div>
        </div>
    </div>

    {{-- Tartalom --}}
    <div style="padding:16px 20px;display:grid;grid-template-columns:1fr 320px;gap:20px;">
        <div>
            <div style="font-size:12px;font-weight:700;text-transform:uppercase;color:#94a3b8;letter-spacing:0.5px;margin-bottom:6px;">Leírás</div>
            <div style="font-size:13px;color:#475569;line-height:1.65;white-space:pre-line;">{{ $b->leiras }}</div>
        </div>

        {{-- Admin form --}}
        @if(! $lezart)
        <form method="POST" action="{{ route('szerviz.admin.update', $b->id) }}"
              style="background:#f8fafc;border-radius:10px;border:1px solid #e8edf2;padding:16px;display:flex;flex-direction:column;gap:12px;align-self:start;">
            @csrf
            @method('PATCH')

            <div style="font-size:11px;font-weight:700;text-transform:uppercase;color:#64748b;letter-spacing:0.5px;">Státusz frissítése</div>

            <select name="statusz" style="width:100%;padding:8px 10px;border:1.5px solid #e2e8f0;border-radius:7px;font-size:13px;color:#334155;background:#fff;outline:none;">
                @foreach($statuszok as $s)
                    <option value="{{ $s }}" {{ $b->statusz === $s ? 'selected' : '' }}>
                        {{ $labels[$s] }}
                    </option>
                @endforeach
            </select>

            <textarea name="admin_megjegyzes"
                      style="width:100%;padding:8px 10px;border:1.5px solid #e2e8f0;border-radius:7px;font-size:13px;color:#334155;background:#fff;outline:none;resize:vertical;min-height:80px;font-family:inherit;box-sizing:border-box;"
                      placeholder="Válasz / megjegyzés az ügyfélnek (opcionális)...">{{ $b->admin_megjegyzes }}</textarea>

            <button type="submit" style="display:inline-flex;align-items:center;justify-content:center;gap:6px;padding:8px 14px;border-radius:8px;background:rgba(201,169,122,0.15);border:1.5px solid rgba(201,169,122,0.4);color:#a07848;font-size:12px;font-weight:700;cursor:pointer;">
                <i class="fas fa-save"></i> Mentés
            </button>
        </form>
        @else
        <div style="background:#f8fafc;border-radius:10px;border:1px solid #e8edf2;padding:16px;font-size:12px;color:#64748b;align-self:start;">
            @if($b->admin_megjegyzes)
            <div style="font-size:11px;font-weight:700;text-transform:uppercase;color:#94a3b8;letter-spacing:0.5px;margin-bottom:6px;">Admin megjegyzés</div>
            <div style="color:#475569;line-height:1.65;">{{ $b->admin_megjegyzes }}</div>
            @else
            <i class="fas fa-check-circle" style="color:#16a34a;margin-right:6px;"></i>Lezárt bejelentés.
            @endif
        </div>
        @endif
    </div>
</div>
@endforeach
</div>

<div style="margin-top:20px;">
    {{ $bejelentesek->links() }}
</div>
@endif

@endsection
