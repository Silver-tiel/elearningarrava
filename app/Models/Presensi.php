<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Presensi extends Model
{
    public const STATUS_HADIR = 'hadir';
    public const STATUS_TERLAMBAT = 'terlambat';

    protected $table = 'presensi';
    protected $primaryKey = 'id_presensi';
    public $timestamps = true;

    protected $fillable = [
        'kode_sesi',
        'id_siswa',
        'id_guru_pemindai',
        'status_kehadiran',
        'waktu_scan',
        'keterangan_presensi',
        'nilai_presensi',
        'catatan_penilaian',
        'kode_kuis',
        'bobot_kuis',
        'nilai_kuis',
        'nilai_harian_final',
        'status_bintang',
        'alamat_ip',
        'info_perangkat',
    ];

    protected $casts = [
        'waktu_scan' => 'datetime',
        'nilai_presensi' => 'decimal:2',
        'bobot_kuis' => 'integer',
        'nilai_kuis' => 'decimal:2',
        'nilai_harian_final' => 'decimal:2',
        'status_bintang' => 'boolean',
    ];

    public function sesi(): BelongsTo
    {
        return $this->belongsTo(SesiPresensi::class, 'kode_sesi', 'kode_sesi');
    }

    public function siswa(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_siswa', 'id_pengguna');
    }

    public function guruPemindai(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_guru_pemindai', 'id_pengguna');
    }

    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class, 'kode_kuis', 'kode_kuis');
    }
}
