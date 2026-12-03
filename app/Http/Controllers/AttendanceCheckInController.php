<?php

namespace App\Http\Controllers;

use App\Exceptions\AttendanceCheckInException;
use App\Http\Requests\CheckInAttendanceRequest;
use App\Models\Presensi;
use App\Models\SesiPresensi;
use App\Services\AttendanceService;
use App\Services\PresensiGuruService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AttendanceCheckInController extends Controller
{
    public function __construct(
        private readonly AttendanceService $service,
        private readonly PresensiGuruService $presensiGuruService
    ) {}

    public function scan()
    {
        Gate::authorize('checkIn', SesiPresensi::class);

        return view('attendance.scan');
    }

    public function confirm(Request $request)
    {
        Gate::authorize('checkIn', SesiPresensi::class);

        $token = trim((string) $request->query('token', ''));
        $presensiGuru = $this->presensiGuruService->findByToken($token);
        if ($presensiGuru) {
            $presensiGuru->load(['guru', 'jadwalGuru.kelas', 'jadwalGuru.mapel']);
        }
        $session = $this->service->findByToken($token);

        return view('attendance.confirm', [
            'session' => $session,
            'presensiGuru' => $presensiGuru,
            'token' => ($session || $presensiGuru) ? $token : null,
            'status' => $session?->effectiveStatus(),
        ]);
    }

    public function store(CheckInAttendanceRequest $request): JsonResponse|RedirectResponse
    {
        $token = $request->validated('token');
        $presensiTerjadwal = $this->presensiGuruService->findByToken($token);

        try {
            if ($presensiTerjadwal) {
                $hasil = $this->presensiGuruService->scan(
                    $request->user(),
                    $token,
                    $request->ip(),
                    $request->userAgent()
                );
                $record = $hasil['presensi'];
                if ($hasil['action'] === 'verification_required') {
                    $pesan = 'Waktu check-out sesi ini sudah lewat. Admin perlu memverifikasi kehadiran Anda.';
                    if ($request->expectsJson()) {
                        return response()->json([
                            'success' => false,
                            'reason' => 'session_expired',
                            'message' => $pesan,
                        ], 422);
                    }

                    return redirect()->route('guru.presensi.index', ['tab' => 'mentor'])->with('error', $pesan);
                }
                $pesan = $hasil['action'] === 'check_in'
                    ? 'Check-in berhasil pada pukul '.$record->waktu_check_in->format('H:i').'.'
                    : 'Check-out berhasil pada pukul '.$record->waktu_check_out->format('H:i').'.';
            } else {
                $record = $this->service->checkIn(
                    $request->user(),
                    $token,
                    $request->ip(),
                    $request->userAgent()
                );
                $pesan = 'Check-in berhasil. Status: '.($record->status_kehadiran === Presensi::STATUS_TERLAMBAT ? 'Terlambat' : 'Hadir')
                    .' pada pukul '.$record->waktu_scan->format('H:i').'.';
            }
        } catch (AttendanceCheckInException $e) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'reason' => $e->reason, 'message' => $e->getMessage()], $e->httpStatus());
            }

            $redirect = $request->input('return_to') === 'presensi'
                ? redirect()->route('guru.presensi.index', ['tab' => 'mentor'])
                : redirect()->route('attendance.scan');

            return $redirect->with('error', $e->getMessage());
        }

        if ($request->expectsJson()) {
            if ($presensiTerjadwal) {
                return response()->json([
                    'success' => true,
                    'status' => $record->status_presensi,
                    'action' => $hasil['action'],
                    'checked_in_at' => $record->waktu_check_in?->format('H:i:s'),
                    'checked_out_at' => $record->waktu_check_out?->format('H:i:s'),
                    'late_minutes' => $record->terlambat_menit,
                    'early_departure' => $record->pulang_cepat,
                    'message' => $pesan,
                ]);
            }

            return response()->json([
                'success' => true,
                'status' => $record->status_kehadiran,
                'checked_in_at' => $record->waktu_scan->format('H:i:s'),
                'message' => $pesan,
            ]);
        }

        $redirect = $request->input('return_to') === 'presensi'
            ? redirect()->route('guru.presensi.index', ['tab' => 'mentor'])
            : redirect()->route('attendance.scan');

        return $redirect->with('success', $pesan);
    }
}
