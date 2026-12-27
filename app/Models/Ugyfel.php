<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Ugyfel extends Model
{
    protected $table = 'ugyfel';

    // $primaryKey alapértelmezetten 'id'
    protected $fillable = ['varos_id', 'user_id', 'nev', 'email', 'telefonszam', 'szamlazasi_nev', 'szamlazasi_cim', 'adoszam', 'billingo_partner_id'];

    protected static function booted(): void
    {
        // Megváltozott számlázási adatokkal új Billingo-partner kell a következő számlához
        static::updating(function (self $ugyfel) {
            if ($ugyfel->isDirty(['szamlazasi_nev', 'szamlazasi_cim', 'adoszam', 'varos_id', 'email', 'telefonszam'])) {
                $ugyfel->billingo_partner_id = null;
            }
        });
    }

    /** Magyar adószám (12345678-1-41, kötőjel nélkül is), adóazonosító jel vagy EU-s adószám */
    public const ADOSZAM_SZABALY = 'regex:/^(\d{8}(-?\d-?\d{2})?|\d{10}|[A-Z]{2}[A-Z0-9]{2,12})$/';

    public const ADOSZAM_HIBA = 'Az adószám formátuma érvénytelen. Helyes példa: 12345678-1-41.';

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function megrendelesek()
    {
        return $this->hasMany(Megrendeles::class, 'ugyfel_id', 'id');
    }

    public function varos()
    {
        return $this->belongsTo(Varos::class, 'varos_id');
    }
}
