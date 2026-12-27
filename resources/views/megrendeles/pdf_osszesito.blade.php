@php
    $fontDir = str_replace('\\', '/', base_path('vendor/dompdf/dompdf/lib/fonts'));
@endphp
<!DOCTYPE html>
<html lang="hu">
<head>
<meta charset="UTF-8">
<meta http-equiv="Content-Type" content="text/html; charset=utf-8">
<style>
    @font-face {
        font-family: 'DejaVu Sans';
        font-style: normal;
        font-weight: normal;
        src: url('file:///{{ $fontDir }}/DejaVuSans.ttf') format('truetype');
    }
    @font-face {
        font-family: 'DejaVu Sans';
        font-style: normal;
        font-weight: bold;
        src: url('file:///{{ $fontDir }}/DejaVuSans-Bold.ttf') format('truetype');
    }
    * { margin: 0; padding: 0; box-sizing: border-box; }
    @page { margin: 0; size: A4 portrait; }
    body {
        font-family: 'DejaVu Sans', Arial, sans-serif;
        font-size: 9pt;
        color: #1a1a1a;
        background: #fff;
    }

    /* ── Fejléc ────────────────────────────────── */
    .header {
        background: #0f1209;
        padding: 28px 36px 22px;
    }
    .header-inner { display: table; width: 100%; }
    .header-left  { display: table-cell; vertical-align: middle; width: 55%; }
    .header-right { display: table-cell; vertical-align: middle; text-align: right; width: 45%; }
    .logo-row  { display: table; margin-bottom: 6px; }
    .logo-icon {
        display: table-cell; vertical-align: middle;
        width: 42px; height: 42px;
        background: linear-gradient(135deg, #16a34a, #c9a97a);
        border-radius: 10px; text-align: center; line-height: 42px;
        font-size: 20px; color: #fff; font-weight: 900; margin-right: 10px;
    }
    .logo-text  { display: table-cell; vertical-align: middle; padding-left: 10px; }
    .logo-name  { font-size: 15pt; font-weight: 900; color: #e8d5b7; letter-spacing: 1.5px; text-transform: uppercase; }
    .logo-name span { color: #4ade80; }
    .logo-tagline { font-size: 7.5pt; color: #8a9478; letter-spacing: 0.5px; margin-top: 2px; }
    .doc-type-badge {
        display: inline-block;
        background: #c9a97a; color: #0a0d08;
        font-size: 8.5pt; font-weight: 900; letter-spacing: 1px;
        text-transform: uppercase; padding: 4px 12px; border-radius: 4px; margin-top: 8px;
    }
    .header-szam       { color: #4ade80; font-size: 20pt; font-weight: 900; letter-spacing: 0.5px; }
    .header-szam-label { color: #8a9478; font-size: 7.5pt; text-transform: uppercase; letter-spacing: 0.8px; margin-bottom: 2px; }

    /* ── Accent sáv ────────────────────────────── */
    .accent-bar { height: 4px; background: linear-gradient(90deg, #16a34a, #4ade80, #c9a97a, #e8d5b7); }

    /* ── Tartalom ──────────────────────────────── */
    .content { padding: 28px 36px; }

    /* Meta sor */
    .meta-row { display: table; width: 100%; margin-bottom: 22px; border-bottom: 1px solid #e8edf2; padding-bottom: 18px; }
    .meta-col { display: table-cell; vertical-align: top; width: 25%; }
    .meta-label { font-size: 7pt; font-weight: 700; text-transform: uppercase; letter-spacing: 0.6px; color: #94a3b8; margin-bottom: 3px; }
    .meta-value { font-size: 9pt; font-weight: 700; color: #1e293b; }
    .meta-value.green { color: #16a34a; }

    /* Felek */
    .parties-row { display: table; width: 100%; margin-bottom: 22px; background: #f8fafc; border-radius: 8px; border: 1px solid #e8edf2; overflow: hidden; }
    .party-col { display: table-cell; vertical-align: top; width: 50%; padding: 16px 18px; }
    .party-col:first-child { border-right: 1px solid #e8edf2; }
    .party-role { font-size: 7pt; font-weight: 900; text-transform: uppercase; letter-spacing: 1px; color: #16a34a; margin-bottom: 8px; }
    .party-name { font-size: 11pt; font-weight: 900; color: #0f172a; margin-bottom: 5px; }
    .party-line { font-size: 8.5pt; color: #475569; line-height: 1.7; }
    .party-line span { color: #94a3b8; font-weight: 600; font-size: 7.5pt; }

    /* Szekció fejléc */
    .section-header {
        background: #0f1209;
        color: #8a9478;
        font-size: 7pt;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 1px;
        padding: 7px 10px;
        margin-bottom: 0;
        border-radius: 4px 4px 0 0;
    }

    /* Munkák táblázat */
    .munka-table { width: 100%; border-collapse: collapse; margin-bottom: 22px; font-size: 8.5pt; }
    .munka-table thead tr { background: #0f1209; color: #8a9478; }
    .munka-table thead th { padding: 8px 10px; font-size: 7pt; font-weight: 700; text-transform: uppercase; letter-spacing: 0.7px; text-align: left; }
    .munka-table tbody tr { border-bottom: 1px solid #f1f5f9; }
    .munka-table tbody tr:nth-child(even) { background: #f8fafc; }
    .munka-table tbody td { padding: 9px 10px; color: #334155; vertical-align: top; }
    .badge-szolg {
        display: inline-block; font-size: 6.5pt; font-weight: 700;
        border-radius: 3px; padding: 1px 6px; text-transform: uppercase;
        background: rgba(59,130,246,0.1); color: #2563eb;
    }

    /* Anyagok táblázat */
    .anyag-table { width: 100%; border-collapse: collapse; margin-bottom: 22px; font-size: 8.5pt; }
    .anyag-table thead tr { background: #0f1209; color: #8a9478; }
    .anyag-table thead th { padding: 8px 10px; font-size: 7pt; font-weight: 700; text-transform: uppercase; letter-spacing: 0.7px; text-align: left; }
    .anyag-table thead th:last-child { text-align: right; }
    .anyag-table tbody tr { border-bottom: 1px solid #f1f5f9; }
    .anyag-table tbody tr:nth-child(even) { background: #f8fafc; }
    .anyag-table tbody td { padding: 9px 10px; color: #334155; }
    .anyag-table tbody td:last-child { text-align: right; font-weight: 600; }
    .badge-anyag {
        display: inline-block; font-size: 6.5pt; font-weight: 700;
        border-radius: 3px; padding: 1px 6px; text-transform: uppercase;
        background: rgba(201,169,122,0.15); color: #a07848;
    }

    /* Összesítő doboz */
    .osszesito-box {
        display: table; width: 100%;
        background: rgba(201,169,122,0.07);
        border: 1px solid rgba(201,169,122,0.25);
        border-radius: 8px; padding: 14px 18px; margin-bottom: 24px;
    }
    .osszesito-col { display: table-cell; vertical-align: middle; width: 33.3%; }
    .osszesito-label { font-size: 7pt; font-weight: 700; color: #8a9478; text-transform: uppercase; letter-spacing: 0.6px; margin-bottom: 3px; }
    .osszesito-value { font-size: 11pt; font-weight: 900; color: #1e293b; }
    .osszesito-value.green { color: #16a34a; }

    /* Lábléc */
    .footer { background: #0f1209; padding: 14px 36px; display: table; width: 100%; margin-top: 30px; }
    .footer-left  { display: table-cell; vertical-align: middle; width: 50%; }
    .footer-right { display: table-cell; vertical-align: middle; width: 50%; text-align: right; }
    .footer-text  { font-size: 7.5pt; color: #8a9478; line-height: 1.7; }
    .footer-brand { font-size: 9pt; font-weight: 900; color: #4ade80; letter-spacing: 1px; margin-bottom: 2px; }
</style>
</head>
<body>

@php
    $ugyfel      = $megrendeles->ugyfel;
    $munkak      = $megrendeles->munkak->load(['szerelo', 'szolgaltatas', 'felhasznaltAnyagok.anyag']);
    $osszesMunka = $munkak->count();
    $osszesMunkaOra = $munkak->sum(function($m) {
        if ($m->munkakezdes_idopontja && $m->munkabefejezes_idopontja) {
            return round(\Carbon\Carbon::parse($m->munkakezdes_idopontja)
                ->diffInMinutes(\Carbon\Carbon::parse($m->munkabefejezes_idopontja)) / 60, 1);
        }
        return 0;
    });
    $osszesFaAnyag = $munkak->flatMap(fn($m) => $m->felhasznaltAnyagok)->count();
    $megrendelesNum = 'TRITON-MR-' . str_pad($megrendeles->id, 5, '0', STR_PAD_LEFT);
@endphp

{{-- FEJLÉC --}}
<div class="header">
    <div class="header-inner">
        <div class="header-left">
            <div class="logo-row">
                <div class="logo-icon">T</div>
                <div class="logo-text">
                    <div class="logo-name">TRITON <span>SECURITY</span></div>
                    <div class="logo-tagline">Okos otthon automatizáció &amp; AI biztonsági rendszerek</div>
                </div>
            </div>
            <div><span class="doc-type-badge">Munkaigazolás &amp; Összesítő</span></div>
        </div>
        <div class="header-right">
            <div class="header-szam-label">Megrendelés azonosítója</div>
            <div class="header-szam">{{ $megrendelesNum }}</div>
        </div>
    </div>
</div>
<div class="accent-bar"></div>

{{-- TARTALOM --}}
<div class="content">

    {{-- Meta sor --}}
    <div class="meta-row">
        <div class="meta-col">
            <div class="meta-label">Megrendelés neve</div>
            <div class="meta-value">{{ $megrendeles->megrendeles_nev }}</div>
        </div>
        <div class="meta-col">
            <div class="meta-label">Helyszín</div>
            <div class="meta-value">
                {{ $megrendeles->varos ? $megrendeles->varos->Irny_szam . ' ' . $megrendeles->varos->nev : '—' }}
            </div>
        </div>
        <div class="meta-col">
            <div class="meta-label">Utca, házszám</div>
            <div class="meta-value">{{ $megrendeles->utca_hazszam ?? '—' }}</div>
        </div>
        <div class="meta-col">
            <div class="meta-label">Státusz</div>
            <div class="meta-value green">{{ $megrendeles->statusz }}</div>
        </div>
    </div>

    {{-- Kiállító + Ügyfél --}}
    <div class="parties-row">
        <div class="party-col">
            <div class="party-role">Kiállító</div>
            <div class="party-name">TRITON SECURITY KFT.</div>
            <div class="party-line"><span>Cím:</span> 1234 Budapest, Minta utca 1.</div>
            <div class="party-line"><span>Adószám:</span> 12345678-2-42</div>
            <div class="party-line"><span>Cégjsz.:</span> 01-09-123456</div>
            <div class="party-line"><span>Email:</span> info@tritonsecurity.hu</div>
            <div class="party-line"><span>Tel.:</span> +36 1 234 5678</div>
            <div class="party-line"><span>Kiállítva:</span> {{ now()->format('Y. m. d.') }}</div>
        </div>
        <div class="party-col">
            <div class="party-role">Ügyfél</div>
            <div class="party-name">{{ $ugyfel?->nev ?? 'Ismeretlen ügyfél' }}</div>
            @if($ugyfel?->szamlazasi_nev && $ugyfel->szamlazasi_nev !== $ugyfel->nev)
            <div class="party-line"><span>Számlázási név:</span> {{ $ugyfel->szamlazasi_nev }}</div>
            @endif
            @if($ugyfel?->szamlazasi_cim)
            <div class="party-line"><span>Számlázási cím:</span> {{ $ugyfel->szamlazasi_cim }}</div>
            @endif
            @if($ugyfel?->adoszam)
            <div class="party-line"><span>Adószám:</span> {{ $ugyfel->adoszam }}</div>
            @endif
            @if($ugyfel?->email)
            <div class="party-line"><span>Email:</span> {{ $ugyfel->email }}</div>
            @endif
            @if($ugyfel?->telefonszam)
            <div class="party-line"><span>Tel.:</span> {{ $ugyfel->telefonszam }}</div>
            @endif
        </div>
    </div>

    {{-- Munkák táblázat --}}
    <table class="munka-table">
        <thead>
            <tr>
                <th style="width:4%">#</th>
                <th style="width:22%">Szerelő</th>
                <th style="width:20%">Szolgáltatás</th>
                <th style="width:20%">Időszak</th>
                <th style="width:8%">Órák</th>
                <th style="width:26%">Leírás</th>
            </tr>
        </thead>
        <tbody>
            @forelse($munkak as $i => $munka)
            <tr>
                <td style="color:#94a3b8;">{{ $i + 1 }}</td>
                <td style="font-weight:600;">{{ $munka->szerelo?->nev ?? '—' }}</td>
                <td>
                    <span class="badge-szolg">{{ $munka->szolgaltatas?->tipus ?? '—' }}</span>
                </td>
                <td style="font-size:8pt;">
                    {{ \Carbon\Carbon::parse($munka->munkakezdes_idopontja)->format('Y.m.d H:i') }}<br>
                    <span style="color:#94a3b8;">–</span>
                    {{ \Carbon\Carbon::parse($munka->munkabefejezes_idopontja)->format('Y.m.d H:i') }}
                </td>
                <td style="text-align:center;font-weight:700;">
                    @php
                        $ora = round(\Carbon\Carbon::parse($munka->munkakezdes_idopontja)
                            ->diffInMinutes(\Carbon\Carbon::parse($munka->munkabefejezes_idopontja)) / 60, 1);
                    @endphp
                    {{ $ora }} h
                </td>
                <td style="font-size:8pt;color:#64748b;">{{ $munka->leiras ?? '—' }}</td>
            </tr>
            @empty
            <tr>
                <td colspan="6" style="text-align:center;padding:16px;color:#94a3b8;">Nincs rögzített munka.</td>
            </tr>
            @endforelse
        </tbody>
    </table>

    {{-- Felhasznált anyagok --}}
    <table class="anyag-table">
        <thead>
            <tr>
                <th style="width:4%">#</th>
                <th style="width:50%">Anyag neve</th>
                <th style="width:20%">Mértékegység</th>
                <th style="width:26%">Mennyiség</th>
            </tr>
        </thead>
        <tbody>
            @php $anyagSor = 0; @endphp
            @forelse($munkak as $munka)
                @foreach($munka->felhasznaltAnyagok as $fa)
                @php $anyagSor++; @endphp
                <tr>
                    <td style="color:#94a3b8;">{{ $anyagSor }}</td>
                    <td style="font-weight:600;">
                        {{ $fa->anyag?->nev ?? '—' }}
                        <span class="badge-anyag">Anyag</span>
                    </td>
                    <td>{{ $fa->anyag?->mertekegyseg ?? '—' }}</td>
                    <td style="text-align:right;font-weight:700;">{{ $fa->mennyiseg }}</td>
                </tr>
                @endforeach
            @empty
            @endforelse
            @if($anyagSor === 0)
            <tr>
                <td colspan="4" style="text-align:center;padding:16px;color:#94a3b8;">Nincs felhasznált anyag.</td>
            </tr>
            @endif
        </tbody>
    </table>

    {{-- Összesítő --}}
    <div class="osszesito-box">
        <div class="osszesito-col">
            <div class="osszesito-label">Elvégzett munkák</div>
            <div class="osszesito-value green">{{ $osszesMunka }} db</div>
        </div>
        <div class="osszesito-col">
            <div class="osszesito-label">Összes munkaóra</div>
            <div class="osszesito-value">{{ $osszesMunkaOra }} h</div>
        </div>
        <div class="osszesito-col">
            <div class="osszesito-label">Anyag tételek</div>
            <div class="osszesito-value">{{ $osszesFaAnyag }} sor</div>
        </div>
    </div>

</div>

{{-- LÁBLÉC --}}
<div class="footer">
    <div class="footer-left">
        <div class="footer-brand">TRITON SECURITY KFT.</div>
        <div class="footer-text">
            1234 Budapest, Minta utca 1. &nbsp;·&nbsp; +36 1 234 5678 &nbsp;·&nbsp; info@tritonsecurity.hu<br>
            Adószám: 12345678-2-42 &nbsp;·&nbsp; Cégjegyzékszám: 01-09-123456
        </div>
    </div>
    <div class="footer-right">
        <div class="footer-text" style="color:#4ade80;font-weight:700;">www.tritonsecurity.hu</div>
        <div class="footer-text" style="margin-top:4px;">
            Generálva: {{ now()->format('Y. m. d. H:i') }}<br>
            Dok.: {{ $megrendelesNum }}
        </div>
    </div>
</div>

</body>
</html>
