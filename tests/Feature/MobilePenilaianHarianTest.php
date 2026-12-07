<?php

namespace Tests\Feature;

use App\Models\HasilQuizModul;
use App\Models\Mapel;
use App\Models\MasterReferensi;
use App\Models\Presensi;
use App\Models\Quiz;
use App\Models\SesiPresensi;
use App\Models\TingkatKelas;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\TingkatKelasSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MobilePenilaianHarianTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([MasterDataSeeder::class, TingkatKelasSeeder::class]);
    }

    public function test_mobile_recap_returns_and_updates_daily_assessment_only_for_present_students(): void
    {
        $guru = User::create([
            'nama_pengguna' => 'Guru Penilaian',
            'email' => 'guru.penilaian@example.test',
            'password' => bcrypt('password'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_GURU,
        ]);

        $tingkatSd = TingkatKelas::where('kode_jenjang', MasterReferensi::JENJANG_SD)->firstOrFail();
        $mapel = Mapel::create([
            'kode_mapel' => 'MTK-TEST',
            'nama_mapel' => 'Matematika Uji',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
        ]);

        $siswaHadir = User::create([
            'nama_pengguna' => 'Siswa Hadir',
            'email' => 'hadir.penilaian@example.test',
            'password' => bcrypt('password'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => $tingkatSd->kode_tingkat_kelas,
        ]);

        $siswaAlpha = User::create([
            'nama_pengguna' => 'Siswa Alpha',
            'email' => 'alpha.penilaian@example.test',
            'password' => bcrypt('password'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => $tingkatSd->kode_tingkat_kelas,
        ]);

        $sesi = SesiPresensi::create([
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => $tingkatSd->kode_tingkat_kelas,
            'kode_mapel' => $mapel->kode_mapel,
            'id_guru' => $guru->id_pengguna,
            'judul_sesi' => 'Sesi Uji Penilaian',
            'tanggal_sesi' => now()->toDateString(),
            'status_sesi' => 'buka',
        ]);

        Presensi::create([
            'kode_sesi' => $sesi->kode_sesi,
            'id_siswa' => $siswaHadir->id_pengguna,
            'status_kehadiran' => 'hadir',
            'waktu_scan' => now(),
        ]);

        Presensi::create([
            'kode_sesi' => $sesi->kode_sesi,
            'id_siswa' => $siswaAlpha->id_pengguna,
            'status_kehadiran' => 'alpha',
        ]);

        $this->actingAs($guru)
            ->patchJson("/api/sesi/{$sesi->kode_sesi}/siswa/{$siswaAlpha->id_pengguna}/penilaian", [
                'nilai_presensi' => 90,
                'catatan_penilaian' => 'Tidak boleh tersimpan',
                'status_bintang' => true,
            ])
            ->assertStatus(422);

        $this->actingAs($guru)
            ->patchJson("/api/sesi/{$sesi->kode_sesi}/siswa/{$siswaHadir->id_pengguna}/status", [
                'status_kehadiran' => 'hadir',
                'nilai_presensi' => 95,
                'catatan_penilaian' => 'Sangat aktif di kelas',
                'status_bintang' => true,
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.nilai_presensi', 95)
            ->assertJsonPath('data.catatan_penilaian', 'Sangat aktif di kelas')
            ->assertJsonPath('data.status_bintang', true);

        $this->actingAs($guru)
            ->getJson("/api/sesi/{$sesi->kode_sesi}/rekap")
            ->assertOk()
            ->assertJsonFragment([
                'id_siswa' => $siswaHadir->id_pengguna,
                'nilai_presensi' => 95,
                'catatan_penilaian' => 'Sangat aktif di kelas',
                'status_bintang' => true,
            ]);
    }

    public function test_optional_daily_quiz_blends_score_and_falls_back_to_manual_when_unattempted(): void
    {
        $guru = User::create([
            'nama_pengguna' => 'Guru Quiz Harian',
            'email' => 'guru.quizharian@example.test',
            'password' => bcrypt('password'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_GURU,
        ]);

        $tingkatSd = TingkatKelas::where('kode_jenjang', MasterReferensi::JENJANG_SD)->firstOrFail();
        $mapel = Mapel::create([
            'kode_mapel' => 'MTK-QUIZ',
            'nama_mapel' => 'Matematika Quiz',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
        ]);

        $siswaDenganQuiz = User::create([
            'nama_pengguna' => 'Siswa Dengan Quiz',
            'email' => 'siswa.quiz@example.test',
            'password' => bcrypt('password'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => $tingkatSd->kode_tingkat_kelas,
        ]);

        $siswaTanpaQuiz = User::create([
            'nama_pengguna' => 'Siswa Tanpa Quiz',
            'email' => 'siswa.noquiz@example.test',
            'password' => bcrypt('password'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => $tingkatSd->kode_tingkat_kelas,
        ]);

        $quiz = Quiz::create([
            'kode_kuis' => 'KUIS-HARIAN-01',
            'judul_kuis' => 'Quiz Harian Pecahan',
            'kode_tipe_kuis' => MasterReferensi::KUIS_HARIAN,
            'kode_tingkat_kuis' => MasterReferensi::TINGKAT_MUDAH,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => $tingkatSd->kode_tingkat_kelas,
            'kode_mapel' => $mapel->kode_mapel,
            'status_kuis' => 'Tersedia',
            'id_pembuat' => $guru->id_pengguna,
        ]);

        HasilQuizModul::create([
            'id_pengguna' => $siswaDenganQuiz->id_pengguna,
            'kode_kuis' => $quiz->kode_kuis,
            'total_poin' => 100,
            'poin_didapat' => 80,
            'status_lulus' => true,
            'waktu_pengerjaan' => now(),
        ]);

        $sesi = SesiPresensi::create([
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => $tingkatSd->kode_tingkat_kelas,
            'kode_mapel' => $mapel->kode_mapel,
            'id_guru' => $guru->id_pengguna,
            'judul_sesi' => 'Sesi Uji Quiz Harian',
            'tanggal_sesi' => now()->toDateString(),
            'status_sesi' => 'buka',
        ]);

        Presensi::create([
            'kode_sesi' => $sesi->kode_sesi,
            'id_siswa' => $siswaDenganQuiz->id_pengguna,
            'status_kehadiran' => 'hadir',
            'waktu_scan' => now(),
        ]);

        Presensi::create([
            'kode_sesi' => $sesi->kode_sesi,
            'id_siswa' => $siswaTanpaQuiz->id_pengguna,
            'status_kehadiran' => 'hadir',
            'waktu_scan' => now(),
        ]);

        $this->actingAs($guru)
            ->patchJson("/api/sesi/{$sesi->kode_sesi}/quiz-harian", [
                'kode_kuis' => $quiz->kode_kuis,
                'bobot_kuis' => 30,
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.kode_kuis', $quiz->kode_kuis)
            ->assertJsonPath('data.bobot_kuis', 30);

        $this->actingAs($guru)
            ->patchJson("/api/sesi/{$sesi->kode_sesi}/siswa/{$siswaDenganQuiz->id_pengguna}/penilaian", [
                'nilai_presensi' => 85,
                'catatan_penilaian' => 'Bagus',
                'status_bintang' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.nilai_presensi', 85)
            ->assertJsonPath('data.nilai_kuis', 80)
            ->assertJsonPath('data.nilai_harian_final', 83.5);

        $this->actingAs($guru)
            ->patchJson("/api/sesi/{$sesi->kode_sesi}/siswa/{$siswaTanpaQuiz->id_pengguna}/penilaian", [
                'nilai_presensi' => 85,
                'catatan_penilaian' => 'Belum mengerjakan quiz',
                'status_bintang' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.nilai_presensi', 85)
            ->assertJsonPath('data.nilai_kuis', null)
            ->assertJsonPath('data.nilai_harian_final', 85);

        $this->actingAs($guru)
            ->put(route('guru.laporan-harian.update', $sesi->kode_sesi), [
                'kode_kuis' => $quiz->kode_kuis,
                'bobot_kuis' => 30,
                'penilaian' => [
                    $siswaDenganQuiz->id_pengguna => [
                        'nilai' => 85,
                        'catatan' => 'Disimpan dari web',
                        'bintang' => '1',
                    ],
                ],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('presensi', [
            'kode_sesi' => $sesi->kode_sesi,
            'id_siswa' => $siswaDenganQuiz->id_pengguna,
            'kode_kuis' => $quiz->kode_kuis,
            'bobot_kuis' => 30,
            'nilai_presensi' => 85.00,
            'nilai_kuis' => 80.00,
            'nilai_harian_final' => 83.50,
        ]);
    }
}
