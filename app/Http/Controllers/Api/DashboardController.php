<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Achievement;
use App\Models\HasilQuizModul;
use App\Models\LogAktivitas;
use App\Models\MasterReferensi;
use App\Models\Modul;
use App\Models\OrangtuaSiswa;
use App\Models\PencapaianUser;
use App\Models\Presensi;
use App\Models\ProgresModulSiswa;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class DashboardController extends Controller
{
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

    private function resolvePhotoUrl(?string $foto): ?string
    {
        if (empty($foto)) {
            return null;
        }
        if (str_starts_with($foto, 'http://') || str_starts_with($foto, 'https://')) {
            return $foto;
        }

        return url('api/storage/' . ltrim($foto, '/'));
    }

    /**
     * Dashboard data khusus Siswa (Mobile)
     */
    public function studentDashboard(Request $request)
    {
        $user = $request->user();
        if ($user) {
            Achievement::syncForUser($user);
            $user->refresh()->load('jenjang');
        }

        $kodeJenjang = $user->kode_jenjang ?? null;

        $modulQuery = Modul::published();
        $quizQuery = Quiz::published()->belumKadaluarsa()->bukanDungeon();

        if ($kodeJenjang) {
            $modulQuery->where(function ($q) use ($kodeJenjang) {
                $q->whereNull('kode_jenjang')->orWhere('kode_jenjang', $kodeJenjang);
            });
            $quizQuery->where(function ($q) use ($kodeJenjang) {
                $q->whereNull('kode_jenjang')->orWhere('kode_jenjang', $kodeJenjang);
            });
        }

        $totalModul = $modulQuery->count();
        $totalQuiz = $quizQuery->count();

        $kuisLulus = HasilQuizModul::where('id_pengguna', $user->id_pengguna)
            ->where('status_lulus', true)
            ->distinct('kode_kuis')
            ->count('kode_kuis');

        $progressPercent = $totalQuiz > 0 ? round(($kuisLulus / $totalQuiz) * 100) : 0;

        $latestModuls = $modulQuery->with(['tipeModul', 'jenjang'])
            ->latest()
            ->take(6)
            ->get()
            ->map(function ($m) {
                return [
                    'kode_modul' => $m->kode_modul,
                    'judul_modul' => $m->judul_modul,
                    'deskripsi' => $m->berkas_materi,
                    'tipe' => $m->tipeModul->nama_referensi ?? 'Umum',
                    'jenjang' => $m->jenjang->nama_referensi ?? 'Semua',
                    'cover_url' => $m->foto_modul ? $this->resolvePhotoUrl($m->foto_modul) : null,
                ];
            });

        $riwayatKuis = HasilQuizModul::where('id_pengguna', $user->id_pengguna)
            ->with('quiz:kode_kuis,judul_kuis')
            ->orderByDesc('id_hasil')
            ->take(5)
            ->get()
            ->map(function ($h) {
                $nilai = $h->total_poin > 0 ? round(($h->poin_didapat / $h->total_poin) * 100) : 0;

                return [
                    'id_hasil' => $h->id_hasil,
                    'kode_kuis' => $h->kode_kuis,
                    'judul_kuis' => $h->quiz->judul_kuis ?? 'Kuis Pembelajaran',
                    'skor' => $nilai,
                    'poin_didapat' => (int) $h->poin_didapat,
                    'total_poin' => (int) $h->total_poin,
                    'status_lulus' => (bool) $h->status_lulus,
                    'tanggal' => $h->waktu_pengerjaan ? $h->waktu_pengerjaan->diffForHumans() : $h->created_at?->diffForHumans(),
                ];
            });

        $totalXp = (int) ($user->total_poin ?? 0);

        return response()->json([
            'success' => true,
            'data' => [
                'user' => [
                    'id_pengguna' => $user->id_pengguna,
                    'nama_pengguna' => $user->nama_pengguna,
                    'email' => $user->email,
                    'nisn' => $user->nisn,
                    'jenjang' => $user->jenjang->nama_referensi ?? 'Umum',
                    'total_xp' => $totalXp,
                    'foto_profil' => $this->resolvePhotoUrl($user->foto_profil),
                    'tema_tampilan' => $user->resolvedHeroTheme(),
                    'rank_tier' => $user->rank_tier,
                ],
                'stats' => [
                    'kursus_aktif' => $totalModul,
                    'total_quiz' => $totalQuiz,
                    'kuis_lulus' => $kuisLulus,
                    'progress_percent' => $progressPercent,
                    'total_xp' => $totalXp,
                ],
                'materi_terbaru' => $latestModuls,
                'riwayat_belajar' => $riwayatKuis,
            ],
        ]);
    }

    /**
     * Dashboard data khusus Admin / Guru (Mobile)
     */
    public function adminDashboard(Request $request)
    {
        $user = $request->user();
        $isGuru = $user && method_exists($user, 'isGuru') && $user->isGuru();

        $modulQuery = Modul::query();
        if ($isGuru && Schema::hasColumn('modul', 'id_pembuat')) {
            $modulQuery->where('id_pembuat', $user->id_pengguna);
        }

        $quizQuery = Quiz::query();
        if ($isGuru && Schema::hasColumn('kuis', 'id_pembuat')) {
            $quizQuery->where('id_pembuat', $user->id_pengguna);
        }

        $totalSiswa = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)->count();
        $totalGuru = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_GURU)->count();
        $totalModul = (clone $modulQuery)->count();
        $totalQuiz = (clone $quizQuery)->count();
        $totalAchievement = Achievement::count();

        $siswaTerbaru = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)
            ->orderByDesc('created_at')
            ->orderByDesc('id_pengguna')
            ->take(5)
            ->get()
            ->map(function ($s) {
                return [
                    'id_pengguna' => $s->id_pengguna,
                    'nama_pengguna' => $s->nama_pengguna,
                    'email' => $s->email,
                    'foto_profil' => $this->resolvePhotoUrl($s->foto_profil),
                    'created_at' => $s->created_at ? $s->created_at->diffForHumans() : '-',
                ];
            });

        $recentModules = (clone $modulQuery)
            ->with(['tipeModul', 'jenjang'])
            ->orderByDesc('created_at')
            ->orderByDesc('kode_modul')
            ->take(5)
            ->get()
            ->map(function ($m) {
                return [
                    'kode_modul' => $m->kode_modul,
                    'judul_modul' => $m->judul_modul,
                    'deskripsi' => $m->berkas_materi,
                    'status' => $m->status_modul ?? 'Tersedia',
                    'tipe' => $m->tipeModul->nama_referensi ?? 'Umum',
                    'jenjang' => $m->jenjang->nama_referensi ?? 'Semua Jenjang',
                    'foto_modul' => $this->resolvePhotoUrl($m->foto_modul),
                    'youtube_id' => $m->youtube_id,
                    'created_at' => $m->created_at ? $m->created_at->diffForHumans() : '-',
                ];
            });

        return response()->json([
            'success' => true,
            'data' => [
                'user' => [
                    'id_pengguna' => $user->id_pengguna,
                    'nama_pengguna' => $user->nama_pengguna,
                    'email' => $user->email,
                    'kode_tipe_pengguna' => $user->kode_tipe_pengguna,
                    'role_label' => $isGuru ? 'Guru' : 'Administrator',
                    'foto_profil' => $this->resolvePhotoUrl($user->foto_profil),
                ],
                'stats' => [
                    'total_siswa' => $totalSiswa,
                    'total_guru' => $totalGuru,
                    'total_modul' => $totalModul,
                    'total_quiz' => $totalQuiz,
                    'total_achievement' => $totalAchievement,
                ],
                'siswa_terbaru' => $siswaTerbaru,
                'recent_modules' => $recentModules,
            ],
        ]);
    }

    /**
     * Data guru dari database
     */
    public function teachers()
    {
        $guruQuery = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_GURU)
            ->orderByDesc('created_at')
            ->orderBy('nama_pengguna');

        $withCounts = [];
        if (Schema::hasTable('modul') && Schema::hasColumn('modul', 'id_pembuat')) {
            $withCounts[] = 'moduls';
        }
        if (Schema::hasTable('kuis') && Schema::hasColumn('kuis', 'id_pembuat')) {
            $withCounts[] = 'quizzes';
        }
        if (! empty($withCounts)) {
            $guruQuery->withCount($withCounts);
        }

        $teachers = $guruQuery->get()->map(function ($g) {
            return [
                'id_pengguna' => $g->id_pengguna,
                'nama_pengguna' => $g->nama_pengguna,
                'nik' => $g->nik,
                'nomor_hp' => $g->nomor_hp,
                'email' => $g->email,
                'status' => $g->status_akun ?? 'Aktif',
                'jumlah_modul' => (int) ($g->moduls_count ?? 0),
                'jumlah_quiz' => (int) ($g->quizzes_count ?? 0),
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $teachers,
        ]);
    }

    /**
     * Data siswa dari database
     */
    public function students(Request $request)
    {
        $query = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)
            ->withTotalPoin()
            ->with(['jenjang', 'tingkatKelas']);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('pengguna.nama_pengguna', 'like', "%{$search}%")
                    ->orWhere('pengguna.nisn', 'like', "%{$search}%")
                    ->orWhere('pengguna.email', 'like', "%{$search}%");
            });
        }

        $students = $query->orderByDesc('pengguna.created_at')->get()->map(function ($s) {
            return [
                'id_pengguna' => $s->id_pengguna,
                'nama_pengguna' => $s->nama_pengguna,
                'nisn' => $s->nisn,
                'email' => $s->email,
                'foto_profil' => $this->resolvePhotoUrl($s->foto_profil),
                'tingkat_kelas' => $s->tingkatKelas?->nama_tingkat_kelas,
                'kode_tingkat_kelas' => $s->kode_tingkat_kelas,
                'jenjang' => $s->jenjang->nama_referensi ?? 'Umum',
                'kode_jenjang' => $s->kode_jenjang,
                'status' => $s->status_akun ?? 'Aktif',
                'total_poin' => (int) ($s->total_poin ?? 0),
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $students,
        ]);
    }

    /**
     * Detail profil siswa untuk halaman admin di aplikasi mobile.
     */
    public function studentDetails(string $id)
    {
        $student = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)
            ->with(['jenjang', 'tingkatKelas', 'orangtuaList.orangtua'])
            ->withTotalPoin()
            ->find($id);

        if (! $student) {
            return response()->json([
                'success' => false,
                'message' => 'Siswa tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'id_pengguna' => $student->id_pengguna,
                'nama_pengguna' => $student->nama_pengguna,
                'nisn' => $student->nisn,
                'email' => $student->email,
                'nomor_hp' => $student->nomor_hp,
                'asal_sekolah' => $student->asal_sekolah,
                'foto_profil' => $this->resolvePhotoUrl($student->foto_profil),
                'jenjang' => $student->jenjang?->nama_referensi ?? 'Umum',
                'tingkat_kelas' => $student->tingkatKelas?->nama_tingkat_kelas,
                'status' => $student->status_akun ?? 'Aktif',
                'total_poin' => (int) ($student->total_poin ?? 0),
                'created_at' => $student->created_at?->toIso8601String(),
                'orangtua' => $student->orangtuaList
                    ->map(fn (OrangtuaSiswa $relation) => $relation->orangtua?->nama_pengguna)
                    ->filter()
                    ->values(),
            ],
        ]);
    }

    /**
     * Profil lengkap Siswa (Mobile)
     */
    public function studentProfile(Request $request)
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }

        Achievement::syncForUser($user);
        $user->refresh()->load(['jenjang', 'tingkatKelas']);

        $orangTua = $user->orangtuaList()
            ->whereHas('orangtua', fn ($query) => $query->where('kode_tipe_pengguna', MasterReferensi::PERAN_ORTU))
            ->with('orangtua:id_pengguna,nama_pengguna,nomor_hp,email')
            ->orderBy('id_orangtua')
            ->get()
            ->map(fn ($relasi) => [
                'id_pengguna' => $relasi->orangtua->id_pengguna,
                'nama_pengguna' => $relasi->orangtua->nama_pengguna,
                'nomor_hp' => $relasi->orangtua->nomor_hp,
                'email' => $relasi->orangtua->email,
            ])
            ->values();

        $rankTier = $user->rank_tier;
        $qrPayload = method_exists($user, 'qrPayload') ? $user->qrPayload() : null;

        $scoreSummary = HasilQuizModul::where('id_pengguna', $user->id_pengguna)
            ->selectRaw('COUNT(*) as total_percobaan, COUNT(DISTINCT CASE WHEN status_lulus = 1 THEN kode_kuis END) as kuis_lulus, COUNT(DISTINCT kode_kuis) as jumlah_kuis, COALESCE(SUM(total_poin), 0) as total_poin_maks, COALESCE(SUM(poin_didapat), 0) as total_poin_didapat')
            ->first();

        $quizResults = HasilQuizModul::where('id_pengguna', $user->id_pengguna)
            ->with('quiz:kode_kuis,judul_kuis')
            ->latest('id_hasil')
            ->take(10)
            ->get()
            ->map(function ($hasil) {
                $nilai = (int) $hasil->total_poin > 0
                    ? round($hasil->poin_didapat / $hasil->total_poin * 100, 1)
                    : null;

                return [
                    'id_hasil' => (int) $hasil->id_hasil,
                    'kode_kuis' => $hasil->kode_kuis,
                    'judul_kuis' => $hasil->quiz->judul_kuis ?? 'Kuis',
                    'total_poin' => (int) $hasil->total_poin,
                    'poin_didapat' => (int) $hasil->poin_didapat,
                    'nilai' => $nilai,
                    'status_lulus' => (bool) $hasil->status_lulus,
                    'tanggal' => $hasil->waktu_pengerjaan ? $hasil->waktu_pengerjaan->format('d M Y, H:i') : ($hasil->created_at ? $hasil->created_at->format('d M Y, H:i') : '-'),
                ];
            });

        $achievements = PencapaianUser::with('achievement')
            ->where('id_pengguna', $user->id_pengguna)
            ->orderByDesc('waktu_pencapaian')
            ->take(10)
            ->get()
            ->map(function ($p) {
                $ach = $p->achievement;
                $gambar = $ach?->gambar_url ? (filter_var($ach->gambar_url, FILTER_VALIDATE_URL) ? $ach->gambar_url : asset($ach->gambar_url)) : null;

                return [
                    'kode_penghargaan' => $p->kode_penghargaan,
                    'nama_penghargaan' => $ach?->nama_penghargaan ?? 'Penghargaan',
                    'deskripsi' => $ach?->deskripsi_penghargaan ?? 'Capaian prestasi belajar',
                    'gambar_url' => $gambar,
                    'tanggal' => $p->waktu_pencapaian ? $p->waktu_pencapaian->format('d M Y') : ($p->created_at ? $p->created_at->format('d M Y') : '-'),
                ];
            });

        $fotoUrl = $this->resolvePhotoUrl($user->foto_profil);

        return response()->json([
            'success' => true,
            'data' => [
                'user' => [
                    'id_pengguna' => $user->id_pengguna,
                    'nama_pengguna' => $user->nama_pengguna,
                    'nama_akun' => $user->nama_akun ?? $user->nama_pengguna,
                    'email' => $user->email,
                    'nisn' => $user->nisn ?? '-',
                    'nomor_hp' => $user->nomor_hp ?? '-',
                    'asal_sekolah' => $user->asal_sekolah ?? '-',
                    'kode_tingkat_kelas' => $user->kode_tingkat_kelas,
                    'nama_tingkat_kelas' => $user->tingkatKelas->nama_tingkat_kelas ?? null,
                    'kode_jenjang' => $user->kode_jenjang,
                    'nama_jenjang' => $user->jenjang->nama_referensi ?? '-',
                    'total_poin' => (int) ($user->total_poin ?? 0),
                    'foto_profil' => $fotoUrl,
                    'tema_tampilan' => $user->resolvedHeroTheme(),
                    'qr_payload' => $qrPayload,
                ],
                'orang_tua' => $orangTua,
                'rank' => [
                    'current_rank' => $rankTier['current_rank'] ?? 'Pemula',
                    'current_badge_url' => $rankTier['current_badge_url'] ?? null,
                    'next_rank' => $rankTier['next_rank'] ?? 'Lanjutan',
                    'current_points' => (int) ($rankTier['current_points'] ?? ($user->total_poin ?? 0)),
                    'next_points' => (int) ($rankTier['next_points'] ?? 100),
                    'points_needed' => (int) ($rankTier['points_needed'] ?? 0),
                    'percent' => (int) ($rankTier['percent'] ?? 0),
                    'is_max' => (bool) ($rankTier['is_max'] ?? false),
                ],
                'stats' => [
                    'total_percobaan' => (int) ($scoreSummary->total_percobaan ?? 0),
                    'kuis_lulus' => (int) ($scoreSummary->kuis_lulus ?? 0),
                    'jumlah_kuis' => (int) ($scoreSummary->jumlah_kuis ?? 0),
                    'total_poin_didapat' => (int) ($scoreSummary->total_poin_didapat ?? 0),
                ],
                'achievements' => $achievements,
                'riwayat_kuis' => $quizResults,
            ],
        ], 200);
    }

    /**
     * Update profil Siswa (Mobile)
     */
    public function updateStudentProfile(Request $request)
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }

        $request->merge([
            'nama_akun' => $request->input('nama_akun') ?? $request->input('username'),
            'kode_tingkat_kelas' => $request->input('kode_tingkat_kelas') ?? $request->input('id_tingkat_kelas'),
            'tema_tampilan' => $request->input('tema_tampilan') ?? $request->input('hero_theme'),
        ]);

        $validated = $request->validate([
            'nama_akun' => ['nullable', 'string', 'max:50'],
            'nomor_hp' => ['nullable', 'string', 'max:20'],
            'asal_sekolah' => ['nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'min:6'],
            'foto_profil' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'kode_tingkat_kelas' => [
                'nullable',
                'string',
                Rule::exists('tingkat_kelas', 'kode_tingkat_kelas')
                    ->where(fn ($query) => $query->where('kode_jenjang', $user->kode_jenjang)),
            ],
            'tema_tampilan' => ['nullable', 'string', Rule::in(array_keys(User::HERO_THEMES))],
        ]);

        if (! empty($validated['nama_akun'])) {
            $user->nama_akun = $validated['nama_akun'];
        }
        if (array_key_exists('nomor_hp', $validated)) {
            $user->nomor_hp = $validated['nomor_hp'];
        }
        if (array_key_exists('asal_sekolah', $validated)) {
            $user->asal_sekolah = $validated['asal_sekolah'];
        }
        if (array_key_exists('kode_tingkat_kelas', $validated)) {
            $user->kode_tingkat_kelas = $validated['kode_tingkat_kelas'] ?: null;
        }
        if (! empty($validated['password'])) {
            $user->password = bcrypt($validated['password']);
        }
        if (! empty($validated['tema_tampilan']) && Schema::hasColumn('pengguna', 'tema_tampilan')) {
            $user->tema_tampilan = $validated['tema_tampilan'];
        }

        if ($request->hasFile('foto_profil')) {
            $oldPhoto = $user->foto_profil;
            $user->foto_profil = $request->file('foto_profil')->store('profil-siswa', 'public');
            if ($oldPhoto && Storage::disk('public')->exists($oldPhoto)) {
                Storage::disk('public')->delete($oldPhoto);
            }
        }

        $user->save();

        $fotoUrl = $this->resolvePhotoUrl($user->foto_profil);

        return response()->json([
            'success' => true,
            'message' => 'Profil berhasil diperbarui.',
            'user' => [
                'id_pengguna' => $user->id_pengguna,
                'nama_pengguna' => $user->nama_pengguna,
                'nama_akun' => $user->nama_akun,
                'email' => $user->email,
                'nomor_hp' => $user->nomor_hp,
                'asal_sekolah' => $user->asal_sekolah,
                'foto_profil' => $fotoUrl,
                'tema_tampilan' => $user->resolvedHeroTheme(),
            ],
        ]);
    }

    /**
     * Update tema hero dashboard Siswa (Mobile API)
     */
    public function updateStudentHeroTheme(Request $request)
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }

        $request->merge([
            'tema_tampilan' => $request->input('tema_tampilan') ?? $request->input('hero_theme'),
        ]);

        $validated = $request->validate([
            'tema_tampilan' => ['required', 'string', Rule::in(array_keys(User::HERO_THEMES))],
        ]);

        $theme = $validated['tema_tampilan'];

        if (! Schema::hasColumn('pengguna', 'tema_tampilan')) {
            return response()->json([
                'success' => false,
                'message' => 'Kolom tema_tampilan belum tersedia di database.',
            ], 500);
        }

        $user->tema_tampilan = $theme;
        $user->save();

        $savedTheme = $user->resolvedHeroTheme();
        $label = User::HERO_THEMES[$savedTheme]['label'] ?? ucfirst($savedTheme);

        return response()->json([
            'success' => true,
            'message' => "Tema hero dashboard berhasil diganti ke {$label}.",
            'data' => [
                'tema_tampilan' => $savedTheme,
                'label' => $label,
            ],
        ]);
    }

    /**
     * Dashboard data khusus Orang Tua (Mobile API)
     */
    public function parentDashboard(Request $request)
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }

        $siswaIds = OrangtuaSiswa::where('id_orangtua', $user->id_pengguna)
            ->pluck('id_siswa')
            ->toArray();

        $children = User::whereIn('pengguna.id_pengguna', $siswaIds)
            ->withTotalPoin()
            ->with('jenjang')
            ->get()
            ->map(function ($s) {
                return [
                    'id_pengguna' => $s->id_pengguna,
                    'nama_pengguna' => $s->nama_pengguna,
                    'nisn' => $s->nisn,
                    'jenjang' => $s->jenjang->nama_referensi ?? 'SD',
                    'kode_jenjang' => $s->kode_jenjang,
                    'kode_tingkat_kelas' => $s->kode_tingkat_kelas,
                    'total_poin' => (int) ($s->total_poin ?? 0),
                    'foto_profil' => $this->resolvePhotoUrl($s->foto_profil),
                ];
            });

        if ($children->isEmpty()) {
            return response()->json([
                'success' => true,
                'data' => [
                    'parent' => [
                        'id_pengguna' => $user->id_pengguna,
                        'nama_pengguna' => $user->nama_pengguna,
                        'email' => $user->email,
                    ],
                    'selected_student' => null,
                    'children' => [],
                    'stats' => [
                        'avg_nilai' => 0,
                        'kkm' => 75,
                        'status_eval' => 'Belum Ada Data',
                        'total_quiz_dikerjakan' => 0,
                        'total_quiz_tersedia' => 0,
                        'modul_selesai' => 0,
                        'total_modul' => 0,
                        'total_poin' => 0,
                        'rank_kelas' => '-',
                    ],
                    'recent_activities' => [],
                    'quiz_history' => [],
                    'learning_activities' => [],
                    'module_progress' => [],
                    'attendance_records' => [],
                    'achievements' => [],
                ],
            ]);
        }

        $activeSiswaId = (string) $request->input('siswa_id', $siswaIds[0]);
        if (! in_array($activeSiswaId, $siswaIds, true)) {
            $activeSiswaId = (string) $siswaIds[0];
        }

        $selectedStudent = User::with('jenjang')->find($activeSiswaId);
        if ($selectedStudent) {
            Achievement::syncForUser($selectedStudent);
            $selectedStudent->refresh();
        }

        $hasilList = HasilQuizModul::where('id_pengguna', $activeSiswaId)
            ->with(['quiz.mapel'])
            ->orderByDesc('waktu_pengerjaan')
            ->get();

        $totalQuizDikerjakan = $hasilList->count();
        $totalQuizTersedia = Quiz::bukanDungeon()
            ->when($selectedStudent?->kode_jenjang, fn ($q) => $q->where('kode_jenjang', $selectedStudent->kode_jenjang))
            ->count();
        if ($totalQuizTersedia === 0) {
            $totalQuizTersedia = Quiz::bukanDungeon()->count();
        }

        $avgNilai = 0;
        if ($hasilList->isNotEmpty()) {
            $avgNilai = $hasilList->avg(function ($h) {
                return $h->total_poin > 0
                    ? round(($h->poin_didapat / $h->total_poin) * 100, 1)
                    : 0;
            });
        }

        $modulSelesai = Schema::hasTable('progres_modul_siswa')
            ? ProgresModulSiswa::where('id_siswa', $activeSiswaId)->where('status_tuntas', true)->count()
            : 0;

        $totalModul = Modul::published()
            ->when($selectedStudent?->kode_jenjang, fn ($q) => $q->where('kode_jenjang', $selectedStudent->kode_jenjang))
            ->count();
        if ($totalModul === 0) {
            $totalModul = Modul::published()->count();
        }

        $kkm = 75;
        $statusEval = $avgNilai >= $kkm ? 'Tuntas Mandiri' : 'Perlu Bimbingan';

        $totalPoin = (int) ($selectedStudent->total_poin ?? 0);
        $rankKelas = DB::table('pengguna as u')
            ->leftJoin('v_total_poin_pengguna as vtp', 'vtp.id_pengguna', '=', 'u.id_pengguna')
            ->where('u.kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)
            ->where('u.kode_jenjang', $selectedStudent->kode_jenjang)
            ->whereRaw('COALESCE(vtp.total_poin, 0) > ?', [$totalPoin])
            ->count() + 1;

        $stats = [
            'avg_nilai' => round($avgNilai, 1),
            'kkm' => $kkm,
            'status_eval' => $statusEval,
            'total_quiz_dikerjakan' => $totalQuizDikerjakan,
            'total_quiz_tersedia' => $totalQuizTersedia,
            'modul_selesai' => $modulSelesai,
            'total_modul' => $totalModul,
            'total_poin' => $totalPoin,
            'rank_kelas' => $rankKelas,
        ];

        $quizHistory = $hasilList->take(50)->map(function ($h) {
            $nilai = $h->total_poin > 0
                ? round(($h->poin_didapat / $h->total_poin) * 100, 1)
                : 0;

            return [
                'id_hasil' => $h->id_hasil,
                'judul' => $h->quiz?->judul_kuis ?? 'Kuis Belajar',
                'mapel' => $h->quiz?->mapel?->nama_mapel ?? null,
                'nilai' => $nilai,
                'skor' => "{$h->poin_didapat} / {$h->total_poin} Poin",
                'status_lulus' => (bool) $h->status_lulus,
                'tanggal' => $h->waktu_pengerjaan ? $h->waktu_pengerjaan->format('d M Y, H:i') : '-',
            ];
        })->values();

        $recentActivities = $quizHistory->take(8)->values();

        $learningActivities = Schema::hasTable('log_aktivitas')
            ? LogAktivitas::where('id_pengguna', $activeSiswaId)
                ->orderByDesc('waktu_kegiatan')
                ->take(30)
                ->get()
                ->map(fn (LogAktivitas $log) => [
                    'id' => $log->id_log_aktivitas,
                    'deskripsi' => $log->deskripsi_kegiatan,
                    'tanggal' => $log->waktu_kegiatan ? $log->waktu_kegiatan->format('d M Y, H:i') : '-',
                ])
                ->values()
            : collect();

        $progresMap = Schema::hasTable('progres_modul_siswa')
            ? ProgresModulSiswa::where('id_siswa', $activeSiswaId)
                ->get()
                ->keyBy('kode_modul')
            : collect();

        $moduleProgress = Modul::published()
            ->with('mapel')
            ->when($selectedStudent?->kode_jenjang, fn ($q) => $q->where('kode_jenjang', $selectedStudent->kode_jenjang))
            ->when($selectedStudent?->kode_tingkat_kelas, fn ($q) => $q->where(function ($sub) use ($selectedStudent) {
                $sub->where('kode_tingkat_kelas', $selectedStudent->kode_tingkat_kelas)
                    ->orWhereNull('kode_tingkat_kelas');
            }))
            ->orderByDesc('created_at')
            ->get()
            ->map(function (Modul $m) use ($progresMap) {
                $p = $progresMap->get($m->kode_modul);

                return [
                    'kode_modul' => $m->kode_modul,
                    'judul_modul' => $m->judul_modul,
                    'nama_mapel' => $m->mapel?->nama_mapel ?? null,
                    'materi_selesai' => (bool) ($p?->materi_selesai ?? false),
                    'kuis_lulus' => (bool) ($p?->kuis_lulus ?? false),
                    'status_tuntas' => (bool) ($p?->status_tuntas ?? false),
                    'nilai_kuis' => $p?->nilai_kuis !== null ? (float) $p->nilai_kuis : null,
                ];
            })
            ->values();

        $attendanceRecords = Schema::hasTable('presensi')
            ? Presensi::where('id_siswa', $activeSiswaId)
                ->with('sesi:kode_sesi,judul_sesi,tanggal_sesi')
                ->orderByDesc('waktu_scan')
                ->take(30)
                ->get()
                ->map(fn (Presensi $p) => [
                    'id_presensi' => $p->id_presensi,
                    'judul_sesi' => $p->sesi?->judul_sesi ?? 'Sesi Presensi',
                    'status_kehadiran' => $p->status_kehadiran,
                    'keterangan' => $p->keterangan_presensi,
                    'tanggal' => $p->waktu_scan
                        ? $p->waktu_scan->format('d M Y, H:i')
                        : ($p->sesi?->tanggal_sesi?->format('d M Y') ?? '-'),
                ])
                ->values()
            : collect();

        $achievements = PencapaianUser::where('id_pengguna', $activeSiswaId)
            ->with('achievement')
            ->orderByDesc('waktu_pencapaian')
            ->take(5)
            ->get()
            ->map(function ($p) {
                return [
                    'kode_penghargaan' => $p->kode_penghargaan,
                    'judul' => $p->achievement?->nama_penghargaan ?? 'Prestasi Belajar',
                    'deskripsi' => $p->achievement?->deskripsi_penghargaan ?? 'Capaian istimewa ananda',
                    'gambar_url' => $p->achievement?->gambar_url ?? null,
                    'tanggal' => $p->waktu_pencapaian ? $p->waktu_pencapaian->format('d M Y') : '-',
                ];
            })->values();

        return response()->json([
            'success' => true,
            'data' => [
                'parent' => [
                    'id_pengguna' => $user->id_pengguna,
                    'nama_pengguna' => $user->nama_pengguna,
                    'email' => $user->email,
                ],
                'selected_student' => [
                    'id_pengguna' => $selectedStudent->id_pengguna,
                    'nama_pengguna' => $selectedStudent->nama_pengguna,
                    'nisn' => $selectedStudent->nisn,
                    'jenjang' => $selectedStudent->jenjang->nama_referensi ?? 'SD',
                    'kode_jenjang' => $selectedStudent->kode_jenjang,
                    'kode_tingkat_kelas' => $selectedStudent->kode_tingkat_kelas,
                    'total_poin' => $totalPoin,
                ],
                'children' => $children,
                'stats' => $stats,
                'recent_activities' => $recentActivities,
                'quiz_history' => $quizHistory,
                'learning_activities' => $learningActivities,
                'module_progress' => $moduleProgress,
                'attendance_records' => $attendanceRecords,
                'achievements' => $achievements,
            ],
        ]);
    }

    /**
     * Leaderboard Siswa berdasarkan total XP / Poin (Mobile API)
     */
    public function leaderboard(Request $request)
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }

        $rawJenjang = $request->input('jenjang');
        $activeJenjangKode = null;

        if ($rawJenjang !== null && $rawJenjang !== '' && $rawJenjang !== 'all' && $rawJenjang !== '0') {
            $activeJenjangKode = $this->resolveJenjangKode($rawJenjang);
        } elseif ($rawJenjang === null && $user->isSiswa() && $user->kode_jenjang) {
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

        $limit = min(max((int) $request->input('limit', 50), 10), 100);
        $students = $query->take($limit)->get();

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
            $foto = $this->resolvePhotoUrl($s->foto_profil);

            return [
                'rank' => $rankCounter++,
                'id_pengguna' => $s->id_pengguna,
                'nama_pengguna' => $s->nama_pengguna,
                'nama_akun' => $s->nama_akun,
                'jenjang' => $s->jenjang->nama_referensi ?? 'SD',
                'kode_jenjang' => $s->kode_jenjang,
                'total_poin' => $pts,
                'tier' => $tierResolver($pts),
                'foto_profil' => $foto,
            ];
        })->values();

        $myRank = null;
        if ($user->isSiswa()) {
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

            $myFoto = $this->resolvePhotoUrl($user->foto_profil);

            $myRank = [
                'rank' => $betterCount + 1,
                'id_pengguna' => $user->id_pengguna,
                'nama_pengguna' => $user->nama_pengguna,
                'nama_akun' => $user->nama_akun,
                'jenjang' => $user->jenjang->nama_referensi ?? 'SD',
                'kode_jenjang' => $user->kode_jenjang,
                'total_poin' => $myPoints,
                'tier' => $tierResolver($myPoints),
                'foto_profil' => $myFoto,
            ];
        }

        $jenjangOptions = collect([['kode' => 'all', 'nama' => 'Semua']])
            ->concat(
                MasterReferensi::jenjang()->get()->map(fn ($j) => [
                    'kode' => $j->kode_referensi,
                    'nama' => $j->nama_referensi,
                ])
            )
            ->values();

        return response()->json([
            'success' => true,
            'data' => [
                'leaderboard' => $leaderboard,
                'my_rank' => $myRank,
                'active_jenjang' => $activeJenjangKode ?? 'all',
                'jenjang_options' => $jenjangOptions,
            ],
        ]);
    }
}
