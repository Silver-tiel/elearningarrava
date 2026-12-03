<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\AttendanceCheckInException;
use App\Http\Controllers\Controller;
use App\Http\Requests\CheckInAttendanceRequest;
use App\Models\Presensi;
use App\Models\PresensiGuru;
use App\Models\SesiPresensi;
use App\Services\AttendanceService;
use App\Services\PresensiGuruService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * API mobile untuk presensi terjadwal dan akses baca sesi QR lama.
 */
class MentorAttendanceApiController extends Controller
{
    public function __construct(
        private readonly AttendanceService $service,
        private readonly PresensiGuruService $presensiGuruService
    ) {}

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

    public function store(): JsonResponse
    {
        return response()
            ->json([
                'success' => false,
                'message' => 'Presensi guru dibuat otomatis dari jadwal mengajar; pembuatan sesi manual sudah tidak tersedia.',
            ], 410)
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
        $token = $request->validated('token');
        $presensiTerjadwal = $this->presensiGuruService->findByToken($token);

        if ($presensiTerjadwal) {
            try {
                $hasil = $this->presensiGuruService->scan(
                    $request->user(),
                    $token,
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

            $record = $hasil['presensi'];
            if ($hasil['action'] === 'verification_required') {
                return response()->json([
                    'success' => false,
                    'reason' => 'session_expired',
                    'message' => 'Waktu check-out sesi ini sudah lewat. Admin perlu memverifikasi kehadiran Anda.',
                ], 422);
            }

            $terlambat = $record->terlambat_menit > 0;
            $message = $hasil['action'] === 'check_in'
                ? 'Check-in berhasil. Status: '.($terlambat ? 'Terlambat' : 'Hadir')
                    .' pada pukul '.$record->waktu_check_in->format('H:i').'.'
                : 'Check-out berhasil pada pukul '.$record->waktu_check_out->format('H:i').'.';

            return response()->json([
                'success' => true,
                'status_kehadiran' => $terlambat ? Presensi::STATUS_TERLAMBAT : Presensi::STATUS_HADIR,
                'status_presensi' => $record->status_presensi,
                'action' => $hasil['action'],
                'checked_in_at' => $record->waktu_check_in?->toIso8601String(),
                'checked_out_at' => $record->waktu_check_out?->toIso8601String(),
                'late_minutes' => $record->terlambat_menit,
                'early_departure' => $record->pulang_cepat,
                'message' => $message,
            ]);
        }

        try {
            $record = $this->service->checkIn(
                $request->user(),
                $token,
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
            'message' => 'Check-in berhasil. Status: '.($terlambat ? 'Terlambat' : 'Hadir')
                .' pada pukul '.$record->waktu_scan->format('H:i').'.',
        ]);
    }

    /** Riwayat check-in milik guru yang sedang login (30 terakhir). */
    public function myRecords(Request $request): JsonResponse
    {
        Gate::authorize('checkIn', SesiPresensi::class);

        $userId = $request->user()->id_pengguna;

        $scheduled = PresensiGuru::with('jadwalGuru')
            ->where('id_guru', $userId)
            ->whereNotNull('waktu_check_in')
            ->orderByDesc('waktu_check_in')
            ->limit(30)
            ->get()
            ->map(function (PresensiGuru $r) {
                $terlambat = $r->terlambat_menit > 0;
                $judul = $r->jadwalGuru?->judul_jadwal ?? 'Jadwal Mengajar';

                return [
                    'kode_sesi' => $r->kode_presensi_guru,
                    'title' => $judul,
                    'status_kehadiran' => $terlambat ? Presensi::STATUS_TERLAMBAT : Presensi::STATUS_HADIR,
                    'status_presensi' => $r->status_presensi,
                    'checked_in_at' => $r->waktu_check_in?->toIso8601String(),
                    'checked_out_at' => $r->waktu_check_out?->toIso8601String(),
                    'early_departure' => (bool) $r->pulang_cepat,
                ];
            });

        $legacy = Presensi::with('sesi:kode_sesi,judul_sesi')
            ->where('id_siswa', $userId)
            ->orderByDesc('waktu_scan')
            ->limit(30)
            ->get()
            ->map(fn (Presensi $r) => [
                'kode_sesi' => $r->kode_sesi,
                'title' => $r->sesi->judul_sesi ?? '-',
                'status_kehadiran' => $r->status_kehadiran,
                'checked_in_at' => $r->waktu_scan?->toIso8601String(),
            ]);

        $records = $scheduled
            ->concat($legacy)
            ->sortByDesc('checked_in_at')
            ->take(30)
            ->values();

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
