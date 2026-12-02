<?php

namespace Tests\Feature;

use App\Models\HasilQuizModul;
use App\Models\MasterReferensi;
use App\Models\Quiz;
use App\Models\Soal;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuizRewardEligibilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterDataSeeder::class);
    }

    public function test_failed_attempt_does_not_block_future_reward(): void
    {
        $user = User::create([
            'nama_pengguna' => 'Siswa Uji',
            'email' => 'reward@example.com',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
        ]);

        $quiz = Quiz::create([
            'judul_kuis' => 'Kuis Uji Reward',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'mode_pengerjaan' => 'wayground',
        ]);

        $soal = Soal::create([
            'kode_kuis' => $quiz->kode_kuis,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_jenis_soal' => MasterReferensi::SOAL_ESAI,
            'teks_pertanyaan' => 'Apa ini?',
            'jawaban_benar' => 'Benar',
            'poin_soal' => 10,
        ]);

        HasilQuizModul::create([
            'id_pengguna' => $user->id_pengguna,
            'kode_kuis' => $quiz->kode_kuis,
            'skor_diperoleh' => 5,
            'poin_profil_diberikan' => 0,
            'status_lulus' => false,
            'waktu_pengerjaan' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('siswa.quiz.kerjakan', $quiz->kode_kuis))
            ->assertOk();
        $this->travel(20)->seconds();

        $response = $this->post('/siswa/quiz/' . $quiz->kode_kuis . '/submit', [
            'jawaban' => [
                $soal->kode_soal => 'Benar',
            ],
        ]);

        $response->assertSessionHas('quiz_result');
        $this->assertSame(10, User::find($user->id_pengguna)->total_poin);
        $this->assertTrue(HasilQuizModul::where('id_pengguna', $user->id_pengguna)->where('kode_kuis', $quiz->kode_kuis)->where('status_lulus', true)->exists());
    }
}
