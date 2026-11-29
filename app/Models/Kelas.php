<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @property int $id_kelas
 * @property string $nama
 * @property int|null $id_jenjang
 * @property int|null $id_tingkat_kelas
 * @property string|null $tahun_ajaran
 * @property string|null $deskripsi
 * @property bool $aktif
 * @property string|null $hari
 * @property \Illuminate\Support\Carbon|null $berlaku_dari
 * @property \Illuminate\Support\Carbon|null $berlaku_sampai
 * @property string|null $jam_batas
 * @property string|null $jam_tutup_presensi
 * @property-read \App\Models\Jenjang|null $jenjang
 */
class Kelas extends Model
{
    protected $table = 'kelas';
    protected $primaryKey = 'id_kelas';

    public const HARI = [
        1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis',
        5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu',
    ];

    protected $fillable = [
        'nama', 'id_jenjang', 'id_tingkat_kelas', 'tahun_ajaran', 'deskripsi', 'aktif', 'hari',
        'berlaku_dari', 'berlaku_sampai', 'jam_batas', 'jam_tutup_presensi',
    ];

    protected $casts = [
        'aktif' => 'boolean',
        'berlaku_dari' => 'date',
        'berlaku_sampai' => 'date',
    ];

    /** Hari aktif sebagai array angka ISO. Kosong = setiap hari. */
    public function hariAktif(): array
    {
        return array_values(array_unique(array_filter(
            array_map('intval', explode(',', (string) $this->hari)),
            fn ($h) => $h >= 1 && $h <= 7
        )));
    }

    /**
     * Apakah kelas ini aktif pada tanggal tersebut?
     * Syarat: status aktif, dalam masa berlaku (jika diisi), dan hari termasuk jadwal (jika diisi).
     */
    public function aktifPadaTanggal(\Carbon\CarbonInterface $tanggal): bool
    {
        if (!$this->aktif) {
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

    /** Batas tepat waktu pada tanggal tertentu (null jika tidak diatur). */
    public function batasPada(\Carbon\CarbonInterface $tanggal): ?\Illuminate\Support\Carbon
    {
        if (empty($this->jam_batas)) {
            return null;
        }

        return \Illuminate\Support\Carbon::parse($tanggal->toDateString() . ' ' . $this->jam_batas);
    }

    public function aktifHariIni(): bool
    {
        return $this->aktifPadaTanggal(now());
    }

    /** Teks ringkas jadwal untuk ditampilkan. */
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
        $nama = trim((string) $this->nama);
        if ($nama === '') {
            return '-';
        }

        if (preg_match('/^kelas(?:\s|$)/i', $nama) === 1) {
            $sisaNama = trim(substr($nama, 5));
            return $sisaNama === '' ? 'Kelas' : 'Kelas ' . $sisaNama;
        }

        return 'Kelas ' . $nama;
    }

    public function jenjang()
    {
        return $this->belongsTo(Jenjang::class, 'id_jenjang', 'id_jenjang');
    }

    public function tingkatKelas(): BelongsTo
    {
        return $this->belongsTo(TingkatKelas::class, 'id_tingkat_kelas', 'id_tingkat');
    }

    public function siswa(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'kelas_siswa', 'id_kelas', 'id_siswa', 'id_kelas', 'id_user')
            ->withTimestamps();
    }

    /** Peserta aktif mengikuti tingkat kelas; kelas lama memakai roster hasil migrasi. */
    public function anggota(): Builder
    {
        $query = User::query()
            ->where('user.id_tipeuser', 3)
            ->where(function ($w) {
                $w->whereNull('status_akun')->orWhere('status_akun', '!=', 'Nonaktif');
            });

        if (
            Schema::hasColumn('kelas', 'id_tingkat_kelas')
            && Schema::hasColumn('user', 'id_tingkat_kelas')
            && $this->id_tingkat_kelas
        ) {
            return $query->where('user.id_tingkat_kelas', $this->id_tingkat_kelas);
        }

        if (!Schema::hasTable('kelas_siswa')) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereIn(
            'user.id_user',
            DB::table('kelas_siswa')->select('id_siswa')->where('id_kelas', $this->id_kelas)
        );
    }

    public function punyaPeserta(User $siswa): bool
    {
        return (int) $siswa->id_tipeuser === 3
            && $this->anggota()->where('user.id_user', $siswa->id_user)->exists();
    }

    public function guru()
    {
        return $this->belongsToMany(User::class, 'kelas_guru', 'id_kelas', 'id_guru', 'id_kelas', 'id_user')
            ->withTimestamps();
    }

    public function sesi()
    {
        return $this->hasMany(SesiPresensi::class, 'id_kelas', 'id_kelas');
    }
}
