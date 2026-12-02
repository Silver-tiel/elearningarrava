<?php

namespace Tests\Feature;

use App\Models\MasterReferensi;
use App\Models\PilihanSoal;
use App\Models\Quiz;
use App\Models\Soal;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class QuestionIntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware();
        $this->seed(MasterDataSeeder::class);
    }

    public function test_quiz_creation_persists_the_question_type_and_one_correct_option(): void
    {
        $this->post(route('admin.quiz.store'), $this->quizPayload([[
            'jenis_soal' => 'kuis',
            'pertanyaan' => 'Pilih jawaban benar',
            'poin' => 10,
            'durasi_detik' => 10,
            'pilihan' => [
                ['label' => 'A', 'teks_pilihan' => 'Salah', 'is_correct' => '0'],
                ['label' => 'B', 'teks_pilihan' => 'Benar', 'is_correct' => '1'],
                ['label' => 'C', 'teks_pilihan' => '', 'is_correct' => '0'],
                ['label' => 'D', 'teks_pilihan' => '', 'is_correct' => '0'],
            ],
        ]]))->assertRedirect(route('admin.quiz'));

        $soal = Soal::with('pilihanSoal')->firstOrFail();
        $this->assertSame(MasterReferensi::SOAL_PG, $soal->kode_jenis_soal);
        $this->assertSame('B', $soal->jawaban_benar);
        $this->assertSame(['B'], $soal->pilihanSoal->where('status_benar', true)->pluck('label_pilihan')->all());
    }

    public function test_quiz_creation_rejects_a_correct_key_on_an_empty_option(): void
    {
        $this->from('/admin/quiz/create')->post(route('admin.quiz.store'), $this->quizPayload([[
            'jenis_soal' => 'kuis',
            'pertanyaan' => 'Pilihan benar kosong',
            'poin' => 10,
            'durasi_detik' => 10,
            'pilihan' => [
                ['label' => 'A', 'teks_pilihan' => '', 'is_correct' => '1'],
                ['label' => 'B', 'teks_pilihan' => 'Pilihan tersedia', 'is_correct' => '0'],
                ['label' => 'C', 'teks_pilihan' => '', 'is_correct' => '0'],
                ['label' => 'D', 'teks_pilihan' => '', 'is_correct' => '0'],
            ],
        ]]))->assertSessionHasErrors('soal.0.pilihan');

        $this->assertDatabaseCount('kuis', 0);
        $this->assertDatabaseCount('soal', 0);
    }

    public function test_quiz_question_image_is_uploaded_and_saved(): void
    {
        Storage::fake('public');
        $payload = $this->quizPayload([[
            'jenis_soal' => 'kuis',
            'pertanyaan' => 'Soal dengan gambar',
            'poin' => 10,
            'durasi_detik' => 10,
            'pilihan' => [
                ['label' => 'A', 'teks_pilihan' => 'Opsi A', 'is_correct' => '1'],
                ['label' => 'B', 'teks_pilihan' => 'Opsi B', 'is_correct' => '0'],
            ],
            'foto_soal' => UploadedFile::fake()->image('diagram.png', 200, 200),
        ]]);

        $this->post(route('admin.quiz.store'), $payload)
            ->assertRedirect(route('admin.quiz'));

        $path = Soal::firstOrFail()->foto_soal;
        $this->assertNotNull($path);
        Storage::disk('public')->assertExists($path);
    }

    public function test_true_false_discards_stale_hidden_options_and_persists_its_type(): void
    {
        $this->post(route('admin.quiz.store'), $this->quizPayload([[
            'jenis_soal' => 'true_false',
            'pertanyaan' => 'Pernyataan benar',
            'poin' => 10,
            'durasi_detik' => 10,
            'pilihan' => [
                ['label' => 'A', 'teks_pilihan' => 'Benar', 'is_correct' => '0'],
                ['label' => 'B', 'teks_pilihan' => 'Salah', 'is_correct' => '1'],
                ['label' => 'C', 'teks_pilihan' => 'Pilihan sisa', 'is_correct' => '1'],
                ['label' => 'D', 'teks_pilihan' => 'Pilihan sisa lain', 'is_correct' => '0'],
            ],
        ]]))->assertRedirect(route('admin.quiz'));

        $soal = Soal::with('pilihanSoal')->firstOrFail();
        $this->assertSame(MasterReferensi::SOAL_BS, $soal->kode_jenis_soal);
        $this->assertSame('B', $soal->jawaban_benar);
        $this->assertSame(['A', 'B'], $soal->pilihanSoal->pluck('label_pilihan')->all());
        $this->assertSame(['B'], $soal->pilihanSoal->where('status_benar', true)->pluck('label_pilihan')->all());
    }

    public function test_short_answer_question_type_is_persisted(): void
    {
        $this->post(route('admin.quiz.store'), $this->quizPayload([[
            'jenis_soal' => 'isian_singkat',
            'pertanyaan' => 'Apa ibu kota Indonesia?',
            'jawaban_singkat' => 'Jakarta',
            'poin' => 10,
            'durasi_detik' => 10,
        ]]))->assertRedirect(route('admin.quiz'));

        $soal = Soal::firstOrFail();
        $this->assertSame(MasterReferensi::SOAL_ESAI, $soal->kode_jenis_soal);
        $this->assertSame('Jakarta', $soal->jawaban_benar);
        $this->assertDatabaseCount('pilihan_soal', 0);
    }

    public function test_answer_key_conflict_does_not_make_an_incorrect_option_correct(): void
    {
        $user = User::create([
            'nama_pengguna' => 'Siswa Konflik',
            'email' => 'key-conflict@example.com',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
        ]);
        $quiz = Quiz::create([
            'judul_kuis' => 'Kuis Kunci Bertentangan',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'mode_pengerjaan' => 'biasa',
        ]);
        $soal = Soal::create([
            'kode_kuis' => $quiz->kode_kuis,
            'kode_jenis_soal' => MasterReferensi::SOAL_PG,
            'teks_pertanyaan' => 'Pilih opsi yang benar',
            'jawaban_benar' => 'A',
        ]);
        PilihanSoal::create(['kode_soal' => $soal->kode_soal, 'label_pilihan' => 'A', 'teks_pilihan' => 'Opsi A', 'status_benar' => false]);
        PilihanSoal::create(['kode_soal' => $soal->kode_soal, 'label_pilihan' => 'B', 'teks_pilihan' => 'Opsi B', 'status_benar' => true]);

        $this->actingAs($user)->post(route('siswa.quiz.submit', $quiz->kode_kuis), [
            'jawaban' => [$soal->kode_soal => 'A'],
        ])->assertSessionHas('quiz_result', function (array $result): bool {
            return $result['benar'] === 0 && $result['poin_didapat'] === 0;
        });
    }

    public function test_multiple_legacy_correct_flags_are_not_accepted_as_multiple_answers(): void
    {
        $user = User::create([
            'nama_pengguna' => 'Siswa Kunci Ganda',
            'email' => 'multiple-keys@example.com',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
        ]);
        $quiz = Quiz::create([
            'judul_kuis' => 'Kuis Kunci Ganda',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'mode_pengerjaan' => 'biasa',
        ]);
        $soal = Soal::create([
            'kode_kuis' => $quiz->kode_kuis,
            'kode_jenis_soal' => MasterReferensi::SOAL_PG,
            'teks_pertanyaan' => 'Hanya satu pilihan yang boleh benar',
            'jawaban_benar' => 'A',
        ]);
        PilihanSoal::create(['kode_soal' => $soal->kode_soal, 'label_pilihan' => 'A', 'teks_pilihan' => 'Opsi A', 'status_benar' => true]);
        PilihanSoal::create(['kode_soal' => $soal->kode_soal, 'label_pilihan' => 'B', 'teks_pilihan' => 'Opsi B', 'status_benar' => true]);

        $this->actingAs($user)->post(route('siswa.quiz.submit', $quiz->kode_kuis), [
            'jawaban' => [$soal->kode_soal => 'A'],
        ])->assertSessionHas('quiz_result', function (array $result): bool {
            return $result['benar'] === 0 && $result['poin_didapat'] === 0;
        });
    }

    public function test_manual_question_update_synchronizes_answer_key_and_option_rows(): void
    {
        $quiz = Quiz::create([
            'judul_kuis' => 'Kuis Manual',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
        ]);
        $soal = Soal::create([
            'kode_kuis' => $quiz->kode_kuis,
            'kode_jenis_soal' => MasterReferensi::SOAL_PG,
            'teks_pertanyaan' => 'Pertanyaan lama',
            'jawaban_benar' => 'B',
        ]);
        PilihanSoal::create(['kode_soal' => $soal->kode_soal, 'label_pilihan' => 'A', 'teks_pilihan' => 'Lama A', 'status_benar' => false]);
        PilihanSoal::create(['kode_soal' => $soal->kode_soal, 'label_pilihan' => 'B', 'teks_pilihan' => 'Lama B', 'status_benar' => true]);

        $this->put(route('soal.update', $soal->kode_soal), [
            'kode_kuis' => $quiz->kode_kuis,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_jenis_soal' => MasterReferensi::SOAL_PG,
            'teks_pertanyaan' => 'Pertanyaan baru',
            'correct_choice' => 'A',
            'pilihan' => [
                ['label' => 'A', 'teks_pilihan' => 'Baru A'],
                ['label' => 'B', 'teks_pilihan' => 'Baru B'],
                ['label' => 'C', 'teks_pilihan' => ''],
                ['label' => 'D', 'teks_pilihan' => ''],
            ],
        ])->assertRedirect(route('admin.soal'));

        $soal->refresh();
        $this->assertSame('A', $soal->jawaban_benar);
        $this->assertSame('Pertanyaan baru', $soal->teks_pertanyaan);
        $this->assertSame(['A'], $soal->pilihanSoal()->where('status_benar', true)->pluck('label_pilihan')->all());
        $this->assertSame(['Baru A', 'Baru B'], $soal->pilihanSoal()->orderBy('label_pilihan')->pluck('teks_pilihan')->all());
    }

    private function quizPayload(array $questions): array
    {
        return [
            'judul_kuis' => 'Kuis Integritas',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_tingkat_kelas' => 'KLS-10',
            'mode_pengerjaan' => 'wayground',
            'soal' => $questions,
        ];
    }
}
