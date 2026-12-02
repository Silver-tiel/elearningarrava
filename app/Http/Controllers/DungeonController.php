<?php

namespace App\Http\Controllers;

use App\Models\DungeonLaporanSoal;
use App\Models\DungeonSesi;
use App\Models\Mapel;
use App\Models\MasterReferensi;
use App\Models\PilihanSoal;
use App\Models\Quiz;
use App\Models\Soal;
use App\Services\DungeonService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DungeonController extends Controller
{
    public function __construct(protected DungeonService $dungeonService)
    {
    }

    protected function resolveMapel(mixed $mapelId): Mapel
    {
        $mapel = Mapel::find((string) $mapelId);
        if ($mapel) {
            return $mapel;
        }

        return Mapel::where('nama_mapel', (string) $mapelId)->firstOrFail();
    }

    public function index(Request $request)
    {
        $user = Auth::user();
        $isStaff = $user->isAdmin() || $user->isGuru();

        $selectedJenjangKode = $request->query('jenjang', $user->kode_jenjang ?? MasterReferensi::JENJANG_SD);
        if (!$isStaff && $user->kode_jenjang) {
            $selectedJenjangKode = $user->kode_jenjang;
        }

        $jenjangList = MasterReferensi::jenjang()->orderBy('urutan')->get();
        $selectedJenjang = $jenjangList->firstWhere('kode_referensi', $selectedJenjangKode) ?? $jenjangList->first();
        $kodeJenjang = $selectedJenjang?->kode_referensi ?? MasterReferensi::JENJANG_SD;

        $mapelList = Mapel::forJenjang($kodeJenjang)
            ->orderBy('nama_mapel')
            ->get();

        $kunciAktif = DungeonService::kunciAktifUntukUser($user);
        $dungeonData = [];

        foreach ($mapelList as $mapel) {
            if ($isStaff) {
                $this->dungeonService->ensureDungeonQuiz($mapel->kode_mapel, $kodeJenjang);
            }

            $status = $this->dungeonService->cekStatusDungeon($mapel->kode_mapel, $kodeJenjang);

            $rekorPemain = DungeonSesi::where('id_pengguna', $user->id_pengguna)
                ->where('kode_mapel', $mapel->kode_mapel)
                ->where('status_uji_coba', false)
                ->whereNotNull('waktu_selesai')
                ->max('skor_dungeon') ?? 0;

            $lantaiTertinggi = DungeonSesi::where('id_pengguna', $user->id_pengguna)
                ->where('kode_mapel', $mapel->kode_mapel)
                ->where('status_uji_coba', false)
                ->whereNotNull('waktu_selesai')
                ->max('lantai_tertinggi') ?? 1;

            $sesiAktif = DungeonSesi::where('kunci_aktif', $kunciAktif)
                ->where('id_pengguna', $user->id_pengguna)
                ->where('kode_mapel', $mapel->kode_mapel)
                ->first();

            $dungeonData[] = [
                'mapel' => $mapel,
                'quiz' => $status['quiz'] ?? null,
                'kode_kuis' => $status['quiz']?->kode_kuis ?? null,
                'status' => $status,
                'rekor_skor' => $rekorPemain,
                'lantai_tertinggi' => $lantaiTertinggi,
                'sesi_aktif' => $sesiAktif,
                'bisa_main' => $status['terbuka'] || $isStaff,
            ];
        }

        $pendingReportsCount = $isStaff
            ? DungeonLaporanSoal::where('status_laporan', 'menunggu')->count()
            : 0;

        $regularQuizzesByMapel = [];
        if ($isStaff) {
            $quizzes = Quiz::bukanDungeon()
                ->published()
                ->where(function ($q) use ($kodeJenjang) {
                    $q->whereNull('kode_jenjang')
                        ->orWhere('kode_jenjang', $kodeJenjang);
                })
                ->withCount('soal')
                ->with('tingkatQuiz')
                ->orderBy('judul_kuis')
                ->get();

            foreach ($quizzes as $qz) {
                if ($qz->kode_mapel && $qz->soal_count > 0) {
                    $regularQuizzesByMapel[$qz->kode_mapel][] = [
                        'kode_kuis' => $qz->kode_kuis,
                        'judul_kuis' => $qz->judul_kuis,
                        'total_soal' => $qz->soal_count,
                        'tingkat' => $qz->tingkatQuiz->nama_referensi ?? 'Umum',
                    ];
                }
            }
        }

        if ($request->wantsJson()) {
            return response()->json([
                'jenjang_terpilih' => $selectedJenjang,
                'dungeon_list' => $dungeonData,
            ]);
        }

        return view('dungeon.index', [
            'jenjangList' => $jenjangList,
            'selectedJenjang' => $selectedJenjang,
            'dungeonData' => $dungeonData,
            'isStaff' => $isStaff,
            'pendingReportsCount' => $pendingReportsCount,
            'regularQuizzesByMapel' => $regularQuizzesByMapel,
        ]);
    }

    public function show(Request $request, mixed $mapelId)
    {
        $user = Auth::user();
        $isStaff = $user->isAdmin() || $user->isGuru();
        $mapel = $this->resolveMapel($mapelId);

        $kodeJenjang = ($isStaff && $request->filled('jenjang'))
            ? (string) $request->input('jenjang')
            : ($user->kode_jenjang ?? $mapel->kode_jenjang ?? MasterReferensi::JENJANG_SD);

        $statusDungeon = $this->dungeonService->cekStatusDungeon($mapel->kode_mapel, $kodeJenjang);

        $sesiAktif = DungeonSesi::where('kunci_aktif', DungeonService::kunciAktifUntukUser($user))
            ->where('id_pengguna', $user->id_pengguna)
            ->where('kode_mapel', $mapel->kode_mapel)
            ->first();

        $soalAktif = $sesiAktif ? $this->dungeonService->ambilSoalAktif($sesiAktif) : null;

        $rekorPribadi = DungeonSesi::where('id_pengguna', $user->id_pengguna)
            ->where('kode_mapel', $mapel->kode_mapel)
            ->where('status_uji_coba', false)
            ->whereNotNull('waktu_selesai')
            ->max('skor_dungeon') ?? 0;

        $lantaiTertinggi = DungeonSesi::where('id_pengguna', $user->id_pengguna)
            ->where('kode_mapel', $mapel->kode_mapel)
            ->where('status_uji_coba', false)
            ->whereNotNull('waktu_selesai')
            ->max('lantai_tertinggi') ?? 1;

        if ($request->wantsJson()) {
            return response()->json([
                'mapel' => $mapel,
                'status_dungeon' => $statusDungeon,
                'sesi_aktif' => $sesiAktif,
                'soal_aktif' => $soalAktif,
                'rekor_pribadi' => $rekorPribadi,
                'lantai_tertinggi' => $lantaiTertinggi,
            ]);
        }

        return view('dungeon.arena', [
            'mapel' => $mapel,
            'kodeJenjang' => $kodeJenjang,
            'statusDungeon' => $statusDungeon,
            'sesiAktif' => $sesiAktif,
            'soalAktif' => $soalAktif,
            'rekorPribadi' => $rekorPribadi,
            'lantaiTertinggi' => $lantaiTertinggi,
            'isStaff' => $isStaff,
        ]);
    }

    public function mulai(Request $request, mixed $mapelId): JsonResponse
    {
        $user = Auth::user();
        $isStaff = $user->isAdmin() || $user->isGuru();
        $mapel = $this->resolveMapel($mapelId);

        $isUjiCoba = $isStaff && $request->boolean('uji_coba', false);
        $jenjangParam = $request->input('kode_jenjang', $request->input('id_jenjang'));
        $kodeJenjangOverride = ($isStaff && !empty($jenjangParam))
            ? (string) $jenjangParam
            : ($user->kode_jenjang ?? $mapel->kode_jenjang ?? MasterReferensi::JENJANG_SD);

        try {
            $hasil = $this->dungeonService->mulaiSesi(
                user: $user,
                kodeMapel: $mapel->kode_mapel,
                isUjiCoba: $isUjiCoba,
                kodeJenjangOverride: $kodeJenjangOverride
            );

            return response()->json([
                'success' => true,
                'sesi' => $hasil['sesi'],
                'soal' => $hasil['soal'],
                'is_resume' => $hasil['is_resume'],
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal memulai petualangan Dungeon: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function ambilSoalAktif(Request $request, mixed $mapelId): JsonResponse
    {
        $user = Auth::user();
        $mapel = $this->resolveMapel($mapelId);

        $sesi = DungeonSesi::where('kunci_aktif', DungeonService::kunciAktifUntukUser($user))
            ->where('id_pengguna', $user->id_pengguna)
            ->where('kode_mapel', $mapel->kode_mapel)
            ->first();

        if (!$sesi) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak ada petualangan Dungeon yang sedang aktif.',
            ], 404);
        }

        $soal = $this->dungeonService->ambilSoalAktif($sesi);
        if (!$soal) {
            $soalBaru = $this->dungeonService->pilihSoalBerikutnya($sesi);
            if ($soalBaru) {
                $soal = $this->dungeonService->siapkanSoalUntukPemain($sesi, $soalBaru);
            } else {
                $sesi = $this->dungeonService->tutupSesi($sesi, 'tuntas');
                return response()->json([
                    'success' => true,
                    'sesi' => $sesi,
                    'soal' => null,
                    'selesai' => true,
                    'alasan' => 'tuntas',
                ]);
            }
        }

        return response()->json([
            'success' => true,
            'sesi' => $sesi,
            'soal' => $soal,
        ]);
    }

    public function jawab(Request $request, mixed $mapelId): JsonResponse
    {
        if (!$request->has('kode_soal') && $request->has('id_soal')) {
            $request->merge(['kode_soal' => $request->input('id_soal')]);
        }

        $request->validate([
            'kode_soal' => 'required|string',
            'jawaban' => 'required',
        ]);

        $user = Auth::user();
        $mapel = $this->resolveMapel($mapelId);

        $sesi = DungeonSesi::where('kunci_aktif', DungeonService::kunciAktifUntukUser($user))
            ->where('id_pengguna', $user->id_pengguna)
            ->where('kode_mapel', $mapel->kode_mapel)
            ->first();

        if (!$sesi) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak ada petualangan yang aktif atau petualangan sudah berakhir.',
            ], 400);
        }

        $kodeSoal = (string) $request->input('kode_soal');
        $jawaban = $request->input('jawaban');

        try {
            $hasil = $this->dungeonService->jawabSoal($sesi, $kodeSoal, $jawaban);

            return response()->json([
                'success' => true,
                'hasil' => $hasil,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal memproses jawaban: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function selesai(Request $request, mixed $mapelId): JsonResponse
    {
        $user = Auth::user();
        $mapel = $this->resolveMapel($mapelId);

        $sesi = DungeonSesi::where('kunci_aktif', DungeonService::kunciAktifUntukUser($user))
            ->where('id_pengguna', $user->id_pengguna)
            ->where('kode_mapel', $mapel->kode_mapel)
            ->first();

        if (!$sesi) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak ada sesi Dungeon aktif yang ditemukan.',
            ], 404);
        }

        $sesiTertutup = $this->dungeonService->tutupSesi($sesi, 'keluar');

        return response()->json([
            'success' => true,
            'message' => 'Petualangan berhasil diakhiri.',
            'sesi' => $sesiTertutup,
        ]);
    }

    public function lapor(Request $request, mixed $mapelId): JsonResponse
    {
        if (!$request->has('kode_soal') && $request->has('id_soal')) {
            $request->merge(['kode_soal' => $request->input('id_soal')]);
        }

        $request->validate([
            'kode_soal' => 'required|string|exists:soal,kode_soal',
            'alasan' => 'required|string|max:500',
        ]);

        $user = Auth::user();
        $kodeSoal = (string) $request->input('kode_soal');
        $alasan = trim((string) $request->input('alasan'));

        $hasil = $this->dungeonService->laporkanSoal($kodeSoal, $user, $alasan);

        return response()->json([
            'success' => true,
            'message' => 'Laporan soal berhasil dikirim. Terima kasih atas bantuan Anda menjaga kualitas soal!',
            'data' => $hasil,
        ]);
    }

    public function riwayat(Request $request)
    {
        $user = Auth::user();

        $riwayat = DungeonSesi::with(['mapel', 'user'])
            ->where('id_pengguna', $user->id_pengguna)
            ->whereNotNull('waktu_selesai')
            ->orderByDesc('waktu_selesai')
            ->paginate(15);

        if ($request->wantsJson()) {
            return response()->json($riwayat);
        }

        return view('dungeon.riwayat', [
            'riwayat' => $riwayat,
        ]);
    }

    public function adminBank(Request $request)
    {
        $selectedJenjangKode = (string) $request->query('jenjang', MasterReferensi::JENJANG_SD);

        $jenjangList = MasterReferensi::jenjang()->orderBy('urutan')->get();
        $selectedJenjang = $jenjangList->firstWhere('kode_referensi', $selectedJenjangKode) ?? $jenjangList->first();
        $kodeJenjang = $selectedJenjang?->kode_referensi ?? MasterReferensi::JENJANG_SD;

        $dungeonQuizzes = Quiz::where('kode_jenjang', $kodeJenjang)
            ->where('kode_tipe_kuis', MasterReferensi::KUIS_DUNGEON)
            ->with(['mapel', 'soal' => fn ($q) => $q->with('penulis')])
            ->get();

        $bankData = $dungeonQuizzes->map(function ($q) {
            $soals = $q->soal;
            $status = $this->dungeonService->cekStatusDungeon($q->kode_mapel, $q->kode_jenjang);

            return [
                'quiz' => $q,
                'mapel' => $q->mapel,
                'total_soal' => $soals->count(),
                'total_aktif' => $soals->where('status_aktif', true)->count(),
                'total_nonaktif' => $soals->where('status_aktif', false)->count(),
                'mudah' => $soals->where('status_aktif', true)->where('tingkat_soal', 'mudah')->count(),
                'sedang' => $soals->where('status_aktif', true)->where('tingkat_soal', 'sedang')->count(),
                'sulit' => $soals->where('status_aktif', true)->where('tingkat_soal', 'sulit')->count(),
                'status_dungeon' => $status,
                'soal_list' => $soals,
            ];
        });

        if ($request->wantsJson()) {
            return response()->json([
                'jenjang' => $selectedJenjang,
                'bank_data' => $bankData,
            ]);
        }

        return view('admin.dungeon.bank', [
            'jenjangList' => $jenjangList,
            'selectedJenjang' => $selectedJenjang,
            'bankData' => $bankData,
        ]);
    }

    public function adminLaporan(Request $request)
    {
        $statusFilter = $request->query('status', 'menunggu');

        $query = DungeonLaporanSoal::with(['soal.quiz.mapel', 'soal.quiz.jenjang', 'user'])
            ->orderByDesc('created_at');

        if ($statusFilter !== 'semua') {
            $query->where('status_laporan', $statusFilter);
        }

        $laporanList = $query->paginate(20);

        if ($request->wantsJson()) {
            return response()->json($laporanList);
        }

        return view('admin.dungeon.laporan', [
            'laporanList' => $laporanList,
            'statusFilter' => $statusFilter,
        ]);
    }

    public function adminPutuskanLaporan(Request $request, $idLaporan): JsonResponse
    {
        $request->validate([
            'tindakan' => 'required|in:nonaktifkan,pulihkan,tolak',
            'catatan' => 'nullable|string|max:500',
            'id_pengguna' => 'nullable|string',
        ]);

        // Dukung format komposit kode_soal__id_pengguna atau query/body id_pengguna
        $kodeSoal = (string) $idLaporan;
        $idPengguna = $request->input('id_pengguna');
        if (str_contains($kodeSoal, '__')) {
            [$kodeSoal, $idPengguna] = explode('__', $kodeSoal, 2);
        }

        $laporan = DungeonLaporanSoal::with('soal')
            ->where('kode_soal', $kodeSoal)
            ->when($idPengguna, fn ($q) => $q->where('id_pengguna', $idPengguna))
            ->firstOrFail();

        $tindakan = $request->input('tindakan');
        $catatan = $request->input('catatan');

        if ($tindakan === 'nonaktifkan') {
            $laporan->status_laporan = 'selesai';
            $laporan->soal?->update([
                'status_aktif' => false,
                'alasan_nonaktif' => $catatan ?? 'Dinonaktifkan oleh guru/admin via moderasi laporan.',
            ]);
        } elseif ($tindakan === 'pulihkan') {
            $laporan->status_laporan = 'selesai';
            $laporan->soal?->update([
                'status_aktif' => true,
                'alasan_nonaktif' => null,
            ]);
        } else {
            $laporan->status_laporan = 'ditolak';
        }

        $laporan->save();

        return response()->json([
            'success' => true,
            'message' => 'Keputusan laporan soal berhasil disimpan.',
            'laporan' => $laporan,
        ]);
    }

    public function adminToggleSoal(Request $request, $idSoal): JsonResponse
    {
        $soal = Soal::findOrFail($idSoal);
        $baruAktif = !$soal->status_aktif;

        $soal->status_aktif = $baruAktif;
        $soal->alasan_nonaktif = !$baruAktif
            ? $request->input('alasan', 'Dinonaktifkan secara manual oleh admin/guru.')
            : null;
        $soal->save();

        return response()->json([
            'success' => true,
            'aktif' => $soal->status_aktif,
            'message' => $soal->status_aktif ? 'Soal berhasil diaktifkan kembali.' : 'Soal berhasil dinonaktifkan.',
        ]);
    }

    public function imporSoal(Request $request, mixed $mapelId)
    {
        $user = Auth::user();
        if (!$user || (!$user->isAdmin() && !$user->isGuru())) {
            abort(403, 'Hanya Admin dan Guru yang dapat mengimpor soal ke Dungeon.');
        }

        $mapel = $this->resolveMapel($mapelId);

        if (!$request->has('kode_jenjang') && $request->has('id_jenjang')) {
            $request->merge(['kode_jenjang' => $request->input('id_jenjang')]);
        }
        if (!$request->has('kode_kuis_asal') && $request->has('id_quiz_asal')) {
            $request->merge(['kode_kuis_asal' => $request->input('id_quiz_asal')]);
        }

        $validated = $request->validate([
            'kode_jenjang' => ['required', 'string', Rule::exists('master_referensi', 'kode_referensi')->where('grup_referensi', MasterReferensi::GRUP_JENJANG)],
            'kode_kuis_asal' => 'required|string|exists:kuis,kode_kuis',
            'tingkat_soal' => 'required|in:mudah,sedang,sulit,otomatis',
        ]);

        $quizAsal = Quiz::with('soal.pilihanSoal')->findOrFail($validated['kode_kuis_asal']);
        $dungeonQuiz = $this->dungeonService->ensureDungeonQuiz($mapel->kode_mapel, $validated['kode_jenjang']);

        if (!$dungeonQuiz) {
            return back()->with('error', 'Kuis Dungeon untuk mapel ini belum tersedia.');
        }

        $tingkatPilihan = $validated['tingkat_soal'];
        $importedCount = 0;
        $skippedCount = 0;

        foreach ($quizAsal->soal as $soalAsal) {
            $pertanyaanTrim = trim((string) $soalAsal->teks_pertanyaan);
            if ($pertanyaanTrim === '') {
                continue;
            }

            $alreadyExists = Soal::where('kode_kuis', $dungeonQuiz->kode_kuis)
                ->where('teks_pertanyaan', $pertanyaanTrim)
                ->exists();

            if ($alreadyExists) {
                $skippedCount++;
                continue;
            }

            $tingkat = $tingkatPilihan;
            if ($tingkat === 'otomatis') {
                $tingkat = match ($quizAsal->kode_tingkat_kuis) {
                    MasterReferensi::TINGKAT_MUDAH => 'mudah',
                    MasterReferensi::TINGKAT_SULIT => 'sulit',
                    default => 'sedang',
                };
            }

            if ($soalAsal->kode_jenis_soal === MasterReferensi::SOAL_BS) {
                $tingkat = 'mudah';
            }

            $durasiDetik = match ($tingkat) {
                'sulit' => 60,
                'sedang' => 30,
                default => 20,
            };

            $newSoal = Soal::create([
                'kode_kuis' => $dungeonQuiz->kode_kuis,
                'kode_mapel' => $mapel->kode_mapel,
                'kode_jenjang' => $validated['kode_jenjang'],
                'kode_jenis_soal' => $soalAsal->kode_jenis_soal,
                'teks_pertanyaan' => $pertanyaanTrim,
                'tingkat_soal' => $tingkat,
                'kategori_bank' => 'dungeon',
                'jawaban_benar' => $soalAsal->jawaban_benar,
                'id_penulis' => $user->id_pengguna,
                'status_aktif' => true,
                'poin_soal' => 10,
                'durasi_detik' => $soalAsal->durasi_detik ?: $durasiDetik,
                'foto_soal' => $soalAsal->foto_soal,
            ]);

            foreach ($soalAsal->pilihanSoal as $pilihan) {
                PilihanSoal::create([
                    'kode_soal' => $newSoal->kode_soal,
                    'label_pilihan' => $pilihan->label_pilihan,
                    'teks_pilihan' => $pilihan->teks_pilihan,
                    'status_benar' => (bool) $pilihan->status_benar,
                    'tetap_di_bawah' => (bool) ($pilihan->tetap_di_bawah ?? false),
                ]);
            }

            $importedCount++;
        }

        $pesan = "Berhasil menyalin {$importedCount} soal dari \"{$quizAsal->judul_kuis}\" ke Dungeon {$mapel->nama_mapel}!";
        if ($skippedCount > 0) {
            $pesan .= " ({$skippedCount} soal dilewati karena sudah ada di dungeon).";
        }

        return redirect()->route('dungeon.index', ['jenjang' => $validated['kode_jenjang']])
            ->with('success', $pesan);
    }
}
