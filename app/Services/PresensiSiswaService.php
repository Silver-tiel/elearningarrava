<?php

namespace App\Services;

use App\Models\JadwalGuru;
use App\Models\MasterReferensi;
use App\Models\SesiPresensi;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;

class PresensiSiswaService
{
    public function generateFromJadwal(Carbon $date, ?string $idGuru = null): int
    {
        $tanggal = $date->copy()->startOfDay();

        $jadwals = JadwalGuru::activeForDate($tanggal)
            ->whereHas('kelas', fn ($query) => $query
                ->where('status_aktif', true)
                ->whereNotNull('kode_jenjang')
                ->whereNotNull('kode_tingkat_kelas'))
            ->with(['kelas', 'mapel'])
            ->when($idGuru, fn ($query) => $query->where('id_guru', $idGuru))
            ->get();

        $dibuat = 0;
        foreach ($jadwals as $jadwal) {
            $mulai = Carbon::parse($tanggal->toDateString().' '.$jadwal->waktu_mulai);
            $selesai = Carbon::parse($tanggal->toDateString().' '.$jadwal->waktu_selesai);
            $kunci = JadwalGuru::kunciPresensiSiswa($jadwal->kode_jadwal_guru, $tanggal);

            $sesi = DB::transaction(function () use ($jadwal, $tanggal, $mulai, $selesai, $kunci) {
                $sesi = SesiPresensi::firstOrCreate(
                    ['kunci_otomatis' => $kunci],
                    [
                        'kode_kelas' => $jadwal->kode_kelas,
                        'kode_jenjang' => $jadwal->kelas->kode_jenjang,
                        'kode_tingkat_kelas' => $jadwal->kode_tingkat_kelas,
                        'kode_mapel' => $jadwal->kode_mapel,
                        'id_guru' => $jadwal->id_guru,
                        'judul_sesi' => substr($jadwal->kelas->nama_tampilan.' - '.$jadwal->mapel->nama_mapel, 0, 100),
                        'tanggal_sesi' => $tanggal,
                        'nomor_sesi' => $jadwal->nomor_sesi,
                        'waktu_mulai' => $jadwal->waktu_mulai,
                        'waktu_selesai' => $jadwal->waktu_selesai,
                        'batas_tepat_waktu' => $mulai->copy()->addMinutes($jadwal->toleransi_telat_menit),
                        'batas_kadaluarsa' => $selesai,
                        'toleransi_telat_menit' => $jadwal->toleransi_telat_menit,
                        'status_sesi' => SesiPresensi::STATUS_BUKA,
                        'dibatalkan' => false,
                    ]
                );

                if ($sesi->wasRecentlyCreated && $sesi->isBuka()) {
                    $this->sinkronkan($sesi);
                }

                return $sesi;
            });

            if ($sesi->wasRecentlyCreated) {
                $dibuat++;
            }
        }

        return $dibuat;
    }

    public function refreshPendingSchedule(JadwalGuru $jadwal, Carbon $tanggalLama): void
    {
        $sesi = SesiPresensi::where(
            'kunci_otomatis',
            JadwalGuru::kunciPresensiSiswa($jadwal->kode_jadwal_guru, $tanggalLama)
        )->first();

        if (! $sesi) {
            return;
        }

        if ($sesi->hasStarted() || $sesi->dibatalkan) {
            throw new LogicException('Presensi siswa yang sudah dimulai tidak dapat diubah.');
        }

        $jadwal->loadMissing(['kelas', 'mapel']);
        $tanggal = $jadwal->tanggal_sesi;
        $mulai = Carbon::parse($tanggal->toDateString().' '.$jadwal->waktu_mulai);
        $selesai = Carbon::parse($tanggal->toDateString().' '.$jadwal->waktu_selesai);

        DB::table('presensi')->where('kode_sesi', $sesi->kode_sesi)->delete();

        $sesi->update([
            'kode_kelas' => $jadwal->kode_kelas,
            'kode_jenjang' => $jadwal->kelas->kode_jenjang,
            'kode_tingkat_kelas' => $jadwal->kode_tingkat_kelas,
            'kode_mapel' => $jadwal->kode_mapel,
            'id_guru' => $jadwal->id_guru,
            'judul_sesi' => substr($jadwal->kelas->nama_tampilan.' - '.$jadwal->mapel->nama_mapel, 0, 100),
            'tanggal_sesi' => $tanggal,
            'nomor_sesi' => $jadwal->nomor_sesi,
            'waktu_mulai' => $jadwal->waktu_mulai,
            'waktu_selesai' => $jadwal->waktu_selesai,
            'batas_tepat_waktu' => $mulai->copy()->addMinutes($jadwal->toleransi_telat_menit),
            'batas_kadaluarsa' => $selesai,
            'toleransi_telat_menit' => $jadwal->toleransi_telat_menit,
            'kunci_otomatis' => JadwalGuru::kunciPresensiSiswa($jadwal->kode_jadwal_guru, $tanggal),
            'status_sesi' => SesiPresensi::STATUS_BUKA,
            'dibatalkan' => false,
        ]);

        $this->sinkronkan($sesi);
    }

    public function sinkronkan(SesiPresensi $sesi): void
    {
        if (! $sesi->kode_jenjang || ! $sesi->kode_tingkat_kelas || $sesi->dibatalkan) {
            throw new LogicException('Sesi legacy tanpa jenjang dan tingkat kelas tidak dapat disinkronkan.');
        }

        DB::table('pengguna')
            ->where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)
            ->where('kode_jenjang', $sesi->kode_jenjang)
            ->where('kode_tingkat_kelas', $sesi->kode_tingkat_kelas)
            ->where(function ($query) {
                $query->whereNull('status_akun')->orWhere('status_akun', '!=', 'Nonaktif');
            })
            ->select('id_pengguna')
            ->orderBy('id_pengguna')
            ->chunk(500, function ($siswa) use ($sesi): void {
                $now = now();
                $baris = $siswa->map(fn ($row) => [
                    'kode_sesi' => $sesi->kode_sesi,
                    'id_siswa' => $row->id_pengguna,
                    'status_kehadiran' => 'belum_absen',
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all();

                DB::table('presensi')->insertOrIgnore($baris);
            });
    }

    public function ringkasan(SesiPresensi $sesi): array
    {
        $jumlah = DB::table('presensi')
            ->where('kode_sesi', $sesi->kode_sesi)
            ->selectRaw('status_kehadiran, COUNT(*) as jumlah')
            ->groupBy('status_kehadiran')
            ->pluck('jumlah', 'status_kehadiran');

        return [
            'total' => (int) $jumlah->sum(),
            'hadir' => (int) $jumlah->get('hadir', 0),
            'terlambat' => (int) $jumlah->get('terlambat', 0),
            'izin' => (int) $jumlah->get('izin', 0),
            'sakit' => (int) $jumlah->get('sakit', 0),
            'alpha' => (int) $jumlah->get('alpha', 0),
            'belum_absen' => (int) $jumlah->get('belum_absen', 0),
        ];
    }
}
