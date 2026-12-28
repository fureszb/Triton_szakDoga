<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Megrendeles extends Model
{
    use HasFactory;

    protected $table = 'megrendeles';

    // $primaryKey alapértelmezetten 'id'
    protected $fillable = [
        'ugyfel_id', 'varos_id', 'megrendeles_nev', 'utca_hazszam', 'statusz',
        'ha_url', 'ha_token', 'ha_aktiv', 'ha_utolso_ellenorzes', 'ha_webhook_secret',
        'tervezo_haz_id', 'minta', 'tervezo_allapot',
    ];

    protected $hidden = ['ha_token', 'ha_webhook_secret'];

    protected $casts = [
        'ha_aktiv'             => 'boolean',
        'ha_utolso_ellenorzes' => 'datetime',
        'minta'                => 'boolean',
        'tervezo_allapot'      => 'array',
    ];

    public function ugyfel()
    {
        return $this->belongsTo(Ugyfel::class, 'ugyfel_id');
    }

    public function varos()
    {
        return $this->belongsTo(Varos::class, 'varos_id');
    }

    public function munkak()
    {
        return $this->hasMany(Munka::class, 'megrendeles_id', 'id');
    }

    public function felhasznaltAnyagok()
    {
        return $this->hasManyThrough(
            FelhasznaltAnyag::class,
            Munka::class,
            'megrendeles_id',
            'munka_id',
            'id',
            'id'
        );
    }

    /** Az ügyfél aláírásának helye a (nem nyilvános) storage/app alatt */
    public static function alairasUtvonal(int $id): string
    {
        return "alairasok/{$id}.png";
    }

    /** Az elkészült szerződés helye, szintén a nem nyilvános storage/app alatt */
    public static function szerzodesUtvonal(int $id): string
    {
        return "szerzodesek/{$id}.pdf";
    }

    /** Számlázott vagy fizetett megrendelés nem törölhető (a bizonylatokat meg kell őrizni) */
    public function vanBizonylata(): bool
    {
        return $this->osszesSzamla()->withTrashed()->exists() || $this->fizetesek()->exists();
    }

    /** Törlés a munkákkal együtt; hiba esetén semmi sem törlődik. Az aláírást és a szerződést a hívó törli utána. */
    public function torlesKapcsolatokkal(): void
    {
        DB::transaction(function () {
            $munkaIds = $this->munkak()->pluck('id');
            FelhasznaltAnyag::whereIn('munka_id', $munkaIds)->delete();
            Munka::whereIn('id', $munkaIds)->delete();
            TervezoTerv::where('megrendeles_id', $this->id)->delete();
            $this->delete();
        });
    }

    // ─── Számlázás & fizetés kapcsolatok ──────────────────────────────────────

    /** A megrendeléshez tartozó számla (1:1) */
    public function szamla()
    {
        return $this->hasOne(Szamla::class, 'megrendeles_id', 'id')
            ->where('szamla_tipus', 'szamla');
    }

    /** Díjbekérő (ha van) */
    public function dijbekero()
    {
        return $this->hasOne(Szamla::class, 'megrendeles_id', 'id')
            ->where('szamla_tipus', 'dijbekero');
    }

    /** Összes számla típus (számla + díjbekérő + stornó) */
    public function osszesSzamla()
    {
        return $this->hasMany(Szamla::class, 'megrendeles_id', 'id');
    }

    /** Összes szamla tipusu dokumentum (hasMany) */
    public function tobbSzamla()
    {
        return $this->hasMany(Szamla::class, 'megrendeles_id', 'id')
            ->where('szamla_tipus', 'szamla');
    }

    /** Összes dijbekero tipusu dokumentum (hasMany) */
    public function tobbDijbekero()
    {
        return $this->hasMany(Szamla::class, 'megrendeles_id', 'id')
            ->where('szamla_tipus', 'dijbekero');
    }

    /** Amit most ki kell fizetni: nyitott díjbekérő, ha van, egyébként nyitott számla */
    public function fizetendoBizonylat(bool $zarolva = false): ?Szamla
    {
        $elso = fn ($kapcsolat) => $kapcsolat
            ->whereNotIn('statusz', [Szamla::STATUSZ_FIZETVE, Szamla::STATUSZ_STORNOZVA])
            ->when($zarolva, fn ($q) => $q->lockForUpdate())
            ->first();

        return $elso($this->tobbDijbekero()) ?? $elso($this->tobbSzamla());
    }

    /** Bejelentett az ügyfél olyan átutalást, amelyet még senki sem hagyott jóvá? */
    public function vanBejelentettUtalas(): bool
    {
        return $this->fizetesek()
            ->where('statusz', Fizetes::STATUSZ_FUGGOBEN)
            ->where('fizetes_mod', 'banki_atutalas')
            ->exists();
    }

    /** Miért nem állítható ki most ilyen bizonylat, vagy null, ha kiállítható */
    public function szamlazasiAkadaly(string $tipus): ?string
    {
        $aktiv = $this->osszesSzamla()
            ->whereIn('szamla_tipus', [Szamla::TIPUS_SZAMLA, Szamla::TIPUS_DIJBEKERO])
            ->where('statusz', '!=', Szamla::STATUSZ_STORNOZVA)
            ->get();

        if ($aktiv->contains('szamla_tipus', Szamla::TIPUS_SZAMLA)) {
            return 'Ehhez a megrendeléshez már van érvényes számla. Új kiállítása előtt azt stornózni kell.';
        }

        // A kifizetett díjbekérőhöz még készülhet számla, a nyitottból viszont fizetéskor magától lesz
        if ($aktiv->contains(fn ($b) => $tipus === Szamla::TIPUS_DIJBEKERO || $b->nyitott())) {
            return 'Ehhez a megrendeléshez már van érvényes díjbekérő. Kifizetésekor a végleges számla magától elkészül.';
        }

        return null;
    }

    /** Fizetési tranzakciók */
    public function fizetesek()
    {
        return $this->hasMany(Fizetes::class, 'megrendeles_id', 'id');
    }

    /** Audit log */
    public function auditLog()
    {
        return $this->hasMany(FizetesAuditLog::class, 'megrendeles_id', 'id')
            ->latest('created_at');
    }

    /** Emlékeztetők */
    public function emlekeztetok()
    {
        return $this->hasMany(FizetesEmlekeztetok::class, 'megrendeles_id', 'id');
    }

    /** A legutóbb megkapott jóváhagyott okosotthon-terv */
    public function utolsoTerv()
    {
        return $this->hasOne(TervezoTerv::class, 'megrendeles_id')->latestOfMany();
    }

    /** Szerviz bejelentések */
    public function szervizBejelentesek()
    {
        return $this->hasMany(\App\Models\SzervizBejelentes::class, 'megrendeles_id', 'id');
    }

    // ─── Automatikus státuszváltás ────────────────────────────────────────────
    // Szabályok:
    //   szamla(type=szamla) létezik + mind fizetve  → Befejezve
    //   szamla létezik + nem mind fizetve            → Fizetésre vár
    //   nincs szamla (vagy mind stornózva)           → visszaáll Számlára vár-ra
    //                                                  (Folyamatban-t nem bántjuk)
    public function frissitStatusz(): void
    {
        $szamlak = $this->tobbSzamla; // szamla_tipus = 'szamla', nem storno

        if ($szamlak->isEmpty()) {
            // Ha volt már szamla de mostantól nincs aktív → Számlára vár
            if (in_array($this->statusz, ['Fizetésre vár', 'Befejezve'])) {
                $this->update(['statusz' => 'Számlára vár']);
            }
            return;
        }

        $aktiv = $szamlak->where('statusz', '!=', 'stornozva');

        if ($aktiv->isEmpty()) {
            $this->update(['statusz' => 'Számlára vár']);
            return;
        }

        $ujStatusz = $aktiv->every(fn ($s) => $s->statusz === 'fizetve')
            ? 'Befejezve'
            : 'Fizetésre vár';

        if ($this->statusz !== $ujStatusz) {
            $this->update(['statusz' => $ujStatusz]);
        }
    }

    // ─── Kényelmi accessor – fizetendő számla/díjbekérő végösszege ───────────
    // Díjbekérő elsőbbséget élvez a végleges számlával szemben
    public function getVegosszegAttribute(): ?float
    {
        $aktiv = $this->osszesSzamla
            ->whereNotIn('statusz', ['fizetve', 'stornozva'])
            ->whereIn('szamla_tipus', ['dijbekero', 'szamla'])
            ->sortBy(fn($sz) => $sz->szamla_tipus === 'dijbekero' ? 0 : 1)
            ->first();

        return $aktiv ? (float) $aktiv->brutto_osszeg : null;
    }

    // ─── Kényelmi accessor – fizetési határidő ────────────────────────────────
    public function getPaymentDeadlineAttribute(): ?string
    {
        $aktiv = $this->osszesSzamla
            ->whereNotIn('statusz', ['fizetve', 'stornozva'])
            ->whereIn('szamla_tipus', ['dijbekero', 'szamla'])
            ->sortBy(fn($sz) => $sz->szamla_tipus === 'dijbekero' ? 0 : 1)
            ->first();

        return $aktiv?->fizetesi_hatarido;
    }

    // ─── Kényelmi accessor – mikor fizette ki ─────────────────────────────────
    public function getFizetveIdopontjaAttribute(): ?string
    {
        $fizetes = $this->fizetesek
            ->where('statusz', 'fizetve')
            ->sortByDesc('fizetes_idopontja')
            ->first();

        return $fizetes?->fizetes_idopontja;
    }

    // ─── Kényelmi accessor – fizetve van-e? ───────────────────────────────────
    // Csak akkor igaz, ha minden érvényes számla/díjbekérő fizetve van (és van legalább egy).
    // Nem számít a stornózott bizonylat, sem az a díjbekérő, amelyből már végleges számla készült.
    public function getFizetveAttribute(): bool
    {
        $kivaltott = $this->osszesSzamla->pluck('dijbekero_szamla_id')->filter()->all();
        $aktivak = $this->osszesSzamla
            ->where('szamla_tipus', '!=', 'storno')
            ->where('statusz', '!=', 'stornozva')
            ->whereNotIn('szamla_id', $kivaltott);

        return $aktivak->isNotEmpty() && $aktivak->every(fn($sz) => $sz->statusz === 'fizetve');
    }

    // ─── Kényelmi accessor – van-e függőben lévő (bejelentett) fizetés? ───────
    public function getFuggobenFizetesAttribute(): bool
    {
        foreach ($this->osszesSzamla as $szamla) {
            if ($szamla->statusz !== 'fizetve' && $szamla->fizetesek->where('statusz', 'fuggoben')->isNotEmpty()) {
                return true;
            }
        }
        return false;
    }
}
