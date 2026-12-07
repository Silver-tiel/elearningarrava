<?php

namespace App\Models;

use App\Support\KodeGenerator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $kode_sesi
 * @property string|null $kode_kelas
 * @property string|null $kode_jenjang
 * @property string|null $kode_tingkat_kelas
 * @property string|null $kode_mapel
 * @property string $id_guru
 * @property string $judul_sesi
 * @property int|null $pertemuan_ke
 * @property int|null $nomor_sesi
 * @property Carbon $tanggal_sesi
 * @property string|null $waktu_mulai
 * @property string|null $waktu_selesai
 * @property Carbon|null $batas_tepat_waktu
 * @property Carbon|null $batas_kadaluarsa
 * @property int|null $toleransi_telat_menit
 * @property string|null $token_sesi
 * @property string $status_sesi
 * @property string|null $kunci_otomatis
 * @property bool $dibatalkan
 */
class SesiPresensi extends Model
{
    public const STATUS_BUKA = 'buka';
    public const STATUS_TUTUP = 'tutup';
    public const STATUS_KADALUARSA = 'kadaluarsa';

    protected $table = 'sesi_presensi';
    protected $primaryKey = 'kode_sesi';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = true;

    protected $fillable = [
        'kode_sesi',
        'kode_kelas',
        'kode_jenjang',
        'kode_tingkat_kelas',
        'kode_mapel',
        'kode_kuis',
        'bobot_kuis',
        'id_guru',
        'judul_sesi',
        'pertemuan_ke',
        'nomor_sesi',
        'tanggal_sesi',
        'waktu_mulai',
        'waktu_selesai',
        'batas_tepat_waktu',
        'batas_kadaluarsa',
        'toleransi_telat_menit',
        'token_sesi',
        'status_sesi',
        'kunci_otomatis',
        'dibatalkan',
    ];

    protected $hidden = ['token_sesi'];

    protected $casts = [
        'tanggal_sesi' => 'date',
        'batas_tepat_waktu' => 'datetime',
        'batas_kadaluarsa' => 'datetime',
        'pertemuan_ke' => 'integer',
        'nomor_sesi' => 'integer',
        'bobot_kuis' => 'integer',
        'toleransi_telat_menit' => 'integer',
        'dibatalkan' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (SesiPresensi $sesi) {
            if (empty($sesi->kode_sesi)) {
                $sesi->kode_sesi = KodeGenerator::acakDenganTanggal('sesi_presensi', 'kode_sesi', 'SESI-', 4);
            }
        });
    }

    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class, 'kode_kelas', 'kode_kelas');
    }

    public function jenjang(): BelongsTo
    {
        return $this->belongsTo(MasterReferensi::class, 'kode_jenjang', 'kode_referensi');
    }

    public function tingkatKelas(): BelongsTo
    {
        return $this->belongsTo(TingkatKelas::class, 'kode_tingkat_kelas', 'kode_tingkat_kelas');
    }

    public function mapel(): BelongsTo
    {
        return $this->belongsTo(Mapel::class, 'kode_mapel', 'kode_mapel');
    }

    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class, 'kode_kuis', 'kode_kuis');
    }

    public function guru(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_guru', 'id_pengguna');
    }

    public function presensi(): HasMany
    {
        return $this->hasMany(Presensi::class, 'kode_sesi', 'kode_sesi');
    }

    public function isBuka(): bool
    {
        return $this->status_sesi === self::STATUS_BUKA;
    }

    public function isHariIni(): bool
    {
        return $this->tanggal_sesi !== null && $this->tanggal_sesi->isToday();
    }

    public function kedaluwarsa(): bool
    {
        if ($this->batas_kadaluarsa !== null) {
            return $this->batas_kadaluarsa->lte(now());
        }

        return $this->tanggal_sesi !== null && $this->tanggal_sesi->lt(now()->startOfDay());
    }

    public function bisaDipindai(): bool
    {
        return $this->isBuka()
            && ! $this->dibatalkan
            && $this->isHariIni()
            && $this->kode_jenjang !== null
            && $this->kode_tingkat_kelas !== null
            && $this->kode_mapel !== null;
    }

    public function statusTampil(): string
    {
        if ($this->dibatalkan) {
            return 'dibatalkan';
        }

        if (!$this->isBuka()) {
            return $this->status_sesi === self::STATUS_KADALUARSA ? 'kadaluarsa' : 'ditutup';
        }

        return $this->kedaluwarsa() ? 'kedaluwarsa' : 'dibuka';
    }

    /** Scope sesi QR absensi mentor (yang memiliki token_sesi). */
    public function scopeMentorSessions(Builder $query): Builder
    {
        return $query->whereNotNull('token_sesi');
    }

    /** Scope sesi presensi siswa di kelas (non-token). */
    public function scopeSiswaSessions(Builder $query): Builder
    {
        return $query->whereNull('token_sesi')->where('dibatalkan', false);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status_sesi', self::STATUS_BUKA)
            ->where(function (Builder $q) {
                $q->whereNull('batas_kadaluarsa')
                    ->orWhere('batas_kadaluarsa', '>', now());
            });
    }

    public function scopeExpired(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->where('status_sesi', self::STATUS_KADALUARSA)
                ->orWhere(function (Builder $q2) {
                    $q2->where('status_sesi', self::STATUS_BUKA)
                        ->whereNotNull('batas_kadaluarsa')
                        ->where('batas_kadaluarsa', '<=', now());
                });
        });
    }

    public function effectiveStatus(): string
    {
        if ($this->status_sesi === self::STATUS_TUTUP) {
            return self::STATUS_TUTUP;
        }

        if ($this->status_sesi === self::STATUS_KADALUARSA || ($this->batas_kadaluarsa && $this->batas_kadaluarsa->lte(now()))) {
            return self::STATUS_KADALUARSA;
        }

        return self::STATUS_BUKA;
    }

    public function startsAt(): Carbon
    {
        $tgl = $this->tanggal_sesi ? $this->tanggal_sesi->toDateString() : now()->toDateString();
        $jam = $this->waktu_mulai ?: '00:00:00';

        return Carbon::parse($tgl . ' ' . $jam);
    }

    public function waktuSesi(): string
    {
        if ($this->nomor_sesi && isset(JadwalGuru::SESI[$this->nomor_sesi])) {
            return JadwalGuru::SESI[$this->nomor_sesi]['tampilan'];
        }

        if (! $this->waktu_mulai || ! $this->waktu_selesai) {
            return '—';
        }

        return substr((string) $this->waktu_mulai, 0, 5).'–'.substr((string) $this->waktu_selesai, 0, 5);
    }

    public function hasStarted(): bool
    {
        return $this->startsAt()->lte(now());
    }

    public function lateThreshold(): ?Carbon
    {
        if ($this->batas_tepat_waktu !== null) {
            return $this->batas_tepat_waktu;
        }

        if ($this->toleransi_telat_menit === null) {
            return null;
        }

        return $this->startsAt()->copy()->addMinutes($this->toleransi_telat_menit);
    }

    public function checkInUrl(): string
    {
        return route('attendance.check-in.link', ['token' => $this->token_sesi]);
    }
}
