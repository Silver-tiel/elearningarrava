<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\ModulController;
use App\Http\Controllers\PendaftaranController;
use App\Http\Controllers\OrangtuaController;
use App\Http\Controllers\QuizController;
use App\Http\Controllers\SiswaController;
use App\Http\Controllers\PresensiController;
use App\Http\Controllers\SoalController;

Route::prefix('pendaftaran')->controller(PendaftaranController::class)->group(function () {
    Route::get('/jenjang', 'apiJenjang')->middleware('throttle:60,1,api-registration-jenjang');
    Route::post('/', 'apiStart')->middleware('throttle:10,1,api-registration');
    Route::post('/otp', 'apiVerify')->middleware('throttle:15,1,api-registration-otp');
    Route::post('/otp/kirim-ulang', 'apiResend')->middleware('throttle:10,1,api-registration-resend');
});

Route::prefix('lupa-password')->controller(\App\Http\Controllers\Api\PasswordResetController::class)->group(function () {
    Route::post('/', 'send')->middleware('throttle:10,1,api-password-reset-send');
    Route::post('/otp', 'verify')->middleware('throttle:15,1,api-password-reset-verify');
    Route::post('/otp/kirim-ulang', 'resend')->middleware('throttle:10,1,api-password-reset-resend');
    Route::post('/baru', 'update')->middleware('throttle:10,1,api-password-reset-update');
});

// AUTH
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1,api-login');
Route::post('/login/otp', [AuthController::class, 'verifyOtp'])->middleware('throttle:15,1,api-login-otp');
Route::post('/login/otp/kirim-ulang', [AuthController::class, 'resendOtp'])->middleware('throttle:10,1,api-login-resend');
Route::get('/tingkat-kelas/{idJenjang?}', [\App\Http\Controllers\TingkatKelasController::class, 'byJenjang']);

Route::middleware(['auth:sanctum', 'active.student'])->group(function () {

    Route::get('/me', [AuthController::class, 'me']);

    Route::post('/logout', [AuthController::class, 'logout']);

    // Dashboard & Leaderboard
    Route::get('/student/dashboard', [DashboardController::class, 'studentDashboard']);
    Route::get('/student/profile', [DashboardController::class, 'studentProfile']);
    Route::match(['put', 'post'], '/student/profile', [DashboardController::class, 'updateStudentProfile']);
    Route::match(['patch', 'post'], '/student/hero-theme', [DashboardController::class, 'updateStudentHeroTheme']);
    Route::get('/parent/dashboard', [DashboardController::class, 'parentDashboard']);
    Route::prefix('parent')->middleware('role:orangtua')->group(function () {
        Route::get('/profile', [OrangtuaController::class, 'profilApi']);
        Route::post('/profile', [OrangtuaController::class, 'updatePengaturan'])->name('api.parent.profile.update');
        Route::put('/password', [OrangtuaController::class, 'ubahPasswordApi']);
    });
    Route::get('/leaderboard', [DashboardController::class, 'leaderboard']);
    Route::get('/admin/dashboard', [DashboardController::class, 'adminDashboard']);
    Route::get('/teachers', [DashboardController::class, 'teachers']);
    Route::get('/students', [DashboardController::class, 'students']);
    Route::middleware('role:admin')->get(
        '/students/{id}',
        [DashboardController::class, 'studentDetails']
    )->name('api.students.show');
    Route::middleware('role:admin')->patch(
        '/students/{id}/jenjang',
        [SiswaController::class, 'updateStudentJenjang']
    )->name('api.students.update-jenjang');
    Route::middleware('role:admin')->patch(
        '/students/{id}/status',
        [SiswaController::class, 'updateStatus']
    )->name('api.students.update-status');

    // Notifikasi Presensi
    Route::get('/notifikasi/check', [\App\Http\Controllers\NotifikasiController::class, 'check']);
    Route::post('/notifikasi/mark-read', [\App\Http\Controllers\NotifikasiController::class, 'markRead']);

    // Baca: semua pengguna terautentikasi.
    Route::get('/modules', [ModulController::class, 'apiIndex']);
    Route::get('/modules/{id}', [ModulController::class, 'apiShow']);
    Route::post('/modules/{id}/complete', [SiswaController::class, 'tandaiMateriSelesai']);
    Route::post('/modules/{id}/quiz-submit', [SiswaController::class, 'submitKuisModul']);
    Route::get('/quizzes', [QuizController::class, 'apiIndex']);
    Route::get('/quizzes/{id}', [QuizController::class, 'apiShow']);
    Route::get('/mapel', [QuizController::class, 'apiMapelIndex']);
    Route::post('/quizzes/{id}/verify-token', [QuizController::class, 'apiVerifyToken']);
    Route::post('/quizzes/{id}/submit', [QuizController::class, 'apiSubmitQuiz']);

    // Presensi mentor/guru berbasis jadwal (versi mobile); sesi manual lama dinonaktifkan.
    Route::prefix('attendance')->group(function () {
        Route::middleware('role:admin')->group(function () {
            Route::get('/sessions', [\App\Http\Controllers\Api\MentorAttendanceApiController::class, 'index']);
            Route::post('/sessions', [\App\Http\Controllers\Api\MentorAttendanceApiController::class, 'store']);
            Route::get('/sessions/{id}', [\App\Http\Controllers\Api\MentorAttendanceApiController::class, 'show']);
            Route::get('/sessions/{id}/report', [\App\Http\Controllers\Api\MentorAttendanceApiController::class, 'report']);
            Route::patch('/sessions/{id}/close', [\App\Http\Controllers\Api\MentorAttendanceApiController::class, 'close']);
        });

        Route::middleware('role:guru')->group(function () {
            Route::post('/check-in', [\App\Http\Controllers\Api\MentorAttendanceApiController::class, 'checkIn'])->middleware('throttle:20,1');
            Route::get('/my-records', [\App\Http\Controllers\Api\MentorAttendanceApiController::class, 'myRecords']);
        });
    });

    // Kelas berjadwal (admin): peserta otomatis per tingkat kelas.
    Route::prefix('kelas')->middleware('role:admin')->group(function () {
        Route::get('/', [\App\Http\Controllers\Api\KelasApiController::class, 'index']);
        Route::get('/options', [\App\Http\Controllers\Api\KelasApiController::class, 'options']);
        Route::post('/', [\App\Http\Controllers\Api\KelasApiController::class, 'store']);
        Route::put('/{id}', [\App\Http\Controllers\Api\KelasApiController::class, 'update']);
        Route::post('/{id}/guru', [\App\Http\Controllers\Api\KelasApiController::class, 'tambahGuru']);
        Route::delete('/{id}/guru/{guru}', [\App\Http\Controllers\Api\KelasApiController::class, 'hapusGuru']);
    });

    // Dungeon API
    Route::prefix('dungeon')->group(function () {
        Route::get('/', [\App\Http\Controllers\Api\DungeonApiController::class, 'index']);
        Route::get('/riwayat', [\App\Http\Controllers\Api\DungeonApiController::class, 'riwayat']);
        Route::get('/{mapel}', [\App\Http\Controllers\Api\DungeonApiController::class, 'status']);
        Route::post('/{mapel}/mulai', [\App\Http\Controllers\Api\DungeonApiController::class, 'mulai']);
        Route::get('/{mapel}/soal', [\App\Http\Controllers\Api\DungeonApiController::class, 'ambilSoalAktif']);
        Route::post('/{mapel}/jawab', [\App\Http\Controllers\Api\DungeonApiController::class, 'jawab']);
        Route::post('/{mapel}/selesai', [\App\Http\Controllers\Api\DungeonApiController::class, 'selesai']);
        Route::post('/{mapel}/lapor', [\App\Http\Controllers\Api\DungeonApiController::class, 'lapor']);
    });

    // Tulis: hanya admin/guru (kepemilikan dicek lagi lewat Policy).
    Route::middleware('role:admin,guru')->group(function () {
        Route::post('/modules', [ModulController::class, 'apiStore']);
        Route::put('/modules/{id}', [ModulController::class, 'apiUpdate']);
        Route::delete('/modules/{id}', [ModulController::class, 'apiDestroy']);

        Route::post('/quizzes', [QuizController::class, 'apiStore']);
        Route::put('/quizzes/{id}', [QuizController::class, 'apiUpdate']);
        Route::delete('/quizzes/{id}', [QuizController::class, 'apiDestroy']);
        Route::get('/quizzes/questions/bank', [QuizController::class, 'apiQuestionBank']);

        // Bank Soal API
        Route::get('/soal/bank-data', [SoalController::class, 'apiBankSoal']);
        Route::post('/soal/copy-to-bank', [SoalController::class, 'copyToBank']);
        Route::post('/soal/assign-to-quiz', [SoalController::class, 'assignToQuiz']);
        Route::delete('/soal/{id}', [SoalController::class, 'destroy']);

        Route::get('/sesi-aktif', [PresensiController::class, 'sesiAktif']);
        Route::get('/sesi-riwayat', \App\Http\Controllers\Api\PresensiRiwayatApiController::class);
        Route::get('/sesi/{id_sesi}/rekap', [PresensiController::class, 'rekapApi']);
        Route::patch('/sesi/{id_sesi}/quiz-harian', [PresensiController::class, 'updateQuizHarian']);
        Route::patch('/sesi/{id_sesi}/siswa/{id_siswa}/status', [PresensiController::class, 'updateStatusSiswa']);
        Route::patch('/sesi/{id_sesi}/siswa/{id_siswa}/penilaian', [PresensiController::class, 'updatePenilaianSiswa']);
        Route::post('/{id_sesi}/scan', [PresensiController::class, 'prosesScan']);
    });
});

// Media / storage streamer dengan header CORS penuh (mendukung Flutter Web & Mobile serta kompatibel Windows)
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
