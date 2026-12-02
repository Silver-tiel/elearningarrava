<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * @property string $kode_soal
 * @property string|null $kode_kuis
 * @property string|null $kode_modul
 * @property string|null $kode_mapel
 * @property string $kode_jenjang
 * @property string|null $kode_jenis_soal
 * @property string|null $tingkat_soal
 * @property string $kategori_bank
 * @property int $urutan_soal
 * @property string|null $id_penulis
 * @property string|null $kode_soal_induk
 * @property bool $status_aktif
 * @property string|null $alasan_nonaktif
 * @property string|null $teks_pertanyaan
 * @property string $jawaban_benar
 * @property string|null $foto_soal
 * @property int $poin_soal
 * @property int $durasi_detik
 */
class Soal extends Model
{
    protected $table = 'soal';
    protected $primaryKey = 'kode_soal';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = true;

    protected $fillable = [
        'kode_soal',
        'kode_kuis',
        'kode_modul',
        'kode_mapel',
        'kode_jenjang',
        'kode_jenis_soal',
        'tingkat_soal',
        'kategori_bank',
        'urutan_soal',
        'id_penulis',
        'kode_soal_induk',
        'status_aktif',
        'alasan_nonaktif',
        'teks_pertanyaan',
        'jawaban_benar',
        'foto_soal',
        'poin_soal',
        'durasi_detik',
    ];

    protected $casts = [
        'status_aktif' => 'boolean',
        'urutan_soal' => 'integer',
        'poin_soal' => 'integer',
        'durasi_detik' => 'integer',
    ];

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (Soal $soal) {
            if (empty($soal->kode_jenjang)) {
                $quiz = !empty($soal->kode_kuis) ? Quiz::find($soal->kode_kuis) : null;
                $modul = !$quiz && !empty($soal->kode_modul) ? Modul::find($soal->kode_modul) : null;
                $soal->kode_jenjang = $quiz?->kode_jenjang ?? $modul?->kode_jenjang ?? MasterReferensi::JENJANG_SMP;
            }

            if (empty($soal->kategori_bank)) {
                if (!empty($soal->kode_modul)) {
                    $soal->kategori_bank = 'modul';
                } elseif (!empty($soal->kode_kuis)) {
                    $quiz = $soal->relationLoaded('quiz') ? $soal->quiz : Quiz::find($soal->kode_kuis);
                    $soal->kategori_bank = $quiz && $quiz->isDungeon() ? 'dungeon' : ($quiz && $quiz->isModeUjian() ? 'ujian' : 'umum');
                } else {
                    $soal->kategori_bank = 'umum';
                }
            }

            if (!isset($soal->jawaban_benar)) {
                $soal->jawaban_benar = '';
            }

            if (empty($soal->kode_soal)) {
                $baseCode = $soal->kode_kuis ?: ($soal->kode_modul ?: ('BNK-' . strtoupper(Str::random(4))));
                $baseCode = substr($baseCode, 0, 20);
                $prefix = 'SL-' . $baseCode . '-';

                $seq = 1;
                do {
                    $code = $prefix . str_pad((string) $seq, 2, '0', STR_PAD_LEFT);
                    $seq++;
                } while (static::where('kode_soal', $code)->exists());

                $soal->kode_soal = $code;
            }
        });
    }

    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class, 'kode_kuis', 'kode_kuis');
    }

    public function modul(): BelongsTo
    {
        return $this->belongsTo(Modul::class, 'kode_modul', 'kode_modul');
    }

    public function mapel(): BelongsTo
    {
        return $this->belongsTo(Mapel::class, 'kode_mapel', 'kode_mapel');
    }

    public function jenjang(): BelongsTo
    {
        return $this->belongsTo(MasterReferensi::class, 'kode_jenjang', 'kode_referensi');
    }

    public function jenisSoal(): BelongsTo
    {
        return $this->belongsTo(MasterReferensi::class, 'kode_jenis_soal', 'kode_referensi');
    }

    public function penulis(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_penulis', 'id_pengguna');
    }

    public function soalInduk(): BelongsTo
    {
        return $this->belongsTo(self::class, 'kode_soal_induk', 'kode_soal');
    }

    public function clonedSoal(): HasMany
    {
        return $this->hasMany(self::class, 'kode_soal_induk', 'kode_soal');
    }

    public function pilihanSoal(): HasMany
    {
        return $this->hasMany(PilihanSoal::class, 'kode_soal', 'kode_soal');
    }

    public function isBankUmum(): bool
    {
        return $this->kode_kuis === null && $this->kode_modul === null;
    }

    public function isKhususUjian(): bool
    {
        return strtolower((string) ($this->kategori_bank ?? 'umum')) === 'ujian';
    }

    public static function normalizeQuestionText(?string $text): string
    {
        $clean = trim((string) preg_replace('/\s+/', ' ', strip_tags((string) $text)));
        return mb_strtolower($clean);
    }

    public function cekKelayakan(): array
    {
        $masalah = [];

        if (empty($this->kode_mapel) && empty($this->quiz?->kode_mapel)) {
            $masalah[] = 'Mata pelajaran belum diatur';
        }

        $hasText = trim((string) $this->teks_pertanyaan) !== '';
        $hasPhoto = !empty($this->foto_soal);
        if (!$hasText && !$hasPhoto) {
            $masalah[] = 'Pertanyaan dan gambar kosong';
        }

        $jenis = $this->kode_jenis_soal ?? MasterReferensi::SOAL_PG;
        $pilihan = $this->relationLoaded('pilihanSoal') ? $this->pilihanSoal : $this->pilihanSoal()->get();

        if ($jenis === MasterReferensi::SOAL_PG) {
            $nonEmptyChoices = $pilihan->filter(fn ($p) => trim((string) $p->teks_pilihan) !== '');
            if ($nonEmptyChoices->count() < 2) {
                $masalah[] = 'Pilihan ganda minimal memiliki 2 opsi jawaban';
            }
            $correctCount = $pilihan->where('status_benar', true)->count();
            if ($correctCount !== 1) {
                $masalah[] = $correctCount === 0 ? 'Belum ada kunci jawaban benar' : 'Terdapat lebih dari 1 kunci jawaban';
            }
        } elseif ($jenis === MasterReferensi::SOAL_BS) {
            if ($pilihan->count() < 2) {
                $masalah[] = 'Opsi Benar/Salah tidak lengkap';
            }
            if ($pilihan->where('status_benar', true)->count() !== 1) {
                $masalah[] = 'Kunci Benar/Salah belum ditentukan';
            }
        } elseif ($jenis === MasterReferensi::SOAL_ESAI) {
            if (trim((string) $this->jawaban_benar) === '') {
                $masalah[] = 'Kunci jawaban isian singkat masih kosong';
            }
        }

        return [
            'layak' => count($masalah) === 0,
            'masalah' => $masalah,
        ];
    }

    public function scopeAktif(Builder $query): Builder
    {
        return $query->where('status_aktif', true);
    }
}
