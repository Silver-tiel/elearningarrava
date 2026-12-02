<?php

namespace App\Models;

use App\Models\Concerns\MemilikiCompositeKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProgresModulSiswa extends Model
{
    use MemilikiCompositeKey;

    protected $table = 'progres_modul_siswa';
    protected $primaryKey = 'id_siswa';
    public $timestamps = true;

    protected $fillable = [
        'id_siswa',
        'kode_modul',
        'materi_selesai',
        'kuis_selesai',
        'kuis_lulus',
        'nilai_kuis',
        'status_tuntas',
        'poin_didapat',
        'waktu_materi_selesai',
        'waktu_kuis_selesai',
        'waktu_tuntas',
    ];

    protected $casts = [
        'materi_selesai' => 'boolean',
        'kuis_selesai' => 'boolean',
        'kuis_lulus' => 'boolean',
        'nilai_kuis' => 'integer',
        'status_tuntas' => 'boolean',
        'poin_didapat' => 'integer',
        'waktu_materi_selesai' => 'datetime',
        'waktu_kuis_selesai' => 'datetime',
        'waktu_tuntas' => 'datetime',
    ];

    protected function compositeKeys(): array
    {
        return ['id_siswa', 'kode_modul'];
    }

    public function modul(): BelongsTo
    {
        return $this->belongsTo(Modul::class, 'kode_modul', 'kode_modul');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_siswa', 'id_pengguna');
    }
}
