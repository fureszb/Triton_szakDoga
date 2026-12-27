@extends('ujLayout')

@section('content')

    @if ($errors->any())
        <div class="alert alert-warning" style="margin-bottom:16px;">
            @foreach ($errors->all() as $error)
                <div><i class="fas fa-exclamation-circle"></i> {{ $error }}</div>
            @endforeach
        </div>
    @endif

    <div class="adat-netfone-card">
        <div class="adat-netfone-header">
            <div class="adat-netfone-title">Ügyféladatok megadása</div>
            <div class="adat-netfone-desc">
                A fiókod elkészült. A megrendelések, számlák és szervizbejelentések használatához add meg az adataidat.
            </div>
        </div>

        <div class="adat-netfone-divider"></div>

        <form method="POST" action="{{ route('ugyfel.adataim.update') }}">
            @csrf
            @method('PUT')

            <div class="adat-edit-group">
                <label class="adat-edit-label" for="nev">Teljes név</label>
                <input type="text" name="nev" id="nev" class="adat-edit-input" value="{{ old('nev', Auth::user()->nev) }}" required>
            </div>
            <div class="adat-edit-group">
                <label class="adat-edit-label" for="telefonszam">Telefonszám</label>
                <input type="text" name="telefonszam" id="telefonszam" class="adat-edit-input" value="{{ old('telefonszam') }}"
                       placeholder="+36301234567" required>
            </div>
            <div class="adat-edit-group">
                <label class="adat-edit-label" for="varos-select-adataim">Város</label>
                <select name="varos_id" id="varos-select-adataim" class="adat-edit-input" required>
                    <option value="">— Válassz várost —</option>
                    @foreach ($varosok as $v)
                        <option value="{{ $v->id }}" @selected(old('varos_id') == $v->id)>{{ $v->Irny_szam }} {{ $v->nev }}</option>
                    @endforeach
                </select>
            </div>
            <div class="adat-edit-group">
                <label class="adat-edit-label" for="szamlazasi_nev">Számlázási név</label>
                <input type="text" name="szamlazasi_nev" id="szamlazasi_nev" class="adat-edit-input" value="{{ old('szamlazasi_nev') }}" required>
            </div>
            <div class="adat-edit-group">
                <label class="adat-edit-label" for="szamlazasi_cim">Számlázási cím</label>
                <input type="text" name="szamlazasi_cim" id="szamlazasi_cim" class="adat-edit-input" value="{{ old('szamlazasi_cim') }}" required>
            </div>
            <div class="adat-edit-group">
                <label class="adat-edit-label" for="adoszam">
                    Adószám <span style="font-weight:400;color:#8b949e;font-size:12px;">(opcionális)</span>
                </label>
                <input type="text" name="adoszam" id="adoszam" class="adat-edit-input" value="{{ old('adoszam') }}" placeholder="pl. 12345678-1-41">
            </div>

            <div class="adat-netfone-actions">
                <button type="submit" class="btn-modositom"><i class="fas fa-save"></i> Mentés</button>
            </div>
        </form>
    </div>

@endsection
