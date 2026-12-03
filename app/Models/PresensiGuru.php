<?php

namespace App\Models;

use App\Support\KodeGenerator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class PresensiGuru extends Model
{
    public const STATUS_TERJADWAL = 'terjadwal';

    public const STATUS_BELUM_PULANG = 'belum_pulang';

    public const STATUS_SELESAI = 'selesai';

    public const STATUS_PERLU_VERIFIKASI = 'perlu_verifikasi';

    public const STATUS_TIDAK_HADIR = 'tidak_hadir';

    public const STATUS_DIBATALKAN = 'dibatalkan';

    protected $table = 'presensi_guru';

    protected $primaryKey = 'kode_presensi_guru';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'kode_presensi_guru',
        'kode_jadwal_guru',
        'id_guru',
        'tanggal_sesi',
        'waktu_mulai_rencana',
        'waktu_selesai_rencana',
        'bobot_sesi',
        'toleransi_telat_menit',
        'token_qr',
        'waktu_check_in',
        'waktu_check_out',
        'terlambat_menit',
        'pulang_cepat',
        'status_presensi',
        'jumlah_sesi_diakui',
        'alamat_ip',
        'info_perangkat',
        'dikoreksi_oleh',
        'waktu_koreksi',
        'alasan_koreksi',
    ];

    protected $hidden = ['token_qr'];

    protected $casts = [
        'tanggal_sesi' => 'date',
        'waktu_check_in' => 'datetime',
        'waktu_check_out' => 'datetime',
        'waktu_koreksi' => 'datetime',
        'bobot_sesi' => 'decimal:1',
        'jumlah_sesi_diakui' => 'decimal:1',
        'toleransi_telat_menit' => 'integer',
        'terlambat_menit' => 'integer',
        'pulang_cepat' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (PresensiGuru $presensi) {
            if (empty($presensi->kode_presensi_guru)) {
                $presensi->kode_presensi_guru = KodeGenerator::acakDenganTanggal(
                    'presensi_guru',
                    'kode_presensi_guru',
                    'PGU-',
                    6
                );
            }
        });
    }

    public function jadwalGuru(): BelongsTo
    {
        return $this->belongsTo(JadwalGuru::class, 'kode_jadwal_guru', 'kode_jadwal_guru');
    }

    public function guru(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_guru', 'id_pengguna');
    }

    public function dikorektor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dikoreksi_oleh', 'id_pengguna');
    }

    public function checkInUrl(): string
    {
        return route('attendance.check-in.link', ['token' => $this->token_qr]);
    }

    public function startsAt(): Carbon
    {
        return Carbon::parse($this->tanggal_sesi->toDateString().' '.$this->waktu_mulai_rencana);
    }

    public function endsAt(): Carbon
    {
        return Carbon::parse($this->tanggal_sesi->toDateString().' '.$this->waktu_selesai_rencana);
    }
}
