<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Szerelo extends Model
{
    protected $table = 'szerelo';

    // $primaryKey alapértelmezetten 'id'
    protected $fillable = ['nev', 'telefonszam'];

    use HasFactory;

    /** A szerelő aláírásának helye a (nem nyilvános) storage/app alatt */
    public static function alairasUtvonal(int $id): string
    {
        return "alairasok/szerelok/{$id}.png";
    }

    public function szolgaltatasok()
    {
        return $this->belongsToMany(Szolgaltatas::class, 'szerelo_szolgaltatas', 'szerelo_id', 'szolgaltatas_id');
    }
}
