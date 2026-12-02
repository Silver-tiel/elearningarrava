<?php

namespace App\Models;

use App\Models\Concerns\MemilikiPembuat;
use App\Support\KodeGenerator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $kode_kuis
 * @property string $judul_kuis
 * @property string|null $deskripsi_kuis
 * @property string $kode_tipe_kuis
 * @property string $kode_tingkat_kuis
 * @property string $kode_jenjang
 * @property string|null $kode_tingkat_kelas
 * @property string|null $kode_mapel
 * @property Carbon|null $waktu_mulai
 * @property Carbon|null $waktu_kadaluarsa
 * @property string $status_kuis
 * @property string|null $foto_kuis
 * @property string $mode_pengerjaan
 * @property string $opsi_pratinjau
 * @property bool $acak_soal
 * @property int|null $batas_percobaan
 * @property bool $tampilkan_hasil_ujian
 * @property int|null $durasi_total_menit
 * @property string|null $token_kuis
 * @property string|null $id_pembuat
 */
class Quiz extends Model
{
    use MemilikiPembuat;

    protected $table = 'kuis';
    protected $primaryKey = 'kode_kuis';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = true;

    protected $casts = [
        'waktu_mulai' => 'datetime',
        'waktu_kadaluarsa' => 'datetime',
        'durasi_total_menit' => 'integer',
        'acak_soal' => 'boolean',
        'batas_percobaan' => 'integer',
        'tampilkan_hasil_ujian' => 'boolean',
    ];

    protected $fillable = [
        'kode_kuis',
        'judul_kuis',
        'deskripsi_kuis',
        'kode_tipe_kuis',
        'kode_tingkat_kuis',
        'kode_jenjang',
        'kode_tingkat_kelas',
        'kode_mapel',
        'waktu_mulai',
        'waktu_kadaluarsa',
        'status_kuis',
        'foto_kuis',
        'mode_pengerjaan',
        'opsi_pratinjau',
        'acak_soal',
        'batas_percobaan',
        'tampilkan_hasil_ujian',
        'durasi_total_menit',
        'token_kuis',
        'id_pembuat',
    ];

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (Quiz $quiz) {
            if (empty($quiz->kode_jenjang)) {
                $quiz->kode_jenjang = MasterReferensi::JENJANG_SMP;
            }

            if (empty($quiz->kode_tipe_kuis)) {
                $quiz->kode_tipe_kuis = MasterReferensi::KUIS_HARIAN;
            }

            if (empty($quiz->kode_tingkat_kuis)) {
                $quiz->kode_tingkat_kuis = MasterReferensi::TINGKAT_MUDAH;
            }

            if (empty($quiz->kode_kuis)) {
                $quiz->kode_kuis = KodeGenerator::acakDenganTanggal('kuis', 'kode_kuis', 'KUIS-');
            }
        });
    }

    public function isPreviewLengkap(): bool
    {
        if ($this->isModeUjian()) {
            return false;
        }

        return ($this->opsi_pratinjau ?? 'lengkap') === 'lengkap';
    }

    public function perluToken(): bool
    {
        return !empty($this->token_kuis);
    }

    public function isModeUjian(): bool
    {
        if ($this->perluToken()) {
            return true;
        }

        if ($this->kode_tipe_kuis === MasterReferensi::KUIS_ULANGAN) {
            return true;
        }

        $namaTipe = $this->relationLoaded('tipeQuiz') && $this->tipeQuiz
            ? $this->tipeQuiz->nama_referensi
            : $this->tipeQuiz()->value('nama_referensi');

        return in_array(strtolower(trim((string) $namaTipe)), ['ulangan', 'ujian', 'evaluasi'], true);
    }

    public function belumDimulai(): bool
    {
        if (empty($this->waktu_mulai)) {
            return false;
        }

        return now()->lt($this->waktu_mulai);
    }

    public function getBatasPercobaanEfektif(): ?int
    {
        if ($this->batas_percobaan !== null) {
            return (int) $this->batas_percobaan > 0 ? (int) $this->batas_percobaan : null;
        }

        return $this->isModeUjian() ? 1 : null;
    }

    public function jumlahPercobaanUser(?User $user): int
    {
        if (!$user) {
            return 0;
        }

        if ($this->relationLoaded('hasil')) {
            return $this->hasil->where('id_pengguna', $user->id_pengguna)->count();
        }

        return HasilQuizModul::where('kode_kuis', $this->kode_kuis)
            ->where('id_pengguna', $user->id_pengguna)
            ->count();
    }

    public function bolehDikerjakanLagiOleh(?User $user): bool
    {
        if (!$user) {
            return true;
        }

        $batas = $this->getBatasPercobaanEfektif();
        if ($batas === null) {
            return true;
        }

        return $this->jumlahPercobaanUser($user) < $batas;
    }

    public function shouldAcakSoal(): bool
    {
        if ($this->acak_soal) {
            return true;
        }

        return $this->isModeUjian();
    }

    public function tampilkanEvaluasiUntuk(?User $user): bool
    {
        if (!$user || !$user->isSiswa()) {
            return true;
        }

        if (($this->tampilkan_hasil_ujian ?? true) === false && $this->isModeUjian() && $this->waktu_kadaluarsa !== null) {
            return now()->greaterThanOrEqualTo($this->waktu_kadaluarsa);
        }

        return true;
    }

    public function getOrderedSoalForUser(?string $userId = null): Collection
    {
        $soalList = $this->soal->values();
        if (!$this->shouldAcakSoal() || $soalList->count() <= 1) {
            return $soalList;
        }

        $seed = crc32('quiz-' . $this->kode_kuis . '-user-' . ($userId ?? '0'));
        $items = $soalList->all();

        usort($items, function (Soal $a, Soal $b) use ($seed) {
            $hashA = crc32($seed . '-' . $a->kode_soal);
            $hashB = crc32($seed . '-' . $b->kode_soal);
            return $hashA <=> $hashB;
        });

        return new Collection($items);
    }

    public function getCoverUrlAttribute(): string
    {
        if (!empty($this->foto_kuis) && !str_starts_with($this->foto_kuis, 'soal/foto/')) {
            return asset('storage/' . $this->foto_kuis);
        }

        return asset('assets/widget/latarQuizDefault.webp');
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

    public function tipeQuiz(): BelongsTo
    {
        return $this->belongsTo(MasterReferensi::class, 'kode_tipe_kuis', 'kode_referensi');
    }

    public function tingkatQuiz(): BelongsTo
    {
        return $this->belongsTo(MasterReferensi::class, 'kode_tingkat_kuis', 'kode_referensi');
    }

    public function soal(): HasMany
    {
        return $this->hasMany(Soal::class, 'kode_kuis', 'kode_kuis')->orderBy('urutan_soal');
    }

    public function hasil(): HasMany
    {
        return $this->hasMany(HasilQuizModul::class, 'kode_kuis', 'kode_kuis');
    }

    public function isDraft(): bool
    {
        return in_array(strtolower((string) ($this->status_kuis ?? '')), ['draf', 'draft'], true);
    }

    public function isPublished(): bool
    {
        return !$this->isDraft();
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where(function (Builder $sub) {
            $sub->whereNotIn('status_kuis', ['Draf', 'Draft', 'Arsip'])
                ->orWhereNull('status_kuis');
        });
    }

    public function scopeDraft(Builder $query): Builder
    {
        return $query->whereIn('status_kuis', ['Draf', 'Draft']);
    }

    public function scopeBukanDungeon(Builder $query): Builder
    {
        return $query->where(function (Builder $sub) {
            $sub->whereNull('kode_tipe_kuis')
                ->orWhere('kode_tipe_kuis', '!=', MasterReferensi::KUIS_DUNGEON);
        });
    }

    public function isDungeon(): bool
    {
        if ($this->kode_tipe_kuis === MasterReferensi::KUIS_DUNGEON) {
            return true;
        }

        if ($this->relationLoaded('tipeQuiz') && $this->tipeQuiz) {
            return strtolower((string) $this->tipeQuiz->nama_referensi) === 'dungeon';
        }

        return strtolower((string) ($this->tipeQuiz()->value('nama_referensi') ?? '')) === 'dungeon';
    }

    public function scopeBelumKadaluarsa(Builder $query): Builder
    {
        return $query->where(function (Builder $sub) {
            $sub->whereNull('waktu_kadaluarsa')
                ->orWhere('waktu_kadaluarsa', '>', now());
        });
    }

    public function sudahKadaluarsa(): bool
    {
        return $this->waktu_kadaluarsa !== null
            && now()->greaterThanOrEqualTo($this->waktu_kadaluarsa);
    }
}
