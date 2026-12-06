<?php

namespace App\Http\Controllers;

use App\Exports\SiswaExport;
use App\Models\Achievement;
use App\Models\HasilQuizModul;
use App\Models\LogAktivitas;
use App\Models\Mapel;
use App\Models\MasterReferensi;
use App\Models\Modul;
use App\Models\OrangtuaSiswa;
use App\Models\PencapaianUser;
use App\Models\Presensi;
use App\Models\ProgresModulSiswa;
use App\Models\Quiz;
use App\Models\TingkatKelas;
use App\Models\User;
use App\Services\NotifikasiPresensiService;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/**
 * Class SiswaController
 *
 * Controller untuk modul pembelajaran dan pengerjaan kuis siswa.
 */
class SiswaController extends Controller
{
    private const RASIO_LULUS = 0.70;
    private const DURASI_SOAL_DEFAULT = 20;
    private const WAYGROUND_GRACE_DETIK = 10;
    private const WAYGROUND_TOLERANSI_AWAL_DETIK = 2;
    private const BIASA_GRACE_DETIK = 15;

    private function resolveJenjangKode($raw): ?string
    {
        if ($raw === null || $raw === '' || $raw === 'all' || $raw === '0') {
            return null;
        }
        $str = strtoupper(trim((string) $raw));
        return match ($str) {
            '1', 'SD', MasterReferensi::JENJANG_SD => MasterReferensi::JENJANG_SD,
            '2', 'SMP', MasterReferensi::JENJANG_SMP => MasterReferensi::JENJANG_SMP,
            '3', 'SMA', MasterReferensi::JENJANG_SMA => MasterReferensi::JENJANG_SMA,
            default => (string) $raw,
        };
    }

    private function resolveTingkatKuisKode($raw): ?string
    {
        if ($raw === null || $raw === '' || $raw === 'all') {
            return null;
        }
        $str = strtoupper(trim((string) $raw));
        return match ($str) {
            '1', 'MUDAH', MasterReferensi::TINGKAT_MUDAH => MasterReferensi::TINGKAT_MUDAH,
            '2', 'SEDANG', MasterReferensi::TINGKAT_SEDANG => MasterReferensi::TINGKAT_SEDANG,
            '3', 'SULIT', MasterReferensi::TINGKAT_SULIT => MasterReferensi::TINGKAT_SULIT,
            default => Str::startsWith($str, 'TKT-') ? $str : null,
        };
    }

    /* ---------------------------------------------------------------------
     |  DASHBOARD & MATERI
     * ------------------------------------------------------------------- */

    public function dashboard(Request $request)
    {
        $user = $request->user();
        if ($user) {
            Achievement::syncForUser($user);
            $user->loadMissing('jenjang');
        }

        $modulQuery = Modul::published();
        $quizQuery = Quiz::published()->belumKadaluarsa()->bukanDungeon();

        if ($user) {
            $this->filterQueryForStudentAcademicScope($modulQuery, $user);
            $this->filterQueryForStudentAcademicScope($quizQuery, $user);
        }

        $modulCount = $modulQuery->count();
        $quizCount = $quizQuery->count();
        $moduls = $modulQuery->with(['tipeModul', 'jenjang', 'tingkatKelas', 'mapel'])->latest()->take(6)->get();

        $hasHasilQuizTable = Schema::hasTable('hasil_kuis');

        $kuisLulus = ($user && $hasHasilQuizTable) ? HasilQuizModul::where('id_pengguna', $user->id_pengguna)
            ->where('status_lulus', true)
            ->distinct('kode_kuis')
            ->count('kode_kuis') : 0;

        $riwayatKuis = ($user && $hasHasilQuizTable) ? HasilQuizModul::where('id_pengguna', $user->id_pengguna)
            ->with('quiz:kode_kuis,judul_kuis')
            ->orderByDesc('id_hasil')
            ->take(5)
            ->get() : collect();

        $notifikasiPresensi = $user ? NotifikasiPresensiService::untukSiswa($user) : [];

        return view('siswa.dashboard', [
            'user' => $user,
            'modulCount' => $modulCount,
            'quizCount' => $quizCount,
            'moduls' => $moduls,
            'kuisLulus' => $kuisLulus,
            'riwayatKuis' => $riwayatKuis,
            'notifikasiPresensi' => $notifikasiPresensi,
        ]);
    }

    public function belajar(Request $request)
    {
        $user = Auth::user();

        $hasMapel = Schema::hasTable('mapel') && Schema::hasColumn('modul', 'kode_mapel');
        $relations = ['tipeModul', 'jenjang', 'tingkatKelas'];
        if ($hasMapel) {
            $relations[] = 'mapel';
        }
        if (Schema::hasTable('progres_modul_siswa')) {
            $relations['progresUser'] = fn ($q) => $user ? $q->where('id_siswa', $user->id_pengguna) : $q;
        }

        $query = Modul::published()->with($relations);

        if ($user) {
            $this->filterQueryForStudentAcademicScope($query, $user);
        }

        $selectedMapel = $request->query('mapel', 'Semua');
        if ($hasMapel && $selectedMapel !== 'Semua' && $selectedMapel !== 'all' && $selectedMapel !== '') {
            $query->where('kode_mapel', $selectedMapel);
        }

        $selectedFilter = $request->query('filter', 'Semua');
        $filterLower = strtolower(trim($selectedFilter));

        if ($filterLower === 'video') {
            $query->where(function ($q) {
                $q->where('kode_tipe_modul', MasterReferensi::MODUL_VIDEO)
                    ->orWhere('tipe_berkas', 'tautan');
            });
        } elseif ($filterLower === 'pdf') {
            $query->where('kode_tipe_modul', MasterReferensi::MODUL_PDF);
        } elseif ($filterLower === 'tuntas') {
            if (Schema::hasTable('progres_modul_siswa')) {
                $query->whereHas('progresSiswa', function ($q) use ($user) {
                    if ($user) {
                        $q->where('id_siswa', $user->id_pengguna);
                    }
                    $q->where('status_tuntas', true);
                });
            }
        } elseif ($filterLower === 'belum tuntas' || $filterLower === 'belum_tuntas') {
            if (Schema::hasTable('progres_modul_siswa')) {
                $query->whereDoesntHave('progresSiswa', function ($q) use ($user) {
                    if ($user) {
                        $q->where('id_siswa', $user->id_pengguna);
                    }
                    $q->where('status_tuntas', true);
                });
            }
        }

        if ($search = $request->query('q')) {
            $query->where(function ($q) use ($search) {
                $q->where('judul_modul', 'like', "%{$search}%")
                    ->orWhere('berkas_materi', 'like', "%{$search}%");
                if (Schema::hasTable('mapel')) {
                    $q->orWhereHas('mapel', fn ($m) => $m->where('nama_mapel', 'like', "%{$search}%"));
                }
            });
        }

        $moduls = $query->latest()->get();

        return view('siswa.modul', compact('moduls', 'user', 'selectedFilter', 'selectedMapel'));
    }

    public function materiVideo()
    {
        $user = Auth::user();

        $relations = ['tipeModul', 'jenjang'];
        if (Schema::hasTable('mapel')) {
            $relations[] = 'mapel';
        }
        $query = Modul::published()->with($relations);

        if ($user) {
            $this->filterQueryForStudentAcademicScope($query, $user);
        }

        $moduls = $query->latest()->get();

        return view('siswa.materi-video-list', compact('moduls', 'user'));
    }

    public function materiVideoDetail(Request $request, $kode_modul)
    {
        $detailRelations = [
            'tipeModul',
            'jenjang',
            'tingkatKelas',
            'catatan',
            'quiz',
            'soalModul.pilihanSoal',
        ];
        if (Schema::hasTable('mapel')) {
            $detailRelations[] = 'mapel';
        }

        $modul = Modul::with($detailRelations)->findOrFail($kode_modul);

        if ($modul->isDraft()) {
            return redirect()->route('siswa.modul')->withErrors([
                'modul' => 'Materi modul ini masih dalam bentuk draf dan belum tersedia.',
            ]);
        }

        $user = Auth::user();
        if ($user && !$this->studentCanAccessModule($user, $modul)) {
            return redirect()->route('siswa.modul')->withErrors([
                'modul' => 'Materi modul ini tidak tersedia untuk jenjang atau tingkat kelas Anda.',
            ]);
        }

        $progres = null;
        if ($user) {
            $progres = ProgresModulSiswa::firstOrCreate(
                ['id_siswa' => $user->id_pengguna, 'kode_modul' => $modul->kode_modul],
                [
                    'materi_selesai' => false,
                    'kuis_selesai' => false,
                    'kuis_lulus' => false,
                    'nilai_kuis' => 0,
                    'status_tuntas' => false,
                    'poin_didapat' => 0,
                ]
            );
        }

        $otherRelations = ['tipeModul', 'jenjang'];
        if (Schema::hasTable('mapel')) {
            $otherRelations[] = 'mapel';
        }
        $modulLain = Modul::published()->with($otherRelations)
            ->where('kode_jenjang', $modul->kode_jenjang)
            ->where('kode_modul', '!=', $modul->kode_modul)
            ->latest()
            ->take(8)
            ->get();

        $selectedVideo = $modul;

        return view('siswa.materi-video', compact('modul', 'selectedVideo', 'modulLain', 'progres'));
    }

    /**
     * Tandai bahwa siswa sudah selesai mempelajari materi (menonton video / membaca PDF)
     */
    public function tandaiMateriSelesai(Request $request, $kode_modul)
    {
        $user = Auth::user();
        $modul = Modul::with('soalModul')->findOrFail($kode_modul);
        if (!$this->studentCanAccessModule($user, $modul) || $modul->isDraft()) {
            abort(403, 'Modul ini tidak tersedia untuk jenjang atau tingkat kelas Anda.');
        }

        $progres = ProgresModulSiswa::firstOrCreate(
            ['id_siswa' => $user->id_pengguna, 'kode_modul' => $modul->kode_modul],
            [
                'materi_selesai' => false,
                'kuis_selesai' => false,
                'kuis_lulus' => false,
                'nilai_kuis' => 0,
                'status_tuntas' => false,
                'poin_didapat' => 0,
            ]
        );

        $progres->materi_selesai = true;
        $progres->waktu_materi_selesai = $progres->waktu_materi_selesai ?? now();

        $hasQuiz = $modul->hasQuizModul();
        $wasTuntas = (bool) $progres->status_tuntas;

        if (! $hasQuiz || ($hasQuiz && $progres->kuis_lulus)) {
            $progres->status_tuntas = true;
            $progres->waktu_tuntas = $progres->waktu_tuntas ?? now();

            if (! $wasTuntas) {
                $poin = (int) ($modul->poin_modul ?: 50);
                $progres->poin_didapat = $poin;
            }
        }

        $progres->save();

        if (! $wasTuntas && $progres->status_tuntas) {
            LogAktivitas::catat($user, "Menyelesaikan modul {$modul->judul_modul}.");
            Achievement::syncForUser($user->fresh());
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'status_tuntas' => $progres->status_tuntas,
                'is_tuntas' => $progres->status_tuntas,
                'poin_diberikan' => (! $wasTuntas && $progres->status_tuntas) ? $progres->poin_didapat : 0,
                'message' => 'Materi berhasil ditandai selesai dipelajari! 🎉',
            ]);
        }

        return back()->with('success', 'Materi berhasil ditandai selesai dipelajari! 🎉');
    }

    /**
     * Menilai pengerjaan kuis modul oleh siswa
     */
    public function submitKuisModul(Request $request, $kode_modul)
    {
        $user = Auth::user();
        $modul = Modul::with('soalModul.pilihanSoal')->findOrFail($kode_modul);
        if (!$this->studentCanAccessModule($user, $modul) || $modul->isDraft()) {
            abort(403, 'Kuis modul ini tidak tersedia untuk jenjang atau tingkat kelas Anda.');
        }

        $soalList = $modul->soalModul;
        $totalSoal = $soalList->count();

        if ($totalSoal === 0) {
            return back()->with('error', 'Modul ini tidak memiliki kuis.');
        }

        $jawaban = $request->input('jawaban', []);
        $benarCount = 0;
        $totalBobot = 0;
        $bobotBenar = 0;

        foreach ($soalList as $soal) {
            $bobot = (int) ($soal->poin_soal ?: 10);
            $totalBobot += $bobot;

            $chosen = $jawaban[$soal->kode_soal] ?? null;
            if ($chosen !== null && $chosen !== '') {
                $isCorrect = false;
                if ($soal->pilihanSoal->isNotEmpty()) {
                    $pilihan = $soal->pilihanSoal->firstWhere('id_pilihan', (int) $chosen)
                        ?? $soal->pilihanSoal->firstWhere('label_pilihan', strtoupper(trim((string) $chosen)));
                    $isCorrect = $pilihan && (bool) $pilihan->status_benar;
                } else {
                    $isCorrect = strcasecmp(trim((string) $chosen), trim((string) $soal->jawaban_benar)) === 0;
                }

                if ($isCorrect) {
                    $benarCount++;
                    $bobotBenar += $bobot;
                }
            }
        }

        $skorPersen = $totalBobot > 0 ? (int) round(($bobotBenar / $totalBobot) * 100) : 0;
        $kkm = (int) ($modul->kkm_kuis ?: 70);
        $isLulus = $skorPersen >= $kkm;

        $progres = ProgresModulSiswa::firstOrCreate(
            ['id_siswa' => $user->id_pengguna, 'kode_modul' => $modul->kode_modul],
            [
                'materi_selesai' => false,
                'kuis_selesai' => false,
                'kuis_lulus' => false,
                'nilai_kuis' => 0,
                'status_tuntas' => false,
                'poin_didapat' => 0,
            ]
        );

        $progres->kuis_selesai = true;
        $progres->kuis_lulus = $isLulus || $progres->kuis_lulus;
        $progres->nilai_kuis = max((int) $progres->nilai_kuis, $skorPersen);
        $progres->waktu_kuis_selesai = now();

        $wasTuntas = (bool) $progres->status_tuntas;

        if ($progres->materi_selesai && $progres->kuis_lulus) {
            $progres->status_tuntas = true;
            $progres->waktu_tuntas = $progres->waktu_tuntas ?? now();

            if (! $wasTuntas) {
                $poin = (int) ($modul->poin_modul ?: 50);
                $progres->poin_didapat = $poin;
            }
        }

        $progres->save();

        if (! $wasTuntas && $progres->status_tuntas) {
            Achievement::syncForUser($user->fresh());
        }

        LogAktivitas::catat(
            $user,
            "Mengerjakan kuis modul {$modul->judul_modul} dengan nilai {$skorPersen} ({$benarCount}/{$totalSoal} benar)."
        );

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'benar' => $benarCount,
                'total_soal' => $totalSoal,
                'skor' => $skorPersen,
                'kkm' => $kkm,
                'status_lulus' => $isLulus,
                'is_lulus' => $isLulus,
                'status_tuntas' => $progres->status_tuntas,
                'is_tuntas' => $progres->status_tuntas,
                'materi_selesai' => $progres->materi_selesai,
                'poin_diberikan' => (! $wasTuntas && $progres->status_tuntas) ? $progres->poin_didapat : 0,
            ]);
        }

        if ($progres->status_tuntas && ! $wasTuntas) {
            $pesan = "Selamat! Nilai kuis kamu {$skorPersen} (Lulus KKM). Modul tuntas sempurna dan kamu mendapatkan +{$modul->poin_modul} EXP! 🎓🎉";
        } elseif ($isLulus) {
            $pesan = "Hebat! Kamu lulus kuis modul dengan nilai {$skorPersen} (KKM: {$kkm}). Pastikan materi juga sudah ditandai selesai agar modul tuntas.";
        } else {
            $pesan = "Nilai kuis kamu: {$skorPersen} (KKM: {$kkm}). Belum mencapai KKM, silakan pelajari kembali materi dan coba lagi ya!";
        }

        return back()->with($isLulus ? 'success' : 'error', $pesan);
    }

    /* ---------------------------------------------------------------------
     |  DAFTAR LATIHAN SOAL & QUIZ
     * ------------------------------------------------------------------- */

    public function latihanSoalModul($kode_modul)
    {
        $modul = Modul::with(['tipeModul', 'jenjang'])->findOrFail($kode_modul);

        if ($modul->isDraft()) {
            return redirect()->route('siswa.modul')->withErrors([
                'modul' => 'Latihan soal untuk modul ini belum tersedia karena modul masih dalam bentuk draf.',
            ]);
        }

        $user = Auth::user();

        if ($user && !$this->studentCanAccessModule($user, $modul)) {
            return redirect()->route('siswa.modul')->withErrors([
                'modul' => 'Latihan soal modul ini tidak tersedia untuk jenjang atau tingkat kelas Anda.',
            ]);
        }

        if (! $modul->kode_kuis && ! $modul->kode_jenjang) {
            $quizzes = collect();

            return view('siswa.latihan-soal-modul', compact('modul', 'quizzes'));
        }

        $quizzes = Quiz::published()
            ->belumKadaluarsa()
            ->bukanDungeon()
            ->where(function ($q) use ($modul) {
                if ($modul->kode_kuis) {
                    $q->where('kode_kuis', $modul->kode_kuis);
                }
                if ($modul->kode_jenjang) {
                    $q->orWhere(function ($sub) use ($modul) {
                        $sub->where('kode_jenjang', $modul->kode_jenjang);
                        if ($modul->kode_tingkat_kelas === null) {
                            $sub->whereNull('kode_tingkat_kelas');
                        } else {
                            $sub->where('kode_tingkat_kelas', $modul->kode_tingkat_kelas);
                        }
                    });
                }
            })
            ->when($user, fn ($q) => $this->filterQueryForStudentAcademicScope($q, $user))
            ->with([
                'tipeQuiz',
                'tingkatQuiz',
                'jenjang',
                'tingkatKelas',
                'hasil' => fn ($q) => $user ? $q->where('id_pengguna', $user->id_pengguna) : $q,
            ])
            ->withCount('soal')
            ->latest()
            ->get();

        return view('siswa.latihan-soal-modul', compact('modul', 'quizzes'));
    }

    public function latihanSoal(Request $request)
    {
        $user = Auth::user();

        $query = Quiz::published()->belumKadaluarsa()->bukanDungeon()->with(['tipeQuiz', 'tingkatQuiz', 'jenjang', 'tingkatKelas']);

        if ($user) {
            $this->filterQueryForStudentAcademicScope($query, $user);
        }

        $quizzes = $query->latest()->get();

        return view('siswa.latihan-soal', compact('quizzes'));
    }

    public function quiz(Request $request)
    {
        $filters = $request->validate([
            'tingkat' => ['nullable', 'string'],
            'mapel' => ['nullable', 'string', 'exists:mapel,kode_mapel'],
            'sort' => ['nullable', 'in:terbaru,terlama'],
            'status' => ['nullable', 'string'],
            'q' => ['nullable', 'string'],
        ]);

        $user = Auth::user();

        $relations = [
            'tipeQuiz',
            'tingkatQuiz',
            'jenjang',
            'tingkatKelas',
            'soal.jenisSoal',
            'hasil' => fn ($q) => $user ? $q->where('id_pengguna', $user->id_pengguna) : $q,
        ];
        if (Schema::hasTable('mapel')) {
            $relations[] = 'mapel';
        }

        $query = Quiz::published()->belumKadaluarsa()->bukanDungeon()->with($relations);

        if ($user) {
            $this->filterQueryForStudentAcademicScope($query, $user);
        }

        $selectedStatus = $request->query('status', 'Semua');
        $statusLower = strtolower(trim($selectedStatus));

        if ($statusLower === 'belum dikerjakan' || $statusLower === 'belum_dikerjakan') {
            $query->whereDoesntHave('hasil', function ($q) use ($user) {
                if ($user) {
                    $q->where('id_pengguna', $user->id_pengguna);
                }
            });
        } elseif ($statusLower === 'lulus') {
            $query->whereHas('hasil', function ($q) use ($user) {
                if ($user) {
                    $q->where('id_pengguna', $user->id_pengguna);
                }
                $q->where('status_lulus', true);
            });
        } elseif ($statusLower === 'belum lulus' || $statusLower === 'belum_lulus') {
            $query->whereHas('hasil', function ($q) use ($user) {
                if ($user) {
                    $q->where('id_pengguna', $user->id_pengguna);
                }
            })->whereDoesntHave('hasil', function ($q) use ($user) {
                if ($user) {
                    $q->where('id_pengguna', $user->id_pengguna);
                }
                $q->where('status_lulus', true);
            });
        }

        if (Schema::hasColumn('kuis', 'kode_mapel') && ! empty($filters['mapel'])) {
            $query->where('kode_mapel', $filters['mapel']);
        }

        if (! empty($filters['tingkat'])) {
            $kodeTingkat = $this->resolveTingkatKuisKode($filters['tingkat']);
            if ($kodeTingkat) {
                $query->where('kode_tingkat_kuis', $kodeTingkat);
            }
        }

        if ($search = $request->query('q')) {
            $query->where(function ($q) use ($search) {
                $q->where('judul_kuis', 'like', "%{$search}%")
                    ->orWhere('deskripsi_kuis', 'like', "%{$search}%");
                if (Schema::hasTable('mapel')) {
                    $q->orWhereHas('mapel', fn ($m) => $m->where('nama_mapel', 'like', "%{$search}%"));
                }
            });
        }

        if (($filters['sort'] ?? null) === 'terlama') {
            $query->oldest();
        } else {
            $query->latest();
        }

        $quizzes = $query->get();
        $quizzes->each(function ($quiz) {
            $quiz->setAttribute('punya_attempt_aktif', $this->punyaAttemptAktif($quiz));
        });

        $tingkatQuizList = MasterReferensi::tingkatKuis()->get();
        $mapelList = Schema::hasTable('mapel')
            ? Mapel::forJenjang($user->kode_jenjang ?? null)->orderBy('nama_mapel')->get()
            : collect();

        return view('siswa.quiz', compact('quizzes', 'tingkatQuizList', 'mapelList', 'user', 'selectedStatus'));
    }

    /* ---------------------------------------------------------------------
     |  PENGERJAAN QUIZ
     * ------------------------------------------------------------------- */

    public function detailQuiz($kode_kuis)
    {
        $quiz = $this->muatQuiz($kode_kuis);

        if ($tolak = $this->tolakJikaBukanJenjangnya($quiz, 'siswa.quiz')) {
            return $tolak;
        }

        $user = Auth::user();
        $hasilSiswa = $user ? HasilQuizModul::where('id_pengguna', $user->id_pengguna)
            ->where('kode_kuis', $quiz->kode_kuis)
            ->where('status_lulus', true)
            ->where('poin_didapat', '>', 0)
            ->orderByDesc('poin_didapat')
            ->first() : null;

        $totalPoin = $quiz->soal->sum('poin_soal');
        $totalSoal = $quiz->soal->count();

        return view('siswa.quiz-detail', compact('quiz', 'totalPoin', 'totalSoal', 'hasilSiswa'));
    }

    public function mulaiQuiz(Request $request, $kode_kuis)
    {
        $quiz = $this->muatQuiz($kode_kuis);
        $user = Auth::user();

        if ($tolak = $this->tolakJikaBukanJenjangnya($quiz, 'siswa.quiz')) {
            return $tolak;
        }

        if ($quiz->belumDimulai()) {
            return redirect()->route('siswa.quiz')->withErrors([
                'quiz' => 'Ujian ini belum dimulai. Jadwal buka: '.$quiz->waktu_mulai->translatedFormat('d M Y, H:i').'.',
            ]);
        }

        if ($quiz->sudahKadaluarsa() && ! $this->punyaAttemptAktif($quiz)) {
            return redirect()->route('siswa.quiz')->withErrors([
                'quiz' => 'Waktu kuis sudah berakhir.',
            ]);
        }

        if (! $quiz->bolehDikerjakanLagiOleh($user) && ! $this->punyaAttemptAktif($quiz)) {
            return redirect()->route('siswa.quiz.detail', $quiz->kode_kuis)->withErrors([
                'quiz' => 'Mode Ujian hanya dapat dikerjakan 1 kali. Anda sudah menyelesaikan ujian ini.',
            ]);
        }

        if ($quiz->soal->isEmpty()) {
            return redirect()->route('siswa.quiz')->withErrors([
                'quiz' => 'Kuis ini belum memiliki soal.',
            ]);
        }

        if ($quiz->perluToken()) {
            $rateKey = 'quiz-token:'.($user?->id_pengguna ?? $request->ip()).':'.$quiz->kode_kuis;
            if (RateLimiter::tooManyAttempts($rateKey, 5)) {
                $seconds = RateLimiter::availableIn($rateKey);

                return redirect()->back()->withInput()->withErrors([
                    'token' => "Terlalu banyak percobaan token salah. Coba lagi dalam {$seconds} detik.",
                    'kode_kuis' => $quiz->kode_kuis,
                ]);
            }

            $tokenInput = trim((string) ($request->input('token_kuis') ?? $request->input('token', '')));

            if ($tokenInput === '') {
                return redirect()->back()->withInput()->withErrors([
                    'token' => 'Token kuis wajib diisi untuk memulai.',
                    'kode_kuis' => $quiz->kode_kuis,
                ]);
            }

            if (strcasecmp($tokenInput, (string) $quiz->token_kuis) !== 0) {
                RateLimiter::hit($rateKey, 300);

                return redirect()->back()->withInput()->withErrors([
                    'token' => 'Token kuis salah. Silakan tanyakan token kepada guru Anda.',
                    'kode_kuis' => $quiz->kode_kuis,
                ]);
            }

            RateLimiter::clear($rateKey);
            session(["quiz_token_verified_{$quiz->kode_kuis}" => true]);
        }

        return redirect()->route('siswa.quiz.kerjakan', $quiz->kode_kuis);
    }

    public function kerjakanLatihan($kode_kuis)
    {
        return $this->tampilkanQuiz($this->muatQuiz($kode_kuis), 'siswa.latihan-soal');
    }

    public function kerjakanQuiz($kode_kuis)
    {
        return $this->tampilkanQuiz($this->muatQuiz($kode_kuis), 'siswa.quiz');
    }

    public function previewQuiz($kode_kuis)
    {
        return view('siswa.mengerjakan-quiz', [
            'quiz' => $this->muatQuiz($kode_kuis),
            'remainingSeconds' => null,
            'activeQuestionIndex' => 0,
            'questionRemainingSeconds' => null,
            'isPreview' => true,
        ]);
    }

    private function tampilkanQuiz(Quiz $quiz, string $routeDaftar)
    {
        $user = Auth::user();

        if ($tolak = $this->tolakJikaBukanJenjangnya($quiz, $routeDaftar)) {
            return $tolak;
        }

        if ($quiz->belumDimulai() && ! $this->punyaAttemptAktif($quiz)) {
            return redirect()->route($routeDaftar)->withErrors([
                'quiz' => 'Ujian ini belum dimulai. Jadwal buka: '.$quiz->waktu_mulai->translatedFormat('d M Y, H:i').'.',
            ]);
        }

        if ($quiz->perluToken() && ! $this->punyaAttemptAktif($quiz)) {
            if (! session("quiz_token_verified_{$quiz->kode_kuis}")) {
                return redirect()->route('siswa.quiz.detail', $quiz->kode_kuis)->withErrors([
                    'token' => 'Kuis ini memerlukan token. Silakan masukkan token kuis.',
                ]);
            }
        }

        if ($quiz->sudahKadaluarsa() && ! $this->punyaAttemptAktif($quiz)) {
            return redirect()->route($routeDaftar)->withErrors([
                'quiz' => 'Waktu kuis sudah berakhir.',
            ]);
        }

        if (! $quiz->bolehDikerjakanLagiOleh($user) && ! $this->punyaAttemptAktif($quiz)) {
            return redirect()->route('siswa.quiz.detail', $quiz->kode_kuis)->withErrors([
                'quiz' => 'Mode Ujian hanya dapat dikerjakan 1 kali. Anda sudah menyelesaikan ujian ini.',
            ]);
        }

        if ($quiz->soal->isEmpty()) {
            return redirect()->route($routeDaftar)->withErrors([
                'quiz' => 'Kuis ini belum memiliki soal.',
            ]);
        }

        $quiz->setRelation('soal', $quiz->getOrderedSoalForUser($user?->id_pengguna));

        $remainingSeconds = null;
        $activeQuestionIndex = 0;
        $questionRemainingSeconds = null;

        if ($quiz->mode_pengerjaan === 'wayground') {
            $attemptKey = $this->waygroundAttemptSessionKey($quiz);
            $attempt = session($attemptKey);

            if (! $attempt) {
                $attempt = [
                    'active_question_index' => 0,
                    'question_started_at' => now()->timestamp,
                    'answers' => [],
                ];
                session([$attemptKey => $attempt]);
            }

            $activeQuestionIndex = (int) ($attempt['active_question_index'] ?? 0);
            $activeQuestion = $quiz->soal->values()->get($activeQuestionIndex);

            if (! $activeQuestion) {
                session()->forget($attemptKey);

                return redirect()->route($routeDaftar)->withErrors([
                    'quiz' => 'Sesi pengerjaan kuis tidak valid. Silakan mulai kembali.',
                ]);
            }

            $questionRemainingSeconds = max(
                0,
                $this->durasiSoal($activeQuestion)
                    - (now()->timestamp - (int) $attempt['question_started_at'])
            );
        }

        if ($quiz->mode_pengerjaan === 'biasa' && $quiz->durasi_total_menit) {
            $attemptKey = $this->attemptSessionKey($quiz);
            $startedAt = session($attemptKey);

            if (! $startedAt) {
                $startedAt = now()->timestamp;
                session([$attemptKey => $startedAt]);
            }

            $remainingSeconds = max(
                0,
                ($quiz->durasi_total_menit * 60) - (now()->timestamp - (int) $startedAt)
            );

            if ($remainingSeconds === 0) {
                session()->forget($attemptKey);

                return redirect()->route($routeDaftar)->withErrors([
                    'quiz' => 'Waktu pengerjaan kuis sudah habis.',
                ]);
            }
        }

        return view('siswa.mengerjakan-quiz', compact(
            'quiz',
            'remainingSeconds',
            'activeQuestionIndex',
            'questionRemainingSeconds'
        ));
    }

    public function submitQuiz(Request $request, $kode_kuis)
    {
        $request->validate([
            'jawaban' => ['nullable', 'array'],
            'jawaban.*' => ['nullable', 'string', 'max:500'],
        ]);

        $quiz = $this->muatQuiz($kode_kuis);
        $user = Auth::user();
        $jawabanSiswa = $request->input('jawaban', []);

        if ($tolak = $this->tolakJikaBukanJenjangnya($quiz, 'siswa.quiz')) {
            return $tolak;
        }

        if ($quiz->sudahKadaluarsa() && ! $this->punyaAttemptAktif($quiz)) {
            return redirect()->route('siswa.quiz')->withErrors([
                'quiz' => 'Waktu kuis sudah berakhir.',
            ]);
        }

        if (! $quiz->bolehDikerjakanLagiOleh($user) && ! $this->punyaAttemptAktif($quiz)) {
            return redirect()->route('siswa.quiz')->withErrors([
                'quiz' => 'Mode Ujian hanya dapat dikerjakan 1 kali. Anda sudah mengumpulkan jawaban.',
            ]);
        }

        if ($quiz->soal->isEmpty()) {
            return redirect()->route('siswa.quiz')->withErrors([
                'quiz' => 'Kuis ini belum memiliki soal.',
            ]);
        }

        $quiz->setRelation('soal', $quiz->getOrderedSoalForUser($user?->id_pengguna));

        $kunciAttempt = $this->attemptSessionKey($quiz);

        if ($quiz->mode_pengerjaan === 'wayground') {
            $kunciAttempt = $this->waygroundAttemptSessionKey($quiz);
            $attempt = session($kunciAttempt);

            if (! $attempt) {
                return redirect()->route('siswa.quiz')->withErrors([
                    'quiz' => 'Silakan mulai kuis terlebih dahulu.',
                ]);
            }

            $activeQuestionIndex = (int) ($attempt['active_question_index'] ?? 0);
            $activeQuestion = $quiz->soal->values()->get($activeQuestionIndex);

            if (! $activeQuestion) {
                session()->forget($kunciAttempt);

                return redirect()->route('siswa.quiz')->withErrors([
                    'quiz' => 'Sesi pengerjaan kuis tidak valid. Silakan mulai kembali.',
                ]);
            }

            $durasi = $this->durasiSoal($activeQuestion);
            $elapsedSeconds = now()->timestamp - (int) $attempt['question_started_at'];

            $attempt['answers'][$activeQuestion->kode_soal] =
                $elapsedSeconds <= $durasi + self::WAYGROUND_GRACE_DETIK
                ? ($jawabanSiswa[$activeQuestion->kode_soal] ?? null)
                : null;

            $nextQuestionIndex = $activeQuestionIndex + 1;

            if ($nextQuestionIndex < $quiz->soal->count()) {
                $attempt['active_question_index'] = $nextQuestionIndex;
                $attempt['question_started_at'] = now()->timestamp;
                session([$kunciAttempt => $attempt]);

                return redirect()->route('siswa.quiz.kerjakan', $quiz->kode_kuis);
            }

            $jawabanSiswa = $attempt['answers'];
        }

        if ($quiz->mode_pengerjaan === 'biasa' && $quiz->durasi_total_menit) {
            $startedAt = session($kunciAttempt);

            if (! $startedAt) {
                return redirect()->route('siswa.quiz')->withErrors([
                    'quiz' => 'Silakan mulai kuis terlebih dahulu.',
                ]);
            }

            $elapsedSeconds = now()->timestamp - (int) $startedAt;

            if ($elapsedSeconds > ($quiz->durasi_total_menit * 60) + self::BIASA_GRACE_DETIK) {
                session()->forget($kunciAttempt);

                return redirect()->route('siswa.quiz')->withErrors([
                    'quiz' => 'Waktu pengerjaan kuis sudah habis.',
                ]);
            }
        }

        if ($quiz->mode_pengerjaan === 'biasa' && ! $request->boolean('is_timeout')) {
            $nomorBelumDijawab = [];
            foreach ($quiz->soal->values() as $idx => $s) {
                $jawab = $jawabanSiswa[$s->kode_soal] ?? null;
                if ($jawab === null || (is_string($jawab) && trim($jawab) === '')) {
                    $nomorBelumDijawab[] = $idx + 1;
                }
            }

            if (! empty($nomorBelumDijawab)) {
                $pesanNomor = count($nomorBelumDijawab) === 1
                    ? "nomor {$nomorBelumDijawab[0]}"
                    : 'nomor '.implode(', ', array_slice($nomorBelumDijawab, 0, -1)).' dan '.end($nomorBelumDijawab);

                return redirect()->back()
                    ->withInput()
                    ->withErrors(['quiz' => "Jawaban belum lengkap! Soal {$pesanNomor} belum dijawab. Harap jawab semua soal sebelum mengumpulkan kuis."]);
            }
        }

        [$benar, $totalPoinQuiz, $poinDidapat] = $this->hitungSkor($quiz, $jawabanSiswa);

        $totalSoal = $quiz->soal->count();
        $isLulus = $totalSoal > 0 && ($benar / $totalSoal) >= self::RASIO_LULUS;

        $oldRankInfo = $user->rank_tier;
        $oldRankName = $oldRankInfo['current_rank'] ?? 'Pemula';

        [$hasil, $poinDiberikan] = DB::transaction(function () use ($user, $quiz, $totalPoinQuiz, $poinDidapat, $isLulus) {
            User::whereKey($user->id_pengguna)->lockForUpdate()->firstOrFail();

            $sudahLulusSebelumnya = HasilQuizModul::where('id_pengguna', $user->id_pengguna)
                ->where('kode_kuis', $quiz->kode_kuis)
                ->where('status_lulus', true)
                ->exists();

            $poinDiberikan = ($isLulus && ! $sudahLulusSebelumnya) ? $poinDidapat : 0;

            $hasil = HasilQuizModul::create([
                'id_pengguna' => $user->id_pengguna,
                'kode_kuis' => $quiz->kode_kuis,
                'total_poin' => $totalPoinQuiz,
                'poin_didapat' => $poinDidapat,
                'poin_profil_diberikan' => $poinDiberikan,
                'status_lulus' => $isLulus,
                'waktu_pengerjaan' => now(),
            ]);

            $nilaiPersen = $totalPoinQuiz > 0
                ? (int) round(($poinDidapat / $totalPoinQuiz) * 100)
                : 0;
            LogAktivitas::catat(
                $user,
                "Menyelesaikan kuis {$quiz->judul_kuis} dengan nilai {$nilaiPersen} (".($isLulus ? 'lulus' : 'belum lulus').').'
            );

            return [$hasil, $poinDiberikan];
        });

        if ($poinDiberikan > 0) {
            $freshUser = $user->fresh();
            Achievement::syncForUser($freshUser);

            $newRankInfo = $freshUser->refreshRankTier();
            $newRankName = $newRankInfo['current_rank'] ?? 'Pemula';

            if ($newRankName !== $oldRankName && $newRankName !== 'Pemula') {
                session()->flash('rank_up', [
                    'old_rank' => $oldRankName,
                    'new_rank' => $newRankName,
                    'badge_url' => $newRankInfo['current_badge_url'],
                    'poin' => (int) ($freshUser->total_poin ?? 0),
                    'poin_diberikan' => $poinDiberikan,
                ]);
            }
        }

        session()->forget([
            $this->attemptSessionKey($quiz),
            $this->waygroundAttemptSessionKey($quiz),
            "quiz_token_verified_{$quiz->kode_kuis}",
        ]);

        return redirect()->route('siswa.quiz')->with('quiz_result', [
            'id_hasil' => $hasil->id_hasil,
            'kode_kuis' => $quiz->kode_kuis,
            'poin_didapat' => $poinDidapat,
            'poin_diberikan' => $poinDiberikan,
            'benar' => $benar,
            'total_soal' => $totalSoal,
            'status_lulus' => $isLulus,
            'is_lulus' => $isLulus,
        ]);
    }

    public function hasilQuiz($kode_kuis, $id_hasil)
    {
        $quiz = Quiz::where('kode_kuis', $kode_kuis)->firstOrFail();

        $hasil = HasilQuizModul::where('id_hasil', $id_hasil)
            ->where('kode_kuis', $quiz->kode_kuis)
            ->where('id_pengguna', Auth::id())
            ->firstOrFail();

        if (! view()->exists('siswa.quiz-result')) {
            return redirect()->route('siswa.quiz')->withErrors([
                'quiz' => 'Halaman hasil belum tersedia.',
            ]);
        }

        return view('siswa.quiz-result', compact('quiz', 'hasil'));
    }

    /* ---------------------------------------------------------------------
     |  HELPER QUIZ
     * ------------------------------------------------------------------- */

    private function muatQuiz(string $identifier): Quiz
    {
        return Quiz::bukanDungeon()->with([
            'soal' => fn ($q) => $q->orderBy('urutan_soal')->orderBy('kode_soal'),
            'soal.jenisSoal',
            'soal.pilihanSoal' => fn ($q) => $q->orderBy('label_pilihan'),
        ])->where('kode_kuis', $identifier)->firstOrFail();
    }

    private function tolakJikaBukanJenjangnya(Quiz $quiz, string $routeDaftar)
    {
        if ($quiz->isDraft()) {
            return redirect()->route($routeDaftar)->withErrors([
                'quiz' => 'Kuis masih dalam bentuk draf dan belum dipublikasikan.',
            ]);
        }

        $user = Auth::user();

        if ($user && (
            ($quiz->kode_jenjang !== null && (string) $quiz->kode_jenjang !== (string) $user->kode_jenjang)
            || ($quiz->kode_tingkat_kelas !== null && (string) $quiz->kode_tingkat_kelas !== (string) $user->kode_tingkat_kelas)
        )) {
            return redirect()->route($routeDaftar)->withErrors([
                'quiz' => 'Kuis ini tidak tersedia untuk jenjang atau tingkat kelas Anda.',
            ]);
        }

        return null;
    }

    private function studentCanAccessModule(User $student, Modul $module): bool
    {
        return ($module->kode_jenjang === null || (string) $module->kode_jenjang === (string) $student->kode_jenjang)
            && ($module->kode_tingkat_kelas === null || (string) $module->kode_tingkat_kelas === (string) $student->kode_tingkat_kelas);
    }

    private function filterQueryForStudentAcademicScope($query, User $student): void
    {
        $query->where(function ($scope) use ($student) {
            if ($student->kode_jenjang) {
                $scope->whereNull('kode_jenjang')->orWhere('kode_jenjang', $student->kode_jenjang);
            } else {
                $scope->whereNull('kode_jenjang');
            }
        })->where(function ($scope) use ($student) {
            $scope->whereNull('kode_tingkat_kelas');
            if ($student->kode_tingkat_kelas) {
                $scope->orWhere('kode_tingkat_kelas', $student->kode_tingkat_kelas);
            }
        });
    }

    private function durasiSoal($soal): int
    {
        return max(1, (int) ($soal->durasi_detik ?: self::DURASI_SOAL_DEFAULT));
    }

    private function punyaAttemptAktif(Quiz $quiz): bool
    {
        $kunci = $quiz->mode_pengerjaan === 'wayground'
            ? $this->waygroundAttemptSessionKey($quiz)
            : $this->attemptSessionKey($quiz);

        return session()->has($kunci);
    }

    /**
     * @return array{0:int,1:int,2:int}
     */
    private function hitungSkor(Quiz $quiz, array $jawabanSiswa): array
    {
        $benar = 0;
        $totalPoinQuiz = 0;
        $poinDidapat = 0;

        foreach ($quiz->soal as $soal) {
            $poinSoal = (int) ($soal->poin_soal ?? 10);
            $totalPoinQuiz += $poinSoal;

            if (! isset($jawabanSiswa[$soal->kode_soal])) {
                continue;
            }

            $jawab = $jawabanSiswa[$soal->kode_soal];
            $jawab = is_scalar($jawab) ? mb_strtolower(trim((string) $jawab)) : '';

            if ($jawab === '') {
                continue;
            }

            if ($soal->pilihanSoal->isNotEmpty()) {
                $kunciBenar = $soal->pilihanSoal->where('status_benar', true);

                $isCorrect = $kunciBenar->count() === 1
                    && mb_strtolower(trim((string) $kunciBenar->first()->label_pilihan)) === $jawab;
            } else {
                $kunci = mb_strtolower(trim((string) $soal->jawaban_benar));
                $isCorrect = $kunci !== '' && $kunci === $jawab;
            }

            if ($isCorrect) {
                $benar++;
                $poinDidapat += $poinSoal;
            }
        }

        return [$benar, $totalPoinQuiz, $poinDidapat];
    }

    private function attemptSessionKey(Quiz $quiz): string
    {
        return 'quiz_attempt.'.Auth::id().'.'.$quiz->kode_kuis;
    }

    private function waygroundAttemptSessionKey(Quiz $quiz): string
    {
        return 'wayground_attempt.'.Auth::id().'.'.$quiz->kode_kuis;
    }

    /* ---------------------------------------------------------------------
     |  ADMIN: DATA SISWA
     * ------------------------------------------------------------------- */

    public function dataSiswa(Request $request)
    {
        $query = $this->filteredStudentsQuery($request)
            ->with(['jenjang', 'tipeUser', 'tingkatKelas', 'orangtuaList.orangtua'])
            ->withTotalPoin();

        $siswas = $query->latest('pengguna.created_at')->paginate(12)->withQueryString();
        $filteredStudentCount = (clone $this->filteredStudentsQuery($request))->count();
        $monitoringSiswa = collect();

        if ($siswas->isNotEmpty()) {
            $siswaIds = $siswas->getCollection()->pluck('id_pengguna');
            $progres = Schema::hasTable('progres_modul_siswa')
                ? ProgresModulSiswa::query()
                    ->whereIn('id_siswa', $siswaIds)
                    ->select('id_siswa')
                    ->selectRaw('COUNT(*) as progres_count')
                    ->selectRaw('SUM(CASE WHEN status_tuntas = 1 THEN 1 ELSE 0 END) as modul_tuntas')
                    ->selectRaw('MAX(updated_at) as aktivitas_progres_terakhir')
                    ->groupBy('id_siswa')
                    ->get()
                    ->keyBy('id_siswa')
                : collect();
            $hasilKuis = Schema::hasTable('hasil_kuis')
                ? HasilQuizModul::query()
                    ->whereIn('id_pengguna', $siswaIds)
                    ->select('id_pengguna')
                    ->selectRaw('COUNT(*) as jumlah_kuis')
                    ->selectRaw('AVG(CASE WHEN total_poin > 0 THEN poin_didapat * 100.0 / total_poin END) as rata_nilai')
                    ->selectRaw('MAX(waktu_pengerjaan) as aktivitas_kuis_terakhir')
                    ->groupBy('id_pengguna')
                    ->get()
                    ->keyBy('id_pengguna')
                : collect();
            $presensiSiswa = Schema::hasTable('presensi')
                ? Presensi::query()
                    ->whereIn('id_siswa', $siswaIds)
                    ->whereHas('sesi', fn ($query) => $query->where('dibatalkan', false))
                    ->whereIn('status_kehadiran', ['hadir', 'terlambat'])
                    ->select('id_siswa')
                    ->selectRaw('COUNT(*) as jumlah_hadir')
                    ->selectRaw('MAX(waktu_scan) as presensi_terakhir')
                    ->groupBy('id_siswa')
                    ->get()
                    ->keyBy('id_siswa')
                : collect();
            $modulPerJenjang = Schema::hasTable('modul')
                ? Modul::published()
                    ->select('kode_jenjang')
                    ->selectRaw('COUNT(*) as jumlah')
                    ->groupBy('kode_jenjang')
                    ->pluck('jumlah', 'kode_jenjang')
                : collect();
            $jumlahSemuaModul = Schema::hasTable('modul') ? (int) Modul::published()->count() : 0;

            foreach ($siswas as $siswa) {
                $progresSiswa = $progres->get($siswa->id_pengguna);
                $hasilSiswa = $hasilKuis->get($siswa->id_pengguna);
                $presensi = $presensiSiswa->get($siswa->id_pengguna);
                $jumlahModul = $siswa->kode_jenjang
                    ? (int) ($modulPerJenjang->get($siswa->kode_jenjang) ?? 0)
                    : $jumlahSemuaModul;
                $modulTuntas = (int) ($progresSiswa->modul_tuntas ?? 0);
                $persenProgres = $jumlahModul > 0
                    ? min(100, (int) round(($modulTuntas / $jumlahModul) * 100))
                    : 0;
                $aktivitasTerakhir = collect([
                    $progresSiswa->aktivitas_progres_terakhir ?? null,
                    $hasilSiswa->aktivitas_kuis_terakhir ?? null,
                    $presensi->presensi_terakhir ?? null,
                ])->filter()->map(fn ($waktu) => Carbon::parse($waktu))->sort()->last();

                $perluPerhatian = null;
                if (($siswa->status_akun ?? 'Aktif') === 'Nonaktif') {
                    $perluPerhatian = 'Akun nonaktif';
                } elseif (! $aktivitasTerakhir) {
                    $perluPerhatian = 'Belum ada aktivitas belajar';
                } elseif ($aktivitasTerakhir->lt(now()->subDays(14))) {
                    $perluPerhatian = 'Tidak aktif lebih dari 14 hari';
                } elseif ($jumlahModul > 0 && $persenProgres < 25) {
                    $perluPerhatian = 'Progres modul masih rendah';
                }

                $monitoringSiswa->put($siswa->id_pengguna, [
                    'jumlah_modul' => $jumlahModul,
                    'modul_tuntas' => $modulTuntas,
                    'persen_progres' => $persenProgres,
                    'jumlah_kuis' => (int) ($hasilSiswa->jumlah_kuis ?? 0),
                    'rata_nilai' => $hasilSiswa?->rata_nilai !== null
                        ? round((float) $hasilSiswa->rata_nilai, 1)
                        : null,
                    'jumlah_hadir' => (int) ($presensi->jumlah_hadir ?? 0),
                    'aktivitas_terakhir' => $aktivitasTerakhir,
                    'perlu_perhatian' => $perluPerhatian,
                ]);
            }
        }

        $totalSiswa = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)->count();

        $totalAktif = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)
            ->where(function ($q) {
                $q->where('status_akun', 'Aktif')->orWhereNull('status_akun');
            })
            ->count();

        $totalNonaktif = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)
            ->where('status_akun', 'Nonaktif')
            ->count();

        $totalPerluDitinjau = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)
            ->whereNotNull('status_akun')
            ->whereNotIn('status_akun', ['Aktif', 'Nonaktif'])
            ->count();

        $listKelas = ['SD', 'SMP', 'SMA', 'Umum'];
        $jenjangs = MasterReferensi::jenjang()->get();
        $tingkatKelasList = Schema::hasTable('tingkat_kelas')
            ? TingkatKelas::where('status_aktif', true)->orderBy('urutan_tingkat')->get()
            : collect();

        return view('admin.daftar_siswa.data_siswa', compact(
            'siswas',
            'totalSiswa',
            'totalAktif',
            'totalNonaktif',
            'totalPerluDitinjau',
            'listKelas',
            'jenjangs',
            'tingkatKelasList',
            'filteredStudentCount',
            'monitoringSiswa'
        ));
    }

    private function filteredStudentsQuery(Request $request)
    {
        $query = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA);

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));

            $query->where(function ($q) use ($search) {
                $q->where('pengguna.nama_pengguna', 'like', '%'.$search.'%')
                    ->orWhere('pengguna.email', 'like', '%'.$search.'%')
                    ->orWhere('pengguna.nisn', 'like', '%'.$search.'%');
            });
        }

        if ($request->filled('kelas')) {
            $kelas = trim((string) $request->input('kelas'));

            if (strcasecmp($kelas, 'Umum') === 0) {
                $query->whereNull('pengguna.kode_jenjang');
            } else {
                $kodeJenjang = $this->resolveJenjangKode($kelas);
                if ($kodeJenjang) {
                    $query->where('pengguna.kode_jenjang', $kodeJenjang);
                } else {
                    $query->whereHas('jenjang', function ($q) use ($kelas) {
                        $q->where('nama_referensi', $kelas);
                    });
                }
            }
        }

        if ($request->filled('status')) {
            $status = $request->input('status');

            $query->where(function ($q) use ($status) {
                $q->where('pengguna.status_akun', $status);

                if ($status === 'Aktif') {
                    $q->orWhereNull('pengguna.status_akun');
                }
            });
        }

        return $query;
    }

    public function updateStudentJenjangMassal(Request $request)
    {
        $request->merge([
            'kode_jenjang' => $this->resolveJenjangKode($request->input('kode_jenjang') ?? $request->input('id_jenjang')),
            'kode_tingkat_kelas' => $request->input('kode_tingkat_kelas') ?? $request->input('id_tingkat_kelas'),
        ]);

        $data = $request->validate([
            'kode_jenjang' => ['required', 'string', Rule::exists('master_referensi', 'kode_referensi')->where('grup_referensi', 'jenjang')],
            'kode_tingkat_kelas' => [
                'required',
                'string',
                Rule::exists('tingkat_kelas', 'kode_tingkat_kelas')->where(
                    fn ($query) => $query
                        ->where('kode_jenjang', $request->input('kode_jenjang'))
                        ->where('status_aktif', true)
                ),
            ],
            'all_filtered' => ['required', 'boolean'],
            'student_ids' => ['nullable', 'array', 'max:5000'],
            'student_ids.*' => ['string', 'distinct', 'exists:pengguna,id_pengguna'],
            'search' => ['nullable', 'string', 'max:255'],
            'kelas' => ['nullable', 'string', 'max:50'],
            'status' => ['nullable', 'in:Aktif,Nonaktif'],
        ]);

        if (! $data['all_filtered'] && empty($data['student_ids'])) {
            return back()
                ->withInput()
                ->withErrors(['student_ids' => 'Pilih setidaknya satu siswa atau terapkan ke semua hasil filter.']);
        }

        $query = $data['all_filtered']
            ? $this->filteredStudentsQuery($request)
            : User::where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)->whereIn('id_pengguna', $data['student_ids']);

        $updatedCount = DB::transaction(function () use ($query, $data) {
            return $query
                ->where(function ($q) use ($data) {
                    $q->whereNull('kode_jenjang')
                        ->orWhere('kode_jenjang', '!=', $data['kode_jenjang'])
                        ->orWhereNull('kode_tingkat_kelas')
                        ->orWhere('kode_tingkat_kelas', '!=', $data['kode_tingkat_kelas']);
                })
                ->update([
                    'kode_jenjang' => $data['kode_jenjang'],
                    'kode_tingkat_kelas' => $data['kode_tingkat_kelas'],
                ]);
        });

        $jenjang = MasterReferensi::findOrFail($data['kode_jenjang']);
        $tingkatKelas = TingkatKelas::findOrFail($data['kode_tingkat_kelas']);
        if ($updatedCount > 0) {
            LogAktivitas::catat(
                Auth::user(),
                "Mengubah kelas {$updatedCount} siswa menjadi {$jenjang->nama_referensi} {$tingkatKelas->nama_tingkat_kelas}."
            );
        }

        return redirect()
            ->route('admin.daftar_siswa', $request->only(['search', 'kelas', 'status', 'page']))
            ->with('success', "Kelas {$jenjang->nama_referensi} {$tingkatKelas->nama_tingkat_kelas} berhasil diterapkan pada {$updatedCount} siswa.");
    }

    /**
     * Tampilan profil detail siswa untuk admin.
     */
    public function adminLihatProfilSiswa($id): View
    {
        /** @var User $siswa */
        $siswa = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)
            ->with(['jenjang', 'tipeUser', 'tingkatKelas'])
            ->findOrFail($id);

        if (class_exists(Achievement::class)) {
            Achievement::syncForUser($siswa);
        }

        $kodeJenjang = $siswa->kode_jenjang;
        $totalPoin = (int) $siswa->total_poin;

        $betterCount = DB::table('pengguna as u')
            ->leftJoin('v_total_poin_pengguna as vtp', 'vtp.id_pengguna', '=', 'u.id_pengguna')
            ->where('u.kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)
            ->when($kodeJenjang, fn ($q) => $q->where('u.kode_jenjang', $kodeJenjang))
            ->whereRaw('COALESCE(vtp.total_poin, 0) > ?', [$totalPoin])
            ->count();
        $peringkat = $betterCount + 1;

        $totalSiswaJenjang = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)
            ->when($kodeJenjang, fn ($q) => $q->where('kode_jenjang', $kodeJenjang))
            ->count();

        $totalModulJenjang = Modul::published()
            ->when($kodeJenjang, fn ($q) => $q->where('kode_jenjang', $kodeJenjang))
            ->count();

        $stats = $this->hitungStatistikProfilSiswa($siswa, $totalModulJenjang);

        $achievementsUnlocked = PencapaianUser::with('achievement')
            ->where('id_pengguna', $siswa->id_pengguna)
            ->orderByDesc('waktu_pencapaian')
            ->get();

        $allAchievements = Achievement::where('status_aktif', true)
            ->orderBy('minimal_poin_penghargaan')
            ->get();

        $orangtuaList = OrangtuaSiswa::with('orangtua')
            ->where('id_siswa', $siswa->id_pengguna)
            ->get();

        $jenjangs = MasterReferensi::jenjang()->get();
        $tingkats = Schema::hasTable('tingkat_kelas')
            ? TingkatKelas::where('status_aktif', true)->orderBy('urutan_tingkat')->get()
            : collect();

        $viewData = array_merge([
            'siswa' => $siswa,
            'peringkat' => (int) $peringkat,
            'totalSiswaJenjang' => (int) $totalSiswaJenjang,
            'totalModulJenjang' => (int) $totalModulJenjang,
            'achievementsUnlocked' => $achievementsUnlocked,
            'allAchievements' => $allAchievements,
            'orangtuaList' => $orangtuaList,
            'jenjangs' => $jenjangs,
            'tingkats' => $tingkats,
        ], $stats);

        return view('admin.daftar_siswa.profil_siswa', $viewData);
    }

    /**
     * Hitung agregasi statistik kuis, modul, dan grafik aktivitas siswa.
     *
     * @return array<string, mixed>
     */
    private function hitungStatistikProfilSiswa(User $siswa, int $totalModulJenjang): array
    {
        $quizResults = HasilQuizModul::query()
            ->where('id_pengguna', $siswa->id_pengguna)
            ->with('quiz')
            ->orderByDesc('waktu_pengerjaan')
            ->get();

        $totalPercobaan = $quizResults->count();
        $kuisLulus = $quizResults->where('status_lulus', true)->count();
        $kuisGagal = $totalPercobaan - $kuisLulus;
        $uniqueQuizLulus = $quizResults->where('status_lulus', true)->pluck('kode_kuis')->unique()->count();

        $nilaiList = [];
        foreach ($quizResults as $hasil) {
            /** @var HasilQuizModul $hasil */
            $nilaiList[] = (float) $hasil->total_poin > 0
                ? round(($hasil->poin_didapat / $hasil->total_poin) * 100, 1)
                : 0.0;
        }
        $nilaiCollection = collect($nilaiList);
        $rataRataNilai = $nilaiCollection->isNotEmpty() ? round($nilaiCollection->avg(), 1) : 0;
        $nilaiTertinggi = $nilaiCollection->isNotEmpty() ? $nilaiCollection->max() : 0;

        $quizLulusCodes = $quizResults->where('status_lulus', true)->pluck('kode_kuis')->unique();
        $modulSelesai = $quizLulusCodes->isNotEmpty()
            ? Modul::whereIn('kode_kuis', $quizLulusCodes)->distinct()->count('kode_modul')
            : 0;

        $progresModulPersen = $totalModulJenjang > 0
            ? min(100, (int) round(($modulSelesai / $totalModulJenjang) * 100))
            : 0;

        $chartDataTrendList = [];
        $sortedQuizResults = $quizResults->sortBy('waktu_pengerjaan')->values();
        foreach ($sortedQuizResults as $hasil) {
            $nilai = (float) $hasil->total_poin > 0
                ? round(($hasil->poin_didapat / $hasil->total_poin) * 100, 1)
                : 0.0;

            $chartDataTrendList[] = [
                'judul' => $hasil->quiz?->judul_kuis ?? ('Kuis #'.$hasil->kode_kuis),
                'tanggal' => $hasil->waktu_pengerjaan ? Carbon::parse($hasil->waktu_pengerjaan)->format('d M H:i') : '-',
                'nilai' => $nilai,
                'poin' => (int) $hasil->poin_didapat,
                'total_poin' => (int) $hasil->total_poin,
                'status_lulus' => (bool) $hasil->status_lulus,
            ];
        }

        $aktivitasPerTanggal = [];
        foreach ($quizResults as $hasil) {
            $dateKey = $hasil->waktu_pengerjaan ? Carbon::parse($hasil->waktu_pengerjaan)->toDateString() : 'Lainnya';
            $aktivitasPerTanggal[$dateKey] = ($aktivitasPerTanggal[$dateKey] ?? 0) + 1;
        }

        $chartAktivitasList = [];
        $activityCount = 0;
        foreach ($aktivitasPerTanggal as $date => $jumlah) {
            if ($activityCount >= 10) {
                break;
            }
            $chartAktivitasList[] = [
                'tanggal' => $date !== 'Lainnya' ? Carbon::parse($date)->translatedFormat('d M') : 'Lainnya',
                'jumlah' => $jumlah,
            ];
            $activityCount++;
        }

        return [
            'quizResults' => $quizResults,
            'totalPercobaan' => $totalPercobaan,
            'kuisLulus' => $kuisLulus,
            'kuisGagal' => $kuisGagal,
            'uniqueQuizLulus' => $uniqueQuizLulus,
            'rataRataNilai' => $rataRataNilai,
            'nilaiTertinggi' => $nilaiTertinggi,
            'modulSelesai' => $modulSelesai,
            'progresModulPersen' => $progresModulPersen,
            'chartDataTrend' => collect($chartDataTrendList),
            'chartAktivitas' => collect($chartAktivitasList),
        ];
    }

    public function updateStudentData(Request $request, $id)
    {
        $siswa = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)->find($id);

        if (! $siswa) {
            return response()->json([
                'success' => false,
                'message' => 'Siswa tidak ditemukan.',
            ], 404);
        }

        $request->merge([
            'nama_pengguna' => $request->input('nama_pengguna') ?? $request->input('nama'),
            'kode_jenjang' => $request->has('kode_jenjang')
                ? $this->resolveJenjangKode($request->input('kode_jenjang'))
                : ($request->has('id_jenjang') ? $this->resolveJenjangKode($request->input('id_jenjang')) : $siswa->kode_jenjang),
            'kode_tingkat_kelas' => $request->has('kode_tingkat_kelas')
                ? $request->input('kode_tingkat_kelas')
                : ($request->has('id_tingkat_kelas') ? $request->input('id_tingkat_kelas') : $siswa->kode_tingkat_kelas),
        ]);

        $jenjangKode = $request->input('kode_jenjang');

        try {
            $data = $request->validate([
                'nama_pengguna' => ['required', 'string', 'max:50'],
                'kode_jenjang' => ['nullable', 'string', Rule::exists('master_referensi', 'kode_referensi')->where('grup_referensi', 'jenjang')],
                'kode_tingkat_kelas' => [
                    'nullable',
                    'string',
                    Rule::exists('tingkat_kelas', 'kode_tingkat_kelas')
                        ->where(fn ($query) => $query->where('kode_jenjang', $jenjangKode)),
                ],
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->validator->errors()->first(),
            ], 422);
        }

        try {
            $jenjangBerubah = array_key_exists('kode_jenjang', $data)
                && (string) $siswa->kode_jenjang !== (string) ($data['kode_jenjang'] ?? '');
            $siswa->nama_pengguna = $data['nama_pengguna'];
            if (array_key_exists('kode_jenjang', $data)) {
                $siswa->kode_jenjang = $data['kode_jenjang'] ?: null;
            }
            if (array_key_exists('kode_tingkat_kelas', $data)) {
                $siswa->kode_tingkat_kelas = $data['kode_tingkat_kelas'] ?: null;
            } elseif ($jenjangBerubah) {
                $siswa->kode_tingkat_kelas = null;
            }
            $siswa->save();
            $siswa->load(['jenjang', 'tingkatKelas']);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat menyimpan data siswa. Silakan coba lagi.',
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'Data siswa berhasil diperbarui.',
            'siswa' => [
                'nama_pengguna' => $siswa->nama_pengguna,
                'kode_jenjang' => $siswa->kode_jenjang,
                'jenjang' => $siswa->jenjang->nama_referensi ?? '-',
                'kode_tingkat_kelas' => $siswa->kode_tingkat_kelas,
                'tingkat_kelas' => $siswa->tingkatKelas->nama_tingkat_kelas ?? null,
            ],
        ]);
    }

    public function updateStudentJenjang(Request $request, $id)
    {
        $siswa = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)->find($id);

        if (! $siswa) {
            if (! $request->wantsJson() && ! $request->ajax()) {
                return back()->with('error', 'Siswa tidak ditemukan.');
            }

            return response()->json([
                'success' => false,
                'message' => 'Siswa tidak ditemukan.',
            ], 404);
        }

        $request->merge([
            'kode_jenjang' => $request->has('kode_jenjang')
                ? $this->resolveJenjangKode($request->input('kode_jenjang'))
                : ($request->has('id_jenjang') ? $this->resolveJenjangKode($request->input('id_jenjang')) : $siswa->kode_jenjang),
            'kode_tingkat_kelas' => $request->has('kode_tingkat_kelas')
                ? $request->input('kode_tingkat_kelas')
                : ($request->has('id_tingkat_kelas') ? $request->input('id_tingkat_kelas') : $siswa->kode_tingkat_kelas),
        ]);

        $jenjangKode = $request->input('kode_jenjang');

        try {
            $data = $request->validate([
                'kode_jenjang' => ['nullable', 'string', Rule::exists('master_referensi', 'kode_referensi')->where('grup_referensi', 'jenjang')],
                'kode_tingkat_kelas' => [
                    'nullable',
                    'string',
                    Rule::exists('tingkat_kelas', 'kode_tingkat_kelas')
                        ->where(fn ($query) => $query->where('kode_jenjang', $jenjangKode)),
                ],
            ]);
        } catch (ValidationException $e) {
            if (! $request->wantsJson() && ! $request->ajax()) {
                return back()->withErrors($e->validator);
            }

            return response()->json([
                'success' => false,
                'message' => $e->validator->errors()->first(),
            ], 422);
        }

        try {
            $jenjangBerubah = array_key_exists('kode_jenjang', $data)
                && (string) $siswa->kode_jenjang !== (string) ($data['kode_jenjang'] ?? '');
            if (array_key_exists('kode_jenjang', $data)) {
                $siswa->kode_jenjang = $data['kode_jenjang'] ?: null;
            }
            if (array_key_exists('kode_tingkat_kelas', $data)) {
                $siswa->kode_tingkat_kelas = $data['kode_tingkat_kelas'] ?: null;
            } elseif ($jenjangBerubah) {
                $siswa->kode_tingkat_kelas = null;
            }
            $siswa->save();
            $siswa->load(['jenjang', 'tingkatKelas']);
        } catch (Throwable $e) {
            report($e);

            if (! $request->wantsJson() && ! $request->ajax()) {
                return back()->with('error', 'Terjadi kesalahan saat mengubah jenjang siswa. Silakan coba lagi.');
            }

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat mengubah jenjang siswa. Silakan coba lagi.',
            ], 500);
        }

        if (! $request->wantsJson() && ! $request->ajax()) {
            return back()->with('success', 'Jenjang dan tingkat kelas siswa berhasil diperbarui.');
        }

        return response()->json([
            'success' => true,
            'message' => 'Jenjang siswa berhasil diperbarui.',
            'jenjang' => $siswa->jenjang->nama_referensi ?? '-',
            'kode_tingkat_kelas' => $siswa->kode_tingkat_kelas,
            'nama_tingkat_kelas' => $siswa->tingkatKelas->nama_tingkat_kelas ?? null,
        ]);
    }

    public function updateStatus(Request $request, $id)
    {
        try {
            $data = $request->validate([
                'status' => ['required', 'in:Aktif,Nonaktif'],
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->validator->errors()->first(),
            ], 422);
        }

        $siswa = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)->find($id);

        if (! $siswa) {
            return response()->json([
                'success' => false,
                'message' => 'Siswa tidak ditemukan.',
            ], 404);
        }

        $statusSebelumnya = $siswa->status_akun ?? 'Aktif';
        try {
            DB::transaction(function () use ($siswa, $data, $statusSebelumnya) {
                $siswa->status_akun = $data['status'];
                $siswa->save();

                if ($statusSebelumnya !== $data['status']) {
                    LogAktivitas::catat(
                        Auth::user(),
                        "Mengubah status akun siswa {$siswa->nama_pengguna} menjadi {$data['status']}."
                    );
                }
            });
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat menyimpan status. Silakan coba lagi.',
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'Status '.$siswa->nama_pengguna.' berhasil diubah menjadi '.$siswa->status_akun,
            'total_aktif' => User::where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)
                ->where(function ($query) {
                    $query->where('status_akun', 'Aktif')->orWhereNull('status_akun');
                })
                ->count(),
            'total_nonaktif' => User::where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)
                ->where('status_akun', 'Nonaktif')
                ->count(),
        ]);
    }

    public function destroyStudent(Request $request, $id)
    {
        $studentName = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)
            ->whereKey($id)
            ->value('nama_pengguna');

        if ($studentName === null) {
            abort(404);
        }

        $deletedParentCount = DB::transaction(function () use ($id, $studentName) {
            $siswa = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)
                ->lockForUpdate()
                ->findOrFail($id);

            $parentIds = OrangtuaSiswa::where('id_siswa', $siswa->id_pengguna)
                ->lockForUpdate()
                ->pluck('id_orangtua');

            $parents = User::whereIn('id_pengguna', $parentIds)
                ->orderBy('id_pengguna')
                ->lockForUpdate()
                ->get();

            $deletedParentCount = 0;
            foreach ($parents as $parent) {
                $hasOtherStudents = OrangtuaSiswa::where('id_orangtua', $parent->id_pengguna)
                    ->where('id_siswa', '!=', $siswa->id_pengguna)
                    ->exists();

                if (! $hasOtherStudents) {
                    $parent->tokens()->delete();
                    $parent->delete();
                    $deletedParentCount++;
                }
            }

            $siswa->tokens()->delete();
            $siswa->delete();

            LogAktivitas::catat(
                Auth::user(),
                "Menghapus akun siswa {$studentName} beserta {$deletedParentCount} akun orang tua tanpa siswa lain."
            );

            return $deletedParentCount;
        });

        return redirect()
            ->route('admin.daftar_siswa', $request->only(['search', 'kelas', 'status']))
            ->with(
                'success',
                "Akun siswa {$studentName} berhasil dihapus. {$deletedParentCount} akun orang tua tanpa siswa lain ikut dihapus."
            );
    }

    public function index()
    {
        return view('dashboard');
    }

    public function profile()
    {
        $user = auth()->user()->fresh()->load('jenjang');

        Achievement::syncForUser($user);

        $jenjangs = MasterReferensi::jenjang()->get();

        $scoreSummary = HasilQuizModul::query()
            ->where('id_pengguna', $user->id_pengguna)
            ->selectRaw('COUNT(*) as total_percobaan, COUNT(DISTINCT CASE WHEN status_lulus = 1 THEN kode_kuis END) as kuis_lulus, COUNT(*) as jumlah_kuis, COALESCE(SUM(total_poin), 0) as total_poin_maks, COALESCE(SUM(poin_didapat), 0) as poin_didapat')
            ->first();

        $quizResults = HasilQuizModul::query()
            ->where('id_pengguna', $user->id_pengguna)
            ->with('quiz:kode_kuis,judul_kuis')
            ->orderBy('waktu_pengerjaan')
            ->orderBy('id_hasil')
            ->get(['id_hasil', 'kode_kuis', 'waktu_pengerjaan', 'total_poin', 'poin_didapat'])
            ->map(function ($hasil) {
                $hasil->nilai = (int) $hasil->total_poin > 0
                    ? round($hasil->poin_didapat / $hasil->total_poin * 100, 1)
                    : null;

                return $hasil;
            });

        $scoreTrend = $quizResults->groupBy(function ($hasil) {
            return Carbon::parse($hasil->waktu_pengerjaan)->toDateString();
        })->map(function ($dailyResults, $date) {
            $tanggal = Carbon::parse($date);

            return [
                'tanggal' => $tanggal->translatedFormat('d M'),
                'detail' => $tanggal->translatedFormat('d M Y'),
                'jumlah_pengerjaan' => $dailyResults->count(),
            ];
        })->values();

        $achievements = PencapaianUser::with('achievement')
            ->where('id_pengguna', $user->id_pengguna)
            ->orderByDesc('waktu_pencapaian')
            ->take(6)
            ->get();

        $qrSvg = null;
        if (Schema::hasColumn('pengguna', 'token_qr')) {
            $renderer = new ImageRenderer(new RendererStyle(280, 1), new SvgImageBackEnd);
            $qrSvg = (new Writer($renderer))->writeString($user->qrPayload());
            $qrSvg = preg_replace('/^<\?xml.*?\?>\s*/s', '', $qrSvg);
        }

        return view('siswa.profil_siswa', compact(
            'user',
            'jenjangs',
            'scoreSummary',
            'scoreTrend',
            'quizResults',
            'achievements',
            'qrSvg'
        ));
    }

    public function updateProfile(Request $request)
    {
        $user = $request->user();

        $request->merge([
            'nama_akun' => $request->input('nama_akun') ?? $request->input('username'),
            'kode_tingkat_kelas' => $request->input('kode_tingkat_kelas') ?? $request->input('id_tingkat_kelas'),
        ]);

        $validated = $request->validate([
            'nama_akun' => [
                'required',
                'string',
                'max:50',
                Rule::unique('pengguna', 'nama_akun')->ignore($user->id_pengguna, 'id_pengguna'),
            ],
            'nomor_hp' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s]+$/'],
            'kode_tingkat_kelas' => [
                'nullable',
                'string',
                Rule::exists('tingkat_kelas', 'kode_tingkat_kelas')
                    ->where(fn ($query) => $query->where('kode_jenjang', $user->kode_jenjang)),
            ],
            'asal_sekolah' => ['nullable', 'string', 'max:255'],
            'foto_profil' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $oldPhoto = $user->foto_profil;

        $user->fill(collect($validated)->except('foto_profil')->all());

        if ($request->hasFile('foto_profil')) {
            $user->foto_profil = $request->file('foto_profil')->store('profil-siswa', 'public');
        }

        $user->save();

        if ($oldPhoto && $request->hasFile('foto_profil')) {
            Storage::disk('public')->delete($oldPhoto);
        }

        return redirect()->route('siswa.profil')->with('success', 'Profil berhasil diperbarui.');
    }

    public function updateHeroTheme(Request $request)
    {
        $request->merge([
            'tema_tampilan' => $request->input('tema_tampilan') ?? $request->input('hero_theme'),
        ]);

        $validated = $request->validate([
            'tema_tampilan' => ['required', 'string', Rule::in(array_keys(User::HERO_THEMES))],
            'redirect_to' => ['nullable', 'string', Rule::in(['dashboard', 'profil'])],
        ]);

        $theme = $validated['tema_tampilan'];
        $user = $request->user();

        if (Schema::hasColumn('pengguna', 'tema_tampilan')) {
            $user->tema_tampilan = $theme;
            $user->save();
        } else {
            $request->session()->put('siswa_hero_theme', $theme);
        }

        $label = User::HERO_THEMES[$theme]['label'] ?? ucfirst($theme);
        $targetRoute = ($validated['redirect_to'] ?? 'profil') === 'dashboard'
            ? 'siswa.dashboard'
            : 'siswa.profil';

        return redirect()
            ->route($targetRoute)
            ->with('success', "Tema hero dashboard berhasil diganti ke {$label}.");
    }

    /**
     * Menampilkan halaman Papan Peringkat (Leaderboard) Siswa.
     */
    public function leaderboard(Request $request)
    {
        $user = $request->user();
        if ($user) {
            Achievement::syncForUser($user);
            $user->loadMissing('jenjang');
        }

        $rawJenjang = $request->input('jenjang');
        $activeJenjangKode = null;

        if ($rawJenjang !== null && $rawJenjang !== '' && $rawJenjang !== 'all' && $rawJenjang !== '0') {
            $activeJenjangKode = $this->resolveJenjangKode($rawJenjang);
        } elseif ($rawJenjang === null && $user && $user->kode_jenjang) {
            $activeJenjangKode = (string) $user->kode_jenjang;
        }

        $query = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)
            ->where(function ($q) {
                $q->whereNull('pengguna.status_akun')->orWhere('pengguna.status_akun', '!=', 'Nonaktif');
            })
            ->withTotalPoin()
            ->with('jenjang')
            ->orderByDesc('total_poin')
            ->orderBy('pengguna.nama_pengguna');

        if ($activeJenjangKode !== null && $activeJenjangKode !== '') {
            $query->where('pengguna.kode_jenjang', $activeJenjangKode);
        }

        $students = $query->take(50)->get();

        $tierResolver = function (int $pts) {
            return match (true) {
                $pts >= 5000 => 'Grandmaster',
                $pts >= 3000 => 'Master',
                $pts >= 1800 => 'Madya',
                $pts >= 1000 => 'Mahir',
                $pts >= 500 => 'Pemula',
                $pts >= 200 => 'Dasar',
                $pts >= 50 => 'Rintisan',
                default => 'Starter',
            };
        };

        $rankCounter = 1;
        $leaderboard = $students->map(function ($s) use (&$rankCounter, $tierResolver) {
            $pts = (int) ($s->total_poin ?? 0);

            return [
                'rank' => $rankCounter++,
                'id_pengguna' => $s->id_pengguna,
                'nama_pengguna' => $s->nama_pengguna,
                'nama_akun' => $s->nama_akun,
                'jenjang' => $s->jenjang->nama_referensi ?? 'SD',
                'kode_jenjang' => $s->kode_jenjang,
                'total_poin' => $pts,
                'tier' => $s->rank_tier['current_rank'] ?? $tierResolver($pts),
                'tier_badge' => $s->rank_tier['current_badge_url'] ?? null,
                'foto_profil' => $s->foto_profil_url,
            ];
        });

        $myRank = null;
        if ($user) {
            $myPoints = (int) ($user->total_poin ?? 0);
            $betterCount = DB::table('pengguna as u')
                ->leftJoin('v_total_poin_pengguna as vtp', 'vtp.id_pengguna', '=', 'u.id_pengguna')
                ->where('u.kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)
                ->where(function ($q) {
                    $q->whereNull('u.status_akun')->orWhere('u.status_akun', '!=', 'Nonaktif');
                })
                ->when($activeJenjangKode !== null && $activeJenjangKode !== '', fn ($q) => $q->where('u.kode_jenjang', $activeJenjangKode))
                ->whereRaw('COALESCE(vtp.total_poin, 0) > ?', [$myPoints])
                ->count();

            $myRank = [
                'rank' => $betterCount + 1,
                'id_pengguna' => $user->id_pengguna,
                'nama_pengguna' => $user->nama_pengguna,
                'nama_akun' => $user->nama_akun,
                'jenjang' => $user->jenjang->nama_referensi ?? 'SD',
                'kode_jenjang' => $user->kode_jenjang,
                'total_poin' => $myPoints,
                'tier' => $user->rank_tier['current_rank'] ?? $tierResolver($myPoints),
                'tier_badge' => $user->rank_tier['current_badge_url'] ?? null,
                'foto_profil' => $user->foto_profil_url,
            ];
        }

        $jenjangList = MasterReferensi::jenjang()->get();

        return view('siswa.leaderboard', compact('leaderboard', 'myRank', 'activeJenjangKode', 'jenjangList', 'user'));
    }

    public function exportDataSiswa(Request $request)
    {
        $filters = $request->only([
            'search',
            'kelas',
            'status',
        ]);

        $export = new SiswaExport($filters);

        $fileName = 'data_siswa_arrava_'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($export) {
            $handle = fopen('php://output', 'w');

            fwrite($handle, "\xEF\xBB\xBF");
            fwrite($handle, "sep=;\r\n");

            fputcsv($handle, $export->headings(), ';', '"', '');

            $no = 1;

            $export->query()->chunk(250, function ($siswaList) use ($handle, $export, &$no) {
                foreach ($siswaList as $siswa) {
                    $row = $export->map($siswa, $no++);

                    fputcsv($handle, $row, ';', '"', '');
                }
            });

            fclose($handle);
        }, $fileName, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$fileName}\"",
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }
}
