<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DungeonSesi extends Model
{
    protected $table = 'dungeon_sesi';
    protected $primaryKey = 'id_sesi_dungeon';
    public $timestamps = true;

    protected $fillable = [
        'id_pengguna',
        'kode_jenjang',
        'kode_mapel',
        'ronde_ke',
        'waktu_mulai',
        'waktu_selesai',
        'alasan_selesai',
        'jumlah_benar',
        'jumlah_salah',
        'sisa_nyawa',
        'lantai_tertinggi',
        'skor_dungeon',
        'pengali_akhir',
        'poin_profil_didapat',
        'poin_sudah_diberikan',
        'kunci_aktif',
        'status_uji_coba',
    ];

    protected $casts = [
        'waktu_mulai' => 'datetime',
        'waktu_selesai' => 'datetime',
        'ronde_ke' => 'integer',
        'jumlah_benar' => 'integer',
        'jumlah_salah' => 'integer',
        'sisa_nyawa' => 'integer',
        'lantai_tertinggi' => 'integer',
        'skor_dungeon' => 'integer',
        'pengali_akhir' => 'float',
        'poin_profil_didapat' => 'integer',
        'poin_sudah_diberikan' => 'boolean',
        'status_uji_coba' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_pengguna', 'id_pengguna');
    }

    public function jenjang(): BelongsTo
    {
        return $this->belongsTo(MasterReferensi::class, 'kode_jenjang', 'kode_referensi');
    }

    public function mapel(): BelongsTo
    {
        return $this->belongsTo(Mapel::class, 'kode_mapel', 'kode_mapel');
    }

    public function sesiSoal(): HasMany
    {
        return $this->hasMany(DungeonSesiSoal::class, 'id_sesi_dungeon', 'id_sesi_dungeon');
    }

    public function isAktif(): bool
    {
        return $this->waktu_selesai === null && $this->kunci_aktif !== null;
    }
}
