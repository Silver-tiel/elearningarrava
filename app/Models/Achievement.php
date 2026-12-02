<?php

namespace App\Models;

use App\Support\KodeGenerator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class Achievement extends Model
{
    protected $table = 'penghargaan';
    protected $primaryKey = 'kode_penghargaan';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = true;

    protected $fillable = [
        'kode_penghargaan',
        'nama_penghargaan',
        'minimal_poin_penghargaan',
        'gambar_penghargaan',
        'deskripsi_penghargaan',
        'status_aktif',
    ];

    protected $casts = [
        'minimal_poin_penghargaan' => 'integer',
        'status_aktif' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $achievement) {
            if (empty($achievement->kode_penghargaan)) {
                $achievement->kode_penghargaan = KodeGenerator::berikutnya('penghargaan', 'kode_penghargaan', 'PHG-', 2);
            }
        });
    }

    public function pencapaianUsers(): HasMany
    {
        return $this->hasMany(PencapaianUser::class, 'kode_penghargaan', 'kode_penghargaan');
    }

    public function getGambarUrlAttribute(): ?string
    {
        if ($this->gambar_penghargaan && Storage::disk('public')->exists($this->gambar_penghargaan)) {
            return Storage::url($this->gambar_penghargaan);
        }

        return null;
    }

    public static function syncForUser(User $user): void
    {
        if (!$user->isSiswa() || !Schema::hasTable('penghargaan')) {
            return;
        }

        $userPoints = (int) ($user->total_poin ?? 0);

        $eligibleAchievements = self::where('status_aktif', true)
            ->where('minimal_poin_penghargaan', '<=', $userPoints)
            ->get();

        foreach ($eligibleAchievements as $achievement) {
            PencapaianUser::firstOrCreate(
                [
                    'id_pengguna' => $user->id_pengguna,
                    'kode_penghargaan' => $achievement->kode_penghargaan,
                ],
                [
                    'waktu_pencapaian' => now(),
                ]
            );
        }
    }

    public function syncToEligibleUsers(): int
    {
        if (!$this->status_aktif) {
            return 0;
        }

        $qualifyingUsers = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)
            ->withTotalPoin()
            ->get()
            ->filter(fn (User $u) => $u->total_poin >= $this->minimal_poin_penghargaan);

        $count = 0;
        foreach ($qualifyingUsers as $user) {
            $created = PencapaianUser::firstOrCreate(
                [
                    'id_pengguna' => $user->id_pengguna,
                    'kode_penghargaan' => $this->kode_penghargaan,
                ],
                [
                    'waktu_pencapaian' => now(),
                ]
            );

            if ($created->wasRecentlyCreated) {
                $count++;
            }
        }

        return $count;
    }
}
