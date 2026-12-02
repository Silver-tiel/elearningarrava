<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\MasterReferensi;
use App\Models\Quiz;
use App\Models\Soal;
use App\Models\PilihanSoal;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

class QuizValidationUnansweredAndQuestionErrorsTest extends TestCase
{
    use RefreshDatabase;

    public function test_submit_kuis_mode_biasa_ditolak_jika_ada_soal_yang_belum_dijawab(): void
    {
        $this->seed(MasterDataSeeder::class);

        $siswa = User::create([
            'nama_pengguna' => 'Siswa Normal Mode',
            'email' => 'siswa-normal@example.com',
            'nisn' => '1122334455',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
        ]);

        $quizBiasa = Quiz::create([
            'judul_kuis' => 'Kuis Mode Biasa 3 Soal',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tipe_kuis' => MasterReferensi::KUIS_HARIAN,
            'kode_tingkat_kuis' => MasterReferensi::TINGKAT_MUDAH,
            'mode_pengerjaan' => 'biasa',
            'durasi_total_menit' => 20,
            'status_kuis' => 'Tersedia',
        ]);

        $soal1 = Soal::create([
            'kode_kuis' => $quizBiasa->kode_kuis,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_jenis_soal' => MasterReferensi::SOAL_PG,
            'teks_pertanyaan' => 'Soal nomor satu?',
            'jawaban_benar' => 'A',
            'poin_soal' => 10,
        ]);
        PilihanSoal::create(['kode_soal' => $soal1->kode_soal, 'label_pilihan' => 'A', 'teks_pilihan' => 'Ya', 'status_benar' => true]);
        PilihanSoal::create(['kode_soal' => $soal1->kode_soal, 'label_pilihan' => 'B', 'teks_pilihan' => 'Tidak', 'status_benar' => false]);

        $soal2 = Soal::create([
            'kode_kuis' => $quizBiasa->kode_kuis,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_jenis_soal' => MasterReferensi::SOAL_PG,
            'teks_pertanyaan' => 'Soal nomor dua?',
            'jawaban_benar' => 'B',
            'poin_soal' => 10,
        ]);
        PilihanSoal::create(['kode_soal' => $soal2->kode_soal, 'label_pilihan' => 'A', 'teks_pilihan' => 'Mungkin', 'status_benar' => false]);
        PilihanSoal::create(['kode_soal' => $soal2->kode_soal, 'label_pilihan' => 'B', 'teks_pilihan' => 'Pasti', 'status_benar' => true]);

        // Simulasikan siswa memulai kuis
        $attemptKey = 'quiz_attempt.' . $siswa->id_pengguna . '.' . $quizBiasa->kode_kuis;
        session([$attemptKey => now()->timestamp]);

        // Siswa hanya menjawab soal 1, soal 2 dikosongkan
        $response = $this->actingAs($siswa)
            ->from(route('siswa.quiz.kerjakan', $quizBiasa->kode_kuis))
            ->post(route('siswa.quiz.submit', $quizBiasa->kode_kuis), [
                'jawaban' => [
                    $soal1->kode_soal => 'A',
                    // soal 2 sengaja tidak diisi
                ],
                'is_timeout' => '0',
            ]);

        // Harus dialihkan kembali dengan pesan error menyebutkan soal nomor 2
        $response->assertRedirect(route('siswa.quiz.kerjakan', $quizBiasa->kode_kuis));
        $response->assertSessionHasErrors(['quiz']);

        $errorMsg = session('errors')->first('quiz');
        $this->assertStringContainsString('nomor 2 belum dijawab', $errorMsg);

        // Jika semua soal telah dijawab, submit berhasil
        $responseSukses = $this->actingAs($siswa)
            ->post(route('siswa.quiz.submit', $quizBiasa->kode_kuis), [
                'jawaban' => [
                    $soal1->kode_soal => 'A',
                    $soal2->kode_soal => 'B',
                ],
                'is_timeout' => '0',
            ]);

        $responseSukses->assertSessionHas('quiz_result');
    }

    public function test_error_validasi_tambah_soal_menyebutkan_nomor_soal(): void
    {
        $this->seed(MasterDataSeeder::class);

        $admin = User::create([
            'nama_pengguna' => 'Admin Penguji',
            'email' => 'admin-val@example.com',
            'nisn' => '9998887776',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_ADMIN,
        ]);

        // Kirim request buat kuis dengan Soal #2 memiliki kesalahan (pilihan ganda tidak punya kunci jawaban)
        $response = $this->actingAs($admin)
            ->post(route('admin.quiz.store'), [
                'action_type' => 'publish',
                'judul_kuis' => 'Quiz Uji Error Nomor Soal',
                'kode_jenjang' => MasterReferensi::JENJANG_SD,
                'kode_tingkat_kelas' => 'KLS-01',
                'kode_tipe_kuis' => MasterReferensi::KUIS_HARIAN,
                'kode_tingkat_kuis' => MasterReferensi::TINGKAT_MUDAH,
                'mode_pengerjaan' => 'biasa',
                'durasi_total_menit' => 30,
                'soal' => [
                    // Soal 1 valid
                    [
                        'jenis_soal' => 'kuis',
                        'pertanyaan' => 'Pertanyaan soal pertama?',
                        'poin' => 10,
                        'pilihan' => [
                            ['label' => 'A', 'teks_pilihan' => 'Opsi A', 'is_correct' => 1],
                            ['label' => 'B', 'teks_pilihan' => 'Opsi B', 'is_correct' => 0],
                        ],
                    ],
                    // Soal 2 tidak valid (pilihan ganda tidak punya kunci jawaban)
                    [
                        'jenis_soal' => 'kuis',
                        'pertanyaan' => 'Pertanyaan soal kedua tanpa kunci?',
                        'poin' => 10,
                        'pilihan' => [
                            ['label' => 'A', 'teks_pilihan' => 'Opsi A', 'is_correct' => 0],
                            ['label' => 'B', 'teks_pilihan' => 'Opsi B', 'is_correct' => 0],
                        ],
                    ],
                ],
            ]);

        $response->assertSessionHasErrors();
        $allErrors = session('errors')->all();

        // Cari error yang menyebutkan Soal #2
        $hasSoal2Error = false;
        foreach ($allErrors as $msg) {
            if (str_contains($msg, 'Soal #2:')) {
                $hasSoal2Error = true;
                break;
            }
        }

        $this->assertTrue($hasSoal2Error, "Pesan error harus secara spesifik menyebutkan 'Soal #2:'");
    }
}
