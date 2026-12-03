<?php

namespace App\Models;

use App\Support\KodeGenerator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @property string $kode_kelas
 * @property string $nama_kelas
 * @property string|null $kode_jenjang
 * @property string|null $kode_tingkat_kelas
 * @property string|null $tahun_ajaran
 * @property string|null $hari_jadwal
 * @property Carbon|null $berlaku_dari
 * @property Carbon|null $berlaku_sampai
 * @property string|null $jam_batas
 * @property string|null $jam_tutup_presensi
 * @property bool $status_aktif
 * @property string|null $deskripsi_kelas
 */
class Kelas extends Model
{
    protected $table = 'kelas';
    protected $primaryKey = 'kode_kelas';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = true;

    public const HARI = [
        1 => 'Senin',
        2 => 'Selasa',
        3 => 'Rabu',
        4 => 'Kamis',
        5 => 'Jumat',
        6 => 'Sabtu',
        7 => 'Minggu',
    ];

    protected $fillable = [
        'kode_kelas',
        'nama_kelas',
        'kode_jenjang',
        'kode_tingkat_kelas',
        'tahun_ajaran',
        'hari_jadwal',
        'berlaku_dari',
        'berlaku_sampai',
        'jam_batas',
        'jam_tutup_presensi',
        'status_aktif',
        'deskripsi_kelas',
    ];

    protected $casts = [
        'status_aktif' => 'boolean',
        'berlaku_dari' => 'date',
        'berlaku_sampai' => 'date',
    ];

    protected static function booted(): void
    {
        static::creating(function (Kelas $kelas) {
            if (empty($kelas->kode_kelas)) {
                $kelas->kode_kelas = KodeGenerator::berikutnya('kelas', 'kode_kelas', 'KEL-');
            }
        });
    }

    public function hariAktif(): array
    {
        return array_values(array_unique(array_filter(
            array_map('intval', explode(',', (string) $this->hari_jadwal)),
            fn ($h) => $h >= 1 && $h <= 7
        )));
    }

    public function aktifPadaTanggal(\Carbon\CarbonInterface $tanggal): bool
    {
        if (!$this->status_aktif) {
            return false;
        }

        $tgl = $tanggal->toDateString();

        if ($this->berlaku_dari && $tgl < $this->berlaku_dari->toDateString()) {
            return false;
        }

        if ($this->berlaku_sampai && $tgl > $this->berlaku_sampai->toDateString()) {
            return false;
        }

        $hari = $this->hariAktif();

        return empty($hari) || in_array($tanggal->dayOfWeekIso, $hari, true);
    }

    public function batasPada(\Carbon\CarbonInterface $tanggal): ?Carbon
    {
        if (empty($this->jam_batas)) {
            return null;
        }

        return Carbon::parse($tanggal->toDateString() . ' ' . $this->jam_batas);
    }

    public function aktifHariIni(): bool
    {
        return $this->aktifPadaTanggal(now());
    }

    public function ringkasJadwal(): string
    {
        $hari = $this->hariAktif();
        $teks = empty($hari) ? 'Setiap hari' : implode(', ', array_map(fn ($h) => self::HARI[$h], $hari));

        if ($this->berlaku_dari || $this->berlaku_sampai) {
            $dari = $this->berlaku_dari ? $this->berlaku_dari->format('d M Y') : '…';
            $sampai = $this->berlaku_sampai ? $this->berlaku_sampai->format('d M Y') : '…';
            $teks .= " · {$dari} – {$sampai}";
        }

        if (!empty($this->jam_batas)) {
            $teks .= ' · batas ' . substr($this->jam_batas, 0, 5);
        }

        return $teks;
    }

    public function getNamaTampilanAttribute(): string
    {
        $nama = trim((string) $this->nama_kelas);
        if ($nama === '') {
            return '-';
        }

        if (preg_match('/^kelas(?:\s|$)/i', $nama) === 1) {
            $sisaNama = trim(substr($nama, 5));
            return $sisaNama === '' ? 'Kelas' : 'Kelas ' . $sisaNama;
        }

        return 'Kelas ' . $nama;
    }

    public function jenjang(): BelongsTo
    {
        return $this->belongsTo(MasterReferensi::class, 'kode_jenjang', 'kode_referensi');
    }

    public function tingkatKelas(): BelongsTo
    {
        return $this->belongsTo(TingkatKelas::class, 'kode_tingkat_kelas', 'kode_tingkat_kelas');
    }

    public function siswa(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'kelas_siswa', 'kode_kelas', 'id_siswa', 'kode_kelas', 'id_pengguna')
            ->withTimestamps();
    }

    public function anggota(): Builder
    {
        $query = User::query()
            ->where('pengguna.kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)
            ->where(function ($w) {
                $w->whereNull('status_akun')->orWhere('status_akun', '!=', 'Nonaktif');
            });

        if ($this->kode_tingkat_kelas) {
            return $query->where('pengguna.kode_tingkat_kelas', $this->kode_tingkat_kelas);
        }

        if (!Schema::hasTable('kelas_siswa')) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereIn(
            'pengguna.id_pengguna',
            DB::table('kelas_siswa')->select('id_siswa')->where('kode_kelas', $this->kode_kelas)
        );
    }

    public function punyaPeserta(User $siswa): bool
    {
        return $siswa->isSiswa()
            && $this->anggota()->where('pengguna.id_pengguna', $siswa->id_pengguna)->exists();
    }

    public function guru(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'kelas_guru', 'kode_kelas', 'id_guru', 'kode_kelas', 'id_pengguna')
            ->withTimestamps();
    }

    public function sesi(): HasMany
    {
        return $this->hasMany(SesiPresensi::class, 'kode_kelas', 'kode_kelas');
    }

    public function jadwalGuru(): HasMany
    {
        return $this->hasMany(JadwalGuru::class, 'kode_kelas', 'kode_kelas');
    }
}
