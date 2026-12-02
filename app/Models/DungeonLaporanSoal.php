<?php

namespace App\Models;

use App\Models\Concerns\MemilikiCompositeKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DungeonLaporanSoal extends Model
{
    use MemilikiCompositeKey;

    protected $table = 'dungeon_laporan_soal';
    protected $primaryKey = 'kode_soal';
    public $timestamps = true;

    protected $fillable = [
        'kode_soal',
        'id_pengguna',
        'alasan_laporan',
        'status_laporan',
    ];

    protected function compositeKeys(): array
    {
        return ['kode_soal', 'id_pengguna'];
    }

    public function soal(): BelongsTo
    {
        return $this->belongsTo(Soal::class, 'kode_soal', 'kode_soal');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_pengguna', 'id_pengguna');
    }
}
