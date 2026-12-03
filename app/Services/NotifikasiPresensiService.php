<?php

namespace App\Services;

use App\Models\OrangtuaSiswa;
use App\Models\Presensi;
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
        if (!Schema::hasTable('sesi_presensi') || !Schema::hasTable('presensi')) {
            return [];
        }

        $kodeJenjang = $siswa->kode_jenjang;
        $kodeTingkatKelas = $siswa->kode_tingkat_kelas;
        if (empty($kodeJenjang) || empty($kodeTingkatKelas)) {
            return [];
        }

        $today = now();
        $todayStr = $today->toDateString();
        $relations = ['sesi.jenjang', 'sesi.tingkatKelas', 'sesi.mapel'];
        $notifications = [];

        $todayRows = Presensi::with($relations)
            ->where('id_siswa', $siswa->id_pengguna)
            ->whereIn('status_kehadiran', ['belum_absen', 'alpha'])
            ->whereHas('sesi', function ($query) use ($kodeJenjang, $kodeTingkatKelas, $todayStr) {
                $query->where('kode_jenjang', $kodeJenjang)
                    ->where('kode_tingkat_kelas', $kodeTingkatKelas)
                    ->whereDate('tanggal_sesi', $todayStr)
                    ->where('dibatalkan', false);
            })
            ->get();

        foreach ($todayRows as $attendance) {
            $session = $attendance->sesi;
            if (!$session) {
                continue;
            }

            $label = static::academicLabel($session);
            $notYetMarked = $attendance->status_kehadiran === 'belum_absen';
            $notifications[] = [
                'id' => 'absen-today-' . $session->kode_sesi . '-' . $siswa->id_pengguna,
                'kategori' => 'hari_ini',
                'tipe' => $notYetMarked ? 'info' : 'danger',
                'badge' => $label . ($notYetMarked ? ' · Hari Ini' : ' · Belum Hadir'),
                'badge_color' => $notYetMarked
                    ? 'bg-blue-100 text-blue-700 border-blue-200'
                    : 'bg-rose-100 text-rose-700 border-rose-200',
                'icon' => $notYetMarked ? 'calendar' : 'alert',
                'judul' => $notYetMarked ? 'Presensi Hari Ini' : 'Presensi Belum Tercatat',
                'pesan' => $notYetMarked
                    ? "Jangan lupa melakukan presensi {$label} hari ini."
                    : "Status presensi {$label} hari ini tercatat alpha.",
                'waktu' => 'Hari ini, ' . $today->locale('id')->translatedFormat('d F Y'),
                'action_url' => route('siswa.profil'),
                'action_label' => $notYetMarked ? 'Buka QR Presensi' : 'Cek Presensi',
            ];
        }

        $sevenDaysAgo = $today->copy()->subDays(7)->toDateString();
        $missedRows = Presensi::with($relations)
            ->where('id_siswa', $siswa->id_pengguna)
            ->whereIn('status_kehadiran', ['alpha', 'belum_absen'])
            ->whereHas('sesi', function ($query) use ($sevenDaysAgo, $todayStr) {
                $query->whereDate('tanggal_sesi', '>=', $sevenDaysAgo)
                    ->whereDate('tanggal_sesi', '<', $todayStr)
                    ->whereNull('token_sesi')
                    ->where('dibatalkan', false);
            })
            ->get();

        foreach ($missedRows as $attendance) {
            $session = $attendance->sesi;
            if (!$session) {
                continue;
            }

            $dateLabel = $session->tanggal_sesi
                ? $session->tanggal_sesi->locale('id')->translatedFormat('l, d F Y')
                : '-';
            $label = static::academicLabel($session);
            $notifications[] = [
                'id' => 'absen-missed-' . $session->kode_sesi . '-' . $siswa->id_pengguna,
                'kategori' => 'terlewat',
                'tipe' => 'danger',
                'badge' => $label . ' · Terlewat',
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
     * Mengambil daftar notifikasi presensi untuk Orang Tua.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function untukOrangtua(User $orangtua, ?string $targetSiswaId = null): array
    {
        if (!Schema::hasTable('orangtua_siswa')) {
            return [];
        }

        $query = OrangtuaSiswa::where('id_orangtua', $orangtua->id_pengguna);
        if ($targetSiswaId) {
            $query->where('id_siswa', $targetSiswaId);
        }
        $siswaIds = $query->pluck('id_siswa');
        if ($siswaIds->isEmpty()) {
            return [];
        }

        $anakList = User::whereIn('id_pengguna', $siswaIds)->get();
        $notifications = [];

        foreach ($anakList as $anak) {
            foreach (static::untukSiswa($anak) as $item) {
                $isToday = $item['kategori'] === 'hari_ini';
                $notifications[] = [
                    'id' => 'ot-' . $anak->id_pengguna . '-' . $item['id'],
                    'anak_id' => $anak->id_pengguna,
                    'nama_anak' => $anak->nama_pengguna,
                    'kategori' => $item['kategori'],
                    'tipe' => $item['tipe'],
                    'badge' => $anak->nama_pengguna . ' · ' . $item['badge'],
                    'badge_color' => $item['badge_color'],
                    'icon' => $item['icon'],
                    'judul' => $isToday
                        ? "Presensi Hari Ini: {$anak->nama_pengguna}"
                        : "Presensi Terlewat: {$anak->nama_pengguna}",
                    'pesan' => $isToday
                        ? "Periksa status presensi ananda {$anak->nama_pengguna} untuk hari ini."
                        : "Ananda {$anak->nama_pengguna} melewatkan " . strtolower($item['pesan']),
                    'waktu' => $item['waktu'],
                    'action_url' => route('orangtua.dashboard', ['siswa_id' => $anak->id_pengguna]),
                    'action_label' => 'Pantau Ananda',
                ];
            }
        }

        return $notifications;
    }

    private static function academicLabel(SesiPresensi $session): string
    {
        return collect([
            $session->jenjang?->nama_referensi,
            $session->tingkatKelas?->nama_tingkat_kelas,
            $session->mapel?->nama_mapel,
        ])->filter()->implode(' · ') ?: 'Presensi';
    }
}
