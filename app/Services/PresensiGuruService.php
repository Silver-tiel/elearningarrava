<?php

namespace App\Services;

use App\Exceptions\AttendanceCheckInException as Gagal;
use App\Models\JadwalGuru;
use App\Models\PresensiGuru;
use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PresensiGuruService
{
    public function generateForDate(Carbon $date): int
    {
        $tanggal = $date->copy()->startOfDay();

        $dibuat = 0;
        $jadwals = JadwalGuru::activeForDate($tanggal)
            ->whereHas('kelas', fn ($query) => $query->where('status_aktif', true))
            ->get();

        foreach ($jadwals as $jadwal) {
            $presensi = PresensiGuru::firstOrCreate(
                [
                    'kode_jadwal_guru' => $jadwal->kode_jadwal_guru,
                    'tanggal_sesi' => $tanggal,
                ],
                [
                    'id_guru' => $jadwal->id_guru,
                    'waktu_mulai_rencana' => $jadwal->waktu_mulai,
                    'waktu_selesai_rencana' => $jadwal->waktu_selesai,
                    'bobot_sesi' => $jadwal->bobot_sesi,
                    'toleransi_telat_menit' => $jadwal->toleransi_telat_menit,
                    'token_qr' => $this->tokenUnik(),
                    'status_presensi' => PresensiGuru::STATUS_TERJADWAL,
                ]
            );

            if ($presensi->wasRecentlyCreated) {
                $dibuat++;
            }
        }

        return $dibuat;
    }

    public function finalizePastOccurrences(Carbon $now): int
    {
        $presensiHariIniDanSebelumnya = PresensiGuru::query()
            ->whereIn('status_presensi', [
                PresensiGuru::STATUS_TERJADWAL,
                PresensiGuru::STATUS_BELUM_PULANG,
            ])
            ->whereDate('tanggal_sesi', '<=', $now->toDateString())
            ->get();

        $diperbarui = 0;
        foreach ($presensiHariIniDanSebelumnya as $presensi) {
            if (! $presensi->endsAt()->lt($now)) {
                continue;
            }

            if ($presensi->status_presensi === PresensiGuru::STATUS_TERJADWAL) {
                $presensi->update([
                    'status_presensi' => PresensiGuru::STATUS_TIDAK_HADIR,
                    'jumlah_sesi_diakui' => 0,
                ]);
                $diperbarui++;

                continue;
            }

            if ($presensi->status_presensi === PresensiGuru::STATUS_BELUM_PULANG) {
                $presensi->update([
                    'status_presensi' => PresensiGuru::STATUS_PERLU_VERIFIKASI,
                ]);
                $diperbarui++;
            }
        }

        return $diperbarui;
    }

    public function findByToken(string $token): ?PresensiGuru
    {
        $token = trim($token);

        if (! preg_match('/^[A-Za-z0-9]{64}$/', $token)) {
            return null;
        }

        return PresensiGuru::where('token_qr', $token)->first();
    }

    /**
     * @return array{presensi: PresensiGuru, action: 'check_in'|'check_out'|'verification_required'}
     *
     * @throws Gagal
     */
    public function scan(User $user, string $token, ?string $ip = null, ?string $userAgent = null): array
    {
        if (! $user->isGuru()) {
            throw new Gagal(Gagal::FORBIDDEN_ROLE, 'Hanya guru/mentor yang dapat melakukan presensi.');
        }

        return DB::transaction(function () use ($user, $token, $ip, $userAgent) {
            $presensi = PresensiGuru::where('token_qr', trim($token))->lockForUpdate()->first();
            if (! $presensi) {
                throw new Gagal(Gagal::TOKEN_INVALID, 'QR presensi tidak valid.');
            }

            if ($presensi->id_guru !== $user->id_pengguna) {
                throw new Gagal(Gagal::FORBIDDEN_ROLE, 'QR ini hanya berlaku untuk guru yang ditugaskan.');
            }

            if ($presensi->status_presensi === PresensiGuru::STATUS_DIBATALKAN) {
                throw new Gagal(Gagal::SESSION_EXPIRED, 'Jadwal ini telah dibatalkan dan QR tidak dapat digunakan.');
            }

            $now = now();
            if ($presensi->status_presensi === PresensiGuru::STATUS_TERJADWAL) {
                if ($now->lt($presensi->startsAt())) {
                    throw new Gagal(
                        Gagal::NOT_STARTED,
                        'Presensi belum dibuka. Mulai pukul '.$presensi->startsAt()->format('H:i').'.'
                    );
                }

                if ($now->gt($presensi->endsAt())) {
                    throw new Gagal(Gagal::SESSION_EXPIRED, 'Waktu check-in untuk sesi ini sudah berakhir.');
                }

                $batasTerlambat = $presensi->startsAt()->addMinutes($presensi->toleransi_telat_menit);
                $terlambatMenit = $now->gt($batasTerlambat)
                    ? (int) ceil($batasTerlambat->diffInSeconds($now) / 60)
                    : 0;

                $presensi->update([
                    'waktu_check_in' => $now,
                    'terlambat_menit' => $terlambatMenit,
                    'status_presensi' => PresensiGuru::STATUS_BELUM_PULANG,
                    'alamat_ip' => $ip,
                    'info_perangkat' => $userAgent !== null ? Str::limit($userAgent, 255, '') : null,
                ]);

                return ['presensi' => $presensi->refresh(), 'action' => 'check_in'];
            }

            if ($presensi->status_presensi === PresensiGuru::STATUS_BELUM_PULANG
                && $presensi->waktu_check_out === null
                && $now->gt($presensi->endsAt())) {
                $presensi->update([
                    'status_presensi' => PresensiGuru::STATUS_PERLU_VERIFIKASI,
                ]);

                return ['presensi' => $presensi->refresh(), 'action' => 'verification_required'];
            }

            if ($presensi->status_presensi === PresensiGuru::STATUS_BELUM_PULANG
                && $presensi->waktu_check_out === null) {
                $presensi->update([
                    'waktu_check_out' => $now,
                    'pulang_cepat' => $now->lt($presensi->endsAt()),
                    'status_presensi' => PresensiGuru::STATUS_SELESAI,
                    'jumlah_sesi_diakui' => $presensi->bobot_sesi,
                ]);

                return ['presensi' => $presensi->refresh(), 'action' => 'check_out'];
            }

            if ($presensi->status_presensi === PresensiGuru::STATUS_PERLU_VERIFIKASI) {
                throw new Gagal(
                    Gagal::SESSION_EXPIRED,
                    'Waktu check-out sesi ini sudah lewat. Admin perlu memverifikasi kehadiran Anda.'
                );
            }

            throw new Gagal(
                Gagal::ALREADY_CHECKED_IN,
                'Check-in dan check-out untuk sesi ini sudah tercatat.'
            );
        });
    }

    public function correctCheckOut(
        PresensiGuru $presensi,
        User $admin,
        Carbon $waktuPulang,
        string $alasan
    ): PresensiGuru {
        if ($presensi->waktu_check_in === null) {
            throw new \LogicException('Check-out tidak dapat dikoreksi sebelum check-in tercatat.');
        }

        $presensi->update([
            'waktu_check_out' => $waktuPulang,
            'pulang_cepat' => $waktuPulang->lt($presensi->endsAt()),
            'status_presensi' => PresensiGuru::STATUS_SELESAI,
            'jumlah_sesi_diakui' => $presensi->bobot_sesi,
            'dikoreksi_oleh' => $admin->id_pengguna,
            'waktu_koreksi' => now(),
            'alasan_koreksi' => $alasan,
        ]);

        return $presensi->refresh();
    }

    public function qrSvg(PresensiGuru $presensi, int $size = 360): string
    {
        $renderer = new ImageRenderer(new RendererStyle($size, 2), new SvgImageBackEnd);
        $svg = (new Writer($renderer))->writeString($presensi->checkInUrl());

        return preg_replace('/^<\?xml.*?\?>\s*/s', '', $svg) ?? $svg;
    }

    private function tokenUnik(): string
    {
        do {
            $token = Str::random(64);
        } while (PresensiGuru::where('token_qr', $token)->exists());

        return $token;
    }
}
