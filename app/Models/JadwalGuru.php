<?php

namespace App\Models;

use App\Support\KodeGenerator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class JadwalGuru extends Model
{
    public const SESI = [
        1 => [
            'nama' => 'Sesi 1',
            'mulai' => '13:00:00',
            'selesai' => '17:00:00',
            'tampilan' => '13.00–17.00',
        ],
        2 => [
            'nama' => 'Sesi 2',
            'mulai' => '18:00:00',
            'selesai' => '20:00:00',
            'tampilan' => '18.00–18.30 & 19.00–20.00',
        ],
    ];

    protected $table = 'jadwal_guru';

    protected $primaryKey = 'kode_jadwal_guru';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'kode_jadwal_guru',
        'kode_kelas',
        'kode_tingkat_kelas',
        'slot_tingkat_aktif',
        'slot_guru_aktif',
        'id_guru',
        'kode_mapel',
        'tanggal_sesi',
        'nomor_sesi',
        'hari',
        'waktu_mulai',
        'waktu_selesai',
        'berlaku_dari',
        'berlaku_sampai',
        'bobot_sesi',
        'toleransi_telat_menit',
        'status_aktif',
    ];

    protected $casts = [
        'tanggal_sesi' => 'date',
        'nomor_sesi' => 'integer',
        'hari' => 'integer',
        'berlaku_dari' => 'date',
        'berlaku_sampai' => 'date',
        'bobot_sesi' => 'decimal:1',
        'toleransi_telat_menit' => 'integer',
        'status_aktif' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (JadwalGuru $jadwal) {
            if (empty($jadwal->kode_jadwal_guru)) {
                $jadwal->kode_jadwal_guru = KodeGenerator::acakDenganTanggal(
                    'jadwal_guru',
                    'kode_jadwal_guru',
                    'JDG-',
                    6
                );
            }
        });
    }

    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class, 'kode_kelas', 'kode_kelas');
    }

    public function guru(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_guru', 'id_pengguna');
    }

    public function mapel(): BelongsTo
    {
        return $this->belongsTo(Mapel::class, 'kode_mapel', 'kode_mapel');
    }

    public function presensi(): HasMany
    {
        return $this->hasMany(PresensiGuru::class, 'kode_jadwal_guru', 'kode_jadwal_guru');
    }

    public function scopeActiveForDate(Builder $query, Carbon $date): Builder
    {
        return $query->where('status_aktif', true)
            ->whereDate('tanggal_sesi', $date->toDateString())
            ->whereIn('nomor_sesi', array_keys(self::SESI));
    }

    public static function kunciPresensiSiswa(string $jadwalId, Carbon $date): string
    {
        return sha1('jadwal-guru:'.$jadwalId.':'.$date->toDateString());
    }

    public static function slotTingkatAktifKey(string $date, int $session, string $gradeId): string
    {
        return $date.'|'.$session.'|'.$gradeId;
    }

    public static function slotGuruAktifKey(string $date, int $session, string $teacherId): string
    {
        return $date.'|'.$session.'|'.$teacherId;
    }

    public function waktuSesi(): string
    {
        return self::SESI[$this->nomor_sesi]['tampilan'] ?? '—';
    }

    public function startsAt(): Carbon
    {
        return Carbon::parse($this->tanggal_sesi->toDateString().' '.$this->waktu_mulai);
    }

    public function endsAt(): Carbon
    {
        return Carbon::parse($this->tanggal_sesi->toDateString().' '.$this->waktu_selesai);
    }

    public function canBeEdited(): bool
    {
        return $this->status_aktif
            && $this->tanggal_sesi !== null
            && $this->startsAt()->gt(now());
    }
}
