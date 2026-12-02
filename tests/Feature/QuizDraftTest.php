<?php

namespace Tests\Feature;

use App\Models\MasterReferensi;
use App\Models\Quiz;
use App\Models\Soal;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuizDraftTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware();
        $this->seed(MasterDataSeeder::class);
    }

    public function test_admin_can_save_quiz_as_draft_without_questions(): void
    {
        $this->actingAs($this->makeAdmin());

        $response = $this->post(route('admin.quiz.store'), [
            'action_type' => 'draft',
            'judul_kuis' => 'Quiz Draf Belum Lengkap',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_tingkat_kelas' => 'KLS-10',
            'mode_pengerjaan' => 'wayground',
        ]);

        $response->assertRedirect(route('admin.quiz'));
        $response->assertSessionHas('success');

        $quiz = Quiz::where('judul_kuis', 'Quiz Draf Belum Lengkap')->first();
        $this->assertNotNull($quiz);
        $this->assertTrue($quiz->isDraft());
        $this->assertSame('Draf', $quiz->status_kuis);
        $this->assertCount(0, $quiz->soal);
    }

    public function test_class_specific_quiz_is_blocked_on_direct_detail_and_submit_for_other_class(): void
    {
        $siswa = User::create([
            'nama_pengguna' => 'Siswa Kelas 10',
            'email' => 'siswa-kelas10@example.test',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_tingkat_kelas' => 'KLS-10',
        ]);
        $quiz = Quiz::create([
            'judul_kuis' => 'Quiz Untuk Kelas 11',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_tingkat_kelas' => 'KLS-11',
            'mode_pengerjaan' => 'wayground',
            'status_kuis' => 'Tersedia',
        ]);

        $this->actingAs($siswa)
            ->get(route('siswa.quiz.detail', $quiz->kode_kuis))
            ->assertRedirect(route('siswa.quiz'))
            ->assertSessionHasErrors('quiz');

        $this->post(route('siswa.quiz.submit', $quiz->kode_kuis), ['jawaban' => []])
            ->assertRedirect(route('siswa.quiz'));
    }

    public function test_quiz_requires_a_grade_belonging_to_the_selected_jenjang(): void
    {
        $this->actingAs($this->makeAdmin());

        $this->from(route('admin.quiz.create'))
            ->post(route('admin.quiz.store'), [
                'action_type' => 'draft',
                'judul_kuis' => 'Draf Kelas Salah',
                'kode_jenjang' => MasterReferensi::JENJANG_SMA,
                'kode_tingkat_kelas' => 'KLS-07',
            ])
            ->assertRedirect(route('admin.quiz.create'))
            ->assertSessionHasErrors('kode_tingkat_kelas');
    }

    public function test_admin_can_save_quiz_as_draft_with_incomplete_questions(): void
    {
        $this->actingAs($this->makeAdmin());

        $response = $this->post(route('admin.quiz.store'), [
            'action_type' => 'draft',
            'judul_kuis' => 'Quiz Draf Setengah Jadi',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_tingkat_kelas' => 'KLS-10',
            'mode_pengerjaan' => 'wayground',
            'soal' => [
                [
                    'jenis_soal' => 'kuis',
                    'pertanyaan' => 'Pertanyaan belum ada jawaban',
                    'poin' => 10,
                    'durasi_detik' => 15,
                    'pilihan' => [
                        ['label' => 'A', 'teks_pilihan' => '', 'is_correct' => 0],
                        ['label' => 'B', 'teks_pilihan' => '', 'is_correct' => 0],
                    ],
                ],
            ],
        ]);

        $response->assertRedirect(route('admin.quiz'));
        $quiz = Quiz::where('judul_kuis', 'Quiz Draf Setengah Jadi')->first();
        $this->assertNotNull($quiz);
        $this->assertTrue($quiz->isDraft());
        $this->assertCount(1, $quiz->soal);
    }

    public function test_admin_publishing_quiz_requires_questions_and_correct_answers(): void
    {
        $this->actingAs($this->makeAdmin());

        // Publish with no questions -> fails validation
        $response = $this->post(route('admin.quiz.store'), [
            'action_type' => 'publish',
            'judul_kuis' => 'Quiz Mau Dipublish Tapi Tanpa Soal',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_tingkat_kelas' => 'KLS-10',
            'mode_pengerjaan' => 'wayground',
        ]);

        $response->assertSessionHasErrors('soal');
    }

    public function test_admin_can_update_draft_quiz_to_published(): void
    {
        $this->actingAs($this->makeAdmin());

        $quiz = Quiz::create([
            'judul_kuis' => 'Quiz Draf Awal',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'mode_pengerjaan' => 'wayground',
            'status_kuis' => 'Draf',
        ]);

        $response = $this->put(route('admin.quiz.update', $quiz->kode_kuis), [
            'action_type' => 'publish',
            'judul_kuis' => 'Quiz Sekarang Dipublikasikan',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_tingkat_kelas' => 'KLS-10',
            'kode_tipe_kuis' => MasterReferensi::KUIS_HARIAN,
            'kode_tingkat_kuis' => MasterReferensi::TINGKAT_MUDAH,
            'mode_pengerjaan' => 'wayground',
            'soal' => [
                [
                    'jenis_soal' => 'kuis',
                    'pertanyaan' => 'Ibu kota Indonesia?',
                    'poin' => 10,
                    'durasi_detik' => 20,
                    'pilihan' => [
                        ['label' => 'A', 'teks_pilihan' => 'Nusantara', 'is_correct' => 1],
                        ['label' => 'B', 'teks_pilihan' => 'Bandung', 'is_correct' => 0],
                    ],
                ],
            ],
        ]);

        $response->assertRedirect(route('admin.quiz'));
        $quiz->refresh();
        $this->assertTrue($quiz->isPublished());
        $this->assertSame('Tersedia', $quiz->status_kuis);
        $this->assertCount(1, $quiz->soal);
    }

    public function test_admin_can_change_published_quiz_back_to_draft(): void
    {
        $this->actingAs($this->makeAdmin());

        $quiz = Quiz::create([
            'judul_kuis' => 'Quiz Sempat Tayang',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'mode_pengerjaan' => 'wayground',
            'status_kuis' => 'Tersedia',
        ]);

        $response = $this->put(route('admin.quiz.update', $quiz->kode_kuis), [
            'action_type' => 'draft',
            'judul_kuis' => 'Quiz Ditarik Kembali Ke Draf',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_tingkat_kelas' => 'KLS-10',
            'mode_pengerjaan' => 'wayground',
        ]);

        $response->assertRedirect(route('admin.quiz'));
        $quiz->refresh();
        $this->assertTrue($quiz->isDraft());
        $this->assertSame('Draf', $quiz->status_kuis);
    }

    public function test_draft_quiz_is_hidden_from_siswa_quiz_list(): void
    {
        $siswa = User::create([
            'nama_pengguna' => 'Siswa Belajar',
            'email' => 'siswa-draft-view@example.com',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
        ]);

        Quiz::create([
            'judul_kuis' => 'Quiz Publik Yang Tayang',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'mode_pengerjaan' => 'wayground',
            'status_kuis' => 'Tersedia',
        ]);

        Quiz::create([
            'judul_kuis' => 'Quiz Rahasia Yang Draf',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'mode_pengerjaan' => 'wayground',
            'status_kuis' => 'Draf',
        ]);

        $this->actingAs($siswa);

        $response = $this->get(route('siswa.quiz'));
        $response->assertOk();
        $response->assertSee('Quiz Publik Yang Tayang');
        $response->assertDontSee('Quiz Rahasia Yang Draf');
    }

    public function test_siswa_cannot_access_draft_quiz_detail_or_kerjakan(): void
    {
        $siswa = User::create([
            'nama_pengguna' => 'Siswa Penguji',
            'email' => 'siswa-forbidden-draft@example.com',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
        ]);

        $quizDraft = Quiz::create([
            'judul_kuis' => 'Quiz Dalam Draf',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'mode_pengerjaan' => 'wayground',
            'status_kuis' => 'Draf',
        ]);

        $this->actingAs($siswa);

        // Accessing detail of draft quiz is blocked
        $this->get(route('siswa.quiz.detail', $quizDraft->kode_kuis))
            ->assertRedirect(route('siswa.quiz'))
            ->assertSessionHasErrors('quiz');

        // Accessing kerjakan of draft quiz is blocked
        $this->get(route('siswa.quiz.kerjakan', $quizDraft->kode_kuis))
            ->assertRedirect(route('siswa.quiz'))
            ->assertSessionHasErrors('quiz');
    }

    public function test_admin_can_filter_quizzes_by_status(): void
    {
        $this->actingAs($this->makeAdmin());

        Quiz::create([
            'judul_kuis' => 'Kuis Aktif Publik',
            'status_kuis' => 'Tersedia',
            'waktu_kadaluarsa' => now()->addHour(),
        ]);

        Quiz::create([
            'judul_kuis' => 'Kuis Konsep Draf',
            'status_kuis' => 'Draf',
        ]);

        // Filter: draft
        $this->get(route('admin.quiz', ['status' => 'draft']))
            ->assertOk()
            ->assertSee('Kuis Konsep Draf')
            ->assertDontSee('Kuis Aktif Publik');

        // Filter: published
        $this->get(route('admin.quiz', ['status' => 'published']))
            ->assertOk()
            ->assertSee('Kuis Aktif Publik')
            ->assertDontSee('Kuis Konsep Draf');
    }

    public function test_admin_can_preview_draft_quiz(): void
    {
        $this->actingAs($this->makeAdmin());

        $quizDraft = Quiz::create([
            'judul_kuis' => 'Preview Kuis Draf',
            'status_kuis' => 'Draf',
        ]);
        Soal::create([
            'kode_kuis' => $quizDraft->kode_kuis,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_jenis_soal' => MasterReferensi::SOAL_PG,
            'teks_pertanyaan' => 'Soal pratinjau draf pertama',
            'jawaban_benar' => 'A',
            'durasi_detik' => 20,
        ]);

        $this->get(route('admin.quiz.preview', $quizDraft->kode_kuis))
            ->assertOk()
            ->assertSee('Preview Kuis Draf')
            ->assertSee('Soal pratinjau draf pertama');
    }

    public function test_siswa_only_sees_quiz_matching_their_jenjang_without_jenjang_filter(): void
    {
        $siswa = User::create([
            'nama_pengguna' => 'Siswa SMA',
            'email' => 'siswa-sma-only@example.com',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
        ]);

        Quiz::create([
            'judul_kuis' => 'Quiz Khusus SMA Siswa',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'mode_pengerjaan' => 'wayground',
            'status_kuis' => 'Tersedia',
        ]);

        Quiz::create([
            'judul_kuis' => 'Quiz Khusus SMP Lain',
            'kode_jenjang' => MasterReferensi::JENJANG_SMP,
            'mode_pengerjaan' => 'wayground',
            'status_kuis' => 'Tersedia',
        ]);

        $this->actingAs($siswa);

        $this->get(route('siswa.quiz'))
            ->assertOk()
            ->assertSee('Quiz Khusus SMA Siswa')
            ->assertDontSee('Quiz Khusus SMP Lain')
            ->assertDontSee('quiz-jenjang-chips', false)
            ->assertDontSee('Jenjang Saya');

        $this->get(route('siswa.quiz', ['jenjang' => 'Semua']))
            ->assertOk()
            ->assertSee('Quiz Khusus SMA Siswa')
            ->assertDontSee('Quiz Khusus SMP Lain')
            ->assertDontSee('quiz-jenjang-chips', false)
            ->assertDontSee('Jenjang Saya');
    }

    private function makeAdmin(): User
    {
        return User::create([
            'nama_pengguna' => 'Admin Kuis',
            'email' => 'admin-' . uniqid() . '@example.com',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_ADMIN,
        ]);
    }
}
