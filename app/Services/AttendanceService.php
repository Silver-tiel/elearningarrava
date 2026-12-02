<?php

namespace App\Services;

use App\Exceptions\AttendanceCheckInException as Gagal;
use App\Models\MasterReferensi;
use App\Models\Presensi;
use App\Models\SesiPresensi;
use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Logika absensi mentor/guru dengan QR yang dibuat admin.
 */
class AttendanceService
{
    public const MAKS_GAGAL_PER_MENIT = 10;

    public function createSession(array $data, User $admin): SesiPresensi
    {
        $startsAt = Carbon::parse($data['starts_at']);
        $expiresAt = Carbon::parse($data['expires_at']);
        $lateMinutes = isset($data['late_after_minutes']) ? (int) $data['late_after_minutes'] : null;

        return SesiPresensi::create([
            'id_guru' => $admin->id_pengguna,
            'judul_sesi' => $data['title'],
            'tanggal_sesi' => $startsAt->toDateString(),
            'waktu_mulai' => $startsAt->format('H:i:s'),
            'waktu_selesai' => $expiresAt->format('H:i:s'),
            'batas_tepat_waktu' => $lateMinutes !== null ? $startsAt->copy()->addMinutes($lateMinutes) : null,
            'batas_kadaluarsa' => $expiresAt,
            'toleransi_telat_menit' => $lateMinutes,
            'token_sesi' => $this->generateUniqueToken(),
            'status_sesi' => SesiPresensi::STATUS_BUKA,
        ]);
    }

    public function closeSession(SesiPresensi $session): SesiPresensi
    {
        if ($session->status_sesi !== SesiPresensi::STATUS_TUTUP) {
            $session->update(['status_sesi' => SesiPresensi::STATUS_TUTUP]);
        }

        return $session;
    }

    public function markExpired(): int
    {
        return SesiPresensi::mentorSessions()
            ->where('status_sesi', SesiPresensi::STATUS_BUKA)
            ->whereNotNull('batas_kadaluarsa')
            ->where('batas_kadaluarsa', '<=', now())
            ->update(['status_sesi' => SesiPresensi::STATUS_KADALUARSA]);
    }

    /**
     * @throws Gagal
     */
    public function checkIn(User $user, string $token, ?string $ip = null, ?string $userAgent = null): Presensi
    {
        if (!$user->isGuru()) {
            throw new Gagal(Gagal::FORBIDDEN_ROLE, 'Hanya mentor/guru yang dapat melakukan check-in absensi.');
        }

        $kunciUser = 'attendance-gagal:user:' . $user->id_pengguna;
        $kunciIp = 'attendance-gagal:ip:' . ($ip ?? 'tidak-diketahui');
        foreach ([$kunciUser, $kunciIp] as $kunci) {
            if (RateLimiter::tooManyAttempts($kunci, self::MAKS_GAGAL_PER_MENIT)) {
                $detik = RateLimiter::availableIn($kunci);
                throw new Gagal(Gagal::TOO_MANY_ATTEMPTS, "Terlalu banyak percobaan dengan token tidak valid. Coba lagi dalam {$detik} detik.");
            }
        }

        $token = trim($token);
        $session = preg_match('/^[A-Za-z0-9]{64}$/', $token)
            ? SesiPresensi::where('token_sesi', $token)->first()
            : null;

        if (!$session) {
            RateLimiter::hit($kunciUser, 60);
            RateLimiter::hit($kunciIp, 60);
            throw new Gagal(Gagal::TOKEN_INVALID, 'Token tidak valid. Periksa kembali QR atau token yang dimasukkan.');
        }

        if ($session->status_sesi === SesiPresensi::STATUS_TUTUP) {
            throw new Gagal(Gagal::SESSION_CLOSED, 'Sesi absensi ini sudah ditutup oleh admin.');
        }

        if ($session->status_sesi === SesiPresensi::STATUS_KADALUARSA || ($session->batas_kadaluarsa && $session->batas_kadaluarsa->lte(now()))) {
            if ($session->status_sesi === SesiPresensi::STATUS_BUKA) {
                $session->update(['status_sesi' => SesiPresensi::STATUS_KADALUARSA]);
            }
            throw new Gagal(Gagal::SESSION_EXPIRED, 'Sesi absensi ini sudah berakhir.');
        }

        if (!$session->hasStarted()) {
            throw new Gagal(Gagal::NOT_STARTED, 'Sesi absensi belum dimulai. Mulai pukul ' . $session->startsAt()->format('H:i') . '.');
        }

        $sudah = Presensi::where('kode_sesi', $session->kode_sesi)->where('id_siswa', $user->id_pengguna)->first();
        if ($sudah) {
            throw $this->sudahCheckIn($sudah);
        }

        $sekarang = now();
        $batas = $session->lateThreshold();
        $status = ($batas !== null && $sekarang->greaterThan($batas))
            ? Presensi::STATUS_TERLAMBAT
            : Presensi::STATUS_HADIR;

        try {
            return Presensi::create([
                'kode_sesi' => $session->kode_sesi,
                'id_siswa' => $user->id_pengguna,
                'waktu_scan' => $sekarang,
                'status_kehadiran' => $status,
                'alamat_ip' => $ip,
                'info_perangkat' => $userAgent !== null ? Str::limit($userAgent, 255, '') : null,
            ]);
        } catch (QueryException $e) {
            $sudah = Presensi::where('kode_sesi', $session->kode_sesi)->where('id_siswa', $user->id_pengguna)->first();
            if ($sudah) {
                throw $this->sudahCheckIn($sudah);
            }

            throw $e;
        }
    }

    public function findByToken(string $token): ?SesiPresensi
    {
        $token = trim($token);

        return preg_match('/^[A-Za-z0-9]{64}$/', $token)
            ? SesiPresensi::where('token_sesi', $token)->first()
            : null;
    }

    public function qrSvg(SesiPresensi $session, int $size = 360): string
    {
        $renderer = new ImageRenderer(new RendererStyle($size, 2), new SvgImageBackEnd());
        $svg = (new Writer($renderer))->writeString($session->checkInUrl());

        return preg_replace('/^<\?xml.*?\?>\s*/s', '', $svg);
    }

    /**
     * @return array{records: Collection, belum: Collection, ringkasan: array<string,int>}
     */
    public function report(SesiPresensi $session): array
    {
        $records = $session->presensi()
            ->with('siswa:id_pengguna,nama_pengguna,email')
            ->orderBy('waktu_scan')
            ->get();

        $belum = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_GURU)
            ->whereNotIn('id_pengguna', $records->pluck('id_siswa'))
            ->orderBy('nama_pengguna')
            ->get(['id_pengguna', 'nama_pengguna', 'email']);

        return [
            'records' => $records,
            'belum' => $belum,
            'ringkasan' => [
                'hadir' => $records->where('status_kehadiran', Presensi::STATUS_HADIR)->count(),
                'terlambat' => $records->where('status_kehadiran', Presensi::STATUS_TERLAMBAT)->count(),
                'belum' => $belum->count(),
            ],
        ];
    }

    public function csvRows(SesiPresensi $session): array
    {
        $data = $this->report($session);
        $baris = [['Nama', 'Email', 'Status', 'Waktu Check-in']];

        foreach ($data['records'] as $r) {
            $baris[] = [
                $this->aman($r->siswa->nama_pengguna ?? '-'),
                $this->aman($r->siswa->email ?? '-'),
                $r->status_kehadiran === Presensi::STATUS_TERLAMBAT ? 'Terlambat' : 'Hadir',
                $r->waktu_scan ? $r->waktu_scan->format('Y-m-d H:i:s') : '',
            ];
        }
        foreach ($data['belum'] as $u) {
            $baris[] = [$this->aman($u->nama_pengguna), $this->aman($u->email), 'Belum check-in', ''];
        }

        return $baris;
    }

    private function sudahCheckIn(Presensi $rec): Gagal
    {
        $jam = $rec->waktu_scan ? $rec->waktu_scan->format('H:i') : '-';
        return new Gagal(
            Gagal::ALREADY_CHECKED_IN,
            "Anda sudah check-in pada sesi ini pukul {$jam}."
        );
    }

    private function generateUniqueToken(): string
    {
        do {
            $token = Str::random(64);
        } while (SesiPresensi::where('token_sesi', $token)->exists());

        return $token;
    }

    private function aman(string $nilai): string
    {
        return preg_match('/^[=+\-@\t\r]/', $nilai) ? "'" . $nilai : $nilai;
    }
}
