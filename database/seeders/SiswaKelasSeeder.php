<?php

namespace Database\Seeders;

use App\Models\HasilQuizModul;
use App\Models\MasterReferensi;
use App\Models\OrangtuaSiswa;
use App\Models\Quiz;
use App\Models\TingkatKelas;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class SiswaKelasSeeder extends Seeder
{
    private const MIN_SISWA_PER_KELAS = 5;

    public function run(): void
    {
        if (! Schema::hasTable('tingkat_kelas') || ! Schema::hasTable('pengguna')) {
            throw new RuntimeException('Tabel tingkat_kelas dan pengguna harus tersedia sebelum menjalankan SiswaKelasSeeder.');
        }

        $tingkatList = TingkatKelas::aktif()->get();
        if ($tingkatList->isEmpty()) {
            $this->call(TingkatKelasSeeder::class);
            $tingkatList = TingkatKelas::aktif()->get();
        }

        $passwordHash = Hash::make('password123');
        $totalSiswaBaru = 0;
        $totalOrtuBaru = 0;
        $totalHasilQuizBaru = 0;

        foreach ($tingkatList as $tingkat) {
            $existing = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)
                ->where('kode_tingkat_kelas', $tingkat->kode_tingkat_kelas)
                ->count();

            $kurang = max(0, self::MIN_SISWA_PER_KELAS - $existing);
            $kelasPad = str_pad((string) $tingkat->urutan_tingkat, 2, '0', STR_PAD_LEFT);

            $quizzes = Quiz::published()
                ->bukanDungeon()
                ->where('kode_jenjang', $tingkat->kode_jenjang)
                ->where(function ($query) use ($tingkat) {
                    $query->whereNull('kode_tingkat_kelas')
                        ->orWhere('kode_tingkat_kelas', $tingkat->kode_tingkat_kelas);
                })
                ->orderBy('kode_kuis')
                ->get();

            $quizTotals = [];
            foreach ($quizzes as $quiz) {
                $totalSoal = (int) $quiz->soal()->sum('poin_soal');
                $quizTotals[$quiz->kode_kuis] = $totalSoal > 0 ? $totalSoal : 100;
            }

            $dibuat = 0;
            for ($slot = 1; $slot <= self::MIN_SISWA_PER_KELAS && $dibuat < $kurang; $slot++) {
                $emailSiswa = "siswa.k{$kelasPad}.{$slot}@arrava.id";
                $nisnSiswa = "2026{$kelasPad}" . str_pad((string) $slot, 2, '0', STR_PAD_LEFT);

                $siswa = User::where('email', $emailSiswa)
                    ->orWhere('nisn', $nisnSiswa)
                    ->first();

                if ($siswa) {
                    continue;
                }

                $siswa = User::create([
                    'nama_pengguna' => "Siswa Kelas {$tingkat->urutan_tingkat} #{$slot}",
                    'nama_akun' => "siswak{$kelasPad}_{$slot}",
                    'email' => $emailSiswa,
                    'password' => $passwordHash,
                    'nisn' => $nisnSiswa,
                    'nomor_hp' => '0813' . $kelasPad . str_pad((string) $slot, 6, '0', STR_PAD_LEFT),
                    'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
                    'kode_jenjang' => $tingkat->kode_jenjang,
                    'kode_tingkat_kelas' => $tingkat->kode_tingkat_kelas,
                    'asal_sekolah' => 'Arrava Learning Center',
                    'status_akun' => 'Aktif',
                ]);
                $dibuat++;
                $totalSiswaBaru++;

                $emailOrtu = "ortu.k{$kelasPad}.{$slot}@arrava.id";
                $kodeOrtu = "OT-2026{$kelasPad}" . str_pad((string) $slot, 2, '0', STR_PAD_LEFT);

                $ortu = User::where('email', $emailOrtu)
                    ->orWhere('kode_identitas_lain', $kodeOrtu)
                    ->first();

                if (! $ortu) {
                    $ortu = User::create([
                        'nama_pengguna' => "Ortu Kelas {$tingkat->urutan_tingkat} #{$slot}",
                        'nama_akun' => "ortuk{$kelasPad}_{$slot}",
                        'email' => $emailOrtu,
                        'password' => $passwordHash,
                        'nisn' => null,
                        'kode_identitas_lain' => $kodeOrtu,
                        'nomor_hp' => '0815' . $kelasPad . str_pad((string) $slot, 6, '0', STR_PAD_LEFT),
                        'kode_tipe_pengguna' => MasterReferensi::PERAN_ORTU,
                        'kode_jenjang' => $tingkat->kode_jenjang,
                        'status_akun' => 'Aktif',
                    ]);
                    $totalOrtuBaru++;
                }

                OrangtuaSiswa::firstOrCreate([
                    'id_orangtua' => $ortu->id_pengguna,
                    'id_siswa' => $siswa->id_pengguna,
                ]);

                if ($quizzes->isNotEmpty()) {
                    $jumlahKuis = min(3, $quizzes->count());
                    for ($idx = 0; $idx < $jumlahKuis; $idx++) {
                        $quiz = $quizzes[($slot + $idx - 1) % $quizzes->count()];

                        $sudahAda = HasilQuizModul::where('id_pengguna', $siswa->id_pengguna)
                            ->where('kode_kuis', $quiz->kode_kuis)
                            ->exists();

                        if ($sudahAda) {
                            continue;
                        }

                        $totalPoin = $quizTotals[$quiz->kode_kuis];
                        $lulus = (($slot + $idx) % 3) !== 0;
                        $persen = $lulus
                            ? (75 + (($slot * 5 + $idx * 7) % 21))
                            : (35 + (($slot * 5 + $idx * 7) % 21));
                        $poinDidapat = (int) round($totalPoin * ($persen / 100));
                        $poinProfil = $lulus ? $poinDidapat : 0;

                        $hariLalu = (($tingkat->urutan_tingkat + $slot + $idx) % 7) + 1;
                        $jam = 8 + (($slot + $idx) % 10);
                        $waktuPengerjaan = now()->subDays($hariLalu)->setTime($jam, 15, 0);

                        HasilQuizModul::create([
                            'id_pengguna' => $siswa->id_pengguna,
                            'kode_kuis' => $quiz->kode_kuis,
                            'total_poin' => $totalPoin,
                            'poin_didapat' => $poinDidapat,
                            'poin_profil_diberikan' => $poinProfil,
                            'status_lulus' => $lulus,
                            'waktu_pengerjaan' => $waktuPengerjaan,
                        ]);
                        $totalHasilQuizBaru++;
                    }
                }
            }
        }

        $this->command?->info("SiswaKelasSeeder: +{$totalSiswaBaru} siswa, +{$totalOrtuBaru} orang tua, +{$totalHasilQuizBaru} hasil kuis.");
    }
}
