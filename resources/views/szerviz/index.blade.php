@extends('ujlayout')

@section('content')
@php $user = Auth::user(); @endphp

<div class="page-header">
    <h1><i class="fas fa-tools"></i> Szervizbejelentések</h1>
    <a href="{{ route('szerviz.create') }}" class="btn-save" style="text-decoration:none;">
        <i class="fas fa-plus"></i> Új bejelentés
    </a>
</div>

@if (session('success'))
    <div class="alert alert-success" style="margin-bottom:16px;">
        <i class="fas fa-check-circle"></i> {{ session('success') }}
    </div>
@endif

@if ($bejelentesek->isEmpty())
    <div class="empty-state">
        <i class="fas fa-tools"></i>
        <p>Még nincs szervizbejelentésed.</p>
        <a href="{{ route('szerviz.create') }}" class="btn-save" style="margin-top:12px;text-decoration:none;display:inline-flex;">
            <i class="fas fa-plus"></i> Első bejelentés
        </a>
    </div>
@else
    <div style="display:flex;flex-direction:column;gap:12px;">
        @foreach ($bejelentesek as $b)
        @php
            $colors = \App\Models\SzervizBejelentes::STATUSZ_COLOR;
            $labels = \App\Models\SzervizBejelentes::STATUSZ_LABEL;
            $c = $colors[$b->statusz] ?? '#64748b';
        @endphp
        <div style="background:#fff;border-radius:12px;border:1px solid #e8edf2;box-shadow:0 1px 4px rgba(0,0,0,0.05);padding:18px 22px;">
            <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:12px;flex-wrap:wrap;">
                <div style="flex:1;min-width:0;">
                    <div style="display:flex;align-items:center;gap:10px;margin-bottom:6px;flex-wrap:wrap;">
                        <span style="font-size:15px;font-weight:700;color:#1e293b;">{{ $b->cim }}</span>
                        @if($b->prioritas === 'surgos')
                            <span style="display:inline-flex;align-items:center;gap:4px;font-size:10px;font-weight:700;padding:2px 8px;border-radius:4px;background:rgba(239,68,68,0.1);color:#dc2626;border:1px solid rgba(239,68,68,0.25);text-transform:uppercase;letter-spacing:0.5px;">
                                <i class="fas fa-exclamation-circle"></i> Sürgős
                            </span>
                        @endif
                        <span style="display:inline-flex;align-items:center;gap:4px;font-size:10px;font-weight:700;padding:2px 8px;border-radius:4px;border:1px solid;text-transform:uppercase;letter-spacing:0.5px;color:{{ $c }};border-color:{{ $c }}20;background:{{ $c }}12;">
                            {{ $labels[$b->statusz] ?? $b->statusz }}
                        </span>
                    </div>
                    <div style="font-size:12px;color:#64748b;margin-bottom:8px;">
                        <i class="fas fa-clipboard-list" style="color:#c9a97a;margin-right:4px;"></i>
                        {{ $b->megrendeles?->megrendeles_nev ?? '—' }}
                        <span style="margin:0 8px;color:#e2e8f0;">|</span>
                        <i class="fas fa-clock" style="color:#c9a97a;margin-right:4px;"></i>
                        {{ $b->created_at->format('Y. m. d. H:i') }}
                    </div>
                    <div style="font-size:13px;color:#475569;line-height:1.6;">
                        {{ Str::limit($b->leiras, 160) }}
                    </div>
                    @if($b->admin_megjegyzes)
                    <div style="margin-top:10px;padding:10px 14px;background:rgba(201,169,122,0.07);border-left:3px solid #c9a97a;border-radius:0 6px 6px 0;font-size:12px;color:#475569;">
                        <div style="font-size:10px;font-weight:700;text-transform:uppercase;color:#a07848;letter-spacing:0.5px;margin-bottom:3px;">Admin válasz</div>
                        {{ $b->admin_megjegyzes }}
                    </div>
                    @endif
                </div>
            </div>
        </div>
        @endforeach
    </div>

    <div style="margin-top:20px;">
        {{ $bejelentesek->links() }}
    </div>
@endif

@endsection
