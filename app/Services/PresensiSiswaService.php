<?php

namespace App\Services;

use App\Models\MasterReferensi;
use App\Models\SesiPresensi;
use Illuminate\Support\Facades\DB;
use LogicException;

class PresensiSiswaService
{
    public function sinkronkan(SesiPresensi $sesi): void
    {
        if (!$sesi->kode_jenjang || !$sesi->kode_tingkat_kelas) {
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
