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

class QuizManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware();
        $this->seed(MasterDataSeeder::class);
    }

    public function test_admin_can_edit_an_expired_quiz_and_its_questions(): void
    {
        $this->actingAs($this->makeAdmin());
        $quiz = Quiz::create([
            'judul_kuis' => 'Quiz Lama',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'waktu_kadaluarsa' => now()->subDay(),
            'mode_pengerjaan' => 'wayground',
            'status_kuis' => 'Tersedia',
        ]);
        Soal::create([
            'kode_kuis' => $quiz->kode_kuis,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_jenis_soal' => MasterReferensi::SOAL_PG,
            'teks_pertanyaan' => 'Soal yang dapat diedit',
            'jawaban_benar' => 'A',
        ]);

        $this->get(route('admin.quiz.edit', $quiz->kode_kuis))
            ->assertOk()
            ->assertSee('Quiz Lama')
            ->assertSee('Soal yang dapat diedit');

        $this->put(route('admin.quiz.update', $quiz->kode_kuis), [
            'judul_kuis' => 'Quiz Diperbarui',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_tingkat_kelas' => 'KLS-10',
            'kode_tipe_kuis' => MasterReferensi::KUIS_HARIAN,
            'kode_tingkat_kuis' => MasterReferensi::TINGKAT_MUDAH,
            'waktu_kadaluarsa' => now()->subDay()->format('Y-m-d H:i:s'),
            'mode_pengerjaan' => 'wayground',
            'soal' => [[
                'jenis_soal' => 'true_false',
                'pertanyaan' => 'Soal terbaru',
                'poin' => 15,
                'durasi_detik' => 10,
                'pilihan' => [
                    ['label' => 'A', 'teks_pilihan' => 'Benar', 'is_correct' => '1'],
                    ['label' => 'B', 'teks_pilihan' => 'Salah', 'is_correct' => '0'],
                    ['label' => 'C', 'teks_pilihan' => 'Tersisa', 'is_correct' => '1'],
                    ['label' => 'D', 'teks_pilihan' => '', 'is_correct' => '0'],
                ],
            ]],
        ])->assertRedirect(route('admin.quiz'));

        $this->assertSame('Quiz Diperbarui', $quiz->fresh()->judul_kuis);
        $this->assertTrue($quiz->fresh()->sudahKadaluarsa());
        $soal = $quiz->soal()->with('pilihanSoal')->firstOrFail();
        $this->assertSame(MasterReferensi::SOAL_BS, $soal->kode_jenis_soal);
        $this->assertSame('A', $soal->jawaban_benar);
        $this->assertSame(['A', 'B'], $soal->pilihanSoal->pluck('label_pilihan')->all());
    }

    public function test_admin_quiz_list_shows_expired_and_available_statuses(): void
    {
        $this->actingAs($this->makeAdmin());
        Quiz::create(['judul_kuis' => 'Quiz Sudah Lewat', 'waktu_kadaluarsa' => now()->subMinute()]);
        Quiz::create(['judul_kuis' => 'Quiz Masih Aktif', 'waktu_kadaluarsa' => now()->addHour()]);

        $this->get(route('admin.quiz'))
            ->assertOk()
            ->assertSee('Quiz Sudah Lewat')
            ->assertSee('Quiz Masih Aktif')
            ->assertSee('Kadaluarsa')
            ->assertSee('Tersedia');
    }

    public function test_admin_can_delete_quiz_with_its_questions_and_choices(): void
    {
        $this->actingAs($this->makeAdmin());
        $quiz = Quiz::create(['judul_kuis' => 'Quiz Untuk Dihapus']);
        $soal = Soal::create([
            'kode_kuis' => $quiz->kode_kuis,
            'teks_pertanyaan' => 'Soal untuk dihapus',
            'jawaban_benar' => 'A',
        ]);
        PilihanSoal::create([
            'kode_soal' => $soal->kode_soal,
            'label_pilihan' => 'A',
            'teks_pilihan' => 'Jawaban A',
            'status_benar' => true,
        ]);

        $this->delete(route('admin.quiz.destroy', $quiz->kode_kuis))
            ->assertRedirect(route('admin.quiz'))
            ->assertSessionHas('success');

        $this->assertDatabaseCount('kuis', 0);
        $this->assertDatabaseCount('soal', 0);
        $this->assertDatabaseCount('pilihan_soal', 0);
    }

    public function test_invalid_quiz_input_displays_a_human_readable_warning(): void
    {
        $this->actingAs($this->makeAdmin());

        $this->from(route('admin.quiz.create'))->post(route('admin.quiz.store'), [
            'judul_kuis' => '',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_tingkat_kelas' => 'KLS-10',
            'mode_pengerjaan' => 'wayground',
            'soal' => [[
                'jenis_soal' => 'kuis',
                'pertanyaan' => 'Pertanyaan valid',
                'poin' => 10,
                'durasi_detik' => 10,
                'pilihan' => [
                    ['label' => 'A', 'teks_pilihan' => 'Opsi A', 'is_correct' => '1'],
                    ['label' => 'B', 'teks_pilihan' => 'Opsi B', 'is_correct' => '0'],
                ],
            ]],
        ])->assertRedirect(route('admin.quiz.create'))
            ->assertSessionHasErrors('judul_kuis');

        $this->withViewErrors(['judul_kuis' => 'Judul quiz wajib diisi.'])
            ->get(route('admin.quiz.create'))
            ->assertOk()
            ->assertSee('Input quiz belum valid. Periksa kembali:')
            ->assertSee('Judul quiz wajib diisi.');
    }

    public function test_admin_can_create_quiz_with_deskripsi_and_token(): void
    {
        $this->actingAs($this->makeAdmin());

        $this->post(route('admin.quiz.store'), [
            'judul_kuis' => 'Quiz Berdeskripsi Dan Token',
            'deskripsi_kuis' => 'Ini adalah petunjuk pengerjaan quiz lengkap.',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_tingkat_kelas' => 'KLS-10',
            'mode_pengerjaan' => 'wayground',
            'use_token' => '1',
            'token_kuis' => 'ARRAVA99',
            'soal' => [[
                'jenis_soal' => 'kuis',
                'pertanyaan' => 'Pertanyaan uji coba token',
                'poin' => 10,
                'durasi_detik' => 20,
                'pilihan' => [
                    ['label' => 'A', 'teks_pilihan' => 'Pilihan A', 'is_correct' => '1'],
                    ['label' => 'B', 'teks_pilihan' => 'Pilihan B', 'is_correct' => '0'],
                ],
            ]],
        ])->assertRedirect(route('admin.quiz'));

        $quiz = Quiz::where('judul_kuis', 'Quiz Berdeskripsi Dan Token')->firstOrFail();
        $this->assertSame('Ini adalah petunjuk pengerjaan quiz lengkap.', $quiz->deskripsi_kuis);
        $this->assertSame('ARRAVA99', $quiz->token_kuis);
        $this->assertTrue($quiz->perluToken());
    }

    public function test_siswa_sees_preview_and_must_submit_valid_token_before_taking_quiz(): void
    {
        $siswa = User::create([
            'nama_pengguna' => 'Siswa Test',
            'email' => 'siswa-' . uniqid() . '@example.com',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_tingkat_kelas' => 'KLS-10',
        ]);
        $this->actingAs($siswa);

        $quiz = Quiz::create([
            'judul_kuis' => 'Quiz Rahasia',
            'deskripsi_kuis' => 'Harap kerjakan mandiri tanpa melihat buku.',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'mode_pengerjaan' => 'wayground',
            'token_kuis' => 'LULUS2026',
            'status_kuis' => 'Tersedia',
        ]);
        Soal::create([
            'kode_kuis' => $quiz->kode_kuis,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_jenis_soal' => MasterReferensi::SOAL_PG,
            'teks_pertanyaan' => 'Pertanyaan rahasia?',
            'jawaban_benar' => 'A',
            'durasi_detik' => 20,
        ]);

        // Siswa can view preview/detail with description
        $this->get(route('siswa.quiz.detail', $quiz->kode_kuis))
            ->assertOk()
            ->assertSee('Quiz Rahasia')
            ->assertSee('Harap kerjakan mandiri tanpa melihat buku.')
            ->assertSee('Masukkan Token Kuis');

        // Siswa attempting to access kerjakan directly without token verification gets redirected to detail
        $this->get(route('siswa.quiz.kerjakan', $quiz->kode_kuis))
            ->assertRedirect(route('siswa.quiz.detail', $quiz->kode_kuis))
            ->assertSessionHasErrors('token');

        // Siswa submits wrong token
        $this->post(route('siswa.quiz.mulai', $quiz->kode_kuis), ['token' => 'SALAH123'])
            ->assertSessionHasErrors('token');

        // Siswa submits correct token (case-insensitive)
        $this->post(route('siswa.quiz.mulai', $quiz->kode_kuis), ['token' => 'lulus2026'])
            ->assertRedirect(route('siswa.quiz.kerjakan', $quiz->kode_kuis));

        // Now siswa can access the quiz solver room
        $this->get(route('siswa.quiz.kerjakan', $quiz->kode_kuis))
            ->assertOk()
            ->assertSee('Pertanyaan rahasia?');
    }

    public function test_admin_can_upload_and_update_quiz_cover_photo(): void
    {
        Storage::fake('public');
        $this->actingAs($this->makeAdmin());

        $file = UploadedFile::fake()->image('cover_test.jpg', 600, 400);

        $response = $this->post(route('admin.quiz.store'), [
            'judul_kuis' => 'Quiz Bergambar',
            'deskripsi_kuis' => 'Quiz dengan cover menarik.',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_tingkat_kelas' => 'KLS-10',
            'kode_tingkat_kuis' => MasterReferensi::TINGKAT_MUDAH,
            'mode_pengerjaan' => 'wayground',
            'foto_quiz' => $file,
            'soal' => [
                [
                    'pertanyaan' => 'Apa warna langit?',
                    'jenis_soal' => 'kuis',
                    'poin' => 10,
                    'durasi_detik' => 20,
                    'pilihan' => [
                        ['label' => 'A', 'teks_pilihan' => 'Biru', 'is_correct' => 1],
                        ['label' => 'B', 'teks_pilihan' => 'Merah', 'is_correct' => 0],
                        ['label' => 'C', 'teks_pilihan' => '', 'is_correct' => 0],
                        ['label' => 'D', 'teks_pilihan' => '', 'is_correct' => 0],
                    ],
                ],
            ],
        ]);

        $response->assertRedirect(route('admin.quiz'));
        $quiz = Quiz::where('judul_kuis', 'Quiz Bergambar')->first();
        $this->assertNotNull($quiz);
        $this->assertNotNull($quiz->foto_kuis);
        Storage::disk('public')->assertExists($quiz->foto_kuis);

        // Siswa can view quiz with photo in list and detail
        $siswa = User::create([
            'nama_pengguna' => 'Siswa Pengamat',
            'email' => 'siswa-cover@example.com',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_tingkat_kelas' => 'KLS-10',
        ]);
        $this->actingAs($siswa);
        $this->get(route('siswa.quiz'))
            ->assertOk()
            ->assertSee('Quiz Bergambar')
            ->assertSee($quiz->foto_kuis);

        $this->get(route('siswa.quiz.detail', $quiz->kode_kuis))
            ->assertOk()
            ->assertSee('Quiz Bergambar')
            ->assertSee($quiz->foto_kuis);

        // Quiz without custom photo uses default cover (latarQuizDefault.webp)
        $quizTanpaCover = Quiz::create([
            'judul_kuis' => 'Quiz Standar Default',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'mode_pengerjaan' => 'wayground',
        ]);
        $this->assertStringContainsString('assets/widget/latarQuizDefault.webp', $quizTanpaCover->cover_url);
        $this->get(route('siswa.quiz'))
            ->assertOk()
            ->assertSee('Quiz Standar Default')
            ->assertSee('assets/widget/latarQuizDefault.webp');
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
