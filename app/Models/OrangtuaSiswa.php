<?php

namespace App\Models;

use App\Models\Concerns\MemilikiCompositeKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrangtuaSiswa extends Model
{
    use MemilikiCompositeKey;

    protected $table = 'orangtua_siswa';
    protected $primaryKey = 'id_orangtua';
    public $timestamps = true;

    protected $fillable = [
        'id_orangtua',
        'id_siswa',
    ];

    protected function compositeKeys(): array
    {
        return ['id_orangtua', 'id_siswa'];
    }

    public function orangtua(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_orangtua', 'id_pengguna');
    }

    public function siswa(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_siswa', 'id_pengguna');
    }
}
