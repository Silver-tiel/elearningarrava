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

class QuizStempelSelesaiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterDataSeeder::class);
    }

    public function test_stempel_tidak_muncul_jika_tidak_lulus_dan_tidak_dapat_poin(): void
    {
        $user = User::create([
            'nama_pengguna' => 'Siswa Belum Lulus',
            'email' => 'belumlulus@example.com',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
        ]);

        $quiz = Quiz::create([
            'judul_kuis' => 'Kuis Uji Kelulusan',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'mode_pengerjaan' => 'wayground',
        ]);

        // 2 soal, 1 benar 1 salah = 50% (dibawah 70% lulus)
        $soal1 = Soal::create([
            'kode_kuis' => $quiz->kode_kuis,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_jenis_soal' => MasterReferensi::SOAL_ESAI,
            'teks_pertanyaan' => 'Soal 1',
            'jawaban_benar' => 'A',
            'poin_soal' => 10,
            'durasi_detik' => 10,
        ]);
        $soal2 = Soal::create([
            'kode_kuis' => $quiz->kode_kuis,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_jenis_soal' => MasterReferensi::SOAL_ESAI,
            'teks_pertanyaan' => 'Soal 2',
            'jawaban_benar' => 'B',
            'poin_soal' => 10,
            'durasi_detik' => 10,
        ]);

        $this->actingAs($user)
            ->get(route('siswa.quiz.kerjakan', $quiz->kode_kuis))
            ->assertOk();

        // Jawab soal 1 benar
        $this->travel(5)->seconds();
        $this->post(route('siswa.quiz.submit', $quiz->kode_kuis), [
            'jawaban' => [$soal1->kode_soal => 'A'],
        ])->assertRedirect(route('siswa.quiz.kerjakan', $quiz->kode_kuis));

        // Jawab soal 2 salah
        $this->travel(5)->seconds();
        $response = $this->post(route('siswa.quiz.submit', $quiz->kode_kuis), [
            'jawaban' => [$soal2->kode_soal => 'X'],
        ]);

        $response->assertRedirect(route('siswa.quiz'));
        $response->assertSessionHas('quiz_result', function (array $result): bool {
            return $result['poin_didapat'] === 10
                && $result['poin_diberikan'] === 0
                && $result['is_lulus'] === false;
        });

        // Banner submit tidak boleh menampilkan stempel berhasil karena kuis tidak memberikan poin
        $pageResponse = $this->get(route('siswa.quiz'));
        $pageResponse->assertOk();
        $pageResponse->assertDontSee('alt="Stempel Berhasil"', false);

        // Pada kartu kuis, modalData harus menunjukkan kuis belum selesai dan belum dapat poin
        $pageResponse->assertSee('"sudah_selesai":false', false);
        $pageResponse->assertSee('"poin_didapat_tertinggi":0', false);

        // Halaman detail juga tidak boleh menampilkan stempel selesai
        $detailResponse = $this->get(route('siswa.quiz.detail', $quiz->kode_kuis));
        $detailResponse->assertOk();
        $detailResponse->assertDontSee('quizBerhasilStempel.webp');
        $detailResponse->assertDontSee('Anda Telah Menyelesaikan Kuis Ini');
    }

    public function test_stempel_muncul_jika_lulus_dan_diberikan_poin(): void
    {
        $user = User::create([
            'nama_pengguna' => 'Siswa Berhasil Lulus',
            'email' => 'lulus@example.com',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
        ]);

        $quiz = Quiz::create([
            'judul_kuis' => 'Kuis Lulus',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'mode_pengerjaan' => 'wayground',
        ]);

        $soal = Soal::create([
            'kode_kuis' => $quiz->kode_kuis,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_jenis_soal' => MasterReferensi::SOAL_ESAI,
            'teks_pertanyaan' => 'Soal 1',
            'jawaban_benar' => 'A',
            'poin_soal' => 20,
            'durasi_detik' => 10,
        ]);

        $this->actingAs($user)
            ->get(route('siswa.quiz.kerjakan', $quiz->kode_kuis))
            ->assertOk();

        $this->travel(5)->seconds();
        $response = $this->post(route('siswa.quiz.submit', $quiz->kode_kuis), [
            'jawaban' => [$soal->kode_soal => 'A'],
        ]);

        $response->assertRedirect(route('siswa.quiz'));
        $response->assertSessionHas('quiz_result', function (array $result): bool {
            return $result['poin_diberikan'] === 20
                && $result['is_lulus'] === true;
        });

        // Banner hasil submit dan kartu kuis menampilkan stempel
        $pageResponse = $this->get(route('siswa.quiz'));
        $pageResponse->assertOk();
        $pageResponse->assertSee('quizBerhasilStempel.webp');

        // Halaman detail kuis menampilkan stempel dan info penyelesaian
        $detailResponse = $this->get(route('siswa.quiz.detail', $quiz->kode_kuis));
        $detailResponse->assertOk();
        $detailResponse->assertSee('quizBerhasilStempel.webp');
        $detailResponse->assertSee('Anda Telah Menyelesaikan Kuis Ini');
    }

    public function test_stempel_banner_tidak_muncul_saat_mengerjakan_ulang_kuis_yang_sudah_lulus(): void
    {
        $user = User::create([
            'nama_pengguna' => 'Siswa Mengulang',
            'email' => 'mengulang@example.com',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
        ]);

        $quiz = Quiz::create([
            'judul_kuis' => 'Kuis Pengulangan',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'mode_pengerjaan' => 'wayground',
        ]);

        $soal = Soal::create([
            'kode_kuis' => $quiz->kode_kuis,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_jenis_soal' => MasterReferensi::SOAL_ESAI,
            'teks_pertanyaan' => 'Soal 1',
            'jawaban_benar' => 'A',
            'poin_soal' => 20,
            'durasi_detik' => 10,
        ]);

        // Sudah lulus sebelumnya
        HasilQuizModul::create([
            'id_pengguna' => $user->id_pengguna,
            'kode_kuis' => $quiz->kode_kuis,
            'skor_diperoleh' => 20,
            'poin_profil_diberikan' => 20,
            'status_lulus' => true,
            'waktu_pengerjaan' => now()->subDay(),
        ]);

        // Kerjakan ulang
        $this->actingAs($user)
            ->get(route('siswa.quiz.kerjakan', $quiz->kode_kuis))
            ->assertOk();

        $this->travel(5)->seconds();
        $response = $this->post(route('siswa.quiz.submit', $quiz->kode_kuis), [
            'jawaban' => [$soal->kode_soal => 'A'],
        ]);

        $response->assertRedirect(route('siswa.quiz'));
        $response->assertSessionHas('quiz_result', function (array $result): bool {
            return $result['poin_didapat'] === 20
                && $result['poin_diberikan'] === 0
                && $result['is_lulus'] === true;
        });

        // Banner hasil submit pengerjaan ulang TIDAK menampilkan stempel berhasil karena percobaan ini tidak memberi poin
        $pageResponse = $this->get(route('siswa.quiz'));
        $pageResponse->assertOk();
        $pageResponse->assertDontSee('alt="Stempel Berhasil"', false);
    }
}
