<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property string $kode_tingkat_kelas
 * @property string $kode_jenjang
 * @property string $nama_tingkat_kelas
 * @property int $urutan_tingkat
 * @property bool $status_aktif
 */
class TingkatKelas extends Model
{
    protected $table = 'tingkat_kelas';
    protected $primaryKey = 'kode_tingkat_kelas';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = true;

    protected $fillable = [
        'kode_tingkat_kelas',
        'kode_jenjang',
        'nama_tingkat_kelas',
        'urutan_tingkat',
        'status_aktif',
    ];

    protected $casts = [
        'status_aktif' => 'boolean',
        'urutan_tingkat' => 'integer',
    ];

    public function jenjang(): BelongsTo
    {
        return $this->belongsTo(MasterReferensi::class, 'kode_jenjang', 'kode_referensi');
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'kode_tingkat_kelas', 'kode_tingkat_kelas');
    }

    public function kelas(): HasOne
    {
        return $this->hasOne(Kelas::class, 'kode_tingkat_kelas', 'kode_tingkat_kelas');
    }

    public function quizzes(): HasMany
    {
        return $this->hasMany(Quiz::class, 'kode_tingkat_kelas', 'kode_tingkat_kelas');
    }

    public function moduls(): HasMany
    {
        return $this->hasMany(Modul::class, 'kode_tingkat_kelas', 'kode_tingkat_kelas');
    }

    public function scopeAktif(Builder $query): Builder
    {
        return $query->where('status_aktif', true)->orderBy('urutan_tingkat');
    }

    public function scopeUntukJenjang(Builder $query, string $kodeJenjang): Builder
    {
        return $query->where('kode_jenjang', $kodeJenjang);
    }
}
