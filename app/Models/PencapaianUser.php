<?php

namespace App\Models;

use App\Models\Concerns\MemilikiCompositeKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PencapaianUser extends Model
{
    use MemilikiCompositeKey;

    protected $table = 'pencapaian_pengguna';
    protected $primaryKey = 'id_pengguna';
    public $timestamps = true;

    protected $fillable = [
        'id_pengguna',
        'kode_penghargaan',
        'waktu_pencapaian',
    ];

    protected $casts = [
        'waktu_pencapaian' => 'datetime',
    ];

    protected function compositeKeys(): array
    {
        return ['id_pengguna', 'kode_penghargaan'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_pengguna', 'id_pengguna');
    }

    public function achievement(): BelongsTo
    {
        return $this->belongsTo(Achievement::class, 'kode_penghargaan', 'kode_penghargaan');
    }
}
