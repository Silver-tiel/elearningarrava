<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $kode_referensi
 * @property string $grup_referensi
 * @property string $nama_referensi
 * @property int $urutan
 * @property bool $status_aktif
 */
class MasterReferensi extends Model
{
    public const GRUP_JENJANG = 'jenjang';
    public const GRUP_TIPE_PENGGUNA = 'tipe_pengguna';
    public const GRUP_TIPE_MODUL = 'tipe_modul';
    public const GRUP_TIPE_KUIS = 'tipe_kuis';
    public const GRUP_TINGKAT_KUIS = 'tingkat_kuis';
    public const GRUP_JENIS_SOAL = 'jenis_soal';

    public const JENJANG_SD = 'JNJ-SD';
    public const JENJANG_SMP = 'JNJ-SMP';
    public const JENJANG_SMA = 'JNJ-SMA';

    public const PERAN_ADMIN = 'PERAN-ADMIN';
    public const PERAN_GURU = 'PERAN-GURU';
    public const PERAN_SISWA = 'PERAN-SISWA';
    public const PERAN_ORTU = 'PERAN-ORTU';

    public const MODUL_VIDEO = 'MDL-VIDEO';
    public const MODUL_PDF = 'MDL-PDF';

    public const KUIS_HARIAN = 'KUIS-HARIAN';
    public const KUIS_ULANGAN = 'KUIS-ULANGAN';
    public const KUIS_DUNGEON = 'KUIS-DUNGEON';

    public const TINGKAT_MUDAH = 'TKT-MUDAH';
    public const TINGKAT_SEDANG = 'TKT-SEDANG';
    public const TINGKAT_SULIT = 'TKT-SULIT';

    public const SOAL_PG = 'SOAL-PG';
    public const SOAL_ESAI = 'SOAL-ESAI';
    public const SOAL_BS = 'SOAL-BS';

    protected $table = 'master_referensi';
    protected $primaryKey = 'kode_referensi';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = true;

    protected $fillable = [
        'kode_referensi',
        'grup_referensi',
        'nama_referensi',
        'urutan',
        'status_aktif',
    ];

    protected $casts = [
        'urutan' => 'integer',
        'status_aktif' => 'boolean',
    ];

    public function scopeGrup(Builder $query, string $grup): Builder
    {
        return $query->where('grup_referensi', $grup)->orderBy('urutan');
    }

    public function scopeAktif(Builder $query): Builder
    {
        return $query->where('status_aktif', true);
    }

    public function scopeJenjang(Builder $query): Builder
    {
        return $this->scopeGrup($query, self::GRUP_JENJANG);
    }

    public function scopeTipePengguna(Builder $query): Builder
    {
        return $this->scopeGrup($query, self::GRUP_TIPE_PENGGUNA);
    }

    public function scopeTipeModul(Builder $query): Builder
    {
        return $this->scopeGrup($query, self::GRUP_TIPE_MODUL);
    }

    public function scopeTipeKuis(Builder $query): Builder
    {
        return $this->scopeGrup($query, self::GRUP_TIPE_KUIS);
    }

    public function scopeTingkatKuis(Builder $query): Builder
    {
        return $this->scopeGrup($query, self::GRUP_TINGKAT_KUIS);
    }

    public function scopeJenisSoal(Builder $query): Builder
    {
        return $this->scopeGrup($query, self::GRUP_JENIS_SOAL);
    }

    public function tingkatKelas(): HasMany
    {
        return $this->hasMany(TingkatKelas::class, 'kode_jenjang', 'kode_referensi')->orderBy('urutan_tingkat');
    }
}
