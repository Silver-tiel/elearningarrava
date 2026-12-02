<?php

namespace App\Models;

use App\Models\Concerns\MemilikiPembuat;
use App\Support\KodeGenerator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;

/**
 * @property string $kode_modul
 * @property string $judul_modul
 * @property string|null $berkas_materi
 * @property string|null $tipe_berkas
 * @property string $kode_tipe_modul
 * @property string $kode_jenjang
 * @property string|null $kode_tingkat_kelas
 * @property string|null $kode_mapel
 * @property string|null $kode_kuis
 * @property string $status_modul
 * @property int $kkm_kuis
 * @property int $poin_modul
 * @property string|null $foto_modul
 * @property string|null $id_pembuat
 */
class Modul extends Model
{
    use MemilikiPembuat;

    protected $table = 'modul';
    protected $primaryKey = 'kode_modul';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = true;

    protected $fillable = [
        'kode_modul',
        'judul_modul',
        'berkas_materi',
        'tipe_berkas',
        'kode_tipe_modul',
        'kode_jenjang',
        'kode_tingkat_kelas',
        'kode_mapel',
        'kode_kuis',
        'status_modul',
        'kkm_kuis',
        'poin_modul',
        'foto_modul',
        'id_pembuat',
    ];

    protected $casts = [
        'kkm_kuis' => 'integer',
        'poin_modul' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (Modul $modul) {
            if (empty($modul->kode_modul)) {
                $modul->kode_modul = KodeGenerator::berikutnya('modul', 'kode_modul', 'MDL-');
            }
        });
    }

    public function tipeModul(): BelongsTo
    {
        return $this->belongsTo(MasterReferensi::class, 'kode_tipe_modul', 'kode_referensi');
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

    public function isDraft(): bool
    {
        return in_array(strtolower((string) ($this->status_modul ?? '')), ['draf', 'draft'], true);
    }

    public function isPublished(): bool
    {
        return !$this->isDraft();
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->whereNull('status_modul')
                ->orWhereNotIn('status_modul', ['Draf', 'Draft', 'Arsip']);
        });
    }

    public function scopeDraft(Builder $query): Builder
    {
        return $query->whereIn('status_modul', ['Draf', 'Draft']);
    }

    public function catatan(): HasMany
    {
        return $this->hasMany(CatatanModul::class, 'kode_modul', 'kode_modul')->orderBy('urutan_catatan');
    }

    public function soalModul(): HasMany
    {
        return $this->hasMany(Soal::class, 'kode_modul', 'kode_modul')->orderBy('urutan_soal');
    }

    public function progresSiswa(): HasMany
    {
        return $this->hasMany(ProgresModulSiswa::class, 'kode_modul', 'kode_modul');
    }

    public function progresUser(?string $userId = null): HasOne
    {
        $userId = $userId ?? (string) auth()->id();
        return $this->hasOne(ProgresModulSiswa::class, 'kode_modul', 'kode_modul')->where('id_siswa', $userId);
    }

    public function hasQuizModul(): bool
    {
        return $this->soalModul()->count() > 0;
    }

    public function getFileUrlAttribute(): ?string
    {
        if (!$this->berkas_materi) {
            return null;
        }

        if (filter_var($this->berkas_materi, FILTER_VALIDATE_URL)) {
            return $this->berkas_materi;
        }

        return Storage::url($this->berkas_materi);
    }

    public function getFotoUrlAttribute(): string
    {
        if ($this->foto_modul && Storage::disk('public')->exists($this->foto_modul)) {
            return Storage::url($this->foto_modul);
        }

        return asset('images/default-cover.jpg');
    }

    public function getYoutubeIdAttribute(): ?string
    {
        $raw = $this->berkas_materi ?? null;
        if (!$raw) {
            return null;
        }
        $raw = trim($raw);

        if (preg_match('/src=["\']([^"\']+)["\']/', $raw, $srcMatch)) {
            $raw = $srcMatch[1];
        }

        if (preg_match('%(?:youtube(?:-nocookie)?\.com/(?:[^/]+/.+/|(?:v|e(?:mbed)?|live|shorts)/|.*[?&]v=)|youtu\.be/)([^"&?/\s]{11})%i', $raw, $match)) {
            return $match[1];
        }

        if (preg_match('/^[a-zA-Z0-9_-]{11}$/', $raw)) {
            return $raw;
        }

        return null;
    }

    public function getYoutubeEmbedUrlAttribute(): ?string
    {
        $id = $this->youtube_id;
        return $id ? "https://www.youtube.com/embed/{$id}" : null;
    }

    public function getIsVideoAttribute(): bool
    {
        return !empty($this->youtube_id)
            || in_array(strtolower($this->tipe_berkas ?? ''), ['mp4', 'webm', 'video'])
            || ($this->kode_tipe_modul === MasterReferensi::MODUL_VIDEO && strtolower($this->tipe_berkas ?? '') !== 'tautan');
    }

    public function getIsPdfAttribute(): bool
    {
        return $this->kode_tipe_modul === MasterReferensi::MODUL_PDF
            || strtolower($this->tipe_berkas ?? '') === 'pdf'
            || str_ends_with(strtolower($this->berkas_materi ?? ''), '.pdf');
    }

    public function getIsLinkAttribute(): bool
    {
        return $this->tipe_berkas === 'tautan' && !$this->is_video;
    }
}
