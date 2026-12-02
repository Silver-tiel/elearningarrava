<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAttendanceSessionRequest;
use App\Models\Presensi;
use App\Models\SesiPresensi;
use App\Services\AttendanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AttendanceSessionController extends Controller
{
    public function __construct(private readonly AttendanceService $service)
    {
    }

    public function index()
    {
        Gate::authorize('viewAny', SesiPresensi::class);

        $this->service->markExpired();

        $sessions = SesiPresensi::mentorSessions()
            ->withCount([
                'presensi as hadir_count' => fn ($q) => $q->where('status_kehadiran', Presensi::STATUS_HADIR),
                'presensi as terlambat_count' => fn ($q) => $q->where('status_kehadiran', Presensi::STATUS_TERLAMBAT),
            ])
            ->orderByDesc('tanggal_sesi')
            ->orderByDesc('waktu_mulai')
            ->paginate(15);

        return view('admin.attendance.index', compact('sessions'));
    }

    public function create()
    {
        Gate::authorize('create', SesiPresensi::class);

        return view('admin.attendance.create', [
            'defaultMulai' => now()->format('Y-m-d\TH:i'),
            'defaultBerakhir' => now()->addHours(2)->format('Y-m-d\TH:i'),
        ]);
    }

    public function store(StoreAttendanceSessionRequest $request)
    {
        $session = $this->service->createSession($request->validated(), $request->user());

        return redirect()
            ->route('admin.attendance.qr', $session)
            ->with('success', 'Sesi absensi berhasil dibuat. Tampilkan QR ini kepada mentor/guru.');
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
            ->route('admin.attendance.index')
            ->with('success', 'Sesi absensi "' . $attendanceSession->judul_sesi . '" telah ditutup.');
    }
}
