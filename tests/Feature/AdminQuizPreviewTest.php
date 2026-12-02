<?php

namespace Tests\Feature;

use App\Models\MasterReferensi;
use App\Models\Quiz;
use App\Models\Soal;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminQuizPreviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterDataSeeder::class);
    }

    public function test_admin_can_open_quiz_preview(): void
    {
        $user = User::create([
            'nama_pengguna' => 'Admin Uji',
            'email' => 'admin-preview@example.com',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_ADMIN,
        ]);

        $quiz = Quiz::create([
            'judul_kuis' => 'Preview Quiz Admin',
            'kode_jenjang' => MasterReferensi::JENJANG_SMP,
            'kode_tipe_kuis' => MasterReferensi::KUIS_HARIAN,
            'kode_tingkat_kuis' => MasterReferensi::TINGKAT_MUDAH,
        ]);

        Soal::create([
            'kode_kuis' => $quiz->kode_kuis,
            'kode_jenjang' => MasterReferensi::JENJANG_SMP,
            'kode_jenis_soal' => MasterReferensi::SOAL_ESAI,
            'teks_pertanyaan' => 'Apa yang dimaksud dengan preview?',
            'jawaban_benar' => 'Membuka tampilan soal tanpa menjawab',
        ]);
        Soal::create([
            'kode_kuis' => $quiz->kode_kuis,
            'kode_jenjang' => MasterReferensi::JENJANG_SMP,
            'kode_jenis_soal' => MasterReferensi::SOAL_ESAI,
            'teks_pertanyaan' => 'Soal kedua untuk preview',
            'jawaban_benar' => 'Jawaban kedua',
        ]);

        $this->actingAs($user);

        $response = $this->get('/admin/quiz/' . $quiz->kode_kuis . '/preview');

        $response->assertStatus(200);
        $response->assertSeeText('Mode Preview');
        $response->assertSeeText('Soal kedua untuk preview');
    }
}
