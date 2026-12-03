<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SesiPresensi;
use App\Services\AttendanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AttendanceSessionController extends Controller
{
    public function __construct(private readonly AttendanceService $service)
    {
    }

    public function index(): RedirectResponse
    {
        Gate::authorize('viewAny', SesiPresensi::class);

        return redirect()->route('admin.attendance.scheduled');
    }

    public function create(): RedirectResponse
    {
        Gate::authorize('create', SesiPresensi::class);

        return redirect()
            ->route('admin.attendance.scheduled')
            ->with('warning', 'Presensi guru dibuat otomatis dari jadwal mengajar.');
    }

    public function store(): RedirectResponse
    {
        Gate::authorize('create', SesiPresensi::class);

        return redirect()
            ->route('admin.attendance.scheduled')
            ->with('warning', 'Sesi manual tidak dibuat. Presensi guru mengikuti jadwal mengajar.');
    }

    public function qr(SesiPresensi $attendanceSession)
    {
        Gate::authorize('view', $attendanceSession);

        return response()
            ->view('admin.attendance.qr', [
                'session' => $attendanceSession,
                'svg' => $this->service->qrSvg($attendanceSession),
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    public function report(SesiPresensi $attendanceSession)
    {
        Gate::authorize('report', $attendanceSession);

        $this->service->markExpired();
        $attendanceSession->refresh();

        return view('admin.attendance.report', array_merge(
            ['session' => $attendanceSession],
            $this->service->report($attendanceSession)
        ));
    }

    public function export(SesiPresensi $attendanceSession)
    {
        Gate::authorize('report', $attendanceSession);

        $baris = $this->service->csvRows($attendanceSession);
        $tgl = $attendanceSession->tanggal_sesi?->format('Ymd') ?? date('Ymd');
        $nama = 'absensi-mentor-' . $attendanceSession->kode_sesi . '-' . $tgl . '.csv';

        return response()->streamDownload(function () use ($baris) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($baris as $b) {
                fputcsv($out, $b);
            }
            fclose($out);
        }, $nama, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function close(Request $request, SesiPresensi $attendanceSession)
    {
        Gate::authorize('close', $attendanceSession);

        $this->service->closeSession($attendanceSession);

        return redirect()
            ->route('admin.attendance.scheduled')
            ->with('success', 'Sesi absensi "' . $attendanceSession->judul_sesi . '" telah ditutup.');
    }
}
