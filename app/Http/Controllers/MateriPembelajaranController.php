<?php

namespace App\Http\Controllers;

use App\Models\HasilQuizModul;
use App\Models\MasterReferensi;
use App\Models\Modul;
use App\Models\OrangtuaSiswa;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class MateriPembelajaranController extends Controller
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
            return view('orangtua.materi_pembelajaran', [
                'siswaList' => $siswaList,
                'siswa' => null,
                'moduls' => collect(),
                'stats' => null,
                'tipeList' => collect(),
                'tipeAktif' => null,
                'statusAktif' => null,
                'searchQuery' => null,
                'perPage' => 8,
            ]);
        }

        $siswaId = $request->input('siswa_id', $siswaList->first()->id_pengguna);
        $siswa = $siswaList->firstWhere('id_pengguna', $siswaId) ?? $siswaList->first();

        $tipeAktif = $request->input('tipe');
        $statusAktif = $request->input('status');
        $searchQuery = $request->input('q');

        $relations = ['tipeModul', 'jenjang', 'quiz'];
        if (Schema::hasTable('mapel')) {
            $relations[] = 'mapel';
        }
        $modulQuery = Modul::published()->with($relations)
            ->where('kode_jenjang', $siswa->kode_jenjang);

        if ($tipeAktif) {
            $modulQuery->where('kode_tipe_modul', $tipeAktif);
        }

        if ($searchQuery) {
            $modulQuery->where('judul_modul', 'like', '%' . $searchQuery . '%');
        }

        $allModuls = $modulQuery->orderBy('created_at')->get();

        $lulusQuizIds = HasilQuizModul::where('id_pengguna', $siswa->id_pengguna)
            ->where('status_lulus', true)
            ->pluck('kode_kuis')
            ->toArray();

        $dikerjakanQuizIds = HasilQuizModul::where('id_pengguna', $siswa->id_pengguna)
            ->pluck('kode_kuis')
            ->toArray();

        $moduls = $allModuls->map(function ($modul) use ($lulusQuizIds, $dikerjakanQuizIds, $siswa) {
            $progres = 0;
            $statusLabel = 'Belum Dimulai';

            if ($modul->kode_kuis) {
                if (in_array($modul->kode_kuis, $lulusQuizIds, true)) {
                    $progres = 100;
                    $statusLabel = 'Selesai';
                } elseif (in_array($modul->kode_kuis, $dikerjakanQuizIds, true)) {
                    $hasil = HasilQuizModul::where('id_pengguna', $siswa->id_pengguna)
                        ->where('kode_kuis', $modul->kode_kuis)
                        ->latest('waktu_pengerjaan')
                        ->first();
                    $progres = $hasil && $hasil->total_poin > 0
                        ? round(($hasil->poin_didapat / $hasil->total_poin) * 100)
                        : 0;
                    $statusLabel = 'Sedang Dipelajari';
                }
            }

            $modul->progres = $progres;
            $modul->status_label = $statusLabel;

            return $modul;
        });

        if ($statusAktif === 'selesai') {
            $moduls = $moduls->filter(fn ($m) => $m->status_label === 'Selesai');
        } elseif ($statusAktif === 'sedang') {
            $moduls = $moduls->filter(fn ($m) => $m->status_label === 'Sedang Dipelajari');
        } elseif ($statusAktif === 'belum') {
            $moduls = $moduls->filter(fn ($m) => $m->status_label === 'Belum Dimulai');
        }

        $moduls = $moduls->values();

        $totalModul = $allModuls->count();
        $selesai = $allModuls->filter(fn ($m) => $m->kode_kuis && in_array($m->kode_kuis, $lulusQuizIds, true))->count();
        $sedang = $allModuls->filter(fn ($m) => $m->kode_kuis && !in_array($m->kode_kuis, $lulusQuizIds, true) && in_array($m->kode_kuis, $dikerjakanQuizIds, true))->count();
        $belum = $totalModul - $selesai - $sedang;
        $targetPersen = $totalModul > 0 ? round(($selesai / $totalModul) * 100) : 0;

        $tipeUnik = $allModuls->groupBy('kode_tipe_modul')->count();

        $stats = [
            'total_modul' => $totalModul,
            'selesai' => $selesai,
            'sedang' => $sedang,
            'belum' => $belum,
            'target_persen' => $targetPersen,
            'tipe_unik' => $tipeUnik,
        ];

        $tipeList = MasterReferensi::tipeModul()->get();

        $perPage = 8;
        $currentPage = $request->input('page', 1);
        $paginated = new LengthAwarePaginator(
            $moduls->forPage($currentPage, $perPage),
            $moduls->count(),
            $perPage,
            $currentPage,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('orangtua.materi_pembelajaran', [
            'siswaList' => $siswaList,
            'siswa' => $siswa,
            'moduls' => $paginated,
            'stats' => $stats,
            'tipeList' => $tipeList,
            'tipeAktif' => $tipeAktif,
            'statusAktif' => $statusAktif,
            'searchQuery' => $searchQuery,
            'perPage' => $perPage,
        ]);
    }
}
