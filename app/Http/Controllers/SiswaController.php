<?php

namespace App\Http\Controllers;

use App\Exports\SiswaExport;
use App\Models\Achievement;
use App\Models\HasilQuizModul;
use App\Models\Jenjang;
use App\Models\LogAktivitas;
use App\Models\Mapel;
use App\Models\Modul;
use App\Models\OrangtuaSiswa;
use App\Models\PencapaianUser;
use App\Models\PresensiSiswa;
use App\Models\ProgresModulSiswa;
use App\Models\Quiz;
use App\Models\TingkatKelas;
use App\Models\TingkatQuiz;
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
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/**
 * Class SiswaController
 *
 * Controller untuk modul pembelajaran dan pengerjaan kuis siswa.
 *
 * @suppress PHP0416, PHP6613, PHP0448, PHP0407
 */
class SiswaController extends Controller
{
    // Syarat lulus: minimal 70% soal dijawab benar.
    private const RASIO_LULUS = 0.70;

    // Durasi bawaan per soal (detik) bila kolom durasi_detik kosong.
    private const DURASI_SOAL_DEFAULT = 20;

    // Wayground: toleransi keterlambatan submit jawaban (latensi jaringan).
    private const WAYGROUND_GRACE_DETIK = 10;

    // Wayground: toleransi submit yang datang sedikit lebih awal dari batas
    // (pembulatan detik antara JS dan server), supaya jawaban tidak ditolak.
    private const WAYGROUND_TOLERANSI_AWAL_DETIK = 2;

    // Mode biasa: toleransi keterlambatan auto-submit saat waktu habis.
    private const BIASA_GRACE_DETIK = 15;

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
        $quizQuery = Quiz::published()->belumKadaluarsa();

        if ($user) {
            $this->filterQueryForStudentAcademicScope($modulQuery, $user);
            $this->filterQueryForStudentAcademicScope($quizQuery, $user);
        }

        $modulCount = $modulQuery->count();
        $quizCount = $quizQuery->count();
        $moduls = $modulQuery->with(['tipeModul', 'jenjang', 'tingkatKelas', 'mapel'])->latest()->take(6)->get();

        $hasHasilQuizTable = Schema::hasTable('hasilquizmodul');

        // Kuis yang sudah lulus
        $kuisLulus = ($user && $hasHasilQuizTable) ? HasilQuizModul::where('id_user', $user->id_user)
            ->where('is_lulus', true)
            ->distinct('id_quiz')
            ->count('id_quiz') : 0;

        // Riwayat pengerjaan kuis terbaru siswa
        $riwayatKuis = ($user && $hasHasilQuizTable) ? HasilQuizModul::where('id_user', $user->id_user)
            ->with('quiz:id_quiz,judul')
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

        // Menampilkan daftar modul untuk belajar sesuai jenjang siswa (hanya yang sudah dipublikasikan)
        $hasMapel = Schema::hasTable('mapel') && Schema::hasColumn('modul', 'id_mapel');
        $relations = ['tipeModul', 'jenjang', 'tingkatKelas'];
        if ($hasMapel) {
            $relations[] = 'mapel';
        }
        if (Schema::hasTable('progres_modul_siswa')) {
            $relations['progresUser'] = fn ($q) => $user ? $q->where('id_user', $user->id_user) : $q;
        }

        $query = Modul::published()->with($relations);

        $this->filterQueryForStudentAcademicScope($query, $user);

        $selectedMapel = $request->query('mapel', 'Semua');
        if ($hasMapel && $selectedMapel !== 'Semua' && $selectedMapel !== 'all' && is_numeric($selectedMapel)) {
            $query->where('id_mapel', (int) $selectedMapel);
        }

        // Filter tipe / status modul persis seperti mobile ('Semua', 'Video', 'PDF', 'Belum Tuntas', 'Tuntas')
        $selectedFilter = $request->query('filter', 'Semua');
        $filterLower = strtolower(trim($selectedFilter));

        if ($filterLower === 'video') {
            $query->where(function ($q) {
                $q->where('id_tipemodul', 1)
                    ->orWhereNotNull('youtube_embed_url')
                    ->orWhere('youtube_embed_url', '!=', '');
            });
        } elseif ($filterLower === 'pdf') {
            $query->where('id_tipemodul', 2);
        } elseif ($filterLower === 'tuntas') {
            if (Schema::hasTable('progres_modul_siswa')) {
                $query->whereHas('progresSiswa', function ($q) use ($user) {
                    if ($user) {
                        $q->where('id_user', $user->id_user);
                    }
                    $q->where('is_tuntas', true);
                });
            }
        } elseif ($filterLower === 'belum tuntas' || $filterLower === 'belum_tuntas') {
            if (Schema::hasTable('progres_modul_siswa')) {
                $query->whereDoesntHave('progresSiswa', function ($q) use ($user) {
                    if ($user) {
                        $q->where('id_user', $user->id_user);
                    }
                    $q->where('is_tuntas', true);
                });
            }
        }

        if ($search = $request->query('q')) {
            $query->where(function ($q) use ($search) {
                $q->where('judul_modul', 'like', "%{$search}%")
                    ->orWhere('deskripsi', 'like', "%{$search}%");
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

        // Menampilkan daftar modul yang ada videonya (hanya yang sudah dipublikasikan dan sesuai jenjang)
        $relations = ['tipeModul', 'jenjang'];
        if (Schema::hasTable('mapel')) {
            $relations[] = 'mapel';
        }
        $query = Modul::published()->with($relations);

        $this->filterQueryForStudentAcademicScope($query, $user);

        $moduls = $query->latest()->get();

        return view('siswa.materi-video-list', compact('moduls', 'user'));
    }

    public function materiVideoDetail(Request $request, $id_modul)
    {
        $detailRelations = [
            'tipeModul',
            'jenjang',
            'tingkatKelas',
            'catatan',
            'quiz',
            'soalModul.pilihan',
        ];
        if (Schema::hasTable('mapel')) {
            $detailRelations[] = 'mapel';
        }

        $modul = Modul::with($detailRelations)->findOrFail($id_modul);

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

        // Ambil atau inisialisasi progres belajar siswa pada modul ini
        $progres = null;
        if ($user) {
            $progres = ProgresModulSiswa::firstOrCreate(
                ['id_user' => $user->id_user, 'id_modul' => $modul->id_modul],
                [
                    'materi_selesai' => false,
                    'quiz_selesai' => false,
                    'quiz_lulus' => false,
                    'nilai_quiz' => 0,
                    'is_tuntas' => false,
                    'poin_didapat' => 0,
                ]
            );
        }

        // Ambil modul lain untuk navigasi daftar materi sejenjang (hanya yang dipublikasikan)
        $otherRelations = ['tipeModul', 'jenjang'];
        if (Schema::hasTable('mapel')) {
            $otherRelations[] = 'mapel';
        }
        $modulLain = Modul::published()->with($otherRelations)
            ->where('id_jenjang', $modul->id_jenjang)
            ->where('id_modul', '!=', $modul->id_modul)
            ->latest()
            ->take(8)
            ->get();

        $selectedVideo = $modul;

        return view('siswa.materi-video', compact('modul', 'selectedVideo', 'modulLain', 'progres'));
    }

    /**
     * Tandai bahwa siswa sudah selesai mempelajari materi (menonton video / membaca PDF)
     */
    public function tandaiMateriSelesai(Request $request, $id_modul)
    {
        $user = Auth::user();
        $modul = Modul::with('soalModul')->findOrFail($id_modul);
        if (!$this->studentCanAccessModule($user, $modul) || $modul->isDraft()) {
            abort(403, 'Modul ini tidak tersedia untuk jenjang atau tingkat kelas Anda.');
        }

        $progres = ProgresModulSiswa::firstOrCreate(
            ['id_user' => $user->id_user, 'id_modul' => $modul->id_modul]
        );

        $progres->materi_selesai = true;
        $progres->waktu_materi_selesai = $progres->waktu_materi_selesai ?? now();

        $hasQuiz = $modul->hasQuizModul();
        $wasTuntas = (bool) $progres->is_tuntas;

        // Modul tuntas jika tidak punya kuis, ATAU jika punya kuis dan kuisnya sudah lulus
        if (! $hasQuiz || ($hasQuiz && $progres->quiz_lulus)) {
            $progres->is_tuntas = true;
            $progres->waktu_tuntas = $progres->waktu_tuntas ?? now();

            if (! $wasTuntas) {
                $poin = (int) ($modul->poin_modul ?: 50);
                $progres->poin_didapat = $poin;
                $user->increment('total_poin', $poin);
            }
        }

        $progres->save();

        if (! $wasTuntas && $progres->is_tuntas) {
            LogAktivitas::catat($user, "Menyelesaikan modul {$modul->judul_modul}.");
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'is_tuntas' => $progres->is_tuntas,
                'poin_diberikan' => (! $wasTuntas && $progres->is_tuntas) ? $progres->poin_didapat : 0,
                'message' => 'Materi berhasil ditandai selesai dipelajari! 🎉',
            ]);
        }

        return back()->with('success', 'Materi berhasil ditandai selesai dipelajari! 🎉');
    }

    /**
     * Menilai pengerjaan kuis modul oleh siswa
     */
    public function submitKuisModul(Request $request, $id_modul)
    {
        $user = Auth::user();
        $modul = Modul::with('soalModul.pilihan')->findOrFail($id_modul);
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
            $bobot = (int) ($soal->poin ?: 10);
            $totalBobot += $bobot;

            $chosenId = $jawaban[$soal->id_soal] ?? null;
            if ($chosenId) {
                $pilihan = $soal->pilihan->firstWhere('id_pilihan', (int) $chosenId);
                if ($pilihan && $pilihan->is_benar) {
                    $benarCount++;
                    $bobotBenar += $bobot;
                }
            }
        }

        $skorPersen = $totalBobot > 0 ? (int) round(($bobotBenar / $totalBobot) * 100) : 0;
        $kkm = (int) ($modul->kkm_quiz ?: 70);
        $isLulus = $skorPersen >= $kkm;

        $progres = ProgresModulSiswa::firstOrCreate(
            ['id_user' => $user->id_user, 'id_modul' => $modul->id_modul]
        );

        $progres->quiz_selesai = true;
        $progres->quiz_lulus = $isLulus;
        $progres->nilai_quiz = max((int) $progres->nilai_quiz, $skorPersen);
        $progres->waktu_quiz_selesai = now();

        $wasTuntas = (bool) $progres->is_tuntas;

        // Modul tuntas HANYA JIKA materi sudah selesai dipelajari DAN kuis lulus KKM!
        if ($progres->materi_selesai && $isLulus) {
            $progres->is_tuntas = true;
            $progres->waktu_tuntas = $progres->waktu_tuntas ?? now();

            if (! $wasTuntas) {
                $poin = (int) ($modul->poin_modul ?: 50);
                $progres->poin_didapat = $poin;
                $user->increment('total_poin', $poin);
            }
        }

        $progres->save();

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
                'is_lulus' => $isLulus,
                'is_tuntas' => $progres->is_tuntas,
                'materi_selesai' => $progres->materi_selesai,
                'poin_diberikan' => (! $wasTuntas && $progres->is_tuntas) ? $progres->poin_didapat : 0,
            ]);
        }

        if ($progres->is_tuntas && ! $wasTuntas) {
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

    public function latihanSoalModul($id_modul)
    {
        $modul = Modul::with(['tipeModul', 'jenjang'])->findOrFail($id_modul);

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

        // Tanpa kuis terkait dan tanpa jenjang, tidak ada yang bisa ditampilkan.
        // (Grup where kosong akan diabaikan Eloquent dan menampilkan SEMUA kuis.)
        if (! $modul->id_quiz && ! $modul->id_jenjang) {
            $quizzes = collect();

            return view('siswa.latihan-soal-modul', compact('modul', 'quizzes'));
        }

        $quizzes = Quiz::published()
            ->belumKadaluarsa()
            ->where(function ($q) use ($modul) {
                $q->when($modul->id_quiz, fn ($qq) => $qq->where('id_quiz', $modul->id_quiz))
                    ->when($modul->id_jenjang, fn ($qq) => $qq->orWhere('id_jenjang', $modul->id_jenjang));
            })
            // Siswa hanya melihat kuis untuk jenjangnya sendiri.
            ->where(function ($query) use ($modul) {
                if ($modul->id_quiz) {
                    $query->where('id_quiz', $modul->id_quiz);
                }
                $query->orWhere(function ($sub) use ($modul) {
                    $sub->where('id_jenjang', $modul->id_jenjang);
                    if ($modul->id_tingkat_kelas === null) {
                        $sub->whereNull('id_tingkat_kelas');
                    } else {
                        $sub->where('id_tingkat_kelas', $modul->id_tingkat_kelas);
                    }
                });
            })
            ->when($user, fn ($q) => $this->filterQueryForStudentAcademicScope($q, $user))
            ->with([
                'tipeQuiz',
                'tingkatQuiz',
                'jenjang',
                'tingkatKelas',
                'hasil' => fn ($q) => $user ? $q->where('id_user', $user->id_user) : $q,
            ])
            ->withCount('soal')
            ->latest()
            ->get();

        return view('siswa.latihan-soal-modul', compact('modul', 'quizzes'));
    }

    public function latihanSoal(Request $request)
    {
        $user = Auth::user();

        $query = Quiz::published()->belumKadaluarsa()->with(['tipeQuiz', 'tingkatQuiz', 'jenjang', 'tingkatKelas']);

        if ($user) {
            $this->filterQueryForStudentAcademicScope($query, $user);
        }

        $quizzes = $query->latest()->get();

        return view('siswa.latihan-soal', compact('quizzes'));
    }

    public function quiz(Request $request)
    {
        $filters = $request->validate([
            'tingkat' => ['nullable', 'integer', 'exists:tingkatquiz,id_tingkatquiz'],
            'mapel' => ['nullable', 'integer', 'exists:mapel,id_mapel'],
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
            'hasil' => fn ($q) => $user ? $q->where('id_user', $user->id_user) : $q,
        ];
        if (Schema::hasTable('mapel')) {
            $relations[] = 'mapel';
        }

        $query = Quiz::published()->belumKadaluarsa()->bukanDungeon()->with($relations);

        $this->filterQueryForStudentAcademicScope($query, $user);

        // Filter Status Kuis persis seperti mobile ('Semua', 'Belum Dikerjakan', 'Lulus', 'Belum Lulus')
        $selectedStatus = $request->query('status', 'Semua');
        $statusLower = strtolower(trim($selectedStatus));

        if ($statusLower === 'belum dikerjakan' || $statusLower === 'belum_dikerjakan') {
            $query->whereDoesntHave('hasil', function ($q) use ($user) {
                if ($user) {
                    $q->where('id_user', $user->id_user);
                }
            });
        } elseif ($statusLower === 'lulus') {
            $query->whereHas('hasil', function ($q) use ($user) {
                if ($user) {
                    $q->where('id_user', $user->id_user);
                }
                $q->where('is_lulus', true);
            });
        } elseif ($statusLower === 'belum lulus' || $statusLower === 'belum_lulus') {
            $query->whereHas('hasil', function ($q) use ($user) {
                if ($user) {
                    $q->where('id_user', $user->id_user);
                }
            })->whereDoesntHave('hasil', function ($q) use ($user) {
                if ($user) {
                    $q->where('id_user', $user->id_user);
                }
                $q->where('is_lulus', true);
            });
        }

        if (Schema::hasColumn('quiz', 'id_mapel') && ! empty($filters['mapel'])) {
            $query->where('id_mapel', $filters['mapel']);
        }

        if (! empty($filters['tingkat'])) {
            $query->where('id_tingkatquiz', $filters['tingkat']);
        }

        if ($search = $request->query('q')) {
            $query->where(function ($q) use ($search) {
                $q->where('judul', 'like', "%{$search}%")
                    ->orWhere('deskripsi', 'like', "%{$search}%");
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
            $quiz->setAttribute(
                'punya_attempt_aktif',
                $this->punyaAttemptAktif($quiz)
            );
        });
        $tingkatQuizList = TingkatQuiz::orderBy('id_tingkatquiz')->get();
        $mapelList = Schema::hasTable('mapel')
            ? Mapel::forJenjang($user->id_jenjang ?? null)->orderBy('nama_mapel')->get()
            : collect();

        return view('siswa.quiz', compact('quizzes', 'tingkatQuizList', 'mapelList', 'user', 'selectedStatus'));
    }

    /* ---------------------------------------------------------------------
     |  PENGERJAAN QUIZ
     * ------------------------------------------------------------------- */

    public function detailQuiz($id_quiz)
    {
        $quiz = $this->muatQuiz($id_quiz);

        if ($tolak = $this->tolakJikaBukanJenjangnya($quiz, 'siswa.quiz')) {
            return $tolak;
        }

        $user = Auth::user();
        $hasilSiswa = $user ? HasilQuizModul::where('id_user', $user->id_user)
            ->where('id_quiz', $quiz->id_quiz)
            ->where('is_lulus', true)
            ->where('poin_didapat', '>', 0)
            ->orderByDesc('poin_didapat')
            ->first() : null;

        $totalPoin = $quiz->soal->sum('poin');
        $totalSoal = $quiz->soal->count();

        return view('siswa.quiz-detail', compact('quiz', 'totalPoin', 'totalSoal', 'hasilSiswa'));
    }

    public function mulaiQuiz(Request $request, $id_quiz)
    {
        $quiz = $this->muatQuiz($id_quiz);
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
            return redirect()->route('siswa.quiz.detail', $quiz->id_quiz)->withErrors([
                'quiz' => 'Mode Ujian hanya dapat dikerjakan 1 kali. Anda sudah menyelesaikan ujian ini.',
            ]);
        }

        if ($quiz->soal->isEmpty()) {
            return redirect()->route('siswa.quiz')->withErrors([
                'quiz' => 'Kuis ini belum memiliki soal.',
            ]);
        }

        // Jika kuis memerlukan token (Mode Ujian)
        if ($quiz->perluToken()) {
            $rateKey = 'quiz-token:'.($user?->id_user ?? $request->ip()).':'.$quiz->id_quiz;
            if (RateLimiter::tooManyAttempts($rateKey, 5)) {
                $seconds = RateLimiter::availableIn($rateKey);

                return redirect()->back()->withInput()->withErrors([
                    'token' => "Terlalu banyak percobaan token salah. Coba lagi dalam {$seconds} detik.",
                    'id_quiz' => $quiz->id_quiz,
                ]);
            }

            $tokenInput = trim((string) $request->input('token', ''));

            if ($tokenInput === '') {
                return redirect()->back()->withInput()->withErrors([
                    'token' => 'Token kuis wajib diisi untuk memulai.',
                    'id_quiz' => $quiz->id_quiz,
                ]);
            }

            if (strcasecmp($tokenInput, $quiz->token) !== 0) {
                RateLimiter::hit($rateKey, 300);

                return redirect()->back()->withInput()->withErrors([
                    'token' => 'Token kuis salah. Silakan tanyakan token kepada guru Anda.',
                    'id_quiz' => $quiz->id_quiz,
                ]);
            }

            RateLimiter::clear($rateKey);
            session(["quiz_token_verified_{$quiz->id_quiz}" => true]);
        }

        return redirect()->route('siswa.quiz.kerjakan', $quiz->id_quiz);
    }

    public function kerjakanLatihan($id_quiz)
    {
        return $this->tampilkanQuiz($this->muatQuiz($id_quiz), 'siswa.latihan-soal');
    }

    public function kerjakanQuiz($id_quiz)
    {
        return $this->tampilkanQuiz($this->muatQuiz($id_quiz), 'siswa.quiz');
    }

    public function previewQuiz($id_quiz)
    {
        // Preview untuk admin/guru: tanpa timer server dan tanpa penyimpanan hasil.
        return view('siswa.mengerjakan-quiz', [
            'quiz' => $this->muatQuiz($id_quiz),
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

        // Jika kuis memerlukan token dan siswa belum verifikasi token serta belum ada attempt berjalan
        if ($quiz->perluToken() && ! $this->punyaAttemptAktif($quiz)) {
            if (! session("quiz_token_verified_{$quiz->id_quiz}")) {
                return redirect()->route('siswa.quiz.detail', $quiz->id_quiz)->withErrors([
                    'token' => 'Kuis ini memerlukan token. Silakan masukkan token kuis.',
                ]);
            }
        }

        // Kadaluarsa = batas untuk MEMULAI. Percobaan yang sudah berjalan
        // sebelum kadaluarsa boleh dilanjutkan sampai selesai.
        if ($quiz->sudahKadaluarsa() && ! $this->punyaAttemptAktif($quiz)) {
            return redirect()->route($routeDaftar)->withErrors([
                'quiz' => 'Waktu kuis sudah berakhir.',
            ]);
        }

        if (! $quiz->bolehDikerjakanLagiOleh($user) && ! $this->punyaAttemptAktif($quiz)) {
            return redirect()->route('siswa.quiz.detail', $quiz->id_quiz)->withErrors([
                'quiz' => 'Mode Ujian hanya dapat dikerjakan 1 kali. Anda sudah menyelesaikan ujian ini.',
            ]);
        }

        if ($quiz->soal->isEmpty()) {
            return redirect()->route($routeDaftar)->withErrors([
                'quiz' => 'Kuis ini belum memiliki soal.',
            ]);
        }

        $quiz->setRelation('soal', $quiz->getOrderedSoalForUser($user?->id_user));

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

    public function submitQuiz(Request $request, $id_quiz)
    {
        $request->validate([
            'jawaban' => ['nullable', 'array'],
            'jawaban.*' => ['nullable', 'string', 'max:500'],
        ]);

        $quiz = $this->muatQuiz($id_quiz);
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

        $quiz->setRelation('soal', $quiz->getOrderedSoalForUser($user?->id_user));

        // Kunci session yang harus dibersihkan setelah kuis selesai.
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

            // Jawaban yang datang terlambat dianggap tidak menjawab.
            $attempt['answers'][$activeQuestion->id_soal] =
                $elapsedSeconds <= $durasi + self::WAYGROUND_GRACE_DETIK
                ? ($jawabanSiswa[$activeQuestion->id_soal] ?? null)
                : null;

            $nextQuestionIndex = $activeQuestionIndex + 1;

            if ($nextQuestionIndex < $quiz->soal->count()) {
                $attempt['active_question_index'] = $nextQuestionIndex;
                $attempt['question_started_at'] = now()->timestamp;
                session([$kunciAttempt => $attempt]);

                return redirect()->route('siswa.quiz.kerjakan', $quiz->id_quiz);
            }

            // Soal terakhir sudah dijawab: nilai semua jawaban yang terkumpul.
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

            // Ada toleransi supaya auto-submit saat waktu habis tidak ditolak
            // hanya karena latensi jaringan.
            if ($elapsedSeconds > ($quiz->durasi_total_menit * 60) + self::BIASA_GRACE_DETIK) {
                session()->forget($kunciAttempt);

                return redirect()->route('siswa.quiz')->withErrors([
                    'quiz' => 'Waktu pengerjaan kuis sudah habis.',
                ]);
            }
        }

        // Pada mode biasa (tipe normal), jika bukan auto-submit karena waktu habis,
        // seluruh soal wajib dijawab sebelum dapat mengumpulkan kuis.
        if ($quiz->mode_pengerjaan === 'biasa' && ! $request->boolean('is_timeout')) {
            $nomorBelumDijawab = [];
            foreach ($quiz->soal->values() as $idx => $s) {
                $jawab = $jawabanSiswa[$s->id_soal] ?? null;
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

        // ---- Penilaian ----
        [$benar, $totalPoinQuiz, $poinDidapat] = $this->hitungSkor($quiz, $jawabanSiswa);

        $totalSoal = $quiz->soal->count();
        $isLulus = $totalSoal > 0 && ($benar / $totalSoal) >= self::RASIO_LULUS;

        // Simpan rank lama sebelum poin masuk untuk deteksi level-up
        $oldRankInfo = $user->rank_tier;
        $oldRankName = $oldRankInfo['current_rank'] ?? 'Pemula';

        // ---- Simpan hasil + beri poin secara atomik ----
        // Baris user dikunci supaya dua submit bersamaan tidak memberi poin ganda.
        [$hasil, $poinDiberikan] = DB::transaction(function () use ($user, $quiz, $totalPoinQuiz, $poinDidapat, $isLulus) {
            User::whereKey($user->id_user)->lockForUpdate()->firstOrFail();

            // Poin hanya diberikan SEKALI: pada kelulusan pertama.
            // Percobaan gagal sebelumnya tidak menghalangi.
            $sudahLulusSebelumnya = HasilQuizModul::where('id_user', $user->id_user)
                ->where('id_quiz', $quiz->id_quiz)
                ->where('is_lulus', true)
                ->exists();

            $poinDiberikan = ($isLulus && ! $sudahLulusSebelumnya) ? $poinDidapat : 0;

            $hasil = HasilQuizModul::create([
                'id_user' => $user->id_user,
                'id_quiz' => $quiz->id_quiz,
                'total_poin' => $totalPoinQuiz,
                'poin_didapat' => $poinDidapat,
                'is_lulus' => $isLulus,
                'waktu_dapat' => now(),
            ]);
            $nilaiPersen = $totalPoinQuiz > 0
                ? (int) round(($poinDidapat / $totalPoinQuiz) * 100)
                : 0;
            LogAktivitas::catat(
                $user,
                "Menyelesaikan kuis {$quiz->judul} dengan nilai {$nilaiPersen} (".($isLulus ? 'lulus' : 'belum lulus').').'
            );

            if ($poinDiberikan > 0) {
                User::whereKey($user->id_user)->increment('total_poin', $poinDiberikan);
            }

            return [$hasil, $poinDiberikan];
        });

        if ($poinDiberikan > 0) {
            $freshUser = $user->fresh();
            Achievement::syncForUser($freshUser);

            $newRankInfo = $freshUser->refreshRankTier();
            $newRankName = $newRankInfo['current_rank'] ?? 'Pemula';

            // Jika naik pangkat baru, simpan ke flash session agar modal animasi muncul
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

        // Percobaan selesai: bersihkan kedua jenis attempt dan status token.
        session()->forget([
            $this->attemptSessionKey($quiz),
            $this->waygroundAttemptSessionKey($quiz),
            "quiz_token_verified_{$quiz->id_quiz}",
        ]);

        return redirect()->route('siswa.quiz')->with('quiz_result', [
            'id_hasil' => $hasil->id_hasil,
            'id_quiz' => $quiz->id_quiz,
            'poin_didapat' => $poinDidapat,     // skor percobaan ini
            'poin_diberikan' => $poinDiberikan, // poin yang benar-benar masuk ke akun
            'benar' => $benar,
            'total_soal' => $totalSoal,
            'is_lulus' => $isLulus,
        ]);
    }

    public function hasilQuiz($id_quiz, $id_hasil)
    {
        $quiz = Quiz::where('id_quiz', $id_quiz)->orWhere('kode_quiz', $id_quiz)->firstOrFail();

        $hasil = HasilQuizModul::where('id_hasil', $id_hasil)
            ->where('id_quiz', $quiz->id_quiz)
            ->where('id_user', Auth::id())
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

    // Memuat quiz dengan urutan soal dan pilihan yang deterministik.
    // Wayground bergantung pada indeks soal, jadi urutannya tidak boleh berubah.
    private function muatQuiz($identifier): Quiz
    {
        return Quiz::bukanDungeon()->with([
            'soal' => fn ($q) => $q->orderBy('id_soal'),
            'soal.jenisSoal',
            'soal.pilihanSoal' => fn ($q) => $q->orderBy('label'),
        ])->where(function ($q) use ($identifier) {
            if (is_numeric($identifier)) {
                $q->where('id_quiz', $identifier)->orWhere('kode_quiz', $identifier);
            } else {
                $q->where('kode_quiz', $identifier);
            }
        })->firstOrFail();
    }

    // Kuis tanpa jenjang/tingkat kelas tetap tersedia sebagai konten umum legacy.
    private function tolakJikaBukanJenjangnya(Quiz $quiz, string $routeDaftar)
    {
        if ($quiz->isDraft()) {
            return redirect()->route($routeDaftar)->withErrors([
                'quiz' => 'Kuis masih dalam bentuk draf dan belum dipublikasikan.',
            ]);
        }

        $user = Auth::user();

        if ($user && (
            ($quiz->id_jenjang !== null && (int) $quiz->id_jenjang !== (int) $user->id_jenjang)
            || ($quiz->id_tingkat_kelas !== null && (int) $quiz->id_tingkat_kelas !== (int) $user->id_tingkat_kelas)
        )) {
            return redirect()->route($routeDaftar)->withErrors([
                'quiz' => 'Kuis ini tidak tersedia untuk jenjang atau tingkat kelas Anda.',
            ]);
        }

        return null;
    }

    private function studentCanAccessModule(User $student, Modul $module): bool
    {
        return ($module->id_jenjang === null || (int) $module->id_jenjang === (int) $student->id_jenjang)
            && ($module->id_tingkat_kelas === null || (int) $module->id_tingkat_kelas === (int) $student->id_tingkat_kelas);
    }

    private function filterQueryForStudentAcademicScope($query, User $student): void
    {
        $query->where(function ($scope) use ($student) {
            if ($student->id_jenjang) {
                $scope->whereNull('id_jenjang')->orWhere('id_jenjang', $student->id_jenjang);
            } else {
                $scope->whereNull('id_jenjang');
            }
        })->where(function ($scope) use ($student) {
            $scope->whereNull('id_tingkat_kelas');
            if ($student->id_tingkat_kelas) {
                $scope->orWhere('id_tingkat_kelas', $student->id_tingkat_kelas);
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
     * Menilai jawaban. Satu sumber kebenaran per jenis soal:
     *  - punya pilihan (pilihan ganda / benar-salah) -> hanya is_correct
     *  - tanpa pilihan (isian singkat)               -> hanya jawaban_benar
     *
     * @return array{0:int,1:int,2:int} [jumlah benar, total poin kuis, poin didapat]
     */
    private function hitungSkor(Quiz $quiz, array $jawabanSiswa): array
    {
        $benar = 0;
        $totalPoinQuiz = 0;
        $poinDidapat = 0;

        foreach ($quiz->soal as $soal) {
            $poinSoal = (int) ($soal->poin ?? 10);
            $totalPoinQuiz += $poinSoal;

            if (! isset($jawabanSiswa[$soal->id_soal])) {
                continue;
            }

            $jawab = $jawabanSiswa[$soal->id_soal];
            $jawab = is_scalar($jawab) ? mb_strtolower(trim((string) $jawab)) : '';

            if ($jawab === '') {
                continue;
            }

            if ($soal->pilihanSoal->isNotEmpty()) {
                // Soal bermasalah (0 atau >1 kunci) tidak bisa dijawab benar,
                // daripada memberi dua jawaban benar sekaligus.
                $kunciBenar = $soal->pilihanSoal->where('is_correct', true);

                $isCorrect = $kunciBenar->count() === 1
                    && mb_strtolower(trim($kunciBenar->first()->label)) === $jawab;
            } else {
                $kunci = mb_strtolower(trim((string) $soal->jawaban_benar));

                // Kunci kosong tidak boleh dianggap cocok dengan jawaban apa pun.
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
        return 'quiz_attempt.'.Auth::id().'.'.$quiz->id_quiz;
    }

    private function waygroundAttemptSessionKey(Quiz $quiz): string
    {
        return 'wayground_attempt.'.Auth::id().'.'.$quiz->id_quiz;
    }

    /* ---------------------------------------------------------------------
     |  ADMIN: DATA SISWA
     * ------------------------------------------------------------------- */

    public function dataSiswa(Request $request)
    {
        $query = $this->filteredStudentsQuery($request)
            ->with(['jenjang', 'tipeUser', 'tingkatKelas']);

        $siswas = $query->latest()->paginate(10)->withQueryString();
        $filteredStudentCount = (clone $query)->count();
        $monitoringSiswa = collect();

        if ($siswas->isNotEmpty()) {
            $siswaIds = $siswas->getCollection()->pluck('id_user');
            $progres = Schema::hasTable('progres_modul_siswa')
                ? ProgresModulSiswa::query()
                    ->whereIn('id_user', $siswaIds)
                    ->select('id_user')
                    ->selectRaw('COUNT(*) as progres_count')
                    ->selectRaw('SUM(CASE WHEN is_tuntas = 1 THEN 1 ELSE 0 END) as modul_tuntas')
                    ->selectRaw('MAX(updated_at) as aktivitas_progres_terakhir')
                    ->groupBy('id_user')
                    ->get()
                    ->keyBy('id_user')
                : collect();
            $hasilKuis = Schema::hasTable('hasilquizmodul')
                ? HasilQuizModul::query()
                    ->whereIn('id_user', $siswaIds)
                    ->select('id_user')
                    ->selectRaw('COUNT(*) as jumlah_kuis')
                    ->selectRaw('AVG(CASE WHEN total_poin > 0 THEN poin_didapat * 100.0 / total_poin END) as rata_nilai')
                    ->selectRaw('MAX(waktu_dapat) as aktivitas_kuis_terakhir')
                    ->groupBy('id_user')
                    ->get()
                    ->keyBy('id_user')
                : collect();
            $presensiSiswa = Schema::hasTable('presensi_siswa')
                ? PresensiSiswa::query()
                    ->whereIn('id_siswa', $siswaIds)
                    ->where('status', 'hadir')
                    ->select('id_siswa')
                    ->selectRaw('COUNT(*) as jumlah_hadir')
                    ->selectRaw('MAX(waktu_scan) as presensi_terakhir')
                    ->groupBy('id_siswa')
                    ->get()
                    ->keyBy('id_siswa')
                : collect();
            $modulPerJenjang = Schema::hasTable('modul')
                ? Modul::published()
                    ->select('id_jenjang')
                    ->selectRaw('COUNT(*) as jumlah')
                    ->groupBy('id_jenjang')
                    ->pluck('jumlah', 'id_jenjang')
                : collect();
            $jumlahSemuaModul = Schema::hasTable('modul') ? (int) Modul::published()->count() : 0;

            foreach ($siswas as $siswa) {
                $progresSiswa = $progres->get($siswa->id_user);
                $hasilSiswa = $hasilKuis->get($siswa->id_user);
                $presensi = $presensiSiswa->get($siswa->id_user);
                $jumlahModul = $siswa->id_jenjang
                    ? (int) ($modulPerJenjang->get($siswa->id_jenjang) ?? 0)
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

                $monitoringSiswa->put($siswa->id_user, [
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

        // Statistik memakai data asli (tidak lagi ditimpa angka default).
        $totalSiswa = User::where('id_tipeuser', 3)->count();

        $totalAktif = User::where('id_tipeuser', 3)
            ->where(function ($q) {
                $q->where('status_akun', 'Aktif')->orWhereNull('status_akun');
            })
            ->count();

        $totalNonaktif = User::where('id_tipeuser', 3)
            ->where('status_akun', 'Nonaktif')
            ->count();

        // Status di luar Aktif/Nonaktif (bukan null) dianggap perlu ditinjau.
        $totalPerluDitinjau = User::where('id_tipeuser', 3)
            ->whereNotNull('status_akun')
            ->whereNotIn('status_akun', ['Aktif', 'Nonaktif'])
            ->count();

        // Opsi dropdown/chip filter kelas/jenjang.
        $listKelas = ['SD', 'SMP', 'SMA', 'Umum'];
        $jenjangs = Jenjang::orderBy('nama_tipe')->get();
        $tingkatKelasList = Schema::hasTable('tingkat_kelas')
            ? TingkatKelas::where('aktif', true)->orderBy('urutan')->get()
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
        $query = User::where('id_tipeuser', 3);

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $hasNisn = Schema::hasColumn('user', 'nisn');
            $hasKelas = Schema::hasColumn('user', 'kelas');

            $query->where(function ($q) use ($search, $hasNisn, $hasKelas) {
                $q->where('nama', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%');

                if ($hasNisn) {
                    $q->orWhere('nisn', 'like', '%'.$search.'%');
                }

                if ($hasKelas) {
                    $q->orWhere('kelas', 'like', '%'.$search.'%');
                }
            });
        }

        if ($request->filled('kelas')) {
            $kelas = trim((string) $request->input('kelas'));

            if (strcasecmp($kelas, 'Umum') === 0) {
                $query->where(function ($q) {
                    $q->whereNull('id_jenjang')
                        ->orWhereHas('jenjang', function ($j) {
                            $j->whereRaw('LOWER(nama_tipe) = ?', ['umum']);
                        });
                });
            } else {
                $query->whereHas('jenjang', function ($q) use ($kelas) {
                    $q->where('nama_tipe', $kelas);
                });
            }
        }

        if ($request->filled('status')) {
            $status = $request->input('status');

            $query->where(function ($q) use ($status) {
                $q->where('status_akun', $status);

                if ($status === 'Aktif') {
                    $q->orWhereNull('status_akun');
                }
            });
        }

        return $query;
    }

    public function updateStudentJenjangMassal(Request $request)
    {
        $data = $request->validate([
            'id_jenjang' => ['required', 'integer', 'exists:jenjang,id_jenjang'],
            'id_tingkat_kelas' => [
                'required',
                'integer',
                Rule::exists('tingkat_kelas', 'id_tingkat')->where(
                    fn ($query) => $query
                        ->where('id_jenjang', $request->input('id_jenjang'))
                        ->where('aktif', true)
                ),
            ],
            'all_filtered' => ['required', 'boolean'],
            'student_ids' => ['nullable', 'array', 'max:5000'],
            'student_ids.*' => ['integer', 'distinct', 'exists:user,id_user'],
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
            : User::where('id_tipeuser', 3)->whereIn('id_user', $data['student_ids']);

        $updatedCount = DB::transaction(function () use ($query, $data) {
            return $query
                ->where(function ($q) use ($data) {
                    $q->whereNull('id_jenjang')
                        ->orWhere('id_jenjang', '!=', $data['id_jenjang'])
                        ->orWhereNull('id_tingkat_kelas')
                        ->orWhere('id_tingkat_kelas', '!=', $data['id_tingkat_kelas']);
                })
                ->update([
                    'id_jenjang' => $data['id_jenjang'],
                    'id_tingkat_kelas' => $data['id_tingkat_kelas'],
                ]);
        });

        $jenjang = Jenjang::findOrFail($data['id_jenjang']);
        $tingkatKelas = TingkatKelas::findOrFail($data['id_tingkat_kelas']);
        if ($updatedCount > 0) {
            LogAktivitas::catat(
                Auth::user(),
                "Mengubah kelas {$updatedCount} siswa menjadi {$jenjang->nama_tipe} {$tingkatKelas->nama}."
            );
        }

        return redirect()
            ->route('admin.daftar_siswa', $request->only(['search', 'kelas', 'status', 'page']))
            ->with('success', "Kelas {$jenjang->nama_tipe} {$tingkatKelas->nama} berhasil diterapkan pada {$updatedCount} siswa.");
    }

    /**
     * Tampilan profil detail siswa untuk admin.
     *
     * @suppress PHP6613, PHP0448
     *
     * @param  int|string  $id
     * @return View
     */
    public function adminLihatProfilSiswa($id)
    {
        /** @var User $siswa */
        $siswa = User::where('id_tipeuser', 3)
            ->with(['jenjang', 'tipeUser'])
            ->findOrFail($id);

        // Sinkronkan capaian penghargaan siswa sesuai poin yang diperoleh
        if (class_exists(Achievement::class)) {
            Achievement::syncForUser($siswa);
        }

        $idJenjang = $siswa->id_jenjang;
        $totalPoin = (int) $siswa->total_poin;

        // Leaderboard rank pada jenjang yang sama
        $peringkat = User::where('id_tipeuser', 3)
            ->when($idJenjang, fn ($q) => $q->where('id_jenjang', $idJenjang))
            ->where('total_poin', '>', $totalPoin)
            ->count() + 1;

        $totalSiswaJenjang = User::where('id_tipeuser', 3)
            ->when($idJenjang, fn ($q) => $q->where('id_jenjang', $idJenjang))
            ->count();

        // Modul statistics
        $totalModulJenjang = Modul::published()
            ->when($idJenjang, fn ($q) => $q->where('id_jenjang', $idJenjang))
            ->count();

        // Statistik kuis, modul, dan grafik aktivitas siswa
        $stats = $this->hitungStatistikProfilSiswa($siswa, $totalModulJenjang);

        // Pencapaian / Achievements
        $achievementsUnlocked = PencapaianUser::with('achievement')
            ->where('id_user', $siswa->id_user)
            ->orderByDesc('waktu_pencapaian')
            ->get();

        $allAchievements = Achievement::where('is_active', true)
            ->orderBy('minimal_poin_achivement')
            ->get();

        // Orang tua terhubung
        $orangtuaList = OrangtuaSiswa::with('orangtua')
            ->where('id_siswa', $siswa->id_user)
            ->get();

        // Semua jenjang
        $jenjangs = Jenjang::orderBy('nama_tipe')->get();
        $tingkats = Schema::hasTable('tingkat_kelas') ? TingkatKelas::where('aktif', true)->orderBy('urutan')->get() : collect();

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
     * @suppress PHP6613, PHP0448
     *
     * @return array<string, mixed>
     */
    private function hitungStatistikProfilSiswa(User $siswa, int $totalModulJenjang): array
    {
        $quizResults = HasilQuizModul::query()
            ->where('id_user', $siswa->id_user)
            ->with('quiz')
            ->orderByDesc('waktu_dapat')
            ->get();

        $totalPercobaan = $quizResults->count();
        $kuisLulus = $quizResults->where('is_lulus', true)->count();
        $kuisGagal = $totalPercobaan - $kuisLulus;
        $uniqueQuizLulus = $quizResults->where('is_lulus', true)->pluck('id_quiz')->unique()->count();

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

        // Modul selesai berdasarkan kuis modul yang lulus
        $quizLulusIds = $quizResults->where('is_lulus', true)->pluck('id_quiz')->unique();
        $modulSelesai = $quizLulusIds->isNotEmpty()
            ? Modul::whereIn('id_quiz', $quizLulusIds)->distinct()->count('id_modul')
            : 0;

        $progresModulPersen = $totalModulJenjang > 0
            ? min(100, (int) round(($modulSelesai / $totalModulJenjang) * 100))
            : 0;

        // Data untuk Grafik Tren Nilai (Urut dari waktu terlama ke terbaru)
        $chartDataTrendList = [];
        $sortedQuizResults = $quizResults->sortBy('waktu_dapat')->values();
        foreach ($sortedQuizResults as $hasil) {
            $nilai = (float) $hasil->total_poin > 0
                ? round(($hasil->poin_didapat / $hasil->total_poin) * 100, 1)
                : 0.0;

            $chartDataTrendList[] = [
                'judul' => $hasil->quiz?->judul ?? ('Kuis #'.$hasil->id_quiz),
                'tanggal' => $hasil->waktu_dapat ? Carbon::parse($hasil->waktu_dapat)->format('d M H:i') : '-',
                'nilai' => $nilai,
                'poin' => (int) $hasil->poin_didapat,
                'total_poin' => (int) $hasil->total_poin,
                'is_lulus' => (bool) $hasil->is_lulus,
            ];
        }

        // Data untuk Grafik Aktivitas Harian
        $aktivitasPerTanggal = [];
        foreach ($quizResults as $hasil) {
            $dateKey = $hasil->waktu_dapat ? Carbon::parse($hasil->waktu_dapat)->toDateString() : 'Lainnya';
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
        $siswa = User::where('id_tipeuser', 3)->find($id);

        if (! $siswa) {
            return response()->json([
                'success' => false,
                'message' => 'Siswa tidak ditemukan.',
            ], 404);
        }

        $jenjangId = $request->has('id_jenjang')
            ? $request->input('id_jenjang')
            : $siswa->id_jenjang;

        try {
            $data = $request->validate([
                'nama' => ['required', 'string', 'max:255'],
                'id_jenjang' => ['nullable', 'integer', 'exists:jenjang,id_jenjang'],
                'id_tingkat_kelas' => [
                    'nullable',
                    'integer',
                    Rule::exists('tingkat_kelas', 'id_tingkat')
                        ->where(fn ($query) => $query->where('id_jenjang', $jenjangId)),
                ],
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->validator->errors()->first(),
            ], 422);
        }

        try {
            $jenjangBerubah = array_key_exists('id_jenjang', $data)
                && (int) $siswa->id_jenjang !== (int) ($data['id_jenjang'] ?? 0);
            $siswa->nama = $data['nama'];
            if (array_key_exists('id_jenjang', $data)) {
                $siswa->id_jenjang = $data['id_jenjang'] ?: null;
            }
            if (array_key_exists('id_tingkat_kelas', $data)) {
                $siswa->id_tingkat_kelas = $data['id_tingkat_kelas'] ?: null;
            } elseif ($jenjangBerubah) {
                $siswa->id_tingkat_kelas = null;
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
                'nama' => $siswa->nama,
                'id_jenjang' => $siswa->id_jenjang,
                'jenjang' => $siswa->jenjang->nama_tipe ?? $siswa->kelas ?? '-',
                'id_tingkat_kelas' => $siswa->id_tingkat_kelas,
                'tingkat_kelas' => $siswa->tingkatKelas->nama ?? null,
            ],
        ]);
    }

    public function updateStudentJenjang(Request $request, $id)
    {
        $siswa = User::where('id_tipeuser', 3)->find($id);

        if (! $siswa) {
            if (! $request->wantsJson() && ! $request->ajax()) {
                return back()->with('error', 'Siswa tidak ditemukan.');
            }

            return response()->json([
                'success' => false,
                'message' => 'Siswa tidak ditemukan.',
            ], 404);
        }

        $jenjangId = $request->has('id_jenjang')
            ? $request->input('id_jenjang')
            : $siswa->id_jenjang;

        try {
            $data = $request->validate([
                'id_jenjang' => ['nullable', 'integer', 'exists:jenjang,id_jenjang'],
                'id_tingkat_kelas' => [
                    'nullable',
                    'integer',
                    Rule::exists('tingkat_kelas', 'id_tingkat')
                        ->where(fn ($query) => $query->where('id_jenjang', $jenjangId)),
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
            $jenjangBerubah = array_key_exists('id_jenjang', $data)
                && (int) $siswa->id_jenjang !== (int) ($data['id_jenjang'] ?? 0);
            if (array_key_exists('id_jenjang', $data)) {
                $siswa->id_jenjang = $data['id_jenjang'] ?: null;
            }
            if (array_key_exists('id_tingkat_kelas', $data)) {
                $siswa->id_tingkat_kelas = $data['id_tingkat_kelas'] ?: null;
            } elseif ($jenjangBerubah) {
                $siswa->id_tingkat_kelas = null;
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
            'jenjang' => $siswa->jenjang->nama_tipe ?? $siswa->kelas ?? '-',
            'id_tingkat_kelas' => $siswa->id_tingkat_kelas,
            'nama_tingkat_kelas' => $siswa->tingkatKelas->nama ?? null,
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

        // Hanya akun siswa yang boleh diubah lewat endpoint ini.
        $siswa = User::where('id_tipeuser', 3)->find($id);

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
                        "Mengubah status akun siswa {$siswa->nama} menjadi {$data['status']}."
                    );
                }
            });
        } catch (Throwable $e) {
            // Detail error dicatat di log, tidak dikirim ke browser.
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat menyimpan status. Silakan coba lagi.',
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'Status '.$siswa->nama.' berhasil diubah menjadi '.$siswa->status_akun,
        ]);
    }

    public function index()
    {
        return view('dashboard');
    }

    public function profile()
    {
        $user = auth()->user()->fresh()->load('jenjang');

        // Sinkronkan capaian penghargaan siswa sesuai poin yang diperoleh
        Achievement::syncForUser($user);

        $jenjangs = Jenjang::orderBy('nama_tipe')->get();
        $hasIsLulus = Schema::hasColumn('hasilquizmodul', 'is_lulus');
        $kuisLulusExpr = $hasIsLulus
            ? 'COUNT(DISTINCT CASE WHEN is_lulus = 1 THEN id_quiz END) as kuis_lulus'
            : 'COUNT(DISTINCT id_quiz) as kuis_lulus';

        $scoreSummary = HasilQuizModul::query()
            ->where('id_user', $user->id_user)
            ->selectRaw("COUNT(*) as total_percobaan, {$kuisLulusExpr}, COUNT(*) as jumlah_kuis, COALESCE(SUM(total_poin), 0) as total_poin_maks, COALESCE(SUM(poin_didapat), 0) as poin_didapat")
            ->first();

        $quizResults = HasilQuizModul::query()
            ->where('id_user', $user->id_user)
            ->with('quiz:id_quiz,judul')
            ->orderBy('waktu_dapat')
            ->orderBy('id_hasil')
            ->get(['id_hasil', 'id_quiz', 'waktu_dapat', 'total_poin', 'poin_didapat'])
            ->map(function ($hasil) {
                $hasil->nilai = (int) $hasil->total_poin > 0
                    ? round($hasil->poin_didapat / $hasil->total_poin * 100, 1)
                    : null;

                return $hasil;
            });
        $scoreTrend = $quizResults->groupBy(function ($hasil) {
            return Carbon::parse($hasil->waktu_dapat)->toDateString();
        })->map(function ($dailyResults, $date) {
            $tanggal = Carbon::parse($date);

            return [
                'tanggal' => $tanggal->translatedFormat('d M'),
                'detail' => $tanggal->translatedFormat('d M Y'),
                'jumlah_pengerjaan' => $dailyResults->count(),
            ];
        })->values();
        $achievements = PencapaianUser::with('achievement')
            ->where('id_user', $user->id_user)
            ->orderByDesc('waktu_pencapaian')
            ->take(6)
            ->get();

        $qrSvg = null;
        if (Schema::hasColumn('user', 'qr_token')) {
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

        $validated = $request->validate([
            'username' => [
                'required',
                'string',
                'max:50',
                Rule::unique('user', 'username')->ignore($user->id_user, 'id_user'),
            ],
            'nomor_hp' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s]+$/'],
            'kelas' => ['nullable', 'string', 'max:50'],
            'id_tingkat_kelas' => [
                'nullable',
                'integer',
                Rule::exists('tingkat_kelas', 'id_tingkat')
                    ->where(fn ($query) => $query->where('id_jenjang', $user->id_jenjang)),
            ],
            'asal_sekolah' => ['nullable', 'string', 'max:255'],
            'foto_profil' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            // 'nama', 'nisn', dan 'id_jenjang' sengaja dihapus dari validasi
            // karena bersifat readonly di view siswa dan tidak dikirim via form.
        ]);

        $oldPhoto = $user->foto_profil;

        // Isi atribut selain foto_profil
        $user->fill(collect($validated)->except('foto_profil')->all());

        // Handle upload foto profil jika ada berkas baru
        if ($request->hasFile('foto_profil')) {
            $user->foto_profil = $request->file('foto_profil')->store('profil-siswa', 'public');
        }

        $user->save();

        // Hapus foto profil lama jika ada foto baru yang berhasil diunggah
        if ($oldPhoto && $request->hasFile('foto_profil')) {
            Storage::disk('public')->delete($oldPhoto);
        }

        return redirect()->route('siswa.profil')->with('success', 'Profil berhasil diperbarui.');
    }

    public function updateHeroTheme(Request $request)
    {
        $validated = $request->validate([
            'hero_theme' => ['required', 'string', Rule::in(array_keys(User::HERO_THEMES))],
            'redirect_to' => ['nullable', 'string', Rule::in(['dashboard', 'profil'])],
        ]);

        $theme = $validated['hero_theme'];
        $user = $request->user();

        if (Schema::hasColumn('user', 'hero_theme')) {
            $user->hero_theme = $theme;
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
        $activeJenjangId = null;

        if ($rawJenjang !== null && $rawJenjang !== '' && $rawJenjang !== 'all' && $rawJenjang !== '0') {
            $activeJenjangId = (int) $rawJenjang;
        } elseif ($rawJenjang === null && $user && $user->id_jenjang) {
            $activeJenjangId = (int) $user->id_jenjang;
        }

        $query = User::where('id_tipeuser', 3)
            ->where(function ($q) {
                $q->whereNull('status_akun')->orWhere('status_akun', '!=', 'Nonaktif');
            })
            ->with('jenjang')
            ->orderByDesc('total_poin')
            ->orderBy('nama');

        if ($activeJenjangId !== null && $activeJenjangId > 0) {
            $query->where('id_jenjang', $activeJenjangId);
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
                'id_user' => $s->id_user,
                'nama' => $s->nama,
                'username' => $s->username,
                'jenjang' => $s->jenjang->nama_jenjang ?? $s->jenjang->nama_tipe ?? 'SD',
                'id_jenjang' => $s->id_jenjang,
                'total_poin' => $pts,
                'tier' => $s->rank_tier['current_rank'] ?? $tierResolver($pts),
                'tier_badge' => $s->rank_tier['current_badge_url'] ?? null,
                'foto_profil' => $s->foto_profil_url,
            ];
        });

        // Hitung peringkat user yang login
        $myRank = null;
        if ($user) {
            $myPoints = (int) ($user->total_poin ?? 0);
            $betterCount = User::where('id_tipeuser', 3)
                ->where(function ($q) {
                    $q->whereNull('status_akun')->orWhere('status_akun', '!=', 'Nonaktif');
                })
                ->when($activeJenjangId !== null && $activeJenjangId > 0, fn ($q) => $q->where('id_jenjang', $activeJenjangId))
                ->where('total_poin', '>', $myPoints)
                ->count();

            $myRank = [
                'rank' => $betterCount + 1,
                'id_user' => $user->id_user,
                'nama' => $user->nama,
                'username' => $user->username,
                'jenjang' => $user->jenjang->nama_jenjang ?? $user->jenjang->nama_tipe ?? 'SD',
                'id_jenjang' => $user->id_jenjang,
                'total_poin' => $myPoints,
                'tier' => $user->rank_tier['current_rank'] ?? $tierResolver($myPoints),
                'tier_badge' => $user->rank_tier['current_badge_url'] ?? null,
                'foto_profil' => $user->foto_profil_url,
            ];
        }

        $jenjangList = Schema::hasTable('jenjang')
            ? Jenjang::orderBy('id_jenjang')->get()
            : collect();

        return view('siswa.leaderboard', compact('leaderboard', 'myRank', 'activeJenjangId', 'jenjangList', 'user'));
    }

    // Export Data Siswa ke CSV / Excel (Native, Ringan & Tanpa Dependency)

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

            // UTF-8 BOM untuk kompatibilitas Excel
            fwrite($handle, "\xEF\xBB\xBF");

            // Meminta Excel menggunakan titik koma sebagai delimiter
            fwrite($handle, "sep=;\r\n");

            // Header kolom
            fputcsv($handle, $export->headings(), ';', '"', '');

            // Data siswa per 250 baris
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
