<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id_sesi
 * @property int|null $id_kelas
 * @property int|null $id_jenjang
 * @property int|null $id_tingkat_kelas
 * @property int|null $id_mapel
 * @property int $id_guru
 * @property string $judul
 * @property int $pertemuan_ke
 * @property Carbon|null $tanggal
 * @property Carbon|null $batas_tepat_waktu
 * @property string $status
 * @property string|null $kunci_otomatis
 * @property int|null $presensi_count
 * @property-read Kelas|null $kelas
 * @property-read Jenjang|null $jenjang
 * @property-read TingkatKelas|null $tingkatKelas
 * @property-read Mapel|null $mapel
 * @property-read User|null $guru
 * @property-read Collection|Presensi[] $presensi
 * @property-read Collection|PresensiSiswa[] $presensiSiswa
 */
class SesiPresensi extends Model
{
    protected $table = 'sesi_presensi';

    protected $primaryKey = 'id_sesi';

    protected $fillable = [
        'id_kelas', 'id_jenjang', 'id_tingkat_kelas', 'id_mapel', 'id_guru', 'judul', 'pertemuan_ke',
        'tanggal', 'batas_tepat_waktu', 'status', 'kunci_otomatis',
    ];

    protected $casts = [
        'tanggal' => 'date',
        'batas_tepat_waktu' => 'datetime',
    ];

    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class, 'id_kelas', 'id_kelas');
    }

    public function jenjang(): BelongsTo
    {
        return $this->belongsTo(Jenjang::class, 'id_jenjang', 'id_jenjang');
    }

    public function tingkatKelas(): BelongsTo
    {
        return $this->belongsTo(TingkatKelas::class, 'id_tingkat_kelas', 'id_tingkat');
    }

    public function mapel(): BelongsTo
    {
        return $this->belongsTo(Mapel::class, 'id_mapel', 'id_mapel');
    }

    public function guru(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_guru', 'id_user');
    }

    public function presensi(): HasMany
    {
        return $this->hasMany(Presensi::class, 'id_sesi', 'id_sesi');
    }

    public function presensiSiswa(): HasMany
    {
        return $this->hasMany(PresensiSiswa::class, 'id_sesi_presensi', 'id_sesi');
    }

    public function laporanHarian(): HasOne
    {
        return $this->hasOne(LaporanHarian::class, 'id_sesi_presensi', 'id_sesi');
    }

    public function isBuka(): bool
    {
        return $this->status === 'buka';
    }

    public function isHariIni(): bool
    {
        return $this->tanggal !== null && $this->tanggal->isToday();
    }

    /** Sesi hanya berlaku pada tanggalnya; lewat hari = kedaluwarsa (data tetap tersimpan). */
    public function kedaluwarsa(): bool
    {
        return $this->tanggal !== null && $this->tanggal->lt(now()->startOfDay());
    }

    public function bisaDipindai(): bool
    {
        return $this->isBuka()
            && $this->isHariIni()
            && $this->id_jenjang !== null
            && $this->id_tingkat_kelas !== null
            && $this->id_mapel !== null;
    }

    /** dibuka | ditutup | kedaluwarsa */
    public function statusTampil(): string
    {
        if (! $this->isBuka()) {
            return 'ditutup';
        }

        return $this->kedaluwarsa() ? 'kedaluwarsa' : 'dibuka';
    }
}
