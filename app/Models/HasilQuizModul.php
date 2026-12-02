<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HasilQuizModul extends Model
{
    protected $table = 'hasil_kuis';
    protected $primaryKey = 'id_hasil';
    public $timestamps = true;

    protected $fillable = [
        'id_pengguna',
        'kode_kuis',
        'total_poin',
        'poin_didapat',
        'poin_profil_diberikan',
        'status_lulus',
        'waktu_pengerjaan',
    ];

    protected $casts = [
        'waktu_pengerjaan' => 'datetime',
        'total_poin' => 'integer',
        'poin_didapat' => 'integer',
        'poin_profil_diberikan' => 'integer',
        'status_lulus' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_pengguna', 'id_pengguna');
    }

    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class, 'kode_kuis', 'kode_kuis');
    }
}
