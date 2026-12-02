<?php

namespace App\Models;

use App\Support\KodeGenerator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CatatanModul extends Model
{
    protected $table = 'catatan_modul';
    protected $primaryKey = 'kode_catatan';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = true;

    protected $fillable = [
        'kode_catatan',
        'kode_modul',
        'judul_catatan',
        'isi_catatan',
        'urutan_catatan',
    ];

    protected $casts = [
        'urutan_catatan' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (CatatanModul $catatan) {
            if (empty($catatan->kode_catatan)) {
                $catatan->kode_catatan = KodeGenerator::berikutnya('catatan_modul', 'kode_catatan', 'CAT-');
            }
        });
    }

    public function modul(): BelongsTo
    {
        return $this->belongsTo(Modul::class, 'kode_modul', 'kode_modul');
    }
}
