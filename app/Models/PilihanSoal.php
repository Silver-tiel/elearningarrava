<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PilihanSoal extends Model
{
    protected $table = 'pilihan_soal';
    protected $primaryKey = 'id_pilihan';
    public $timestamps = true;

    protected $fillable = [
        'kode_soal',
        'label_pilihan',
        'teks_pilihan',
        'status_benar',
        'tetap_di_bawah',
    ];

    protected $casts = [
        'status_benar' => 'boolean',
        'tetap_di_bawah' => 'boolean',
    ];

    public function soal(): BelongsTo
    {
        return $this->belongsTo(Soal::class, 'kode_soal', 'kode_soal');
    }
}
