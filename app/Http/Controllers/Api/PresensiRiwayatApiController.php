<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Kelas;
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
 * Guru hanya melihat sesi kelas yang ia ampu; admin melihat semua.
 */
class PresensiRiwayatApiController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', SesiPresensi::class);

        $user = $request->user();

        $kelasQuery = Kelas::query();
        if ($user->isGuru()) {
            $kelasQuery->whereIn('id_kelas', $user->kelasDiampu()->pluck('kelas.id_kelas'));
        }
        $idKelas = $kelasQuery->pluck('id_kelas');

        $rentang = $request->query('rentang') === 'bulan' ? 'bulan' : 'minggu';
        $hari = (int) $request->query('hari');
        $hari = ($hari >= 1 && $hari <= 7) ? $hari : null;

        $hariIni = now()->toDateString();
        $mulai = $rentang === 'bulan'
            ? now()->subDays(30)->toDateString()
            : now()->startOfWeek(Carbon::MONDAY)->toDateString();

        $sesi = SesiPresensi::with('kelas.jenjang')
            ->withCount('presensi')
            ->whereIn('id_kelas', $idKelas)
            ->whereDate('tanggal', '>=', $mulai)
            ->whereDate('tanggal', '<', $hariIni)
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
                    'presensi_count' => (int) $s->presensi_count,
                    'kelas' => [
                        'nama' => $s->kelas->nama,
                        'jenjang' => $s->kelas->jenjang?->nama_jenjang,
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
