@extends('ujLayout')

@section('content')

<div class="page-header">
    <h1><i class="fas fa-history"></i> Eseménynapló</h1>
</div>

{{-- Szűrők --}}
<form method="GET" action="{{ route('esemeny_log.index') }}" class="page-toolbar" style="flex-wrap:wrap;gap:8px;align-items:flex-end;">
    <select name="modul" style="padding:7px 10px;border:1px solid #e2e8f0;border-radius:6px;font-size:13px;">
        <option value="">Összes modul</option>
        @foreach($modulok as $m)
            <option value="{{ $m }}" @selected(request('modul') === $m)>{{ strtoupper($m) }}</option>
        @endforeach
    </select>

    <select name="user_id" style="padding:7px 10px;border:1px solid #e2e8f0;border-radius:6px;font-size:13px;">
        <option value="">Összes felhasználó</option>
        @foreach($felhasznalok as $f)
            <option value="{{ $f->id }}" @selected(request('user_id') == $f->id)>{{ $f->nev }}</option>
        @endforeach
    </select>

    <input type="date" name="datum_tol" value="{{ request('datum_tol') }}"
           title="Ettől"
           style="padding:7px 10px;border:1px solid #e2e8f0;border-radius:6px;font-size:13px;">
    <input type="date" name="datum_ig" value="{{ request('datum_ig') }}"
           title="Eddig"
           style="padding:7px 10px;border:1px solid #e2e8f0;border-radius:6px;font-size:13px;">

    <input type="text" name="kereses" value="{{ request('kereses') }}"
           placeholder="Keresés eseményre, leírásra…"
           style="padding:7px 10px;border:1px solid #e2e8f0;border-radius:6px;font-size:13px;min-width:220px;">

    <button type="submit" class="add-btn" style="background:#3b82f6;">
        <i class="fas fa-filter"></i> Szűrés
    </button>
    @if(request()->hasAny(['modul','user_id','datum_tol','datum_ig','kereses']))
        <a href="{{ route('esemeny_log.index') }}" class="add-btn" style="background:#64748b;">
            <i class="fas fa-times"></i> Törlés
        </a>
    @endif
</form>

<p style="font-size:13px;color:#64748b;margin:8px 0 4px;">
    Összesen: <strong>{{ $logok->total() }}</strong> bejegyzés
</p>

<div class="table-wrapper">
<table class="data-table">
    <thead>
        <tr>
            <th>#</th>
            <th>Modul</th>
            <th>Esemény</th>
            <th>Leírás</th>
            <th>Felhasználó</th>
            <th>Megrendelés</th>
            <th>IP</th>
            <th>Időpont</th>
            <th></th>
        </tr>
    </thead>
    <tbody>
        @forelse($logok as $log)
            <tr>
                <td><span class="table-id">#{{ $log->log_id }}</span></td>
                <td>
                    @php
                        $colors = [
                            'auth'         => ['bg'=>'#fee2e2','c'=>'#991b1b'],
                            'adat'         => ['bg'=>'#e0f2fe','c'=>'#0369a1'],
                            'ha'           => ['bg'=>'#dbeafe','c'=>'#1d4ed8'],
                            'szerviz'      => ['bg'=>'#fef3c7','c'=>'#92400e'],
                            'pdf'          => ['bg'=>'#f3e8ff','c'=>'#6b21a8'],
                            'emlekezteteto'=> ['bg'=>'#ffedd5','c'=>'#c2410c'],
                            'fizetes'      => ['bg'=>'#dcfce7','c'=>'#166534'],
                            'rendszer'     => ['bg'=>'#f1f5f9','c'=>'#475569'],
                            'webhook'      => ['bg'=>'#fce7f3','c'=>'#9d174d'],
                        ];
                        $col = $colors[$log->modul] ?? ['bg'=>'#f1f5f9','c'=>'#475569'];
                    @endphp
                    <span class="badge" style="background:{{ $col['bg'] }};color:{{ $col['c'] }};font-size:11px;">
                        {{ strtoupper($log->modul) }}
                    </span>
                </td>
                <td style="font-size:12px;color:#475569;font-family:monospace;">{{ $log->esemeny_tipus }}</td>
                <td style="max-width:280px;font-size:13px;">
                    {{ \Illuminate\Support\Str::limit($log->leiras ?? '—', 80) }}
                </td>
                <td style="font-size:13px;">
                    @if($log->user_nev)
                        <i class="fas fa-user" style="color:#94a3b8;font-size:11px;"></i>
                        {{ $log->user_nev }}
                    @else
                        <span style="color:#94a3b8;font-size:12px;">— rendszer —</span>
                    @endif
                </td>
                <td style="font-size:13px;">
                    @if($log->megrendeles_id)
                        <a href="{{ route('megrendeles.show', $log->megrendeles_id) }}"
                           style="color:#3b82f6;">#{{ $log->megrendeles_id }}</a>
                        @if($log->megrendeles_nev)
                            <br><span style="font-size:11px;color:#94a3b8;">{{ \Illuminate\Support\Str::limit($log->megrendeles_nev, 30) }}</span>
                        @endif
                    @else
                        <span style="color:#94a3b8;">—</span>
                    @endif
                </td>
                <td style="font-size:12px;color:#94a3b8;font-family:monospace;">{{ $log->ip_cim ?? '—' }}</td>
                <td style="white-space:nowrap;">
                    <span style="font-size:12px;color:#334155;">
                        {{ \Carbon\Carbon::parse($log->created_at)->format('Y.m.d') }}
                    </span><br>
                    <span style="font-size:11px;color:#94a3b8;">
                        {{ \Carbon\Carbon::parse($log->created_at)->format('H:i:s') }}
                    </span>
                </td>
                <td>
                    @if($log->metadata)
                        <button type="button"
                                onclick="toggleMeta({{ $log->log_id }})"
                                style="border:none;background:none;cursor:pointer;color:#3b82f6;font-size:12px;padding:2px 6px;">
                            <i class="fas fa-code"></i>
                        </button>
                    @endif
                </td>
            </tr>
            @if($log->metadata)
                <tr id="meta-{{ $log->log_id }}" style="display:none;background:#f8fafc;">
                    <td colspan="9" style="padding:8px 16px;">
                        <pre style="margin:0;font-size:12px;color:#334155;background:#f1f5f9;padding:8px 12px;border-radius:6px;overflow-x:auto;">{{ json_encode(json_decode($log->metadata), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                    </td>
                </tr>
            @endif
        @empty
            <tr>
                <td colspan="9" class="empty-state">Nincs megjeleníthető bejegyzés.</td>
            </tr>
        @endforelse
    </tbody>
</table>
</div>

<div style="margin-top:16px;">
    {{ $logok->links() }}
</div>

<script>
function toggleMeta(id) {
    const row = document.getElementById('meta-' + id);
    if (row) row.style.display = row.style.display === 'none' ? '' : 'none';
}
</script>

@endsection
