<?php

namespace App\Models;

use App\Models\Concerns\MemilikiCompositeKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DungeonRiwayatSoal extends Model
{
    use MemilikiCompositeKey;

    protected $table = 'dungeon_riwayat_soal';
    protected $primaryKey = 'id_pengguna';
    public $timestamps = true;

    protected $fillable = [
        'id_pengguna',
        'kode_soal',
        'ronde_terakhir',
        'jumlah_dilihat',
        'jumlah_benar',
    ];

    protected $casts = [
        'ronde_terakhir' => 'integer',
        'jumlah_dilihat' => 'integer',
        'jumlah_benar' => 'integer',
    ];

    protected function compositeKeys(): array
    {
        return ['id_pengguna', 'kode_soal'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_pengguna', 'id_pengguna');
    }

    public function soal(): BelongsTo
    {
        return $this->belongsTo(Soal::class, 'kode_soal', 'kode_soal');
    }
}
