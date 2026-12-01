<?php

namespace App\Services;

use App\Models\OrangtuaSiswa;
use App\Models\PresensiSiswa;
use App\Models\SesiPresensi;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

class NotifikasiPresensiService
{
    /**
     * Mengambil notifikasi presensi hari ini dan presensi terlewat untuk Siswa.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function untukSiswa(User $siswa): array
    {
        if (! Schema::hasTable('sesi_presensi') || ! Schema::hasTable('presensi_siswa')) {
            return [];
        }

        $idJenjang = (int) ($siswa->id_jenjang ?? 0);
        $idTingkatKelas = (int) ($siswa->id_tingkat_kelas ?? 0);
        if ($idJenjang <= 0 || $idTingkatKelas <= 0) {
            return [];
        }

        $today = now();
        $todayStr = $today->toDateString();
        $relations = ['sesi.jenjang', 'sesi.tingkatKelas', 'sesi.mapel'];
        $notifications = [];

        $todayRows = PresensiSiswa::with($relations)
            ->where('id_siswa', $siswa->id_user)
            ->whereIn('status', ['belum_absen', 'alpa'])
            ->whereHas('sesi', function ($query) use ($idJenjang, $idTingkatKelas, $todayStr) {
                $query->where('id_jenjang', $idJenjang)
                    ->where('id_tingkat_kelas', $idTingkatKelas)
                    ->whereDate('tanggal', $todayStr);
            })
            ->get();

        foreach ($todayRows as $attendance) {
            $session = $attendance->sesi;
            if (! $session) {
                continue;
            }

            $label = static::academicLabel($session);
            $notYetMarked = $attendance->status === 'belum_absen';
            $notifications[] = [
                'id' => 'absen-today-'.$session->id_sesi.'-'.$siswa->id_user,
                'kategori' => 'hari_ini',
                'tipe' => $notYetMarked ? 'info' : 'danger',
                'badge' => $label.($notYetMarked ? ' · Hari Ini' : ' · Belum Hadir'),
                'badge_color' => $notYetMarked
                    ? 'bg-blue-100 text-blue-700 border-blue-200'
                    : 'bg-rose-100 text-rose-700 border-rose-200',
                'icon' => $notYetMarked ? 'calendar' : 'alert',
                'judul' => $notYetMarked ? 'Presensi Hari Ini' : 'Presensi Belum Tercatat',
                'pesan' => $notYetMarked
                    ? "Jangan lupa melakukan presensi {$label} hari ini."
                    : "Status presensi {$label} hari ini tercatat alpa.",
                'waktu' => 'Hari ini, '.$today->locale('id')->translatedFormat('d F Y'),
                'action_url' => route('siswa.profil'),
                'action_label' => $notYetMarked ? 'Buka QR Presensi' : 'Cek Presensi',
            ];
        }

        $sevenDaysAgo = $today->copy()->subDays(7)->toDateString();
        $missedRows = PresensiSiswa::with($relations)
            ->where('id_siswa', $siswa->id_user)
            ->whereIn('status', ['alpa', 'belum_absen'])
            ->whereHas('sesi', function ($query) use ($sevenDaysAgo, $todayStr) {
                $query->whereDate('tanggal', '>=', $sevenDaysAgo)
                    ->whereDate('tanggal', '<', $todayStr);
            })
            ->get();

        foreach ($missedRows as $attendance) {
            $session = $attendance->sesi;
            if (! $session) {
                continue;
            }

            $dateLabel = $session->tanggal
                ? $session->tanggal->locale('id')->translatedFormat('l, d F Y')
                : '-';
            $label = static::academicLabel($session);
            $notifications[] = [
                'id' => 'absen-missed-'.$session->id_sesi.'-'.$siswa->id_user,
                'kategori' => 'terlewat',
                'tipe' => 'danger',
                'badge' => $label.' · Terlewat',
                'badge_color' => 'bg-rose-100 text-rose-700 border-rose-200',
                'icon' => 'alert',
                'judul' => 'Melewatkan Presensi',
                'pesan' => "Kamu melewatkan presensi {$label} pada {$dateLabel}.",
                'waktu' => $dateLabel,
                'action_url' => route('siswa.profil'),
                'action_label' => 'Cek Profil Siswa',
            ];
        }

        return $notifications;
    }

    /**
     * Mengambil daftar notifikasi presensi untuk Orang Tua (memantau semua ananda atau anak spesifik).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function untukOrangtua(User $orangtua, ?int $targetSiswaId = null): array
    {
        if (! Schema::hasTable('orangtua_siswa')) {
            return [];
        }

        $query = OrangtuaSiswa::where('id_orangtua', $orangtua->id_user);
        if ($targetSiswaId) {
            $query->where('id_siswa', $targetSiswaId);
        }
        $siswaIds = $query->pluck('id_siswa');
        if ($siswaIds->isEmpty()) {
            return [];
        }

        $anakList = User::whereIn('id_user', $siswaIds)->get();
        $notifications = [];

        foreach ($anakList as $anak) {
            foreach (static::untukSiswa($anak) as $item) {
                $isToday = $item['kategori'] === 'hari_ini';
                $notifications[] = [
                    'id' => 'ot-'.$anak->id_user.'-'.$item['id'],
                    'anak_id' => $anak->id_user,
                    'nama_anak' => $anak->nama,
                    'kategori' => $item['kategori'],
                    'tipe' => $item['tipe'],
                    'badge' => $anak->nama.' · '.$item['badge'],
                    'badge_color' => $item['badge_color'],
                    'icon' => $item['icon'],
                    'judul' => $isToday
                        ? "Presensi Hari Ini: {$anak->nama}"
                        : "Presensi Terlewat: {$anak->nama}",
                    'pesan' => $isToday
                        ? "Periksa status presensi ananda {$anak->nama} untuk hari ini."
                        : "Ananda {$anak->nama} melewatkan ".strtolower($item['pesan']),
                    'waktu' => $item['waktu'],
                    'action_url' => route('orangtua.dashboard', ['siswa_id' => $anak->id_user]),
                    'action_label' => 'Pantau Ananda',
                ];
            }
        }

        return $notifications;
    }

    private static function academicLabel(SesiPresensi $session): string
    {
        return collect([
            $session->jenjang?->nama_tipe,
            $session->tingkatKelas?->nama,
            $session->mapel?->nama_mapel,
        ])->filter()->implode(' · ') ?: 'Presensi';
    }
}
