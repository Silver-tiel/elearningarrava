<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PresensiSiswa extends Model
{
    protected $table = 'presensi_siswa';

    protected $primaryKey = 'id_presensi_siswa';

    protected $fillable = [
        'id_sesi_presensi',
        'id_siswa',
        'status',
        'waktu_scan',
        'keterangan',
        'nilai',
        'is_bintang',
    ];

    protected $casts = [
        'waktu_scan' => 'datetime',
        'nilai' => 'decimal:2',
        'is_bintang' => 'boolean',
    ];

    public function sesi(): BelongsTo
    {
        return $this->belongsTo(SesiPresensi::class, 'id_sesi_presensi', 'id_sesi');
    }

    public function siswa(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_siswa', 'id_user');
    }
}
