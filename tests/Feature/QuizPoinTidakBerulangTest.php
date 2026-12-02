<?php

namespace Tests\Feature;

use App\Models\MasterReferensi;
use App\Models\PilihanSoal;
use App\Models\Quiz;
use App\Models\Soal;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuizPoinTidakBerulangTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterDataSeeder::class);
    }

    public function test_siswa_hanya_mendapatkan_poin_satu_kali_per_quiz_meski_mengerjakan_ulang(): void
    {
        $user = User::create([
            'nama_pengguna' => 'Siswa Test',
            'email' => 'siswa@example.com',
            'nisn' => '1000000001',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
        ]);

        $quiz = Quiz::create([
            'judul_kuis' => 'Quiz Uji Coba',
            'kode_tipe_kuis' => MasterReferensi::KUIS_HARIAN,
            'kode_tingkat_kuis' => MasterReferensi::TINGKAT_MUDAH,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'waktu_kadaluarsa' => now()->addDay(),
            'status_kuis' => 'Tersedia',
        ]);

        $soal = Soal::create([
            'kode_kuis' => $quiz->kode_kuis,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_jenis_soal' => MasterReferensi::SOAL_PG,
            'teks_pertanyaan' => '2 + 2 = ?',
            'jawaban_benar' => 'A',
            'poin_soal' => 10,
        ]);

        PilihanSoal::create([
            'kode_soal' => $soal->kode_soal,
            'label_pilihan' => 'A',
            'teks_pilihan' => '4',
            'status_benar' => true,
        ]);

        PilihanSoal::create([
            'kode_soal' => $soal->kode_soal,
            'label_pilihan' => 'B',
            'teks_pilihan' => '5',
            'status_benar' => false,
        ]);

        $this->actingAs($user);

        $this->get(route('siswa.quiz.kerjakan', $quiz->kode_kuis))->assertOk();
        $this->travel(20)->seconds();
        $this->post(route('siswa.quiz.submit', $quiz->kode_kuis), [
            'jawaban' => [$soal->kode_soal => 'A'],
        ]);

        $this->get(route('siswa.quiz.kerjakan', $quiz->kode_kuis))->assertOk();
        $this->travel(20)->seconds();
        $this->post(route('siswa.quiz.submit', $quiz->kode_kuis), [
            'jawaban' => [$soal->kode_soal => 'A'],
        ]);

        $this->assertSame(10, User::find($user->id_pengguna)->total_poin);
    }

    public function test_submit_kuis_boleh_kosong_dan_mendapat_nol_poin(): void
    {
        $user = User::create([
            'nama_pengguna' => 'Siswa Kosong',
            'email' => 'siswa-kosong@example.com',
            'nisn' => '1000000002',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
        ]);

        $quiz = Quiz::create([
            'judul_kuis' => 'Quiz Wajib Isi',
            'kode_tipe_kuis' => MasterReferensi::KUIS_HARIAN,
            'kode_tingkat_kuis' => MasterReferensi::TINGKAT_MUDAH,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'waktu_kadaluarsa' => now()->addDay(),
            'status_kuis' => 'Tersedia',
        ]);

        $soal = Soal::create([
            'kode_kuis' => $quiz->kode_kuis,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_jenis_soal' => MasterReferensi::SOAL_PG,
            'teks_pertanyaan' => '3 + 3 = ?',
            'jawaban_benar' => 'A',
            'poin_soal' => 10,
        ]);

        PilihanSoal::create([
            'kode_soal' => $soal->kode_soal,
            'label_pilihan' => 'A',
            'teks_pilihan' => '6',
            'status_benar' => true,
        ]);

        $this->actingAs($user)
            ->get(route('siswa.quiz.kerjakan', $quiz->kode_kuis))
            ->assertOk();
        $this->travel(20)->seconds();

        $response = $this->post(route('siswa.quiz.submit', $quiz->kode_kuis), [
            'jawaban' => [],
        ]);

        $response->assertSessionHas('quiz_result');
        $this->assertSame(0, session('quiz_result')['poin_didapat']);
    }

    public function test_quiz_kadaluarsa_tidak_bisa_dibuka_atau_disubmit(): void
    {
        $user = User::create([
            'nama_pengguna' => 'Siswa Expired',
            'email' => 'siswa-expired@example.com',
            'nisn' => '1000000003',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
        ]);

        $quiz = Quiz::create([
            'judul_kuis' => 'Quiz Expired',
            'kode_tipe_kuis' => MasterReferensi::KUIS_HARIAN,
            'kode_tingkat_kuis' => MasterReferensi::TINGKAT_MUDAH,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'waktu_kadaluarsa' => now()->subMinute(),
            'status_kuis' => 'Tersedia',
        ]);

        Quiz::create([
            'judul_kuis' => 'Quiz SD Mudah',
            'kode_tipe_kuis' => MasterReferensi::KUIS_HARIAN,
            'kode_tingkat_kuis' => MasterReferensi::TINGKAT_MUDAH,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'status_kuis' => 'Tersedia',
        ]);

        Quiz::create([
            'judul_kuis' => 'Quiz SMA Sulit',
            'kode_tipe_kuis' => MasterReferensi::KUIS_HARIAN,
            'kode_tingkat_kuis' => MasterReferensi::TINGKAT_SULIT,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'status_kuis' => 'Tersedia',
        ]);

        $this->actingAs($user);

        $this->get(route('siswa.quiz', ['jenjang' => MasterReferensi::JENJANG_SD, 'tingkat' => MasterReferensi::TINGKAT_MUDAH]))
            ->assertOk()
            ->assertSee('Quiz SD Mudah')
            ->assertDontSee('Quiz SMA Sulit')
            ->assertDontSee('Quiz Expired');

        $this->get(route('siswa.quiz.kerjakan', $quiz->kode_kuis))
            ->assertRedirect(route('siswa.quiz'))
            ->assertSessionHasErrors('quiz');

        $this->post(route('siswa.quiz.submit', $quiz->kode_kuis), ['jawaban' => []])
            ->assertRedirect(route('siswa.quiz'))
            ->assertSessionHasErrors('quiz');

        $this->assertDatabaseCount('hasil_kuis', 0);

        $quizBiasa = Quiz::create([
            'judul_kuis' => 'Quiz Biasa Berwaktu',
            'kode_tipe_kuis' => MasterReferensi::KUIS_HARIAN,
            'kode_tingkat_kuis' => MasterReferensi::TINGKAT_MUDAH,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'mode_pengerjaan' => 'biasa',
            'durasi_total_menit' => 1,
            'status_kuis' => 'Tersedia',
        ]);

        Soal::create([
            'kode_kuis' => $quizBiasa->kode_kuis,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_jenis_soal' => MasterReferensi::SOAL_PG,
            'teks_pertanyaan' => 'Pertanyaan berwaktu',
            'jawaban_benar' => 'A',
            'poin_soal' => 10,
        ]);

        $attemptKey = 'quiz_attempt.' . $user->id_pengguna . '.' . $quizBiasa->kode_kuis;
        $this->get(route('siswa.quiz.kerjakan', $quizBiasa->kode_kuis))->assertOk();
        $this->assertNotNull(session($attemptKey));
        $this->assertSame('biasa', $quizBiasa->mode_pengerjaan);
        $this->assertSame(1, $quizBiasa->durasi_total_menit);

        $this->travel(76)->seconds();
        $this->assertGreaterThan(75, now()->timestamp - (int) session($attemptKey));
        $this->post(route('siswa.quiz.submit', $quizBiasa->kode_kuis), ['jawaban' => []])
            ->assertRedirect(route('siswa.quiz'))
            ->assertSessionHasErrors('quiz');

        $this->assertDatabaseCount('hasil_kuis', 0);
    }
}
