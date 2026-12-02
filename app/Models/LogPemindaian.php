<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LogPemindaian extends Model
{
    protected $table = 'log_pemindaian';
    protected $primaryKey = 'id_log_pemindaian';
    public $timestamps = false;

    protected $fillable = [
        'kode_sesi',
        'id_guru',
        'id_siswa',
        'hash_token',
        'hasil_pemindaian',
        'alamat_ip',
        'info_perangkat',
        'created_at',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public function sesi(): BelongsTo
    {
        return $this->belongsTo(SesiPresensi::class, 'kode_sesi', 'kode_sesi');
    }

    public function guru(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_guru', 'id_pengguna');
    }

    public function siswa(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_siswa', 'id_pengguna');
    }
}
