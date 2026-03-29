<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EsemenyLog extends Model
{
    protected $table = 'esemeny_log';

    protected $primaryKey = 'log_id';

    // Audit log soha nem módosítható – csak insert
    public $timestamps = false;

    protected $fillable = [
        'modul',
        'esemeny_tipus',
        'leiras',
        'user_id',
        'megrendeles_id',
        'metadata',
        'ip_cim',
        'created_at',
    ];

    protected $casts = [
        'metadata'   => 'array',
        'created_at' => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($model) {
            $model->created_at = now();
        });
    }

    // ─── Kapcsolatok ──────────────────────────────────────────────────────────

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'User_ID');
    }

    public function megrendeles()
    {
        return $this->belongsTo(Megrendeles::class, 'megrendeles_id', 'Megrendeles_ID');
    }

    // ─── Scopes ───────────────────────────────────────────────────────────────

    public function scopeModul($query, string $modul)
    {
        return $query->where('modul', $modul);
    }

    public function scopeMegrendeleshez($query, int $megrendelesId)
    {
        return $query->where('megrendeles_id', $megrendelesId);
    }
}
