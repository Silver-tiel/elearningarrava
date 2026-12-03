<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\JadwalGuru;
use App\Models\Kelas;
use App\Models\Mapel;
use App\Models\PresensiGuru;
use App\Models\SesiPresensi;
use App\Services\PresensiGuruService;
use App\Services\PresensiSiswaService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class JadwalGuruController extends Controller
{
    public function store(
        Request $request,
        PresensiGuruService $presensiGuruService,
        PresensiSiswaService $presensiSiswaService
    ) {
        Gate::authorize('kelola-sistem');

        $data = $this->validatedSchedule($request);
        $kelas = Kelas::with('tingkatKelas')->findOrFail($data['kode_kelas']);
        $this->assertScheduleIsAvailable($data, $kelas);

        $jadwal = DB::transaction(function () use ($data, $kelas, $presensiGuruService, $presensiSiswaService) {
            $jadwal = JadwalGuru::create($this->scheduleAttributes($data, $kelas) + [
                'status_aktif' => true,
            ]);

            $tanggal = Carbon::parse($data['tanggal_sesi']);
            $presensiGuruService->generateForDate($tanggal);
            $presensiSiswaService->generateFromJadwal($tanggal);

            return $jadwal;
        });

        return $this->redirectToDate($jadwal->tanggal_sesi->toDateString())
            ->with('success', 'Jadwal tersimpan. Presensi siswa dan QR guru dibuat untuk tanggal tersebut.');
    }

    public function update(
        Request $request,
        JadwalGuru $jadwal,
        PresensiGuruService $presensiGuruService,
        PresensiSiswaService $presensiSiswaService
    ) {
        Gate::authorize('kelola-sistem');

        if (! $jadwal->canBeEdited()) {
            return $this->redirectToDate($jadwal->tanggal_sesi?->toDateString())
                ->withErrors(['jadwal' => 'Jadwal hanya dapat diubah sebelum sesi dimulai.']);
        }

        $data = $this->validatedSchedule($request);
        $kelas = Kelas::with('tingkatKelas')->findOrFail($data['kode_kelas']);
        $this->assertScheduleIsAvailable($data, $kelas, $jadwal);

        $tanggalLama = $jadwal->tanggal_sesi->copy();
        $jadwal = DB::transaction(function () use (
            $jadwal,
            $data,
            $kelas,
            $tanggalLama,
            $presensiGuruService,
            $presensiSiswaService
        ) {
            $jadwal->update($this->scheduleAttributes($data, $kelas));
            $jadwal->refresh();

            $presensiGuru = $jadwal->presensi()
                ->whereDate('tanggal_sesi', $tanggalLama->toDateString())
                ->first();

            if ($presensiGuru && $presensiGuru->status_presensi === PresensiGuru::STATUS_TERJADWAL) {
                $presensiGuru->update([
                    'id_guru' => $jadwal->id_guru,
                    'tanggal_sesi' => $jadwal->tanggal_sesi,
                    'waktu_mulai_rencana' => $jadwal->waktu_mulai,
                    'waktu_selesai_rencana' => $jadwal->waktu_selesai,
                    'bobot_sesi' => $jadwal->bobot_sesi,
                    'toleransi_telat_menit' => $jadwal->toleransi_telat_menit,
                ]);
            }

            $presensiSiswaService->refreshPendingSchedule($jadwal, $tanggalLama);
            $presensiGuruService->generateForDate($jadwal->tanggal_sesi);
            $presensiSiswaService->generateFromJadwal($jadwal->tanggal_sesi);

            return $jadwal;
        });

        return $this->redirectToDate($jadwal->tanggal_sesi->toDateString())
            ->with('success', 'Jadwal diperbarui sebelum sesi dimulai.');
    }

    public function cancel(
        JadwalGuru $jadwal,
        PresensiSiswaService $presensiSiswaService
    ) {
        Gate::authorize('kelola-sistem');

        if (! $jadwal->status_aktif) {
            return $this->redirectToDate($jadwal->tanggal_sesi?->toDateString())
                ->with('success', 'Jadwal sudah berstatus batal.');
        }

        DB::transaction(function () use ($jadwal) {
            $jadwal->update([
                'status_aktif' => false,
                'slot_tingkat_aktif' => null,
                'slot_guru_aktif' => null,
            ]);

            $jadwal->presensi()
                ->whereDate('tanggal_sesi', $jadwal->tanggal_sesi->toDateString())
                ->update([
                    'status_presensi' => PresensiGuru::STATUS_DIBATALKAN,
                    'jumlah_sesi_diakui' => 0,
                ]);

            $sesiSiswa = SesiPresensi::where(
                'kunci_otomatis',
                JadwalGuru::kunciPresensiSiswa($jadwal->kode_jadwal_guru, $jadwal->tanggal_sesi)
            )->first();

            if ($sesiSiswa) {
                $sesiSiswa->update([
                    'dibatalkan' => true,
                    'status_sesi' => SesiPresensi::STATUS_TUTUP,
                ]);
            }
        });

        return $this->redirectToDate($jadwal->tanggal_sesi->toDateString())
            ->with('success', 'Jadwal dibatalkan. Riwayat disimpan dan tidak dihitung sebagai presensi atau sesi gaji.');
    }

    private function validatedSchedule(Request $request): array
    {
        return $request->validate([
            'kode_kelas' => ['required', 'string', 'exists:kelas,kode_kelas'],
            'id_guru' => [
                'required',
                'string',
                Rule::exists('kelas_guru', 'id_guru')->where('kode_kelas', $request->input('kode_kelas')),
            ],
            'kode_mapel' => ['required', 'string', 'exists:mapel,kode_mapel'],
            'tanggal_sesi' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'nomor_sesi' => ['required', 'integer', Rule::in(array_keys(JadwalGuru::SESI))],
            'bobot_sesi' => ['required', 'numeric', Rule::in([0.5, 1])],
            'toleransi_telat_menit' => ['required', 'integer', 'between:0,15'],
        ], [
            'kode_kelas.required' => 'Pilih kelas terlebih dahulu.',
            'id_guru.exists' => 'Guru harus ditugaskan ke kelas yang dipilih.',
            'tanggal_sesi.after_or_equal' => 'Jadwal tidak dapat dibuat untuk tanggal yang sudah lewat.',
            'nomor_sesi.in' => 'Pilih salah satu sesi yang tersedia.',
            'bobot_sesi.in' => 'Bobot sesi harus 0,5 atau 1.',
            'toleransi_telat_menit.between' => 'Toleransi terlambat maksimal 15 menit.',
        ]);
    }

    private function assertScheduleIsAvailable(
        array $data,
        Kelas $kelas,
        ?JadwalGuru $jadwalDiubah = null
    ): void {
        if (! $kelas->status_aktif || ! $kelas->kode_tingkat_kelas) {
            throw ValidationException::withMessages([
                'kode_kelas' => 'Pilih kelas aktif yang sudah memiliki tingkat.',
            ]);
        }

        if (! Mapel::forJenjang($kelas->kode_jenjang)
            ->where('kode_mapel', $data['kode_mapel'])
            ->exists()) {
            throw ValidationException::withMessages([
                'kode_mapel' => 'Mata pelajaran tidak tersedia untuk jenjang kelas ini.',
            ]);
        }

        $sesi = JadwalGuru::SESI[(int) $data['nomor_sesi']];
        $mulai = Carbon::parse($data['tanggal_sesi'].' '.$sesi['mulai']);
        if ($mulai->lte(now())) {
            throw ValidationException::withMessages([
                'tanggal_sesi' => 'Jadwal hanya dapat dibuat atau diubah sebelum sesi dimulai.',
            ]);
        }

        $jadwalsAktif = JadwalGuru::activeForDate(Carbon::parse($data['tanggal_sesi']))
            ->where('nomor_sesi', (int) $data['nomor_sesi'])
            ->when($jadwalDiubah, fn ($query) => $query->where('kode_jadwal_guru', '!=', $jadwalDiubah->kode_jadwal_guru));

        if ((clone $jadwalsAktif)->where('kode_tingkat_kelas', $kelas->kode_tingkat_kelas)->exists()) {
            throw ValidationException::withMessages([
                'kode_kelas' => 'Tingkat kelas ini sudah memiliki jadwal pada tanggal dan sesi tersebut.',
            ]);
        }

        if ((clone $jadwalsAktif)->where('id_guru', $data['id_guru'])->exists()) {
            throw ValidationException::withMessages([
                'id_guru' => 'Guru tersebut sudah mengajar kelas lain pada tanggal dan sesi ini.',
            ]);
        }
    }

    private function scheduleAttributes(array $data, Kelas $kelas): array
    {
        $tanggal = Carbon::parse($data['tanggal_sesi']);
        $sesi = JadwalGuru::SESI[(int) $data['nomor_sesi']];

        return [
            'kode_kelas' => $kelas->kode_kelas,
            'kode_tingkat_kelas' => $kelas->kode_tingkat_kelas,
            'slot_tingkat_aktif' => JadwalGuru::slotTingkatAktifKey(
                $tanggal->toDateString(),
                (int) $data['nomor_sesi'],
                $kelas->kode_tingkat_kelas
            ),
            'slot_guru_aktif' => JadwalGuru::slotGuruAktifKey(
                $tanggal->toDateString(),
                (int) $data['nomor_sesi'],
                $data['id_guru']
            ),
            'id_guru' => $data['id_guru'],
            'kode_mapel' => $data['kode_mapel'],
            'tanggal_sesi' => $tanggal->toDateString(),
            'nomor_sesi' => (int) $data['nomor_sesi'],
            'hari' => $tanggal->dayOfWeekIso,
            'waktu_mulai' => $sesi['mulai'],
            'waktu_selesai' => $sesi['selesai'],
            'bobot_sesi' => $data['bobot_sesi'],
            'toleransi_telat_menit' => $data['toleransi_telat_menit'],
        ];
    }

    private function redirectToDate(?string $date)
    {
        return redirect()->route('guru.presensi.index', [
            'tab' => 'kelas',
            'tanggal_jadwal' => $date ?? now()->toDateString(),
        ]);
    }
}
