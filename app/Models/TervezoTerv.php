<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Az okosotthon-tervezőben jóváhagyott tervverzió másolata. Létrehozás után nem módosul. */
class TervezoTerv extends Model
{
    protected $table = 'tervezo_tervek';

    protected $fillable = ['megrendeles_id', 'haz_id', 'verzio', 'terv'];

    protected $casts = ['terv' => 'array'];

    public function megrendeles()
    {
        return $this->belongsTo(Megrendeles::class, 'megrendeles_id');
    }
}
