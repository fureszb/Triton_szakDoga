<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SzervizBejelentes extends Model
{
    protected $table = 'szerviz_bejelentesek';

    protected $fillable = [
        'megrendeles_id',
        'ugyfel_id',
        'cim',
        'leiras',
        'statusz',
        'prioritas',
        'admin_megjegyzes',
        'lezarva_at',
    ];

    protected $casts = [
        'lezarva_at' => 'datetime',
    ];

    // ─── Státusz sorrend (életciklus) ─────────────────────────────────────────

    const STATUSZOK = ['bekulve', 'visszaigazolva', 'folyamatban', 'megoldva', 'lezarva'];

    const STATUSZ_LABEL = [
        'bekulve'        => 'Beküldve',
        'visszaigazolva' => 'Visszaigazolva',
        'folyamatban'    => 'Folyamatban',
        'megoldva'       => 'Megoldva',
        'lezarva'        => 'Lezárva',
    ];

    const STATUSZ_COLOR = [
        'bekulve'        => '#2563eb',
        'visszaigazolva' => '#d97706',
        'folyamatban'    => '#7c3aed',
        'megoldva'       => '#16a34a',
        'lezarva'        => '#64748b',
    ];

    // ─── Kapcsolatok ──────────────────────────────────────────────────────────

    public function megrendeles()
    {
        return $this->belongsTo(Megrendeles::class, 'megrendeles_id', 'id');
    }

    public function ugyfel()
    {
        return $this->belongsTo(Ugyfel::class, 'ugyfel_id', 'id');
    }

    // ─── Scopes ───────────────────────────────────────────────────────────────

    public function scopeNyitott($query)
    {
        return $query->whereNotIn('statusz', ['megoldva', 'lezarva']);
    }

    public function scopeSurgos($query)
    {
        return $query->where('prioritas', 'surgos');
    }
}
