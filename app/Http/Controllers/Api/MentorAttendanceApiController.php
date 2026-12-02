<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\AttendanceCheckInException;
use App\Http\Controllers\Controller;
use App\Http\Requests\CheckInAttendanceRequest;
use App\Http\Requests\StoreAttendanceSessionRequest;
use App\Models\Presensi;
use App\Models\SesiPresensi;
use App\Services\AttendanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * API aplikasi mobile untuk Absensi Mentor/Guru dengan QR.
 * Memakai AttendanceService yang sama dengan versi web, sehingga aturan validasi identik.
 */
class MentorAttendanceApiController extends Controller
{
    public function __construct(private readonly AttendanceService $service)
    {
    }

    public function index(): JsonResponse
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
            ->limit(50)
            ->get()
            ->map(fn (SesiPresensi $s) => $this->format($s));

        return response()->json(['success' => true, 'data' => $sessions]);
    }

    public function store(StoreAttendanceSessionRequest $request): JsonResponse
    {
        $session = $this->service->createSession($request->validated(), $request->user());

        return response()
            ->json(['success' => true, 'message' => 'Sesi absensi berhasil dibuat.', 'data' => $this->format($session, true)], 201)
            ->header('Cache-Control', 'no-store, private');
    }

    /** Detail sesi termasuk token + tautan QR. Khusus admin. */
    public function show($id): JsonResponse
    {
        $session = SesiPresensi::mentorSessions()->findOrFail($id);
        Gate::authorize('view', $session);

        $this->service->markExpired();
        $session->refresh();

        return response()
            ->json(['success' => true, 'data' => $this->format($session, true)])
            ->header('Cache-Control', 'no-store, private');
    }

    public function report($id): JsonResponse
    {
        $session = SesiPresensi::mentorSessions()->findOrFail($id);
        Gate::authorize('report', $session);

        $this->service->markExpired();
        $session->refresh();
        $data = $this->service->report($session);

        return response()->json([
            'success' => true,
            'data' => [
                'sesi' => $this->format($session),
                'ringkasan' => $data['ringkasan'],
                'records' => $data['records']->map(fn (Presensi $r) => [
                    'id_pengguna' => $r->id_siswa,
                    'nama_pengguna' => $r->siswa->nama_pengguna ?? '-',
                    'status_kehadiran' => $r->status_kehadiran,
                    'checked_in_at' => $r->waktu_scan?->toIso8601String(),
                ])->values(),
                'belum' => $data['belum']->map(fn ($u) => [
                    'id_pengguna' => $u->id_pengguna,
                    'nama_pengguna' => $u->nama_pengguna,
                ])->values(),
            ],
        ]);
    }

    public function close($id): JsonResponse
    {
        $session = SesiPresensi::mentorSessions()->findOrFail($id);
        Gate::authorize('close', $session);

        $this->service->closeSession($session);

        return response()->json(['success' => true, 'message' => 'Sesi absensi telah ditutup.', 'data' => $this->format($session->refresh())]);
    }

    /** Check-in mentor/guru. Identitas SELALU dari token login; user_id dari klien diabaikan. */
    public function checkIn(CheckInAttendanceRequest $request): JsonResponse
    {
        try {
            $record = $this->service->checkIn(
                $request->user(),
                $request->validated('token'),
                $request->ip(),
                $request->userAgent()
            );
        } catch (AttendanceCheckInException $e) {
            return response()->json([
                'success' => false,
                'reason' => $e->reason,
                'message' => $e->getMessage(),
            ], $e->httpStatus());
        }

        $terlambat = $record->status_kehadiran === Presensi::STATUS_TERLAMBAT;

        return response()->json([
            'success' => true,
            'status_kehadiran' => $record->status_kehadiran,
            'checked_in_at' => $record->waktu_scan->toIso8601String(),
            'message' => 'Check-in berhasil. Status: ' . ($terlambat ? 'Terlambat' : 'Hadir')
                . ' pada pukul ' . $record->waktu_scan->format('H:i') . '.',
        ]);
    }

    /** Riwayat check-in milik guru yang sedang login (30 terakhir). */
    public function myRecords(Request $request): JsonResponse
    {
        Gate::authorize('checkIn', SesiPresensi::class);

        $records = Presensi::with('sesi:kode_sesi,judul_sesi')
            ->where('id_siswa', $request->user()->id_pengguna)
            ->orderByDesc('waktu_scan')
            ->limit(30)
            ->get()
            ->map(fn (Presensi $r) => [
                'kode_sesi' => $r->kode_sesi,
                'title' => $r->sesi->judul_sesi ?? '-',
                'status_kehadiran' => $r->status_kehadiran,
                'checked_in_at' => $r->waktu_scan?->toIso8601String(),
            ]);

        return response()->json(['success' => true, 'data' => $records]);
    }

    /** Token & tautan QR hanya disertakan jika $denganRahasia (khusus admin). */
    private function format(SesiPresensi $s, bool $denganRahasia = false): array
    {
        $data = [
            'kode_sesi' => $s->kode_sesi,
            'title' => $s->judul_sesi,
            'starts_at' => $s->startsAt()->toIso8601String(),
            'expires_at' => $s->batas_kadaluarsa?->toIso8601String(),
            'late_after_minutes' => $s->toleransi_telat_menit,
            'status' => $s->effectiveStatus(),
            'hadir_count' => (int) ($s->hadir_count ?? 0),
            'terlambat_count' => (int) ($s->terlambat_count ?? 0),
        ];

        if ($denganRahasia) {
            $data['token'] = $s->token_sesi;
            $data['check_in_url'] = $s->checkInUrl();
        }

        return $data;
    }
}
