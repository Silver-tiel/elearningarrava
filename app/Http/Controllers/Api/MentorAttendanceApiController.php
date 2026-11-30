<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\AttendanceCheckInException;
use App\Http\Controllers\Controller;
use App\Http\Requests\CheckInAttendanceRequest;
use App\Http\Requests\StoreAttendanceSessionRequest;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Services\AttendanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * API aplikasi mobile untuk Absensi Mentor/Guru dengan QR.
 * Memakai AttendanceService yang sama dengan versi web, sehingga aturan validasi identik.
 *
 * Admin  : daftar/buat/lihat (QR + token)/rekap/tutup sesi.
 * Guru   : check-in untuk dirinya sendiri + riwayat check-in miliknya.
 */
class MentorAttendanceApiController extends Controller
{
    public function __construct(private readonly AttendanceService $service)
    {
    }

    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', AttendanceSession::class);

        $this->service->markExpired();

        $sessions = AttendanceSession::query()
            ->withCount([
                'records as hadir_count' => fn ($q) => $q->where('status', AttendanceRecord::STATUS_HADIR),
                'records as terlambat_count' => fn ($q) => $q->where('status', AttendanceRecord::STATUS_TERLAMBAT),
            ])
            ->orderByDesc('starts_at')
            ->limit(50)
            ->get()
            ->map(fn (AttendanceSession $s) => $this->format($s));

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
        $session = AttendanceSession::findOrFail($id);
        Gate::authorize('view', $session);

        $this->service->markExpired();
        $session->refresh();

        return response()
            ->json(['success' => true, 'data' => $this->format($session, true)])
            ->header('Cache-Control', 'no-store, private');
    }

    public function report($id): JsonResponse
    {
        $session = AttendanceSession::findOrFail($id);
        Gate::authorize('report', $session);

        $this->service->markExpired();
        $session->refresh();
        $data = $this->service->report($session);

        return response()->json([
            'success' => true,
            'data' => [
                'sesi' => $this->format($session),
                'ringkasan' => $data['ringkasan'],
                'records' => $data['records']->map(fn (AttendanceRecord $r) => [
                    'user_id' => (int) $r->user_id,
                    'nama' => $r->user->nama ?? '-',
                    'status' => $r->status,
                    'checked_in_at' => $r->checked_in_at->toIso8601String(),
                ])->values(),
                'belum' => $data['belum']->map(fn ($u) => [
                    'user_id' => (int) $u->id_user,
                    'nama' => $u->nama,
                ])->values(),
            ],
        ]);
    }

    public function close($id): JsonResponse
    {
        $session = AttendanceSession::findOrFail($id);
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

        $terlambat = $record->status === AttendanceRecord::STATUS_TERLAMBAT;

        return response()->json([
            'success' => true,
            'status' => $record->status,
            'checked_in_at' => $record->checked_in_at->toIso8601String(),
            'message' => 'Check-in berhasil. Status: ' . ($terlambat ? 'Terlambat' : 'Hadir')
                . ' pada pukul ' . $record->checked_in_at->format('H:i') . '.',
        ]);
    }

    /** Riwayat check-in milik guru yang sedang login (30 terakhir). */
    public function myRecords(Request $request): JsonResponse
    {
        Gate::authorize('checkIn', AttendanceSession::class);

        $records = AttendanceRecord::with('session:id,title')
            ->where('user_id', $request->user()->id_user)
            ->orderByDesc('checked_in_at')
            ->limit(30)
            ->get()
            ->map(fn (AttendanceRecord $r) => [
                'title' => $r->session->title ?? '-',
                'status' => $r->status,
                'checked_in_at' => $r->checked_in_at->toIso8601String(),
            ]);

        return response()->json(['success' => true, 'data' => $records]);
    }

    /** Token & tautan QR hanya disertakan jika $denganRahasia (khusus admin). */
    private function format(AttendanceSession $s, bool $denganRahasia = false): array
    {
        $data = [
            'id' => (int) $s->id,
            'title' => $s->title,
            'starts_at' => $s->starts_at->toIso8601String(),
            'expires_at' => $s->expires_at->toIso8601String(),
            'late_after_minutes' => $s->late_after_minutes,
            'status' => $s->effectiveStatus(),
            'hadir_count' => (int) ($s->hadir_count ?? 0),
            'terlambat_count' => (int) ($s->terlambat_count ?? 0),
        ];

        if ($denganRahasia) {
            $data['token'] = $s->token;
            $data['check_in_url'] = $s->checkInUrl();
        }

        return $data;
    }
}
