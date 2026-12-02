<?php

namespace App\Http\Controllers;

use App\Models\HasilQuizModul;
use App\Models\MasterReferensi;
use App\Models\OrangtuaSiswa;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class PerkembanganNilaiController extends Controller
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
            return view('orangtua.perkembangan_nilai', [
                'siswaList' => $siswaList,
                'siswa' => null,
                'stats' => null,
                'chartData' => [],
                'hasilList' => collect(),
                'mataPelajaranList' => collect(),
            ]);
        }

        $siswaId = $request->input('siswa_id', $siswaList->first()->id_pengguna);
        $siswa = $siswaList->firstWhere('id_pengguna', $siswaId) ?? $siswaList->first();

        $rentang = $request->input('rentang', 'semua');
        $withRelations = ['quiz.tipeQuiz'];
        if (Schema::hasTable('mapel')) {
            $withRelations[] = 'quiz.mapel';
        }
        $hasilQuery = HasilQuizModul::where('id_pengguna', $siswa->id_pengguna)
            ->with($withRelations)
            ->orderBy('waktu_pengerjaan');

        if ($rentang === '7') {
            $hasilQuery->where('waktu_pengerjaan', '>=', now()->subDays(7));
        }
        if ($rentang === '30') {
            $hasilQuery->where('waktu_pengerjaan', '>=', now()->subDays(30));
        }
        if ($rentang === '90') {
            $hasilQuery->where('waktu_pengerjaan', '>=', now()->subDays(90));
        }

        $mapel = $request->input('mapel');
        $hasilAll = $hasilQuery->get();

        $statusFilter = $request->input('status');
        $hasilFiltered = $hasilAll;
        if ($statusFilter === 'lulus') {
            $hasilFiltered = $hasilAll->where('status_lulus', true);
        }
        if ($statusFilter === 'remedial') {
            $hasilFiltered = $hasilAll->where('status_lulus', false);
        }

        $mataPelajaranList = $hasilAll
            ->map(fn ($h) => $h->quiz?->mapel?->nama_mapel ?: $h->quiz?->judul_kuis)
            ->filter()
            ->unique()
            ->values();

        if ($mapel) {
            $hasilFiltered = $hasilFiltered->filter(fn ($h) => ($h->quiz?->mapel?->nama_mapel ?: $h->quiz?->judul_kuis) === $mapel);
        }

        $hasilFiltered = $hasilFiltered->map(function ($h) {
            $h->nilai = $h->total_poin > 0
                ? round(($h->poin_didapat / $h->total_poin) * 100, 1)
                : 0;
            return $h;
        });

        $nilaiList = $hasilFiltered->pluck('nilai');
        $avgNilai = $nilaiList->isNotEmpty() ? round($nilaiList->avg(), 1) : 0;
        $maxNilai = $nilaiList->isNotEmpty() ? $nilaiList->max() : 0;
        $hasilTerbaru = $hasilFiltered->sortByDesc('waktu_pengerjaan')->first();
        $nilaiTerbaru = $hasilTerbaru ? $hasilTerbaru->nilai : 0;

        $totalKuis = $hasilFiltered->count();
        $kuisLulus = $hasilFiltered->where('status_lulus', true)->count();
        $ketuntasan = $totalKuis > 0 ? round(($kuisLulus / $totalKuis) * 100, 1) : 0;

        $kkm = 75;
        $hasilTertinggi = $hasilFiltered->sortByDesc('nilai')->first();

        $avgKelas = 0;
        if ($siswa->kode_jenjang) {
            $semuaSiswaJenjang = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)
                ->where('kode_jenjang', $siswa->kode_jenjang)
                ->pluck('id_pengguna');

            $nilaiKelas = HasilQuizModul::whereIn('id_pengguna', $semuaSiswaJenjang)->get()
                ->map(fn ($h) => $h->total_poin > 0 ? ($h->poin_didapat / $h->total_poin) * 100 : 0);

            $avgKelas = $nilaiKelas->isNotEmpty() ? round($nilaiKelas->avg(), 1) : 0;
        }

        $chartData = $hasilFiltered
            ->sortBy('waktu_pengerjaan')
            ->map(fn ($h) => [
                'label' => Carbon::parse($h->waktu_pengerjaan)->translatedFormat('d M'),
                'nilai' => $h->nilai,
                'judul' => $h->quiz?->judul_kuis ?? '-',
            ])
            ->values()
            ->toArray();

        $stats = [
            'avg_nilai' => $avgNilai,
            'max_nilai' => $maxNilai,
            'nilai_terbaru' => $nilaiTerbaru,
            'judul_terbaru' => $hasilTerbaru?->quiz?->judul_kuis ?? '-',
            'waktu_terbaru' => $hasilTerbaru ? Carbon::parse($hasilTerbaru->waktu_pengerjaan)->translatedFormat('d M Y') : '-',
            'ketuntasan' => $ketuntasan,
            'total_kuis' => $totalKuis,
            'kuis_lulus' => $kuisLulus,
            'kkm' => $kkm,
            'avg_kelas' => $avgKelas,
            'selisih_kkm' => round($avgNilai - $kkm, 1),
            'di_atas_kkm' => $avgNilai >= $kkm,
            'judul_tertinggi' => $hasilTertinggi?->quiz?->judul_kuis ?? '-',
        ];

        return view('orangtua.perkembangan_nilai', [
            'orangtua' => Auth::user(),
            'siswaList' => $siswaList,
            'siswa' => $siswa,
            'stats' => $stats,
            'chartData' => $chartData,
            'hasilList' => $hasilFiltered->sortByDesc('waktu_pengerjaan')->values(),
            'mataPelajaranList' => $mataPelajaranList,
            'rentangAktif' => $rentang,
            'mapelAktif' => $mapel,
            'statusAktif' => $statusFilter,
        ]);
    }
}
