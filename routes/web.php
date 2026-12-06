<?php

use App\Http\Controllers\AchievementController;
use App\Http\Controllers\AdminLogAktivitasController;
use App\Http\Controllers\AnakSayaController;
use App\Http\Controllers\DungeonController;
use App\Http\Controllers\GuruController;
use App\Http\Controllers\KelasController;
use App\Http\Controllers\Admin\JadwalGuruController;
use App\Http\Controllers\LaporanHarianController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\LogoutController;
use App\Http\Controllers\MateriPembelajaranController;
use App\Http\Controllers\ModulController;
use App\Http\Controllers\NotifikasiController;
use App\Http\Controllers\OrangtuaController;
use App\Http\Controllers\PencapaianController;
use App\Http\Controllers\PendaftaranController;
use App\Http\Controllers\PerkembanganNilaiController;
use App\Http\Controllers\PresensiController;
use App\Http\Controllers\QrAdminController;
use App\Http\Controllers\QuizController;
use App\Http\Controllers\SiswaController;
use App\Http\Controllers\SiswaQrController;
use App\Http\Controllers\SoalController;
use App\Http\Controllers\TingkatKelasController;
use App\Models\Achievement;
use App\Models\Kelas;
use App\Models\LogAktivitas;
use App\Models\MasterReferensi;
use App\Models\Modul;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

// Halaman pendaftaran.
Route::get('/pendaftaran', function () {
    $jenjang = MasterReferensi::jenjang()->with([
        'tingkatKelas' => fn ($query) => $query->where('status_aktif', true),
    ])->get();

    return view('pendaftaran', ['jenjang' => $jenjang]);
})->name('pendaftaran');

// Langsung arahkan ke halaman login
Route::get('/', function () {
    return redirect()->route('login');
})->name('beranda');

Route::get('/home', function () {
    return redirect()->route('login');
})->name('home');

// Login.
Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
Route::middleware('guest')->prefix('lupa-password')->name('password.')->group(function () {
    Route::get('/', [PasswordResetController::class, 'request'])->name('request');
    Route::post('/', [PasswordResetController::class, 'send'])
        ->middleware('throttle:10,1,password-reset-send')->block(60, 10)->name('email');
    Route::get('/otp', [PasswordResetController::class, 'showOtp'])
        ->block(60, 10)->name('otp');
    Route::post('/otp', [PasswordResetController::class, 'verify'])
        ->middleware('throttle:10,1,password-reset-verify')->block(60, 10)->name('verify');
    Route::get('/baru', [PasswordResetController::class, 'showReset'])
        ->block(60, 10)->name('reset');
    Route::post('/baru', [PasswordResetController::class, 'update'])
        ->middleware('throttle:10,1,password-reset-update')->block(60, 10)->name('update');
});
Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:10,1,web-login')->block(60, 10)->name('login.submit');
Route::get('/login/otp', [LoginController::class, 'showOtp'])->block(60, 10)->name('login.otp');
Route::post('/login/otp', [LoginController::class, 'verifyOtp'])
    ->middleware('throttle:10,1,web-login-otp')->block(60, 10)->name('login.otp.verify');
Route::post('/login/otp/kirim-ulang', [LoginController::class, 'resendOtp'])
    ->middleware('throttle:10,1,web-login-resend')->block(60, 10)->name('login.otp.resend');

// Logout (mendukung POST dari modal logout dan GET jika diakses langsung/refresh)
Route::match(['get', 'post'], '/logout', [LogoutController::class, 'logout'])->name('logout');

// Proses pendaftaran.
Route::post('/pendaftaran', [PendaftaranController::class, 'UserBaru'])
    ->middleware('throttle:10,1,registration')->block(60, 10)->name('pendaftaranBaru');
Route::get('/pendaftaran/otp', [PendaftaranController::class, 'showOtp'])->block(60, 10)->name('pendaftaran.otp');
Route::post('/pendaftaran/otp', [PendaftaranController::class, 'verifyOtp'])
    ->middleware('throttle:15,1,registration-otp')->block(60, 10)->name('pendaftaran.otp.verify');
Route::post('/pendaftaran/otp/kirim-ulang', [PendaftaranController::class, 'resendOtp'])
    ->middleware('throttle:10,1,registration-resend')->block(60, 10)->name('pendaftaran.otp.resend');

// Dashboard.
Route::get('/dashboard', function () {
    $user = Auth::user();
    if ($user && ($user->isAdmin() || $user->isGuru())) {
        return redirect()->route('admin');
    }
    if ($user && $user->isOrangtua()) {
        return redirect()->route('orangtua.dashboard');
    }
    return redirect()->route('siswa.dashboard');
})->middleware(['auth', 'active.student']);

// Orangtua routes.
Route::prefix('orangtua')
    ->name('orangtua.')
    ->middleware(['auth', 'active.student', 'role:orangtua'])
    ->group(function () {
        Route::get('/dashboard', [OrangtuaController::class, 'dashboard'])->name('dashboard');
        Route::get('/anak-saya', [AnakSayaController::class, 'index'])->name('anak-saya');
        Route::get('/perkembangan-nilai', [PerkembanganNilaiController::class, 'index'])->name('perkembangan-nilai');
        Route::get('/profile', [OrangtuaController::class, 'profile'])->name('profile');
        Route::put('/profile', [OrangtuaController::class, 'updateProfile'])->name('profile.update');
        Route::get('/materi-pembelajaran', [MateriPembelajaranController::class, 'index'])->name('materi-pembelajaran');
        Route::get('/pencapaian', [PencapaianController::class, 'index'])->name('pencapaian');
        Route::get('/riwayat-quiz', [OrangtuaController::class, 'riwayatQuiz'])->name('riwayat-quiz');
        Route::get('/aktivitas-belajar', [OrangtuaController::class, 'aktivitasBelajar'])->name('aktivitas-belajar');
        Route::get('/absensi', [OrangtuaController::class, 'absensi'])->name('absensi');
    });

// Route Notifikasi Presensi Realtime (Siswa & Orang Tua)
Route::middleware(['auth', 'active.student', 'role:siswa,orangtua'])->group(function () {
    Route::get('/notifikasi/check', [NotifikasiController::class, 'check'])->name('notifikasi.check');
    Route::post('/notifikasi/mark-read', [NotifikasiController::class, 'markRead'])->name('notifikasi.mark_read');
});

// Global Route untuk semua user login
Route::get('/modul/{id}/show', [ModulController::class, 'show'])->name('modul.show')->middleware(['auth', 'active.student', 'role:admin,guru,siswa,orangtua']);

// Admin dashboard.
Route::get('/admin', function (): \Illuminate\Contracts\View\View|\Illuminate\Http\RedirectResponse {
    $user = Auth::user();
    if ($user && $user->isSiswa()) {
        return redirect()->route('siswa.dashboard');
    }

    $dashboardView = in_array(request('view'), ['overview', 'siswa', 'guru'], true)
        ? request('view')
        : 'overview';
    $isGuru = $user && $user->isGuru();
    $modulQuery = Modul::query();
    $quizQuery = Quiz::query();

    if (in_array($dashboardView, ['overview', 'guru'], true)) {
        if ($isGuru && Schema::hasColumn('modul', 'id_pembuat')) {
            $modulQuery->where('id_pembuat', $user->id_pengguna);
        }
        if ($isGuru && Schema::hasColumn('kuis', 'id_pembuat')) {
            $quizQuery->where('id_pembuat', $user->id_pengguna);
        }
    }

    $logAktivitasTersedia = $dashboardView === 'overview' && Schema::hasTable('log_aktivitas');
    $awalMinggu = now()->startOfWeek()->startOfDay();
    $akhirMinggu = $awalMinggu->copy()->addDays(6)->endOfDay();
    $grafikPenyelesaianMingguan = collect();
    $hasilKuisMingguIni = collect();
    $jumlahSubmitKuis = 0;
    $rataNilaiKuis = null;
    $persentaseLulusKuis = null;
    $hasilKuisPerJenjang = collect();
    $siswaAktifMingguIni = 0;
    $siswaAktif14HariIni = 0;
    $siswaTidakAktif14Hari = 0;
    $jumlahSiswaAktif = 0;
    $progressPerJenjang = collect();
    $presensiTersedia = false;
    $jumlahPesertaSeharusnya = 0;
    $jumlahHadirMingguan = 0;
    $persentaseHadirMingguan = null;
    $sesiPresensiSelesai = 0;
    $presensiPerJenjang = collect();
    $jenjangDashboard = collect();

    if ($dashboardView === 'siswa') {
        $hasilKuisHarian = Schema::hasTable('hasil_kuis')
            ? DB::table('hasil_kuis')
                ->whereIn('id_pengguna', User::where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)->select('id_pengguna'))
                ->whereBetween('waktu_pengerjaan', [$awalMinggu, $akhirMinggu])
                ->selectRaw('DATE(waktu_pengerjaan) as tanggal, COUNT(*) as jumlah')
                ->groupByRaw('DATE(waktu_pengerjaan)')
                ->pluck('jumlah', 'tanggal')
            : collect();
        $modulTuntasHarian = Schema::hasTable('progres_modul_siswa')
            ? DB::table('progres_modul_siswa')
                ->whereIn('id_siswa', User::where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)->select('id_pengguna'))
                ->where('status_tuntas', true)
                ->whereBetween('waktu_tuntas', [$awalMinggu, $akhirMinggu])
                ->selectRaw('DATE(waktu_tuntas) as tanggal, COUNT(*) as jumlah')
                ->groupByRaw('DATE(waktu_tuntas)')
                ->pluck('jumlah', 'tanggal')
            : collect();
        $grafikPenyelesaianMingguan = collect(range(0, 6))->map(function (int $offset) use ($awalMinggu, $hasilKuisHarian, $modulTuntasHarian) {
            $tanggal = $awalMinggu->copy()->addDays($offset);
            $tanggalKey = $tanggal->toDateString();

            return [
                'tanggal' => $tanggalKey,
                'label' => $tanggal->locale('id')->translatedFormat('l'),
                'kuis' => (int) ($hasilKuisHarian->get($tanggalKey) ?? 0),
                'modul' => (int) ($modulTuntasHarian->get($tanggalKey) ?? 0),
            ];
        });
        $siswaAktifQuery = fn () => User::where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)
            ->where(function ($query) {
                $query->whereNull('status_akun')->orWhere('status_akun', '!=', 'Nonaktif');
            });
        $jenjangDashboard = MasterReferensi::jenjang()
            ->get(['kode_referensi', 'nama_referensi']);

        $hasilKuisMingguIni = Schema::hasTable('hasil_kuis')
            ? DB::table('hasil_kuis as hasil')
                ->join('pengguna as siswa', 'siswa.id_pengguna', '=', 'hasil.id_pengguna')
                ->where('siswa.kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)
                ->whereBetween('hasil.waktu_pengerjaan', [$awalMinggu, now()])
                ->select('siswa.kode_jenjang')
                ->selectRaw('COUNT(*) as jumlah_submit')
                ->selectRaw('AVG(CASE WHEN hasil.total_poin > 0 THEN hasil.poin_didapat * 100.0 / hasil.total_poin END) as rata_nilai')
                ->selectRaw('COUNT(CASE WHEN hasil.total_poin > 0 THEN 1 END) as jumlah_nilai')
                ->selectRaw('SUM(CASE WHEN hasil.status_lulus = 1 THEN 1 ELSE 0 END) as jumlah_lulus')
                ->groupBy('siswa.kode_jenjang')
                ->get()
                ->keyBy('kode_jenjang')
            : collect();

        $jumlahSubmitKuis = (int) $hasilKuisMingguIni->sum('jumlah_submit');
        $jumlahKuisLulus = (int) $hasilKuisMingguIni->sum('jumlah_lulus');
        $jumlahNilaiKuis = (int) $hasilKuisMingguIni->sum('jumlah_nilai');
        $rataNilaiKuis = $jumlahNilaiKuis > 0
            ? round((float) (
                $hasilKuisMingguIni->sum(fn ($row) => (float) ($row->rata_nilai ?? 0) * (int) $row->jumlah_nilai)
                / $jumlahNilaiKuis
            ), 1)
            : null;
        $persentaseLulusKuis = $jumlahSubmitKuis > 0
            ? round(($jumlahKuisLulus / $jumlahSubmitKuis) * 100, 1)
            : null;

        if (Schema::hasTable('modul') && Schema::hasTable('progres_modul_siswa')) {
            $modulPerJenjang = Modul::published()
                ->select('kode_jenjang')
                ->selectRaw('COUNT(*) as jumlah_modul')
                ->groupBy('kode_jenjang')
                ->pluck('jumlah_modul', 'kode_jenjang');
            $jumlahSiswaPerJenjang = $siswaAktifQuery()
                ->select('kode_jenjang')
                ->selectRaw('COUNT(*) as jumlah_siswa')
                ->groupBy('kode_jenjang')
                ->pluck('jumlah_siswa', 'kode_jenjang');
            $modulTuntasPerJenjang = DB::table('progres_modul_siswa as progres')
                ->join('pengguna as siswa', 'siswa.id_pengguna', '=', 'progres.id_siswa')
                ->join('modul', 'modul.kode_modul', '=', 'progres.kode_modul')
                ->where('siswa.kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)
                ->where(function ($query) {
                    $query->whereNull('siswa.status_akun')->orWhere('siswa.status_akun', '!=', 'Nonaktif');
                })
                ->where('progres.status_tuntas', true)
                ->whereColumn('modul.kode_jenjang', 'siswa.kode_jenjang')
                ->where(function ($query) {
                    $query->whereNull('modul.status_modul')->orWhereNotIn('modul.status_modul', ['Draf', 'Draft', 'Arsip']);
                })
                ->whereNotNull('siswa.kode_jenjang')
                ->select('siswa.kode_jenjang')
                ->selectRaw('COUNT(*) as jumlah_tuntas')
                ->groupBy('siswa.kode_jenjang')
                ->pluck('jumlah_tuntas', 'kode_jenjang');

            $progressPerJenjang = $jenjangDashboard->map(function ($jenjang) use ($modulPerJenjang, $jumlahSiswaPerJenjang, $modulTuntasPerJenjang) {
                $jumlahModul = (int) ($modulPerJenjang->get($jenjang->kode_referensi) ?? 0);
                $jumlahSiswa = (int) ($jumlahSiswaPerJenjang->get($jenjang->kode_referensi) ?? 0);
                $jumlahPeluangTuntas = $jumlahModul * $jumlahSiswa;
                $jumlahTuntas = (int) ($modulTuntasPerJenjang->get($jenjang->kode_referensi) ?? 0);

                return [
                    'jenjang' => $jenjang->nama_referensi,
                    'jumlah_siswa' => $jumlahSiswa,
                    'jumlah_modul' => $jumlahModul,
                    'jumlah_tuntas' => $jumlahTuntas,
                    'persentase' => $jumlahPeluangTuntas > 0
                        ? min(100, round(($jumlahTuntas / $jumlahPeluangTuntas) * 100, 1))
                        : null,
                ];
            })->values();
        }

        $aktivitasMingguIni = collect();
        $aktivitas14HariIni = collect();
        if (Schema::hasTable('hasil_kuis')) {
            $aktivitasMingguIni = $aktivitasMingguIni->merge(
                DB::table('hasil_kuis')
                    ->whereIn('id_pengguna', $siswaAktifQuery()->select('id_pengguna'))
                    ->whereBetween('waktu_pengerjaan', [$awalMinggu, now()])
                    ->distinct()
                    ->pluck('id_pengguna')
            );
            $aktivitas14HariIni = $aktivitas14HariIni->merge(
                DB::table('hasil_kuis')
                    ->whereIn('id_pengguna', $siswaAktifQuery()->select('id_pengguna'))
                    ->whereBetween('waktu_pengerjaan', [now()->copy()->subDays(14), now()])
                    ->distinct()
                    ->pluck('id_pengguna')
            );
        }
        if (Schema::hasTable('progres_modul_siswa')) {
            $aktivitasMingguIni = $aktivitasMingguIni->merge(
                DB::table('progres_modul_siswa')
                    ->whereIn('id_siswa', $siswaAktifQuery()->select('id_pengguna'))
                    ->whereBetween('updated_at', [$awalMinggu, now()])
                    ->distinct()
                    ->pluck('id_siswa')
            );
            $aktivitas14HariIni = $aktivitas14HariIni->merge(
                DB::table('progres_modul_siswa')
                    ->whereIn('id_siswa', $siswaAktifQuery()->select('id_pengguna'))
                    ->whereBetween('updated_at', [now()->copy()->subDays(14), now()])
                    ->distinct()
                    ->pluck('id_siswa')
            );
        }
        $siswaAktifMingguIni = $aktivitasMingguIni->unique()->count();
        $siswaAktif14HariIni = $aktivitas14HariIni->unique()->count();
        $siswaTidakAktif14Hari = max(0, (int) $siswaAktifQuery()->count() - $siswaAktif14HariIni);

        $presensiTersedia = Schema::hasTable('sesi_presensi')
            && Schema::hasTable('presensi')
            && Schema::hasTable('kelas');
        $presensiMingguan = collect();
        if ($presensiTersedia) {
            $hadirPerSesi = DB::table('presensi as presensi')
                ->join('pengguna as siswa', 'siswa.id_pengguna', '=', 'presensi.id_siswa')
                ->where('siswa.kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)
                ->where(function ($query) {
                    $query->whereNull('siswa.status_akun')->orWhere('siswa.status_akun', '!=', 'Nonaktif');
                })
                ->select('presensi.kode_sesi')
                ->selectRaw('COUNT(DISTINCT presensi.id_siswa) as jumlah_hadir')
                ->groupBy('presensi.kode_sesi');
            $presensiMingguan = DB::table('sesi_presensi as sesi')
                ->join('kelas', 'kelas.kode_kelas', '=', 'sesi.kode_kelas')
                ->leftJoinSub($hadirPerSesi, 'rekap_hadir', function ($join) {
                    $join->on('rekap_hadir.kode_sesi', '=', 'sesi.kode_sesi');
                })
                ->whereNull('sesi.token_sesi')
                ->whereNotNull('kelas.kode_jenjang')
                ->whereBetween('sesi.tanggal_sesi', [$awalMinggu->toDateString(), now()->toDateString()])
                ->where(function ($query) {
                    $query->where('sesi.tanggal_sesi', '<', now()->toDateString())
                        ->orWhere(function ($today) {
                            $today->where('sesi.tanggal_sesi', now()->toDateString())
                                ->where('sesi.status_sesi', 'tutup');
                        });
                })
                ->select('sesi.kode_sesi', 'kelas.kode_jenjang')
                ->selectRaw('COALESCE(rekap_hadir.jumlah_hadir, 0) as jumlah_hadir')
                ->get();
        }
        $jumlahSiswaPresensiPerJenjang = [];
        foreach ($presensiMingguan as $sesi) {
            $kodeJenjang = (string) $sesi->kode_jenjang;
            if (!array_key_exists($kodeJenjang, $jumlahSiswaPresensiPerJenjang)) {
                $jumlahSiswaPresensiPerJenjang[$kodeJenjang] = (int) $siswaAktifQuery()
                    ->where('kode_jenjang', $kodeJenjang)
                    ->count();
            }
            $peserta = $jumlahSiswaPresensiPerJenjang[$kodeJenjang];
            if ($peserta === 0) {
                continue;
            }
            $jumlahPesertaSeharusnya += $peserta;
            $jumlahHadir = min($peserta, (int) $sesi->jumlah_hadir);
            $jumlahHadirMingguan += $jumlahHadir;
            $sesiPresensiSelesai++;

            $rekapJenjang = $presensiPerJenjang->get($kodeJenjang, [
                'jenjang' => $jenjangDashboard->firstWhere('kode_referensi', $kodeJenjang)?->nama_referensi ?? 'Lainnya',
                'jumlah_hadir' => 0,
                'jumlah_peserta' => 0,
                'jumlah_sesi' => 0,
            ]);
            $rekapJenjang['jumlah_hadir'] += $jumlahHadir;
            $rekapJenjang['jumlah_peserta'] += $peserta;
            $rekapJenjang['jumlah_sesi']++;
            $presensiPerJenjang->put($kodeJenjang, $rekapJenjang);
        }
        $persentaseHadirMingguan = $jumlahPesertaSeharusnya > 0
            ? round(($jumlahHadirMingguan / $jumlahPesertaSeharusnya) * 100, 1)
            : null;
        $presensiPerJenjang = $presensiPerJenjang->map(function ($rekap) {
            $rekap['persentase'] = $rekap['jumlah_peserta'] > 0
                ? round(($rekap['jumlah_hadir'] / $rekap['jumlah_peserta']) * 100, 1)
                : null;

            return $rekap;
        })->values();
        $jumlahSiswaAktif = (int) $siswaAktifQuery()->count();
        $hasilKuisPerJenjang = $jenjangDashboard->map(function ($jenjang) use ($hasilKuisMingguIni) {
            $hasil = $hasilKuisMingguIni->get($jenjang->kode_referensi);
            $jumlahSubmit = (int) ($hasil->jumlah_submit ?? 0);

            return [
                'jenjang' => $jenjang->nama_referensi,
                'jumlah_submit' => $jumlahSubmit,
                'rata_nilai' => $hasil?->rata_nilai !== null ? round((float) $hasil->rata_nilai, 1) : null,
                'persentase_lulus' => $jumlahSubmit > 0
                    ? round(((int) $hasil->jumlah_lulus / $jumlahSubmit) * 100, 1)
                    : null,
            ];
        })->values();
    }

    $registrasiBulanan = collect();
    $awalBulanRegistrasi = now()->startOfMonth()->subMonths(5)->startOfDay();
    if (in_array($dashboardView, ['overview', 'guru'], true)) {
        $tipeRegistrasi = $dashboardView === 'guru'
            ? [MasterReferensi::PERAN_GURU]
            : [MasterReferensi::PERAN_GURU, MasterReferensi::PERAN_SISWA];
        $registrasiBulananRaw = User::whereIn('kode_tipe_pengguna', $tipeRegistrasi)
            ->whereBetween('created_at', [$awalBulanRegistrasi, now()])
            ->get(['kode_tipe_pengguna', 'created_at'])
            ->groupBy(fn (User $registeredUser) => $registeredUser->created_at?->format('Y-m'));
        $registrasiBulanan = collect(range(0, 5))->map(function (int $offset) use ($awalBulanRegistrasi, $registrasiBulananRaw) {
            $bulan = $awalBulanRegistrasi->copy()->addMonths($offset);
            $dataBulan = $registrasiBulananRaw->get($bulan->format('Y-m'), collect());

            return [
                'bulan' => $bulan->locale('id')->translatedFormat('M Y'),
                'siswa' => $dataBulan->where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)->count(),
                'guru' => $dataBulan->where('kode_tipe_pengguna', MasterReferensi::PERAN_GURU)->count(),
            ];
        });
    }

    return view('admin.admin', [
        'dashboardView' => $dashboardView,
        'siswaCount' => $dashboardView === 'overview' ? User::where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)->count() : 0,
        'guruCount' => in_array($dashboardView, ['overview', 'guru'], true) ? User::where('kode_tipe_pengguna', MasterReferensi::PERAN_GURU)->count() : 0,
        'kelasCount' => $dashboardView === 'overview' && Schema::hasTable('kelas') ? Kelas::count() : 0,
        'modulCount' => in_array($dashboardView, ['overview', 'guru'], true) ? (clone $modulQuery)->count() : 0,
        'quizCount' => in_array($dashboardView, ['overview', 'guru'], true) ? (clone $quizQuery)->count() : 0,
        'achievementCount' => $dashboardView === 'overview' ? Achievement::count() : 0,
        'siswaTerbaru' => $dashboardView === 'siswa' ? User::where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)->latest()->take(5)->get() : collect(),
        'modulTerbaru' => in_array($dashboardView, ['overview', 'guru'], true) ? (clone $modulQuery)->with(['jenjang'])->latest()->take(2)->get() : collect(),
        'logAktivitasTersedia' => $logAktivitasTersedia,
        'logAktivitasTerbaru' => $dashboardView === 'overview' && $user?->isAdmin() && $logAktivitasTersedia
            ? LogAktivitas::with('user')->orderByDesc('waktu_kegiatan')->take(5)->get()
            : collect(),
        'grafikPenyelesaianMingguan' => $grafikPenyelesaianMingguan,
        'rentangMinggu' => $awalMinggu->locale('id')->translatedFormat('d M') . ' - ' . $akhirMinggu->locale('id')->translatedFormat('d M Y'),
        'jumlahSubmitKuis' => $jumlahSubmitKuis,
        'rataNilaiKuis' => $rataNilaiKuis,
        'persentaseLulusKuis' => $persentaseLulusKuis,
        'hasilKuisPerJenjang' => $hasilKuisPerJenjang,
        'siswaAktifMingguIni' => $siswaAktifMingguIni,
        'siswaAktif14HariIni' => $siswaAktif14HariIni,
        'siswaTidakAktif14Hari' => $siswaTidakAktif14Hari,
        'jumlahSiswaAktif' => $jumlahSiswaAktif,
        'progressPerJenjang' => $progressPerJenjang,
        'presensiTersedia' => $presensiTersedia,
        'sesiPresensiSelesai' => $sesiPresensiSelesai,
        'jumlahHadirMingguan' => $jumlahHadirMingguan,
        'jumlahPesertaSeharusnya' => $jumlahPesertaSeharusnya,
        'persentaseHadirMingguan' => $persentaseHadirMingguan,
        'presensiPerJenjang' => $presensiPerJenjang,
        'registrasiBulanan' => $registrasiBulanan,
        'rentangRegistrasi' => $awalBulanRegistrasi->locale('id')->translatedFormat('M Y') . ' - ' . now()->locale('id')->translatedFormat('M Y'),
    ]);
})->middleware(['auth', 'active.student', 'role:admin,guru'])->name('admin');

// Siswa.
Route::prefix('siswa')->name('siswa.')->middleware(['auth', 'active.student', 'role:siswa'])->group(function () {
    Route::get('/dashboard', [SiswaController::class, 'dashboard'])->name('dashboard');

    Route::get('/belajar', [SiswaController::class, 'belajar'])->name('modul');
    Route::get('/belajar/{id_modul}/materi', [SiswaController::class, 'materiVideoDetail'])->name('modul.materi');
    Route::get('/belajar/{id_modul}/latihan', [SiswaController::class, 'latihanSoalModul'])->name('modul.latihan');
    Route::post('/belajar/{id_modul}/selesai-materi', [SiswaController::class, 'tandaiMateriSelesai'])->name('modul.selesai_materi');
    Route::post('/belajar/{id_modul}/kuis-submit', [SiswaController::class, 'submitKuisModul'])->name('modul.kuis_submit');

    Route::get('/quiz', [SiswaController::class, 'quiz'])->name('quiz');
    Route::get('/quiz/{quiz}/detail', [SiswaController::class, 'detailQuiz'])->name('quiz.detail');
    Route::post('/quiz/{quiz}/mulai', [SiswaController::class, 'mulaiQuiz'])->name('quiz.mulai');
    Route::get('/quiz/{quiz}', [SiswaController::class, 'kerjakanQuiz'])->name('quiz.kerjakan');
    Route::post('/quiz/{quiz}/submit', [SiswaController::class, 'submitQuiz'])->name('quiz.submit');

    Route::get('/profil', [SiswaController::class, 'profile'])->name('profil');
    Route::put('/profil/update', [SiswaController::class, 'updateProfile'])->name('profil.update');
    Route::patch('/profil/hero-theme', [SiswaController::class, 'updateHeroTheme'])->name('profil.hero_theme');

    Route::get('/leaderboard', [SiswaController::class, 'leaderboard'])->name('leaderboard');
    Route::get('/qr', [SiswaQrController::class, 'show'])->name('qr');
});

// Profil guru (hanya untuk guru yang login)
Route::get('/admin/profil', [GuruController::class, 'profil'])
    ->middleware(['auth', 'role:guru'])
    ->name('admin.profil');

// Admin resource routes
Route::prefix('admin')->middleware(['auth', 'active.student', 'role:admin,guru'])->group(function () {
    Route::get('/modul', [ModulController::class, 'index'])->name('admin.modul');
    Route::get('/modul/create', [ModulController::class, 'create'])->name('admin.modul.create');
    Route::post('/modul/store', [ModulController::class, 'store'])->name('admin.modul.store');
    Route::get('/modul/{id}/edit', [ModulController::class, 'edit'])->name('admin.modul.edit');
    Route::put('/modul/{id}', [ModulController::class, 'update'])->name('admin.modul.update');
    Route::delete('/modul/{id}', [ModulController::class, 'destroy'])->name('admin.modul.destroy');

    Route::get('/quiz', [QuizController::class, 'index'])->name('admin.quiz');
    Route::get('/quiz/create', [QuizController::class, 'create'])->name('quiz.create');
    Route::get('/quiz/create', [QuizController::class, 'create'])->name('admin.quiz.create');
    Route::get('/quiz/{id}/edit', [QuizController::class, 'edit'])->name('admin.quiz.edit');
    Route::put('/quiz/{id}', [QuizController::class, 'update'])->name('admin.quiz.update');
    Route::delete('/quiz/{id}', [QuizController::class, 'destroy'])->name('admin.quiz.destroy');
    Route::get('/quiz/{id}/preview', [SiswaController::class, 'previewQuiz'])->name('admin.quiz.preview');
    Route::post('/quiz/store', [QuizController::class, 'store'])->name('quiz.store');
    Route::post('/quiz/store', [QuizController::class, 'store'])->name('admin.quiz.store');

    Route::get('/soal', [SoalController::class, 'index'])->name('admin.soal');
    Route::get('/soal/create', [SoalController::class, 'create'])->name('soal.create');
    Route::post('/soal/store', [SoalController::class, 'store'])->name('soal.store');
    Route::get('/soal/bank-data', [SoalController::class, 'apiBankSoal'])->name('soal.bank.data');
    Route::get('/soal/export-csv', [SoalController::class, 'exportCsv'])->name('soal.export.csv');
    Route::get('/soal/export-preview', [SoalController::class, 'exportPreview'])->name('soal.export.preview');
    Route::get('/soal/template-csv', [SoalController::class, 'templateCsv'])->name('soal.template.csv');
    Route::post('/soal/import-csv', [SoalController::class, 'importCsv'])->name('soal.import.csv');
    Route::post('/soal/assign-to-quiz', [SoalController::class, 'assignToQuiz'])->name('soal.assign');
    Route::post('/soal/copy-to-bank', [SoalController::class, 'copyToBank'])->name('soal.copy.to.bank');
    Route::post('/soal/batch-delete', [SoalController::class, 'batchDelete'])->name('soal.batch.delete');
    Route::post('/soal/batch-update', [SoalController::class, 'batchUpdate'])->name('soal.batch.update');
    Route::post('/soal/{id}/duplicate', [SoalController::class, 'duplicate'])->name('soal.duplicate');
    Route::get('/soal/{id}/edit', [SoalController::class, 'edit'])->name('soal.edit');
    Route::put('/soal/{id}', [SoalController::class, 'update'])->name('soal.update');
    Route::delete('/soal/{id}', [SoalController::class, 'destroy'])->name('soal.destroy');
});

// ADMIN SAJA
Route::prefix('admin')->middleware(['auth', 'active.student', 'role:admin'])->group(function () {
    Route::get('/log-aktivitas', [AdminLogAktivitasController::class, 'index'])->name('admin.log-aktivitas');
    Route::get('/orangtua', [OrangtuaController::class, 'adminDaftar'])->name('admin.orangtua');
    Route::get('/orangtua/{id}/profil', [OrangtuaController::class, 'adminProfil'])->name('admin.orangtua.profil');
    Route::patch('/orangtua/{id}/status', [OrangtuaController::class, 'adminUpdateStatus'])->name('admin.orangtua.status');

    Route::get('/data/export', [SiswaController::class, 'exportDataSiswa'])->name('admin.siswa.export');
    Route::get('/data', [SiswaController::class, 'dataSiswa'])->name('admin.daftar_siswa');
    Route::get('/data/{id}/profil', [SiswaController::class, 'adminLihatProfilSiswa'])->name('admin.siswa.profil');
    Route::patch('/data/{id}', [SiswaController::class, 'updateStudentData'])->name('admin.siswa.update');
    Route::patch('/data/{id}/jenjang', [SiswaController::class, 'updateStudentJenjang'])->name('admin.siswa.jenjang');
    Route::post('/data/jenjang-massal', [SiswaController::class, 'updateStudentJenjangMassal'])->name('admin.siswa.jenjang.massal');
    Route::patch('/data/{id}/status', [SiswaController::class, 'updateStatus'])->name('admin.siswa.status');
    Route::delete('/data/{id}', [SiswaController::class, 'destroyStudent'])->name('admin.siswa.destroy');

    Route::get('/guru', [GuruController::class, 'index'])->name('admin.guru');
    Route::get('/guru/create', [GuruController::class, 'create'])->name('admin.guru.create');
    Route::post('/guru', [GuruController::class, 'store'])->name('admin.guru.store');
    Route::get('/guru/{id}/edit', [GuruController::class, 'edit'])->name('admin.guru.edit');
    Route::put('/guru/{id}', [GuruController::class, 'update'])->name('admin.guru.update');
    Route::delete('/guru/{id}', [GuruController::class, 'destroy'])->name('admin.guru.destroy');

    Route::get('/achievement', [AchievementController::class, 'index'])->name('admin.achievement');
    Route::get('/achievement/create', [AchievementController::class, 'create'])->name('admin.achievement.create');
    Route::post('/achievement', [AchievementController::class, 'store'])->name('admin.achievement.store');
    Route::get('/achievement/{id}/edit', [AchievementController::class, 'edit'])->name('admin.achievement.edit');
    Route::put('/achievement/{id}', [AchievementController::class, 'update'])->name('admin.achievement.update');
    Route::delete('/achievement/{id}', [AchievementController::class, 'destroy'])->name('admin.achievement.destroy');
    Route::post('/achievement/{id}/sync', [AchievementController::class, 'sync'])->name('admin.achievement.sync');

    Route::get('/kelas', [KelasController::class, 'index'])->name('admin.kelas');
    Route::post('/kelas', [KelasController::class, 'store'])->name('admin.kelas.store');
    Route::get('/kelas/create', [KelasController::class, 'create'])->name('admin.kelas.create');
    Route::get('/kelas/{id}', [KelasController::class, 'show'])->name('admin.kelas.show');
    Route::put('/kelas/{id}', [KelasController::class, 'update'])->name('admin.kelas.update');
    Route::delete('/kelas/{id}', [KelasController::class, 'destroy'])->name('admin.kelas.destroy');
    Route::post('/kelas/{id}/guru', [KelasController::class, 'tambahGuru'])->name('admin.kelas.guru.tambah');
    Route::delete('/kelas/{id}/guru/{guru}', [KelasController::class, 'hapusGuru'])->name('admin.kelas.guru.hapus');
    Route::post('/jadwal-guru', [JadwalGuruController::class, 'store'])->name('admin.jadwal-guru.store');
    Route::put('/jadwal-guru/{jadwal}', [JadwalGuruController::class, 'update'])->name('admin.jadwal-guru.update');
    Route::patch('/jadwal-guru/{jadwal}/cancel', [JadwalGuruController::class, 'cancel'])->name('admin.jadwal-guru.cancel');

    Route::get('/tingkat-kelas', [TingkatKelasController::class, 'index'])->name('admin.tingkat-kelas');
    Route::post('/tingkat-kelas', [TingkatKelasController::class, 'store'])->name('admin.tingkat-kelas.store');
    Route::put('/tingkat-kelas/{id}', [TingkatKelasController::class, 'update'])->name('admin.tingkat-kelas.update');
    Route::delete('/tingkat-kelas/{id}', [TingkatKelasController::class, 'destroy'])->name('admin.tingkat-kelas.destroy');

    Route::get('/qr', [QrAdminController::class, 'index'])->name('admin.qr');
    Route::post('/qr/{siswa}/regenerate', [QrAdminController::class, 'regenerate'])->name('admin.qr.regenerate');
});

// PRESENSI
Route::prefix('guru/presensi')->name('guru.presensi.')->middleware(['auth', 'active.student', 'role:admin,guru'])->group(function () {
    Route::get('/', [PresensiController::class, 'index'])->name('index');
    Route::get('/sesi/{id}', [PresensiController::class, 'scan'])->name('scan');
    Route::get('/sesi/{id}/rekap', [PresensiController::class, 'rekap'])->name('rekap');
    Route::post('/sesi/{id}/buka', [PresensiController::class, 'buka'])->name('buka');
    Route::post('/sesi/{id}/tutup', [PresensiController::class, 'tutup'])->name('tutup');
    Route::patch('/sesi/{id}/siswa/{siswa}/status', [PresensiController::class, 'updateStatusSiswa'])->name('siswa.status');
    Route::post('/sesi/{id}/scan', [PresensiController::class, 'prosesScan'])
        ->middleware('throttle:scan-qr')->name('proses');
});

Route::prefix('guru/laporan-harian')->name('guru.laporan-harian.')->middleware(['auth', 'active.student', 'role:guru'])->group(function () {
    Route::get('/', [LaporanHarianController::class, 'index'])->name('index');
    Route::get('/sesi/{id}', [LaporanHarianController::class, 'edit'])->name('edit');
    Route::put('/sesi/{id}', [LaporanHarianController::class, 'update'])->name('update');
});

Route::get('/admin/laporan-harian', [LaporanHarianController::class, 'adminIndex'])
    ->middleware(['auth', 'active.student', 'role:admin'])
    ->name('admin.laporan-harian');
Route::get('/admin/laporan-harian/export', [LaporanHarianController::class, 'adminExport'])
    ->middleware(['auth', 'active.student', 'role:admin'])
    ->name('admin.laporan-harian.export');

// DUNGEON SOAL
Route::prefix('dungeon')->name('dungeon.')->middleware(['auth', 'active.student', 'role:siswa,guru,admin'])->group(function () {
    Route::get('/', [DungeonController::class, 'index'])->name('index');
    Route::get('/riwayat', [DungeonController::class, 'riwayat'])->name('riwayat');
    Route::get('/{mapel}', [DungeonController::class, 'show'])->name('show');
    Route::post('/{mapel}/mulai', [DungeonController::class, 'mulai'])->name('mulai');
    Route::get('/{mapel}/aktif', [DungeonController::class, 'ambilSoalAktif'])->name('aktif');
    Route::post('/{mapel}/jawab', [DungeonController::class, 'jawab'])->name('jawab');
    Route::post('/{mapel}/selesai', [DungeonController::class, 'selesai'])->name('selesai');
    Route::post('/{mapel}/lapor', [DungeonController::class, 'lapor'])->name('lapor');
    Route::post('/{mapel}/impor', [DungeonController::class, 'imporSoal'])->name('impor');
});

// DUNGEON ADMIN & GURU
Route::prefix('admin/dungeon')->name('dungeon.admin.')->middleware(['auth', 'active.student', 'role:admin,guru'])->group(function () {
    Route::get('/bank', [DungeonController::class, 'adminBank'])->name('bank');
    Route::get('/laporan', [DungeonController::class, 'adminLaporan'])->name('laporan');
    Route::post('/laporan/{id}/putuskan', [DungeonController::class, 'adminPutuskanLaporan'])->name('laporan.putuskan');
    Route::post('/soal/{id}/toggle', [DungeonController::class, 'adminToggleSoal'])->name('soal.toggle');
});

// Fallback route untuk melayani file storage secara andal
Route::get('/storage/{path}', function (string $path) {
    $fullPath = storage_path('app/public/' . $path);
    if (!file_exists($fullPath) || !is_file($fullPath)) {
        abort(404);
    }

    return response()->file($fullPath, [
        'Access-Control-Allow-Origin' => '*',
        'Access-Control-Allow-Methods' => 'GET, OPTIONS',
        'Access-Control-Allow-Headers' => '*',
        'Cache-Control' => 'public, max-age=86400',
    ]);
})->where('path', '.*');

require __DIR__ . '/attendance.php';
