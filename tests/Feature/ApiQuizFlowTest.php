<?php

namespace Tests\Feature;

use App\Models\MasterReferensi;
use App\Models\TingkatKelas;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\TingkatKelasSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiQuizFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([MasterDataSeeder::class, TingkatKelasSeeder::class]);
    }

    public function test_admin_can_create_quiz_and_student_can_load_verify_and_submit_answers(): void
    {
        $admin = User::create([
            'nama_pengguna' => 'Admin Quiz',
            'email' => 'admin.quiz.flow@example.test',
            'password' => bcrypt('password'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_ADMIN,
        ]);

        $tingkatSd = TingkatKelas::where('kode_jenjang', MasterReferensi::JENJANG_SD)->firstOrFail();

        $student = User::create([
            'nama_pengguna' => 'Siswa Quiz',
            'email' => 'siswa.quiz.flow@example.test',
            'password' => bcrypt('password'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => $tingkatSd->kode_tingkat_kelas,
        ]);

        $createRes = $this->actingAs($admin)->postJson('/api/quizzes', [
            'judul_kuis' => 'Quiz Uji Alur Mobile',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => $tingkatSd->kode_tingkat_kelas,
            'kode_tingkat_kuis' => MasterReferensi::TINGKAT_MUDAH,
            'mode_pengerjaan' => 'biasa',
            'durasi_total_menit' => 15,
            'action_type' => 'publish',
            'soal' => [
                [
                    'pertanyaan' => '2 + 2 = ?',
                    'jenis_soal' => 'kuis',
                    'poin' => 10,
                    'durasi_detik' => 20,
                    'jawaban_benar' => 'B',
                    'pilihan' => [
                        ['label' => 'A', 'teks_pilihan' => '3', 'is_correct' => false],
                        ['label' => 'B', 'teks_pilihan' => '4', 'is_correct' => true],
                    ],
                ],
            ],
        ]);

        $createRes->assertCreated();
        $kodeKuis = $createRes->json('data.kode_kuis');
        $this->assertNotEmpty($kodeKuis);

        $showRes = $this->actingAs($student)->getJson("/api/quizzes/{$kodeKuis}");
        $showRes->assertOk();
        $kodeSoal = $showRes->json('data.soal.0.kode_soal');
        $this->assertNotEmpty($kodeSoal);

        $submitRes = $this->actingAs($student)->postJson("/api/quizzes/{$kodeKuis}/submit", [
            'jawaban' => [
                [
                    'kode_soal' => $kodeSoal,
                    'jawaban' => 'B',
                ],
            ],
        ]);

        $submitRes->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.poin_didapat', 10)
            ->assertJsonPath('data.benar', 1);
    }
}
