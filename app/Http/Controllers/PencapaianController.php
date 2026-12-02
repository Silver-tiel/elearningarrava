<?php

namespace App\Http\Controllers;

use App\Models\Achievement;
use App\Models\HasilQuizModul;
use App\Models\MasterReferensi;
use App\Models\OrangtuaSiswa;
use App\Models\PencapaianUser;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PencapaianController extends Controller
{
    public function index(Request $request)
    {
        $orangtuaId = Auth::id();

        $siswaIds = OrangtuaSiswa::where('id_orangtua', $orangtuaId)->pluck('id_siswa');

        $siswaList = User::whereIn('id_pengguna', $siswaIds)
            ->where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)
            ->with('jenjang')
            ->get();

        if ($siswaList->isEmpty()) {
            return view('orangtua.pencapaian', [
                'siswaList' => $siswaList,
                'siswa' => null,
                'diraih' => collect(),
                'belumDiraih' => collect(),
                'stats' => null,
                'filterTab' => 'semua',
                'filterKategori' => null,
                'searchQuery' => null,
            ]);
        }

        $siswaId = $request->input('siswa_id', $siswaList->first()->id_pengguna);
        $siswa = $siswaList->firstWhere('id_pengguna', $siswaId) ?? $siswaList->first();

        Achievement::syncForUser($siswa);

        $allAchievements = Achievement::where('status_aktif', true)
            ->orderBy('minimal_poin_penghargaan')
            ->get();

        $pencapaianDiraih = PencapaianUser::where('id_pengguna', $siswa->id_pengguna)
            ->with('achievement')
            ->orderByDesc('waktu_pencapaian')
            ->get();

        $diraihAchievementIds = $pencapaianDiraih->pluck('kode_penghargaan')->toArray();

        $filterTab = $request->input('tab', 'semua');
        $filterKategori = $request->input('kategori');
        $searchQuery = $request->input('q');

        $diraih = $pencapaianDiraih->map(function ($p) {
            return [
                'id' => $p->kode_penghargaan,
                'kode_penghargaan' => $p->kode_penghargaan,
                'nama' => $p->achievement?->nama_penghargaan ?? '-',
                'deskripsi' => $p->achievement?->deskripsi_penghargaan ?? '-',
                'poin' => $p->achievement?->minimal_poin_penghargaan ?? 0,
                'gambar_url' => $p->achievement?->gambar_url ?? null,
                'waktu' => $p->waktu_pencapaian,
                'status' => 'tercapai',
            ];
        });

        $belumDiraih = $allAchievements
            ->whereNotIn('kode_penghargaan', $diraihAchievementIds)
            ->map(function ($a) use ($siswa) {
                $poinSiswa = (int) ($siswa->total_poin ?? 0);
                $poinTarget = (int) $a->minimal_poin_penghargaan;
                $progres = $poinTarget > 0 ? min(100, round($poinSiswa / $poinTarget * 100)) : 0;

                return [
                    'id' => $a->kode_penghargaan,
                    'kode_penghargaan' => $a->kode_penghargaan,
                    'nama' => $a->nama_penghargaan,
                    'deskripsi' => $a->deskripsi_penghargaan ?? '-',
                    'poin' => $poinTarget,
                    'gambar_url' => $a->gambar_url ?? null,
                    'waktu' => null,
                    'status' => $progres >= 100 ? 'sedang' : 'terkunci',
                    'progres' => $progres,
                ];
            })->values();

        $semuaItems = collect([
            ...$diraih->map(fn ($d) => array_merge($d, ['_tipe' => 'diraih'])),
            ...$belumDiraih->map(fn ($b) => array_merge($b, ['_tipe' => 'belum'])),
        ]);

        if ($searchQuery) {
            $semuaItems = $semuaItems->filter(fn ($item) =>
                str_contains(strtolower($item['nama']), strtolower($searchQuery)) ||
                str_contains(strtolower($item['deskripsi'] ?? ''), strtolower($searchQuery))
            );
            $diraih = $diraih->filter(fn ($item) =>
                str_contains(strtolower($item['nama']), strtolower($searchQuery))
            );
            $belumDiraih = $belumDiraih->filter(fn ($item) =>
                str_contains(strtolower($item['nama']), strtolower($searchQuery))
            );
        }

        $totalPoin = (int) ($siswa->total_poin ?? 0);
        $totalLencana = $pencapaianDiraih->count();
        $totalAll = $allAchievements->count();

        $rankKelas = DB::table('pengguna')
            ->leftJoin('v_total_poin_pengguna as vtp', 'vtp.id_pengguna', '=', 'pengguna.id_pengguna')
            ->where('pengguna.kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)
            ->where('pengguna.kode_jenjang', $siswa->kode_jenjang)
            ->whereRaw('COALESCE(vtp.total_poin, 0) > ?', [$totalPoin])
            ->count() + 1;

        $totalKuisDikerjakan = HasilQuizModul::where('id_pengguna', $siswa->id_pengguna)->count();
        $kuisLulus = HasilQuizModul::where('id_pengguna', $siswa->id_pengguna)->where('status_lulus', true)->count();

        $level = match (true) {
            $totalPoin >= 5000 => ['level' => 10, 'nama' => 'Grandmaster', 'warna' => 'text-purple-600', 'bg' => 'bg-purple-50'],
            $totalPoin >= 3000 => ['level' => 8, 'nama' => 'Master', 'warna' => 'text-indigo-600', 'bg' => 'bg-indigo-50'],
            $totalPoin >= 1800 => ['level' => 6, 'nama' => 'Madya', 'warna' => 'text-blue-600', 'bg' => 'bg-blue-50'],
            $totalPoin >= 1000 => ['level' => 5, 'nama' => 'Mahir', 'warna' => 'text-sky-600', 'bg' => 'bg-sky-50'],
            $totalPoin >= 500 => ['level' => 4, 'nama' => 'Pemula', 'warna' => 'text-teal-600', 'bg' => 'bg-teal-50'],
            $totalPoin >= 200 => ['level' => 3, 'nama' => 'Dasar', 'warna' => 'text-emerald-600', 'bg' => 'bg-emerald-50'],
            $totalPoin >= 50 => ['level' => 2, 'nama' => 'Rintisan', 'warna' => 'text-green-600', 'bg' => 'bg-green-50'],
            default => ['level' => 1, 'nama' => 'Starter', 'warna' => 'text-slate-600', 'bg' => 'bg-slate-100'],
        };

        $poinNextLevel = match ($level['level']) {
            1 => 50, 2 => 200, 3 => 500, 4 => 1000, 5 => 1800,
            6 => 3000, 8 => 5000, default => null
        };

        $stats = [
            'total_poin' => $totalPoin,
            'total_lencana' => $totalLencana,
            'total_achievement' => $totalAll,
            'rank_kelas' => $rankKelas,
            'kuis_lulus' => $kuisLulus,
            'total_kuis' => $totalKuisDikerjakan,
            'level' => $level,
            'poin_next_level' => $poinNextLevel,
            'belum_diraih' => $belumDiraih->count(),
        ];

        return view('orangtua.pencapaian', [
            'siswaList' => $siswaList,
            'siswa' => $siswa,
            'diraih' => $diraih,
            'belumDiraih' => $belumDiraih,
            'semuaItems' => $semuaItems->values(),
            'stats' => $stats,
            'filterTab' => $filterTab,
            'filterKategori' => $filterKategori,
            'searchQuery' => $searchQuery,
        ]);
    }
}
