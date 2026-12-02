<?php

namespace Tests\Feature;

use App\Models\MasterReferensi;
use App\Models\Quiz;
use App\Models\Soal;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuizSubmitRedirectTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterDataSeeder::class);
    }

    public function test_submit_redirects_to_quiz_list_instead_of_reopening_same_quiz(): void
    {
        $user = User::create([
            'nama_pengguna' => 'Siswa Submit',
            'email' => 'submit-check@example.com',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
        ]);

        $quiz = Quiz::create([
            'judul_kuis' => 'Kuis Redirect',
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

        $this->actingAs($user)
            ->get(route('siswa.quiz.kerjakan', $quiz->kode_kuis))
            ->assertOk();
        $this->travel(20)->seconds();

        $response = $this->post('/siswa/quiz/' . $quiz->kode_kuis . '/submit', [
            'jawaban' => [
                $soal->kode_soal => 'Benar',
            ],
        ]);

        $response->assertRedirect(route('siswa.quiz'));
    }

    public function test_wayground_submit_is_accepted_when_submitted_promptly(): void
    {
        $user = User::create([
            'nama_pengguna' => 'Siswa Timer',
            'email' => 'timer-check@example.com',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
        ]);

        $quiz = Quiz::create([
            'judul_kuis' => 'Kuis Timer Server',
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
            'durasi_detik' => 20,
        ]);

        $this->actingAs($user)
            ->get(route('siswa.quiz.kerjakan', $quiz->kode_kuis))
            ->assertOk();

        $this->post(route('siswa.quiz.submit', $quiz->kode_kuis), [
            'jawaban' => [$soal->kode_soal => 'Benar'],
        ])
            ->assertRedirect(route('siswa.quiz'))
            ->assertSessionHas('quiz_result');

        $this->assertDatabaseCount('hasil_kuis', 1);
        $this->assertSame(10, User::find($user->id_pengguna)->total_poin);
    }

    public function test_wayground_reveals_and_accepts_only_the_server_timed_active_question(): void
    {
        $user = User::create([
            'nama_pengguna' => 'Siswa Berurutan',
            'email' => 'sequence-check@example.com',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
        ]);

        $quiz = Quiz::create([
            'judul_kuis' => 'Kuis Berurutan',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'mode_pengerjaan' => 'wayground',
        ]);

        $firstQuestion = Soal::create([
            'kode_kuis' => $quiz->kode_kuis,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_jenis_soal' => MasterReferensi::SOAL_ESAI,
            'teks_pertanyaan' => 'Pertanyaan pertama khusus',
            'jawaban_benar' => 'Benar',
            'poin_soal' => 10,
            'durasi_detik' => 10,
        ]);
        $secondQuestion = Soal::create([
            'kode_kuis' => $quiz->kode_kuis,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_jenis_soal' => MasterReferensi::SOAL_ESAI,
            'teks_pertanyaan' => 'Pertanyaan kedua khusus',
            'jawaban_benar' => 'Benar',
            'poin_soal' => 10,
            'durasi_detik' => 10,
        ]);

        $this->actingAs($user);
        $this->get(route('siswa.quiz.kerjakan', $quiz->kode_kuis))
            ->assertOk()
            ->assertSee('Pertanyaan pertama khusus')
            ->assertDontSee('Pertanyaan kedua khusus');

        $this->post(route('siswa.quiz.submit', $quiz->kode_kuis), [
            'jawaban' => [
                $firstQuestion->kode_soal => 'Benar',
                $secondQuestion->kode_soal => 'Benar',
            ],
        ])
            ->assertRedirect(route('siswa.quiz.kerjakan', $quiz->kode_kuis));
        $this->assertDatabaseCount('hasil_kuis', 0);

        $this->get(route('siswa.quiz.kerjakan', $quiz->kode_kuis))
            ->assertOk()
            ->assertSee('Pertanyaan kedua khusus')
            ->assertDontSee('Pertanyaan pertama khusus');

        $this->travel(10)->seconds();
        $this->post(route('siswa.quiz.submit', $quiz->kode_kuis), [
            'jawaban' => [$secondQuestion->kode_soal => 'Salah'],
        ])->assertRedirect(route('siswa.quiz'))
            ->assertSessionHas('quiz_result', function (array $result): bool {
                $this->assertSame(1, $result['benar']);
                $this->assertSame(10, $result['poin_didapat']);
                $this->assertFalse($result['is_lulus']);

                return true;
            });

        $this->assertDatabaseCount('hasil_kuis', 1);
        $this->assertSame(0, User::find($user->id_pengguna)->total_poin);
    }

    public function test_wayground_discards_answers_submitted_after_question_deadline(): void
    {
        $user = User::create([
            'nama_pengguna' => 'Siswa Terlambat',
            'email' => 'late-answer@example.com',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
        ]);

        $quiz = Quiz::create([
            'judul_kuis' => 'Kuis Batas Jawaban',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'mode_pengerjaan' => 'wayground',
        ]);

        $soal = Soal::create([
            'kode_kuis' => $quiz->kode_kuis,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_jenis_soal' => MasterReferensi::SOAL_ESAI,
            'teks_pertanyaan' => 'Jawaban setelah deadline',
            'jawaban_benar' => 'Benar',
            'poin_soal' => 10,
            'durasi_detik' => 10,
        ]);

        $this->actingAs($user)
            ->get(route('siswa.quiz.kerjakan', $quiz->kode_kuis))
            ->assertOk();

        $this->travel(21)->seconds();
        $this->post(route('siswa.quiz.submit', $quiz->kode_kuis), [
            'jawaban' => [$soal->kode_soal => 'Benar'],
        ])->assertRedirect(route('siswa.quiz'))
            ->assertSessionHas('quiz_result', function (array $result): bool {
                return $result['benar'] === 0 && $result['poin_didapat'] === 0;
            });

        $this->assertSame(0, User::find($user->id_pengguna)->total_poin);
    }

    public function test_wayground_accepts_auto_submit_with_minor_network_delay(): void
    {
        $user = User::create([
            'nama_pengguna' => 'Siswa Latensi',
            'email' => 'latency-check@example.com',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
        ]);

        $quiz = Quiz::create([
            'judul_kuis' => 'Kuis Toleransi Latensi',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'mode_pengerjaan' => 'wayground',
        ]);

        $soal = Soal::create([
            'kode_kuis' => $quiz->kode_kuis,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_jenis_soal' => MasterReferensi::SOAL_ESAI,
            'teks_pertanyaan' => 'Jawaban dengan latensi',
            'jawaban_benar' => 'Benar',
            'poin_soal' => 10,
            'durasi_detik' => 10,
        ]);

        $this->actingAs($user)
            ->get(route('siswa.quiz.kerjakan', $quiz->kode_kuis))
            ->assertOk();

        $this->travel(18)->seconds();
        $this->post(route('siswa.quiz.submit', $quiz->kode_kuis), [
            'jawaban' => [$soal->kode_soal => 'Benar'],
        ])->assertRedirect(route('siswa.quiz'))
            ->assertSessionHas('quiz_result', function (array $result): bool {
                return $result['benar'] === 1 && $result['poin_didapat'] === 10 && $result['is_lulus'];
            });

        $this->assertSame(10, User::find($user->id_pengguna)->total_poin);
    }
}
