<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SesiPresensi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

/**
 * Riwayat sesi presensi siswa untuk aplikasi mobile (padanan "Riwayat" di web).
 *
 * Query: rentang = minggu (default; Senin s.d. kemarin) | bulan (30 hari terakhir)
 *        hari    = 1..7 (Senin..Minggu), kosong = semua hari
 * Guru hanya melihat sesi miliknya; admin melihat semua.
 */
class PresensiRiwayatApiController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', SesiPresensi::class);

        $user = $request->user();

        $rentang = $request->query('rentang') === 'bulan' ? 'bulan' : 'minggu';
        $hari = (int) $request->query('hari');
        $hari = ($hari >= 1 && $hari <= 7) ? $hari : null;

        $hariIni = now()->toDateString();
        $mulai = $rentang === 'bulan'
            ? now()->subDays(30)->toDateString()
            : now()->startOfWeek(Carbon::MONDAY)->toDateString();

        $sesiQuery = SesiPresensi::with(['jenjang', 'tingkatKelas', 'mapel'])
            ->withCount([
                'presensiSiswa as total_siswa',
                'presensiSiswa as hadir_count' => fn ($query) => $query->where('status', 'hadir'),
            ])
            ->whereDate('tanggal', '>=', $mulai)
            ->whereDate('tanggal', '<', $hariIni)
            ->whereNotNull('id_jenjang')
            ->whereNotNull('id_tingkat_kelas')
            ->whereNotNull('id_mapel');

        if ($user->isGuru()) {
            $sesiQuery->where('id_guru', $user->id_user);
        }

        $sesi = $sesiQuery
            ->orderByDesc('tanggal')
            ->orderByDesc('id_sesi')
            ->limit(300)
            ->get();

        if ($hari !== null) {
            $sesi = $sesi->filter(fn (SesiPresensi $s) => $s->tanggal->dayOfWeekIso === $hari)->values();
        }

        $groups = $sesi
            ->groupBy(fn (SesiPresensi $s) => $s->tanggal->toDateString())
            ->map(fn ($items, $tanggal) => [
                'tanggal' => $tanggal,
                'label' => Carbon::parse($tanggal)->locale('id')->translatedFormat('l, d F Y'),
                'sesi' => $items->map(fn (SesiPresensi $s) => [
                    'id_sesi' => (int) $s->id_sesi,
                    'judul' => $s->judul,
                    'status' => $s->statusTampil(),
                    'presensi_count' => (int) $s->hadir_count,
                    'total_siswa' => (int) $s->total_siswa,
                    'mapel' => $s->mapel?->nama_mapel,
                    'kelas' => [
                        'nama' => $s->tingkatKelas?->nama,
                        'jenjang' => $s->jenjang?->nama_tipe,
                    ],
                ])->values(),
            ])
            ->values();

        return response()->json([
            'success' => true,
            'data' => [
                'rentang' => $rentang,
                'hari' => $hari,
                'mulai' => $mulai,
                'sampai' => now()->subDay()->toDateString(),
                'groups' => $groups,
            ],
        ]);
    }
}
