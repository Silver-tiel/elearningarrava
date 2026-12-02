<?php

namespace App\Http\Controllers;

use App\Exceptions\AttendanceCheckInException;
use App\Http\Requests\CheckInAttendanceRequest;
use App\Models\Presensi;
use App\Models\SesiPresensi;
use App\Services\AttendanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AttendanceCheckInController extends Controller
{
    public function __construct(private readonly AttendanceService $service)
    {
    }

    public function scan()
    {
        Gate::authorize('checkIn', SesiPresensi::class);

        return view('attendance.scan');
    }

    public function confirm(Request $request)
    {
        Gate::authorize('checkIn', SesiPresensi::class);

        $token = trim((string) $request->query('token', ''));
        $session = $this->service->findByToken($token);

        return view('attendance.confirm', [
            'session' => $session,
            'token' => $session ? $token : null,
            'status' => $session?->effectiveStatus(),
        ]);
    }

    public function store(CheckInAttendanceRequest $request): JsonResponse|RedirectResponse
    {
        try {
            $record = $this->service->checkIn(
                $request->user(),
                $request->validated('token'),
                $request->ip(),
                $request->userAgent()
            );
        } catch (AttendanceCheckInException $e) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'reason' => $e->reason, 'message' => $e->getMessage()], $e->httpStatus());
            }

            $redirect = $request->input('return_to') === 'presensi'
                ? redirect()->route('guru.presensi.index', ['tab' => 'mentor'])
                : redirect()->route('attendance.scan');

            return $redirect->with('error', $e->getMessage());
        }

        $pesan = 'Check-in berhasil. Status: ' . ($record->status_kehadiran === Presensi::STATUS_TERLAMBAT ? 'Terlambat' : 'Hadir')
            . ' pada pukul ' . $record->waktu_scan->format('H:i') . '.';

        if ($request->expectsJson()) {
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
