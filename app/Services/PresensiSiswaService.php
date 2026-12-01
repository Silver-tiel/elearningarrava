<?php

namespace App\Services;

use App\Models\SesiPresensi;
use Illuminate\Support\Facades\DB;
use LogicException;

class PresensiSiswaService
{
    public function sinkronkan(SesiPresensi $sesi): void
    {
        if (!$sesi->id_jenjang || !$sesi->id_tingkat_kelas) {
            throw new LogicException('Sesi legacy tanpa jenjang dan tingkat kelas tidak dapat disinkronkan.');
        }

        DB::table('user')
            ->where('id_tipeuser', 3)
            ->where('id_jenjang', $sesi->id_jenjang)
            ->where('id_tingkat_kelas', $sesi->id_tingkat_kelas)
            ->where(function ($query) {
                $query->whereNull('status_akun')->orWhere('status_akun', '!=', 'Nonaktif');
            })
            ->select('id_user')
            ->orderBy('id_user')
            ->chunkById(500, function ($siswa) use ($sesi): void {
                $now = now();
                $baris = $siswa->map(fn ($row) => [
                    'id_sesi_presensi' => $sesi->id_sesi,
                    'id_siswa' => $row->id_user,
                    'status' => 'belum_absen',
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all();

                DB::table('presensi_siswa')->insertOrIgnore($baris);
            }, 'id_user');
    }

    public function ringkasan(SesiPresensi $sesi): array
    {
        $jumlah = DB::table('presensi_siswa')
            ->where('id_sesi_presensi', $sesi->id_sesi)
            ->selectRaw('status, COUNT(*) as jumlah')
            ->groupBy('status')
            ->pluck('jumlah', 'status');

        return [
            'total' => (int) $jumlah->sum(),
            'hadir' => (int) $jumlah->get('hadir', 0),
            'izin' => (int) $jumlah->get('izin', 0),
            'sakit' => (int) $jumlah->get('sakit', 0),
            'alpa' => (int) $jumlah->get('alpa', 0),
            'belum_absen' => (int) $jumlah->get('belum_absen', 0),
        ];
    }
}
