<?php

namespace App\Models;

use App\Models\Concerns\MemilikiCompositeKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DungeonSesiSoal extends Model
{
    use MemilikiCompositeKey;

    protected $table = 'dungeon_sesi_soal';
    protected $primaryKey = 'id_sesi_dungeon';
    public $timestamps = true;

    protected $fillable = [
        'id_sesi_dungeon',
        'kode_soal',
        'urutan_soal',
        'urutan_pilihan',
        'waktu_tampil',
        'batas_waktu',
        'jawaban_pengguna',
        'status_benar',
        'poin_didapat',
    ];

    protected $casts = [
        'urutan_pilihan' => 'array',
        'waktu_tampil' => 'datetime',
        'batas_waktu' => 'datetime',
        'status_benar' => 'boolean',
        'poin_didapat' => 'integer',
        'urutan_soal' => 'integer',
    ];

    protected function compositeKeys(): array
    {
        return ['id_sesi_dungeon', 'kode_soal'];
    }

    public function sesi(): BelongsTo
    {
        return $this->belongsTo(DungeonSesi::class, 'id_sesi_dungeon', 'id_sesi_dungeon');
    }

    public function soal(): BelongsTo
    {
        return $this->belongsTo(Soal::class, 'kode_soal', 'kode_soal');
    }
}
