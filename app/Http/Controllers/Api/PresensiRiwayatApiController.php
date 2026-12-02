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

        $sesiQuery = SesiPresensi::siswaSessions()
            ->with(['jenjang', 'tingkatKelas', 'mapel'])
            ->withCount([
                'presensi as total_siswa',
                'presensi as hadir_count' => fn ($query) => $query->where('status_kehadiran', 'hadir'),
            ])
            ->whereDate('tanggal_sesi', '>=', $mulai)
            ->whereDate('tanggal_sesi', '<', $hariIni)
            ->whereNotNull('kode_jenjang')
            ->whereNotNull('kode_tingkat_kelas')
            ->whereNotNull('kode_mapel');

        if ($user->isGuru()) {
            $sesiQuery->where(function ($q) use ($user) {
                $q->where(function ($qKelas) use ($user) {
                    $qKelas->whereNotNull('kode_kelas')
                        ->whereHas('kelas.guru', fn ($g) => $g->where('pengguna.id_pengguna', $user->id_pengguna));
                })->orWhere(function ($qMandiri) use ($user) {
                    $qMandiri->whereNull('kode_kelas')
                        ->where('id_guru', $user->id_pengguna);
                });
            });
        }

        $sesi = $sesiQuery
            ->orderByDesc('tanggal_sesi')
            ->orderByDesc('kode_sesi')
            ->limit(300)
            ->get();

        if ($hari !== null) {
            $sesi = $sesi->filter(fn (SesiPresensi $s) => $s->tanggal_sesi->dayOfWeekIso === $hari)->values();
        }

        $groups = $sesi
            ->groupBy(fn (SesiPresensi $s) => $s->tanggal_sesi->toDateString())
            ->map(fn ($items, $tanggal) => [
                'tanggal' => $tanggal,
                'label' => Carbon::parse($tanggal)->locale('id')->translatedFormat('l, d F Y'),
                'sesi' => $items->map(fn (SesiPresensi $s) => [
                    'kode_sesi' => $s->kode_sesi,
                    'judul_sesi' => $s->judul_sesi,
                    'status' => $s->statusTampil(),
                    'presensi_count' => (int) $s->hadir_count,
                    'total_siswa' => (int) $s->total_siswa,
                    'mapel' => $s->mapel?->nama_mapel,
                    'kelas' => [
                        'nama' => $s->tingkatKelas?->nama_tingkat_kelas,
                        'jenjang' => $s->jenjang?->nama_referensi,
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
