<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $kode_mapel
 * @property string $nama_mapel
 * @property string|null $kode_jenjang
 * @property string|null $deskripsi_mapel
 * @property string|null $ikon_mapel
 */
class Mapel extends Model
{
    protected $table = 'mapel';
    protected $primaryKey = 'kode_mapel';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = true;

    protected $fillable = [
        'kode_mapel',
        'nama_mapel',
        'kode_jenjang',
        'deskripsi_mapel',
        'ikon_mapel',
    ];

    public function jenjang(): BelongsTo
    {
        return $this->belongsTo(MasterReferensi::class, 'kode_jenjang', 'kode_referensi');
    }

    public function quiz(): HasMany
    {
        return $this->hasMany(Quiz::class, 'kode_mapel', 'kode_mapel');
    }

    public function modul(): HasMany
    {
        return $this->hasMany(Modul::class, 'kode_mapel', 'kode_mapel');
    }

    public function scopeForJenjang(Builder $query, ?string $jenjang): Builder
    {
        if (empty($jenjang)) {
            return $query;
        }

        if (in_array($jenjang, [MasterReferensi::JENJANG_SD, MasterReferensi::JENJANG_SMP], true)) {
            return $query->where(function (Builder $q) use ($jenjang) {
                $q->where('kode_jenjang', $jenjang)
                    ->orWhereNull('kode_jenjang');
            })->whereNotIn('kode_mapel', ['FIS', 'KIM', 'BIO']);
        }

        if ($jenjang === MasterReferensi::JENJANG_SMA) {
            return $query->where(function (Builder $q) {
                $q->where('kode_jenjang', MasterReferensi::JENJANG_SMA)
                    ->orWhere(function (Builder $sub) {
                        $sub->whereNull('kode_jenjang')
                            ->whereNotIn('kode_mapel', ['IPA', 'IPS'])
                            ->where('nama_mapel', 'not like', '%Ilmu Pengetahuan Alam%')
                            ->where('nama_mapel', 'not like', '%Ilmu Pengetahuan Sosial%');
                    });
            });
        }

        return $query;
    }
}
