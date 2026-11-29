<?php

namespace App\Models;

use App\Models\Achievement;
use App\Models\OrangtuaSiswa;
use App\Support\QrToken;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Foundation\Auth\User as Authenticatable;

#[\AllowDynamicProperties]
/**
 * Class User
 *
 * @property int $id_user
 * @property string $nama
 * @property string $username
 * @property string $email
 * @property string $password
 * @property string|null $nisn
 * @property string|null $nomor_hp
 * @property string|null $kelas
 * @property string|null $asal_sekolah
 * @property int $id_tipeuser
 * @property int|null $id_jenjang
 * @property int|null $id_tingkat_kelas
 * @property int|null $total_poin
 * @property string $status_akun
 * @property int|null $id_modul
 * @property string|null $foto_profil
 * @property string|null $hero_theme
 * @property string|null $qr_token
 * @property Carbon|\Carbon\CarbonInterface|string|null $qr_dibuat_pada
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Jenjang|null $jenjang
 * @property-read TipeUser|null $tipeUser
 * @property-read array $rank_tier
 * @mixin Builder<User>
 */
class User extends Authenticatable
{
    use HasApiTokens;
    protected $table = 'user';
    protected $primaryKey = 'id_user';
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
        'nama',
        'username',
        'email',
        'password',
        'nisn',
        'nomor_hp',
        'kelas',
        'asal_sekolah',
        'id_tipeuser',
        'id_jenjang',
        'id_tingkat_kelas',
        'total_poin',
        'status_akun',
        'id_modul',
        'foto_profil',
        'hero_theme',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'qr_token', // jangan pernah ikut terserialisasi (JSON/API)
    ];

    protected $casts = [
        'password' => 'hashed',
        'qr_dibuat_pada' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Siswa baru otomatis mendapat token QR permanen. Dicek keberadaan kolomnya
        // agar tetap aman pada skema minimal (test lama yang membuat tabel manual).
        static::creating(function (User $user) {
            if ((int) $user->id_tipeuser !== 3 || !empty($user->qr_token)) {
                return;
            }

            if (Schema::hasColumn('user', 'qr_token')) {
                $user->qr_token = QrToken::baru();
                $user->qr_dibuat_pada = Carbon::now();
            }
        });
    }

    public function isAdmin(): bool
    {
        return (int) $this->id_tipeuser === 1;
    }

    public function isGuru(): bool
    {
        return (int) $this->id_tipeuser === 2;
    }

    public function isSiswa(): bool
    {
        return (int) $this->id_tipeuser === 3;
    }

    public function resolvedHeroTheme(?string $override = null): string
    {
        if (is_string($override) && array_key_exists($override, self::HERO_THEMES)) {
            return $override;
        }

        $theme = $this->getAttribute('hero_theme');
        if (is_string($theme) && array_key_exists($theme, self::HERO_THEMES)) {
            return $theme;
        }

        $sessionTheme = session('siswa_hero_theme');
        if (is_string($sessionTheme) && array_key_exists($sessionTheme, self::HERO_THEMES)) {
            return $sessionTheme;
        }

        return 'samudra';
    }

    /** Isi QR (ARV1.<uuid>.<sig>) milik siswa ini; membuat token bila belum ada. */
    public function qrPayload(): string
    {
        return QrToken::payload($this->pastikanQrToken());
    }

    /** Generate QR Code dalam bentuk string SVG murni */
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

        if (\Illuminate\Support\Facades\Storage::disk('public')->exists($cleanPath) || file_exists(storage_path('app/public/' . $cleanPath))) {
            return asset('storage/' . $cleanPath);
        }

        return null;
    }

    public function pastikanQrToken(): string
    {
        try {
            if (empty($this->qr_token)) {
                $this->forceFill(['qr_token' => QrToken::baru(), 'qr_dibuat_pada' => Carbon::now()])->save();
            }
            return (string) $this->qr_token;
        } catch (\Throwable $e) {
            // Fallback jika skema database pengujian tidak memiliki kolom qr_token
            return $this->attributes['qr_token'] ?? (string) \Illuminate\Support\Str::uuid();
        }
    }

    /** Cabut token lama dan buat yang baru. Token lama langsung tidak dikenali. */
    public function regenerasiQr(): void
    {
        $this->forceFill(['qr_token' => QrToken::baru(), 'qr_dibuat_pada' => Carbon::now()])->save();
    }

    public function kelasDiampu(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Kelas::class, 'kelas_guru', 'id_guru', 'id_kelas', 'id_user', 'id_kelas');
    }

    public function kelasDiikuti(): Builder
    {
        $hasTingkat = Schema::hasColumn('user', 'id_tingkat_kelas')
            && Schema::hasColumn('kelas', 'id_tingkat_kelas');
        $query = Kelas::query()->where(function (Builder $kelas) use ($hasTingkat) {
            if ($hasTingkat && $this->id_tingkat_kelas) {
                $kelas->where('id_tingkat_kelas', $this->id_tingkat_kelas);
            } else {
                $kelas->whereRaw('1 = 0');
            }

            if (Schema::hasTable('kelas_siswa')) {
                $rosterLama = DB::table('kelas_siswa')
                    ->select('id_kelas')
                    ->where('id_siswa', $this->id_user);

                if ($hasTingkat) {
                    $rosterLama->whereIn('id_kelas', Kelas::whereNull('id_tingkat_kelas')->select('id_kelas'));
                }

                $kelas->orWhereIn('id_kelas', $rosterLama);
            }
        });

        return $query;
    }

    public function jenjang(): BelongsTo
    {
        // Hubungkan ke Model Jenjang, bukan User
        return $this->belongsTo(Jenjang::class, 'id_jenjang');
    }

    public function tingkatKelas(): BelongsTo
    {
        return $this->belongsTo(TingkatKelas::class, 'id_tingkat_kelas', 'id_tingkat');
    }

    public function tipeUser(): BelongsTo
    {
        // Hubungkan ke Model TipeUser (atau nama model tipe user kamu), bukan User
        return $this->belongsTo(TipeUser::class, 'id_tipeuser');
    }

    public function pencapaianUsers(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(PencapaianUser::class, 'id_user', 'id_user');
    }

    /**
     * Siswa yang dapat dipantau oleh akun orang tua ini.
     */
    public function siswaList(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(OrangtuaSiswa::class, 'id_orangtua', 'id_user');
    }

    /**
     * Orang tua yang terhubung ke siswa ini.
     */
    public function orangtuaList(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(OrangtuaSiswa::class, 'id_siswa', 'id_user');
    }

    /**
     * Profil guru terkait jika akun ini bertipe guru (id_tipeuser = 2).
     */
    public function guru(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Guru::class, 'nik', 'nisn');
    }

    /**
     * Daftar modul yang dibuat oleh user/guru ini.
     */
    public function modulsDibuat(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Modul::class, 'id_pembuat', 'id_user');
    }

    /**
     * Daftar quiz yang dibuat oleh user/guru ini.
     */
    public function quizzesDibuat(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Quiz::class, 'id_pembuat', 'id_user');
    }

    /**
     * Informasi status rank (tier penghargaan) dan progres EXP siswa berdasarkan total_poin.
     */
    public function getRankTierInfo(bool $forceRefresh = false): array
    {
        if (!$forceRefresh && $this->memoizedRankTier !== null) {
            return $this->memoizedRankTier;
        }

        $points = (int) ($this->total_poin ?? 0);

        if (!Schema::hasTable('achievements')) {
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

        $tiers = Achievement::where('is_active', true)
            ->orderBy('minimal_poin_achivement', 'asc')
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

        $unlocked = $tiers->filter(fn ($t) => (int) $t->minimal_poin_achivement <= $points);
        $locked = $tiers->filter(fn ($t) => (int) $t->minimal_poin_achivement > $points);

        $currentTier = $unlocked->last();
        $nextTier = $locked->first();

        $currentMinPoints = $currentTier ? (int) $currentTier->minimal_poin_achivement : 0;
        $currentRankName = $currentTier ? $currentTier->nama_achivement : 'Pemula';
        $currentBadgeUrl = $currentTier ? $currentTier->gambar_url : null;

        if (!$nextTier) {
            // Siswa sudah mencapai tingkat penghargaan tertinggi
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

        $nextPoints = (int) $nextTier->minimal_poin_achivement;
        $pointsNeeded = max(0, $nextPoints - $points);
        $span = max(1, $nextPoints - $currentMinPoints);
        $earnedInBracket = max(0, $points - $currentMinPoints);
        $percent = (int) round(($earnedInBracket / $span) * 100);
        $percent = max(0, min(100, $percent));

        return $this->memoizedRankTier = [
            'current_rank' => $currentRankName,
            'current_badge_url' => $currentBadgeUrl,
            'next_rank' => $nextTier->nama_achivement,
            'next_badge_url' => $nextTier->gambar_url,
            'current_points' => $points,
            'next_points' => $nextPoints,
            'points_needed' => $pointsNeeded,
            'percent' => $percent,
            'is_max' => false,
            'tier_min_points' => $currentMinPoints,
        ];
    }

    /**
     * Accessor: $user->rank_tier
     */
    public function getRankTierAttribute(): array
    {
        return $this->getRankTierInfo();
    }

    public function refreshRankTier(): array
    {
        $this->memoizedRankTier = null;
        return $this->getRankTierInfo(true);
    }

    public function progresModul()
    {
        return $this->hasMany(ProgresModulSiswa::class, 'id_user', 'id_user');
    }
}