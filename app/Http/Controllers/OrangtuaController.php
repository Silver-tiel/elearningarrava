<?php

namespace App\Http\Controllers;

use App\Models\HasilQuizModul;
use App\Models\LogAktivitas;
use App\Models\MasterReferensi;
use App\Models\Modul;
use App\Models\OrangtuaSiswa;
use App\Models\PencapaianUser;
use App\Models\Presensi;
use App\Models\Quiz;
use App\Models\User;
use App\Services\NotifikasiPresensiService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class OrangtuaController extends Controller
{
    public function adminDaftar(Request $request)
    {
        $search = trim((string) $request->input('search', ''));
        $query = User::query()
            ->where('kode_tipe_pengguna', MasterReferensi::PERAN_ORTU)
            ->with(['siswaList.siswa.jenjang', 'siswaList.siswa.tingkatKelas']);

        if ($search !== '') {
            $query->where(function ($users) use ($search) {
                $users->where('nama_pengguna', 'like', '%' . $search . '%')
                    ->orWhere('nama_akun', 'like', '%' . $search . '%')
                    ->orWhere('email', 'like', '%' . $search . '%')
                    ->orWhere('nomor_hp', 'like', '%' . $search . '%')
                    ->orWhereHas('siswaList.siswa', function ($siswa) use ($search) {
                        $siswa->where('nama_pengguna', 'like', '%' . $search . '%')
                            ->orWhere('nisn', 'like', '%' . $search . '%');
                    });
            });
        }

        $filteredParentCount = (clone $query)->count();
        $orangtuaList = $query->orderBy('nama_pengguna')->paginate(12)->withQueryString();

        return view('admin.orangtua.daftar_orangtua', compact(
            'orangtuaList',
            'filteredParentCount',
            'search'
        ));
    }

    public function adminProfil($id)
    {
        $orangtua = User::query()
            ->where('kode_tipe_pengguna', MasterReferensi::PERAN_ORTU)
            ->with(['siswaList.siswa.jenjang', 'siswaList.siswa.tingkatKelas'])
            ->findOrFail($id);

        return view('admin.orangtua.profil_orangtua', compact('orangtua'));
    }

    public function adminUpdateStatus(Request $request, $id)
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['Aktif', 'Nonaktif'])],
        ]);

        $orangtua = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_ORTU)
            ->findOrFail($id);
        $orangtua->status_akun = $validated['status'];
        $orangtua->save();

        LogAktivitas::catat(
            Auth::user(),
            "Mengubah status akun orang tua {$orangtua->nama_pengguna} menjadi {$orangtua->status_akun}."
        );

        return redirect()
            ->route('admin.orangtua', $request->only('search'))
            ->with('success', "Status akun {$orangtua->nama_pengguna} berhasil diubah menjadi {$orangtua->status_akun}.");
    }

    private function getSiswaIds(): array
    {
        return OrangtuaSiswa::where('id_orangtua', Auth::id())
            ->pluck('id_siswa')
            ->toArray();
    }

    private function getSiswaOrFail(string $idSiswa): User
    {
        $siswaIds = $this->getSiswaIds();

        abort_if(!in_array($idSiswa, $siswaIds, true), 403, 'Anda tidak memiliki akses ke data siswa ini.');

        return User::with(['jenjang', 'tipeUser'])->findOrFail($idSiswa);
    }

    public function dashboard(Request $request)
    {
        $orangtua = Auth::user();
        $siswaIds = $this->getSiswaIds();

        if (empty($siswaIds)) {
            $notifikasiPresensi = NotifikasiPresensiService::untukOrangtua($orangtua, null);

            return view('orangtua.dashboard', [
                'orangtua' => $orangtua,
                'siswa' => null,
                'siswaList' => collect(),
                'stats' => null,
                'quizTrend' => collect(),
                'modulProgress' => collect(),
                'aktivitas' => collect(),
                'pencapaian' => collect(),
                'totalJamBelajar' => 0,
                'notifikasiPresensi' => $notifikasiPresensi,
            ]);
        }

        $activeSiswaId = (string) $request->input('siswa_id', $siswaIds[0]);
        if (!in_array($activeSiswaId, $siswaIds, true)) {
            $activeSiswaId = $siswaIds[0];
        }

        $siswa = User::with(['jenjang'])->findOrFail($activeSiswaId);

        $siswaList = User::whereIn('id_pengguna', $siswaIds)
            ->select('id_pengguna', 'nama_pengguna', 'kode_jenjang')
            ->with('jenjang')
            ->get();

        $hasilList = HasilQuizModul::where('id_pengguna', $activeSiswaId)
            ->with(['quiz.tipeQuiz'])
            ->orderByDesc('waktu_pengerjaan')
            ->get();

        $totalQuizDikerjakan = $hasilList->count();
        $totalQuizTersedia = Quiz::bukanDungeon()->count();

        $avgNilai = 0;
        if ($hasilList->isNotEmpty()) {
            $avgNilai = $hasilList->avg(function ($h) {
                return $h->total_poin > 0
                    ? round(($h->poin_didapat / $h->total_poin) * 100, 1)
                    : 0;
            });
        }

        $modulSelesai = HasilQuizModul::where('id_pengguna', $activeSiswaId)
            ->where('status_lulus', true)
            ->distinct('kode_kuis')
            ->count('kode_kuis');

        $totalModul = Modul::count();
        $totalPoin = (int) ($siswa->total_poin ?? 0);

        $rankKelas = DB::table('pengguna')
            ->leftJoin('v_total_poin_pengguna as vtp', 'vtp.id_pengguna', '=', 'pengguna.id_pengguna')
            ->where('pengguna.kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)
            ->where('pengguna.kode_jenjang', $siswa->kode_jenjang)
            ->whereRaw('COALESCE(vtp.total_poin, 0) > ?', [$totalPoin])
            ->count() + 1;

        $kkm = 75;
        $statusEval = $avgNilai >= $kkm ? 'Tuntas Mandiri' : 'Perlu Bimbingan';

        $partisipasiPersen = $totalQuizTersedia > 0
            ? round(($totalQuizDikerjakan / $totalQuizTersedia) * 100, 1)
            : 0;

        $targetKurikulumPersen = $totalModul > 0
            ? round(($modulSelesai / $totalModul) * 100, 1)
            : 0;

        $stats = [
            'avg_nilai' => round($avgNilai, 1),
            'kkm' => $kkm,
            'status_eval' => $statusEval,
            'total_quiz_dikerjakan' => $totalQuizDikerjakan,
            'total_quiz_tersedia' => $totalQuizTersedia,
            'partisipasi_persen' => $partisipasiPersen,
            'modul_selesai' => $modulSelesai,
            'total_modul' => $totalModul,
            'target_kurikulum_persen' => $targetKurikulumPersen,
            'total_poin' => $totalPoin,
            'rank_kelas' => $rankKelas,
        ];

        $quizTrend = HasilQuizModul::where('id_pengguna', $activeSiswaId)
            ->with('quiz')
            ->orderByDesc('waktu_pengerjaan')
            ->take(10)
            ->get()
            ->reverse()
            ->values()
            ->map(function ($h) {
                $nilai = $h->total_poin > 0
                    ? round(($h->poin_didapat / $h->total_poin) * 100, 1)
                    : 0;

                return [
                    'label' => Str::limit($h->quiz->judul_kuis ?? 'Kuis', 15),
                    'nilai' => $nilai,
                    'tanggal' => $h->waktu_pengerjaan,
                ];
            });

        $allModuls = Modul::with(['jenjang', 'tipeModul', 'quiz'])
            ->where('kode_jenjang', $siswa->kode_jenjang)
            ->get();

        $lulusQuizIds = HasilQuizModul::where('id_pengguna', $activeSiswaId)
            ->where('status_lulus', true)
            ->pluck('kode_kuis')
            ->toArray();

        $modulGrouped = $allModuls->groupBy(fn ($m) => $m->tipeModul->nama_referensi ?? 'Lainnya');

        $modulProgress = $modulGrouped->map(function ($group, $tipeName) use ($lulusQuizIds) {
            $total = $group->count();
            $selesai = $group->filter(fn ($m) => $m->kode_kuis && in_array($m->kode_kuis, $lulusQuizIds, true))->count();

            $avgNilaiGroup = 0;
            $quizModulIds = $group->filter(fn ($m) => $m->kode_kuis)->pluck('kode_kuis')->toArray();
            if (!empty($quizModulIds)) {
                $hasilGroup = HasilQuizModul::whereIn('kode_kuis', $quizModulIds)
                    ->where('status_lulus', true)
                    ->get();
                if ($hasilGroup->isNotEmpty()) {
                    $avgNilaiGroup = $hasilGroup->avg(fn ($h) => $h->total_poin > 0
                        ? round(($h->poin_didapat / $h->total_poin) * 100, 1) : 0);
                }
            }

            $persen = $total > 0 ? round(($selesai / $total) * 100, 1) : 0;

            return [
                'nama' => $tipeName,
                'selesai' => $selesai,
                'total' => $total,
                'persen' => $persen,
                'avg_nilai' => round($avgNilaiGroup, 1),
            ];
        })->values();

        $aktivitas = HasilQuizModul::where('id_pengguna', $activeSiswaId)
            ->with(['quiz.tipeQuiz'])
            ->orderByDesc('waktu_pengerjaan')
            ->take(8)
            ->get()
            ->map(function ($h) {
                $nilai = $h->total_poin > 0
                    ? round(($h->poin_didapat / $h->total_poin) * 100, 1)
                    : 0;
                $status = $h->status_lulus ? 'Tuntas' : ($nilai < 50 ? 'Remedial' : 'Selesai');
                $tipe = $h->quiz?->tipeQuiz?->nama_referensi ?? 'Kuis';

                return [
                    'waktu' => $h->waktu_pengerjaan,
                    'judul_quiz' => $h->quiz?->judul_kuis ?? 'Kuis',
                    'tipe' => $tipe,
                    'nilai' => $nilai,
                    'poin_didapat' => $h->poin_didapat,
                    'total_poin' => $h->total_poin,
                    'status' => $status,
                    'is_lulus' => (bool) $h->status_lulus,
                ];
            });

        $pencapaian = PencapaianUser::where('id_pengguna', $activeSiswaId)
            ->with('achievement')
            ->orderByDesc('waktu_pencapaian')
            ->take(3)
            ->get();

        $totalJamBelajar = $totalQuizDikerjakan * 15;
        $notifikasiPresensi = NotifikasiPresensiService::untukOrangtua($orangtua, $siswa?->id_pengguna);

        return view('orangtua.dashboard', compact(
            'orangtua',
            'siswa',
            'siswaList',
            'stats',
            'quizTrend',
            'modulProgress',
            'aktivitas',
            'pencapaian',
            'totalJamBelajar',
            'notifikasiPresensi'
        ));
    }

    public function profile()
    {
        $user = Auth::user();

        return view('orangtua.pengaturan', compact('user'));
    }

    public function profilApi(Request $request)
    {
        return response()->json([
            'success' => true,
            'data' => [
                'nama' => $request->user()->nama_pengguna,
                'nama_pengguna' => $request->user()->nama_pengguna,
                'email' => $request->user()->email,
                'nomor_hp' => $request->user()->nomor_hp,
                'foto_profil' => $request->user()->foto_profil,
            ],
        ]);
    }

    public function ubahPasswordApi(Request $request)
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = $request->user();
        $user->password = $validated['password'];
        $user->save();

        return response()->json(['success' => true]);
    }

    public function updateProfile(Request $request)
    {
        $user = $request->user();
        $isApi = $request->routeIs('api.parent.profile.update');

        if (!$request->has('nama_pengguna') && $request->has('nama')) {
            $request->merge(['nama_pengguna' => $request->input('nama')]);
        }

        $request->validate([
            'nama_pengguna' => ['required', 'string', 'max:50'],
            'email' => ['required', 'email', Rule::unique('pengguna', 'email')->ignore($user->id_pengguna, 'id_pengguna')],
            'nomor_hp' => ['nullable', 'string', 'max:20'],
            'foto_profil' => ['nullable', 'image', 'max:2048'],
            'password' => $isApi ? ['prohibited'] : ['nullable', 'string', 'min:8', 'confirmed'],
        ]);

        $data = [
            'nama_pengguna' => $request->input('nama_pengguna'),
            'email' => $request->input('email'),
            'nomor_hp' => $request->input('nomor_hp'),
        ];

        if ($request->filled('password')) {
            $data['password'] = Hash::make($request->password);
        }

        if ($request->hasFile('foto_profil')) {
            $path = $request->file('foto_profil')->store('foto_profil', 'public');
            $data['foto_profil'] = $path;
        }

        $user->update($data);

        if ($isApi) {
            $user->refresh();
            return $this->profilApi($request);
        }

        return redirect()->route('orangtua.profile')
            ->with('success', 'Perubahan berhasil disimpan.');
    }

    public function riwayatQuiz(Request $request)
    {
        $siswaIds = $this->getSiswaIds();

        if (empty($siswaIds)) {
            return view('orangtua.riwayat_quiz', [
                'siswa' => null,
                'siswaList' => collect(),
                'hasilQuiz' => collect(),
                'stats' => [
                    'total_poin' => 0,
                    'rata_rata' => 0,
                    'total_kuis' => 0,
                    'kuis_lulus' => 0,
                    'kuis_belum_lulus' => 0,
                    'nilai_tertinggi' => 0,
                    'nilai_terbaru' => null,
                ],
                'trenNilai' => collect(),
                'kuisPerluPerhatian' => collect(),
            ]);
        }

        $activeSiswaId = (string) $request->input('siswa_id', $siswaIds[0]);
        if (!in_array($activeSiswaId, $siswaIds, true)) {
            $activeSiswaId = $siswaIds[0];
        }

        $siswa = $this->getSiswaOrFail($activeSiswaId);

        $siswaList = User::whereIn('id_pengguna', $siswaIds)
            ->select('id_pengguna', 'nama_pengguna', 'kode_jenjang')
            ->with('jenjang')
            ->get();

        $queryHasil = HasilQuizModul::where('id_pengguna', $activeSiswaId)
            ->with(['quiz.tipeQuiz']);

        $semuaHasil = (clone $queryHasil)
            ->orderBy('waktu_pengerjaan')
            ->get();

        $nilaiKuis = $semuaHasil->map(function ($hasil) {
            $totalPoin = (float) ($hasil->total_poin ?? 0);
            $poinDidapat = (float) ($hasil->poin_didapat ?? 0);

            return $totalPoin > 0
                ? round(($poinDidapat / $totalPoin) * 100, 1)
                : 0;
        });

        $stats = [
            'total_poin' => $semuaHasil->sum('poin_didapat'),
            'rata_rata' => $nilaiKuis->count() > 0 ? round($nilaiKuis->avg(), 1) : 0,
            'total_kuis' => $semuaHasil->count(),
            'kuis_lulus' => $semuaHasil->where('status_lulus', true)->count(),
            'kuis_belum_lulus' => $semuaHasil->where('status_lulus', false)->count(),
            'nilai_tertinggi' => $nilaiKuis->count() > 0 ? $nilaiKuis->max() : 0,
            'nilai_terbaru' => $nilaiKuis->count() > 0 ? $nilaiKuis->last() : null,
        ];

        $trenNilai = $semuaHasil->map(function ($hasil) {
            $totalPoin = (float) ($hasil->total_poin ?? 0);
            $poinDidapat = (float) ($hasil->poin_didapat ?? 0);

            return [
                'tanggal' => $hasil->waktu_pengerjaan
                    ? Carbon::parse($hasil->waktu_pengerjaan)->format('d/m/y')
                    : '-',
                'judul' => $hasil->quiz?->judul_kuis ?? 'Kuis',
                'nilai' => $totalPoin > 0
                    ? round(($poinDidapat / $totalPoin) * 100, 1)
                    : 0,
            ];
        })->values();

        $kuisPerluPerhatian = $semuaHasil
            ->filter(function ($hasil) {
                $totalPoin = (float) ($hasil->total_poin ?? 0);
                $nilai = $totalPoin > 0 ? (($hasil->poin_didapat / $totalPoin) * 100) : 0;

                return !$hasil->status_lulus || $nilai < 70;
            })
            ->sortBy(function ($hasil) {
                $totalPoin = (float) ($hasil->total_poin ?? 0);

                return $totalPoin > 0 ? ($hasil->poin_didapat / $totalPoin) * 100 : 0;
            })
            ->take(5)
            ->values();

        $hasilQuiz = (clone $queryHasil)
            ->orderByDesc('waktu_pengerjaan')
            ->paginate(10)
            ->withQueryString();

        return view('orangtua.riwayat_quiz', compact(
            'siswa',
            'siswaList',
            'hasilQuiz',
            'stats',
            'trenNilai',
            'kuisPerluPerhatian'
        ));
    }

    public function absensi(Request $request)
    {
        $siswaIds = $this->getSiswaIds();

        if (empty($siswaIds)) {
            return view('orangtua.absensi', [
                'siswa' => null,
                'siswaList' => collect(),
                'presensiPaginated' => collect(),
                'absensi' => collect(),
                'stats' => null,
                'bulanList' => collect(),
                'filterBulan' => null,
            ]);
        }

        $activeSiswaId = (string) $request->input('siswa_id', $siswaIds[0]);
        if (!in_array($activeSiswaId, $siswaIds, true)) {
            $activeSiswaId = $siswaIds[0];
        }

        $siswa = $this->getSiswaOrFail($activeSiswaId);

        $siswaList = User::whereIn('id_pengguna', $siswaIds)
            ->select('id_pengguna', 'nama_pengguna', 'kode_jenjang')
            ->with('jenjang')
            ->get();

        $filterBulan = $request->input('bulan');

        $presensiQuery = Presensi::where('id_siswa', $activeSiswaId)
            ->whereHas('sesi', fn ($q) => $q->whereNull('token_sesi')->where('dibatalkan', false))
            ->with(['sesi.jenjang', 'sesi.tingkatKelas', 'sesi.mapel']);

        if ($filterBulan && preg_match('/^\d{4}-\d{2}$/', $filterBulan)) {
            $start = Carbon::createFromFormat('Y-m', $filterBulan)->startOfMonth()->toDateString();
            $end = Carbon::createFromFormat('Y-m', $filterBulan)->endOfMonth()->toDateString();
            $presensiQuery->whereHas('sesi', function ($q) use ($start, $end) {
                $q->whereBetween('tanggal_sesi', [$start, $end]);
            });
        }

        $presensiAll = (clone $presensiQuery)->get();

        $presensiPaginated = (clone $presensiQuery)
            ->join('sesi_presensi', 'presensi.kode_sesi', '=', 'sesi_presensi.kode_sesi')
            ->orderByDesc('sesi_presensi.tanggal_sesi')
            ->select('presensi.*')
            ->paginate(15)
            ->withQueryString();

        $absensi = collect();

        $totalHadir = $presensiAll->where('status_kehadiran', 'hadir')->count();
        $totalIzin = $presensiAll->where('status_kehadiran', 'izin')->count();
        $totalPresensi = $presensiAll->count();
        $totalAbsensi = 0;

        $persenHadir = $totalPresensi > 0
            ? round(($totalHadir / $totalPresensi) * 100, 1)
            : 0;

        $streak = 0;
        $presensiSorted = $presensiAll->sortByDesc(fn ($p) => $p->sesi?->tanggal_sesi)->values();
        foreach ($presensiSorted as $p) {
            if ($p->status_kehadiran === 'hadir') {
                $streak++;
            } else {
                break;
            }
        }

        $bulanList = DB::table('presensi')
            ->join('sesi_presensi', 'presensi.kode_sesi', '=', 'sesi_presensi.kode_sesi')
            ->where('presensi.id_siswa', $activeSiswaId)
            ->whereNull('sesi_presensi.token_sesi')
            ->where('sesi_presensi.dibatalkan', false)
            ->pluck('sesi_presensi.tanggal_sesi')
            ->filter()
            ->map(fn ($tgl) => Carbon::parse($tgl)->format('Y-m'))
            ->unique()
            ->sortDesc()
            ->values();

        $stats = [
            'total_presensi' => $totalPresensi,
            'total_hadir' => $totalHadir,
            'total_izin' => $totalIzin,
            'total_sakit' => $presensiAll->where('status_kehadiran', 'sakit')->count(),
            'total_alpa' => $presensiAll->where('status_kehadiran', 'alpha')->count(),
            'total_absensi' => $totalAbsensi,
            'persen_hadir' => $persenHadir,
            'streak' => $streak,
        ];

        return view('orangtua.absensi', compact(
            'siswa',
            'siswaList',
            'presensiPaginated',
            'absensi',
            'stats',
            'bulanList',
            'filterBulan'
        ));
    }

    public function aktivitasBelajar(Request $request)
    {
        $siswaIds = $this->getSiswaIds();

        if (empty($siswaIds)) {
            return view('orangtua.aktivitas_belajar', [
                'siswa' => null,
                'siswaList' => collect(),
                'aktivitas' => collect(),
            ]);
        }

        $activeSiswaId = (string) $request->input('siswa_id', $siswaIds[0]);
        if (!in_array($activeSiswaId, $siswaIds, true)) {
            $activeSiswaId = $siswaIds[0];
        }

        $siswa = $this->getSiswaOrFail($activeSiswaId);

        $siswaList = User::whereIn('id_pengguna', $siswaIds)
            ->select('id_pengguna', 'nama_pengguna', 'kode_jenjang')
            ->with('jenjang')
            ->get();

        $aktivitas = HasilQuizModul::where('id_pengguna', $activeSiswaId)
            ->with(['quiz.tipeQuiz'])
            ->orderByDesc('waktu_pengerjaan')
            ->paginate(10)
            ->withQueryString();

        return view('orangtua.aktivitas_belajar', compact(
            'siswa',
            'siswaList',
            'aktivitas'
        ));
    }
}
