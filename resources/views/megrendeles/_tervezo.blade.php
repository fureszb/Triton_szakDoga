{{-- Okosotthon-terv a tervezőappból (csak Admin/Uzletkoto) --}}
@php
    $terv = $megrendeles->utolsoTerv;
    $allapot = $megrendeles->tervezo_allapot;
    // Törölt és újraküldött háznál a régi terv nem a mostani házé
    $regiHaz = $terv && $terv->haz_id !== $megrendeles->tervezo_haz_id;
    $ft = fn ($osszeg) => $osszeg === null ? 'nincs ára' : number_format($osszeg, 0, ',', ' ').' Ft';
@endphp
<div class="show-card show-card-full" id="tervezo-panel">
    <div class="show-card-header">
        <div class="show-card-icon"><i class="fas fa-drafting-compass"></i></div>
        <div class="show-card-title">Okosotthon-terv
            @if ($megrendeles->minta) <span style="margin-left:8px;padding:2px 8px;border-radius:6px;background:rgba(239,68,68,0.1);color:#dc2626;font-size:11px;font-weight:700;">MINTA</span> @endif
        </div>
        @if (\App\Services\TervezoService::beallitva())
        <div style="margin-left:auto;display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
            <form method="POST" action="{{ route('tervezo.kuldes', $megrendeles->id) }}" style="display:flex;gap:10px;align-items:center;">
                @csrf
                @if ($megrendeles->tervezo_haz_id === null)
                    <label style="font-size:12px;color:#64748b;"><input type="checkbox" name="minta" value="1" @checked($megrendeles->minta)> Fiktív adat (MINTA)</label>
                @endif
                <button type="submit" style="padding:6px 12px;border-radius:7px;background:rgba(201,169,122,0.1);border:1.5px solid rgba(201,169,122,0.35);color:#a07848;font-size:12px;font-weight:600;cursor:pointer;">
                    {{ $megrendeles->tervezo_haz_id === null ? 'Ház létrehozása a tervezőben' : 'Újraküldés' }}
                </button>
            </form>
            @if ($megrendeles->tervezo_haz_id !== null)
            <form method="POST" action="{{ route('tervezo.frissites', $megrendeles->id) }}">
                @csrf
                <button type="submit" style="padding:6px 12px;border-radius:7px;background:rgba(59,130,246,0.1);border:1.5px solid rgba(59,130,246,0.25);color:#2563eb;font-size:12px;font-weight:600;cursor:pointer;">Terv lekérése</button>
            </form>
            @endif
        </div>
        @endif
    </div>
    <div style="padding:16px 18px;font-size:13px;color:#334155;">
        @if (session('tervezo_siker')) <p role="status" style="color:#16a34a;margin:0 0 10px;">{{ session('tervezo_siker') }}</p> @endif
        @if (session('tervezo_hiba')) <p role="alert" style="color:#dc2626;margin:0 0 10px;">{{ session('tervezo_hiba') }}</p> @endif

        @if (! \App\Services\TervezoService::beallitva())
            <p style="margin:0 0 10px;color:#94a3b8;">A tervező kapcsolata nincs beállítva.</p>
        @elseif ($megrendeles->tervezo_haz_id === null)
            <p style="margin:0;color:#94a3b8;">Ehhez a megrendeléshez még nincs ház a tervezőben. Csak a megrendelés neve és a helyszín címe megy át.</p>
        @elseif (! $terv)
            <p style="margin:0;color:#94a3b8;">A ház megvan a tervezőben, jóváhagyott terv még nem érkezett.</p>
        @endif

        @if ($terv)
            <p style="margin:0 0 6px;"><strong>{{ $terv->verzio }}. jóváhagyott verzió</strong>, {{ $terv->terv['jovahagyta'] }}, {{ \Carbon\Carbon::parse($terv->terv['jovahagyva'])->setTimezone('Europe/Budapest')->format('Y-m-d H:i') }}</p>
            @if ($regiHaz)
                <p style="margin:0 0 6px;color:#dc2626;font-weight:600;">Ez a terv a tervezőben egy korábbi házhoz tartozik. A mostani háznak még nincs jóváhagyott terve, ebből ne szerelj.</p>
            @elseif (($allapot['allapot'] ?? null) === 'modositva')
                <p style="margin:0 0 6px;color:#d97706;font-weight:600;">A tervet a jóváhagyás óta módosítják. Szerelni továbbra is ebből a verzióból kell, amíg újat nem hagynak jóvá.</p>
            @endif
            @if ($allapot && ! $regiHaz)
                <p style="margin:0 0 6px;">Szerelési készültség: {{ $allapot['szereles']['kesz'] }}/{{ $allapot['szereles']['osszes'] }} lépés
                    <span style="color:#94a3b8;">(lekérve: {{ \Carbon\Carbon::parse($allapot['ellenorizve'])->setTimezone('Europe/Budapest')->format('Y-m-d H:i') }})</span></p>
            @endif
            <p style="margin:0 0 10px;">Nettó {{ $ft($terv->terv['netto']) }}, bruttó <strong>{{ $ft($terv->terv['brutto']) }}</strong>@if ($terv->terv['arNelkul'] > 0), {{ $terv->terv['arNelkul'] }} tétel ára hiányzik @endif</p>
            @foreach ($terv->terv['helyek'] as $hely)
                <details style="border-top:1px solid #f1f5f9;padding:8px 0;">
                    <summary style="cursor:pointer;font-weight:600;">{{ $hely['nev'] }} <span style="color:#94a3b8;font-weight:400;">({{ count($hely['tetelek']) }} tétel)</span></summary>
                    <ul style="margin:6px 0 0;padding-left:18px;">
                        @foreach ($hely['tetelek'] as $tetel)
                            <li>{{ $tetel['nev'] }} @if ($tetel['gyarto']) <span style="color:#94a3b8;">{{ $tetel['gyarto'] }}</span> @endif – {{ $tetel['mennyiseg'] }}, {{ $ft($tetel['netto']) }}</li>
                        @endforeach
                    </ul>
                </details>
            @endforeach
        @endif
    </div>
</div>
