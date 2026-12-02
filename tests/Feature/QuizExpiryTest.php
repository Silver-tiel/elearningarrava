<?php

namespace Tests\Feature;

use App\Models\MasterReferensi;
use App\Models\Quiz;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuizExpiryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterDataSeeder::class);
    }

    public function test_expired_quiz_is_not_available_for_selection(): void
    {
        $activeQuiz = Quiz::create([
            'judul_kuis' => 'Quiz Aktif',
            'kode_jenjang' => MasterReferensi::JENJANG_SMP,
            'kode_tipe_kuis' => MasterReferensi::KUIS_HARIAN,
            'kode_tingkat_kuis' => MasterReferensi::TINGKAT_MUDAH,
            'status_kuis' => 'Tersedia',
            'waktu_kadaluarsa' => now()->addHour(),
        ]);

        $expiredQuiz = Quiz::create([
            'judul_kuis' => 'Quiz Kadaluarsa',
            'kode_jenjang' => MasterReferensi::JENJANG_SMP,
            'kode_tipe_kuis' => MasterReferensi::KUIS_HARIAN,
            'kode_tingkat_kuis' => MasterReferensi::TINGKAT_MUDAH,
            'status_kuis' => 'Tersedia',
            'waktu_kadaluarsa' => now()->subHour(),
        ]);

        $this->assertFalse($activeQuiz->sudahKadaluarsa());
        $this->assertTrue($expiredQuiz->sudahKadaluarsa());

        $available = Quiz::belumKadaluarsa()->pluck('judul_kuis')->all();

        $this->assertContains('Quiz Aktif', $available);
        $this->assertNotContains('Quiz Kadaluarsa', $available);
    }
}
