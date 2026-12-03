<?php

use App\Http\Controllers\Admin\AttendanceSessionController;
use App\Http\Controllers\Admin\PresensiGuruController;
use App\Http\Controllers\AttendanceCheckInController;
use Illuminate\Support\Facades\Route;

// ADMIN: presensi guru berbasis jadwal dan akses sesi QR lama.
Route::prefix('admin/attendance')
    ->name('admin.attendance.')
    ->middleware(['auth', 'active.student', 'role:admin'])
    ->group(function () {
        Route::get('/jadwal', [PresensiGuruController::class, 'index'])->name('scheduled');
        Route::get('/bulanan', [PresensiGuruController::class, 'monthly'])->name('monthly');
        Route::get('/jadwal/{presensiGuru}/qr', [PresensiGuruController::class, 'qr'])->name('scheduled.qr');
        Route::patch('/jadwal/{presensiGuru}/check-out', [PresensiGuruController::class, 'correctCheckOut'])->name('scheduled.correct-check-out');

        Route::get('/', [AttendanceSessionController::class, 'index'])->name('index');
        Route::get('/create', [AttendanceSessionController::class, 'create'])->name('create');
        Route::post('/', [AttendanceSessionController::class, 'store'])->name('store');
        Route::get('/{attendanceSession}/qr', [AttendanceSessionController::class, 'qr'])->name('qr');
        Route::get('/{attendanceSession}/report', [AttendanceSessionController::class, 'report'])->name('report');
        Route::get('/{attendanceSession}/export', [AttendanceSessionController::class, 'export'])->name('export');
        Route::patch('/{attendanceSession}/close', [AttendanceSessionController::class, 'close'])->name('close');
    });

// MENTOR/GURU: scan QR atau input token, check-in untuk diri sendiri.
Route::prefix('attendance')
    ->name('attendance.')
    ->middleware(['auth', 'active.student', 'role:guru'])
    ->group(function () {
        Route::get('/scan', [AttendanceCheckInController::class, 'scan'])->name('scan');
        Route::get('/check-in', [AttendanceCheckInController::class, 'confirm'])->middleware('throttle:30,1')->name('check-in.link');
        Route::post('/check-in', [AttendanceCheckInController::class, 'store'])->middleware('throttle:20,1')->name('check-in');
    });
