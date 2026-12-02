<?php

namespace App\Models;

use App\Support\KodeGenerator;
use App\Support\QrToken;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property string $id_pengguna
 * @property string $nama_pengguna
 * @property string|null $nama_akun
 * @property string $email
 * @property string|null $nisn
 * @property string|null $nik
 * @property string|null $kode_identitas_lain
 * @property string|null $nomor_hp
 * @property string $kode_tipe_pengguna
 * @property string|null $kode_jenjang
 * @property string|null $kode_tingkat_kelas
 * @property string|null $asal_sekolah
 * @property string|null $foto_profil
 * @property string $tema_tampilan
 * @property string $status_akun
 * @property string|null $token_qr
 * @property Carbon|null $waktu_buat_qr
 * @property-read int $total_poin
 * @property-read MasterReferensi|null $jenjang
 * @property-read MasterReferensi|null $tipeUser
 * @property-read TingkatKelas|null $tingkatKelas
 * @property-read array $rank_tier
 * @mixin Builder<User>
 */
class User extends Authenticatable
{
    use HasApiTokens;

    protected $table = 'pengguna';
    protected $primaryKey = 'id_pengguna';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = true;

    protected ?array $memoizedRankTier = null;

    public const HERO_THEMES = [
        'samudra' => [
            'label' => 'Samudra Piksel',
            'description' => 'Suasana bawah laut dengan ikan piksel berenang.',
        ],
        'galaksi' => [
            'label' => 'Galaksi Piksel',
            'description' => 'Luar angkasa dengan planet mengorbit & asteroid interaktif.',
        ],
    ];

    protected $fillable = [
        'id_pengguna',
        'nama_pengguna',
        'nama_akun',
        'email',
        'password',
        'nisn',
        'nik',
        'kode_identitas_lain',
        'nomor_hp',
        'kode_tipe_pengguna',
        'kode_jenjang',
        'kode_tingkat_kelas',
        'asal_sekolah',
        'foto_profil',
        'tema_tampilan',
        'status_akun',
        'token_qr',
        'waktu_buat_qr',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'token_qr',
    ];

    protected $casts = [
        'password' => 'hashed',
        'waktu_buat_qr' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (User $user) {
            if (empty($user->id_pengguna)) {
                $user->id_pengguna = KodeGenerator::berikutnya('pengguna', 'id_pengguna', 'PGN-');
            }

            if (empty($user->kode_tipe_pengguna)) {
                $user->kode_tipe_pengguna = MasterReferensi::PERAN_SISWA;
            }

            if ($user->kode_tipe_pengguna === MasterReferensi::PERAN_SISWA && empty($user->token_qr)) {
                $user->token_qr = QrToken::baru();
                $user->waktu_buat_qr = Carbon::now();
            }
        });
    }

    public function isAdmin(): bool
    {
        return $this->kode_tipe_pengguna === MasterReferensi::PERAN_ADMIN;
    }

    public function isGuru(): bool
    {
        return $this->kode_tipe_pengguna === MasterReferensi::PERAN_GURU;
    }

    public function isSiswa(): bool
    {
        return $this->kode_tipe_pengguna === MasterReferensi::PERAN_SISWA;
    }

    public function isOrangtua(): bool
    {
        return $this->kode_tipe_pengguna === MasterReferensi::PERAN_ORTU;
    }

    public function resolvedHeroTheme(?string $override = null): string
    {
        if (is_string($override) && array_key_exists($override, self::HERO_THEMES)) {
            return $override;
        }

        $theme = $this->getAttribute('tema_tampilan');
        if (is_string($theme) && array_key_exists($theme, self::HERO_THEMES)) {
            return $theme;
        }

        $sessionTheme = session('siswa_hero_theme');
        if (is_string($sessionTheme) && array_key_exists($sessionTheme, self::HERO_THEMES)) {
            return $sessionTheme;
        }

        return 'samudra';
    }

    public function scopeWithTotalPoin(Builder $query): Builder
    {
        if (empty($query->getQuery()->columns)) {
            $query->select('pengguna.*');
        }

        return $query
            ->leftJoin('v_total_poin_pengguna as vtp', 'vtp.id_pengguna', '=', 'pengguna.id_pengguna')
            ->selectRaw('COALESCE(vtp.total_poin, 0) as total_poin');
    }

    public function getTotalPoinAttribute(): int
    {
        if (array_key_exists('total_poin', $this->attributes)) {
            return (int) $this->attributes['total_poin'];
        }

        if (empty($this->id_pengguna)) {
            return 0;
        }

        try {
            return (int) (DB::table('v_total_poin_pengguna')
                ->where('id_pengguna', $this->id_pengguna)
                ->value('total_poin') ?? 0);
        } catch (\Throwable) {
            return 0;
        }
    }

    public function qrPayload(): string
    {
        return QrToken::payload($this->pastikanQrToken());
    }

    public function qrSvg(int $size = 200): string
    {
        $renderer = new \BaconQrCode\Renderer\ImageRenderer(
            new \BaconQrCode\Renderer\RendererStyle\RendererStyle($size, 1),
            new \BaconQrCode\Renderer\Image\SvgImageBackEnd()
        );
        $svg = (new \BaconQrCode\Writer($renderer))->writeString($this->qrPayload());
        return preg_replace('/^<\?xml.*?\?>\s*/s', '', $svg);
    }

    public function getFotoProfilUrlAttribute(): ?string
    {
        if (empty($this->foto_profil)) {
            return null;
        }

        if (filter_var($this->foto_profil, FILTER_VALIDATE_URL)) {
            return $this->foto_profil;
        }

        $cleanPath = preg_replace('#^storage/#', '', ltrim($this->foto_profil, '/'));

        if (Storage::disk('public')->exists($cleanPath) || file_exists(storage_path('app/public/' . $cleanPath))) {
            return asset('storage/' . $cleanPath);
        }

        return null;
    }

    public function pastikanQrToken(): string
    {
        try {
            if (empty($this->token_qr)) {
                $this->forceFill([
                    'token_qr' => QrToken::baru(),
                    'waktu_buat_qr' => Carbon::now(),
                ])->save();
            }

            return (string) $this->token_qr;
        } catch (\Throwable $e) {
            return $this->attributes['token_qr'] ?? (string) Str::uuid();
        }
    }

    public function regenerasiQr(): void
    {
        $this->forceFill([
            'token_qr' => QrToken::baru(),
            'waktu_buat_qr' => Carbon::now(),
        ])->save();
    }

    public function kelasDiampu(): BelongsToMany
    {
        return $this->belongsToMany(Kelas::class, 'kelas_guru', 'id_guru', 'kode_kelas', 'id_pengguna', 'kode_kelas')
            ->withTimestamps();
    }

    public function kelasDiikuti(): Builder
    {
        return Kelas::query()->where(function (Builder $kelas) {
            if ($this->kode_tingkat_kelas) {
                $kelas->where('kode_tingkat_kelas', $this->kode_tingkat_kelas);
            } else {
                $kelas->whereRaw('1 = 0');
            }

            if (Schema::hasTable('kelas_siswa')) {
                $rosterLama = DB::table('kelas_siswa')
                    ->select('kode_kelas')
                    ->where('id_siswa', $this->id_pengguna)
                    ->whereIn('kode_kelas', Kelas::whereNull('kode_tingkat_kelas')->select('kode_kelas'));

                $kelas->orWhereIn('kode_kelas', $rosterLama);
            }
        });
    }

    public function jenjang(): BelongsTo
    {
        return $this->belongsTo(MasterReferensi::class, 'kode_jenjang', 'kode_referensi');
    }

    public function tingkatKelas(): BelongsTo
    {
        return $this->belongsTo(TingkatKelas::class, 'kode_tingkat_kelas', 'kode_tingkat_kelas');
    }

    public function tipeUser(): BelongsTo
    {
        return $this->belongsTo(MasterReferensi::class, 'kode_tipe_pengguna', 'kode_referensi');
    }

    public function pencapaianUsers(): HasMany
    {
        return $this->hasMany(PencapaianUser::class, 'id_pengguna', 'id_pengguna');
    }

    public function siswaList(): HasMany
    {
        return $this->hasMany(OrangtuaSiswa::class, 'id_orangtua', 'id_pengguna');
    }

    public function orangtuaList(): HasMany
    {
        return $this->hasMany(OrangtuaSiswa::class, 'id_siswa', 'id_pengguna');
    }

    public function modulsDibuat(): HasMany
    {
        return $this->hasMany(Modul::class, 'id_pembuat', 'id_pengguna');
    }

    public function moduls(): HasMany
    {
        return $this->modulsDibuat();
    }

    public function quizzesDibuat(): HasMany
    {
        return $this->hasMany(Quiz::class, 'id_pembuat', 'id_pengguna');
    }

    public function quizzes(): HasMany
    {
        return $this->quizzesDibuat();
    }

    public function progresModul(): HasMany
    {
        return $this->hasMany(ProgresModulSiswa::class, 'id_siswa', 'id_pengguna');
    }

    public function getRankTierInfo(bool $forceRefresh = false): array
    {
        if (!$forceRefresh && $this->memoizedRankTier !== null) {
            return $this->memoizedRankTier;
        }

        if ($forceRefresh) {
            unset($this->attributes['total_poin']);
        }

        $points = $this->total_poin;

        if (!Schema::hasTable('penghargaan')) {
            return $this->memoizedRankTier = [
                'current_rank' => 'Pemula',
                'current_badge_url' => null,
                'next_rank' => null,
                'next_badge_url' => null,
                'current_points' => $points,
                'next_points' => null,
                'points_needed' => 0,
                'percent' => 100,
                'is_max' => true,
                'tier_min_points' => 0,
            ];
        }

        $tiers = Achievement::where('status_aktif', true)
            ->orderBy('minimal_poin_penghargaan', 'asc')
            ->get();

        if ($tiers->isEmpty()) {
            return $this->memoizedRankTier = [
                'current_rank' => 'Pemula',
                'current_badge_url' => null,
                'next_rank' => null,
                'next_badge_url' => null,
                'current_points' => $points,
                'next_points' => null,
                'points_needed' => 0,
                'percent' => 100,
                'is_max' => true,
                'tier_min_points' => 0,
            ];
        }

        $unlocked = $tiers->filter(fn ($t) => (int) $t->minimal_poin_penghargaan <= $points);
        $locked = $tiers->filter(fn ($t) => (int) $t->minimal_poin_penghargaan > $points);

        $currentTier = $unlocked->last();
        $nextTier = $locked->first();

        $currentMinPoints = $currentTier ? (int) $currentTier->minimal_poin_penghargaan : 0;
        $currentRankName = $currentTier ? $currentTier->nama_penghargaan : 'Pemula';
        $currentBadgeUrl = $currentTier ? $currentTier->gambar_url : null;

        if (!$nextTier) {
            return $this->memoizedRankTier = [
                'current_rank' => $currentRankName,
                'current_badge_url' => $currentBadgeUrl,
                'next_rank' => null,
                'next_badge_url' => null,
                'current_points' => $points,
                'next_points' => null,
                'points_needed' => 0,
                'percent' => 100,
                'is_max' => true,
                'tier_min_points' => $currentMinPoints,
            ];
        }

        $nextPoints = (int) $nextTier->minimal_poin_penghargaan;
        $pointsNeeded = max(0, $nextPoints - $points);
        $span = max(1, $nextPoints - $currentMinPoints);
        $earnedInBracket = max(0, $points - $currentMinPoints);
        $percent = (int) round(($earnedInBracket / $span) * 100);
        $percent = max(0, min(100, $percent));

        return $this->memoizedRankTier = [
            'current_rank' => $currentRankName,
            'current_badge_url' => $currentBadgeUrl,
            'next_rank' => $nextTier->nama_penghargaan,
            'next_badge_url' => $nextTier->gambar_url,
            'current_points' => $points,
            'next_points' => $nextPoints,
            'points_needed' => $pointsNeeded,
            'percent' => $percent,
            'is_max' => false,
            'tier_min_points' => $currentMinPoints,
        ];
    }

    public function getRankTierAttribute(): array
    {
        return $this->getRankTierInfo();
    }

    public function refreshRankTier(): array
    {
        $this->memoizedRankTier = null;
        return $this->getRankTierInfo(true);
    }
}
