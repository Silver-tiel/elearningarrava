<?php

namespace Tests\Feature;

use App\Models\MasterReferensi;
use App\Models\Quiz;
use App\Models\Soal;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SoalUploadTest extends TestCase
{
    use RefreshDatabase;

    private Quiz $quiz;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterDataSeeder::class);

        $this->quiz = Quiz::create([
            'kode_kuis' => 'KUIS-UPLOAD-01',
            'judul_kuis' => 'Quiz test',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_tipe_kuis' => MasterReferensi::KUIS_HARIAN,
            'kode_tingkat_kuis' => MasterReferensi::TINGKAT_MUDAH,
            'status_kuis' => 'Tersedia',
        ]);
    }

    public function test_valid_photo_is_saved_for_new_soal(): void
    {
        Storage::fake('public');
        $this->withoutMiddleware();

        $response = $this->post('/admin/soal/store', [
            'kode_kuis' => $this->quiz->kode_kuis,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_jenis_soal' => MasterReferensi::SOAL_PG,
            'teks_pertanyaan' => 'Apa itu Laravel?',
            'jawaban_benar' => 'Framework PHP',
            'correct_choice' => 'A',
            'pilihan' => [
                ['label' => 'A', 'teks_pilihan' => 'Framework PHP'],
                ['label' => 'B', 'teks_pilihan' => 'Bahasa pemrograman'],
            ],
            'foto_soal' => UploadedFile::fake()->image('soal.jpg', 300, 300),
        ]);

        $response->assertSessionHas('success');
        $this->assertDatabaseHas('soal', [
            'kode_kuis' => $this->quiz->kode_kuis,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_jenis_soal' => MasterReferensi::SOAL_PG,
            'teks_pertanyaan' => 'Apa itu Laravel?',
        ]);

        $soal = Soal::first();
        $this->assertNotNull($soal->foto_soal);
    }

    public function test_invalid_photo_type_is_rejected(): void
    {
        $this->withoutMiddleware();

        $response = $this->from('/admin/soal/create')->post('/admin/soal/store', [
            'kode_kuis' => $this->quiz->kode_kuis,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_jenis_soal' => MasterReferensi::SOAL_PG,
            'teks_pertanyaan' => 'Apa itu Laravel?',
            'jawaban_benar' => 'Framework PHP',
            'correct_choice' => 'A',
            'pilihan' => [
                ['label' => 'A', 'teks_pilihan' => 'Framework PHP'],
                ['label' => 'B', 'teks_pilihan' => 'Bahasa pemrograman'],
            ],
            'foto_soal' => UploadedFile::fake()->create('bukan-gambar.pdf', 200, 'application/pdf'),
        ]);

        $response->assertSessionHasErrors(['foto_soal']);
    }

    public function test_cannot_reupload_identical_photo_on_same_soal(): void
    {
        $this->withoutMiddleware();
        Storage::fake('public');

        $image = UploadedFile::fake()->image('soal1.jpg', 300, 300);
        $path = $image->store('soal/foto', 'public');

        $soal = Soal::create([
            'kode_kuis' => $this->quiz->kode_kuis,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_jenis_soal' => MasterReferensi::SOAL_PG,
            'teks_pertanyaan' => 'Soal dengan foto',
            'jawaban_benar' => 'A',
            'foto_soal' => $path,
        ]);

        $response = $this->from("/admin/soal/{$soal->kode_soal}/edit")->put("/admin/soal/{$soal->kode_soal}", [
            'kode_kuis' => $this->quiz->kode_kuis,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_jenis_soal' => MasterReferensi::SOAL_PG,
            'teks_pertanyaan' => 'Soal dengan foto diupdate',
            'jawaban_benar' => 'A',
            'correct_choice' => 'A',
            'pilihan' => [
                ['label' => 'A', 'teks_pilihan' => 'Opsi A'],
                ['label' => 'B', 'teks_pilihan' => 'Opsi B'],
            ],
            'foto_soal' => $image,
        ]);

        $response->assertSessionHasErrors(['foto_soal']);
    }

    public function test_different_soals_in_same_quiz_can_use_identical_photo(): void
    {
        $this->withoutMiddleware();
        Storage::fake('public');

        $image = UploadedFile::fake()->image('peta.jpg', 300, 300);

        // Soal pertama
        $this->post('/admin/soal/store', [
            'kode_kuis' => $this->quiz->kode_kuis,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_jenis_soal' => MasterReferensi::SOAL_PG,
            'teks_pertanyaan' => 'Pertanyaan 1 tentang peta',
            'jawaban_benar' => 'A',
            'correct_choice' => 'A',
            'pilihan' => [
                ['label' => 'A', 'teks_pilihan' => 'Opsi 1'],
                ['label' => 'B', 'teks_pilihan' => 'Opsi 2'],
            ],
            'foto_soal' => $image,
        ])->assertSessionHas('success');

        // Soal kedua dalam kuis yang sama dengan foto yang sama
        $this->post('/admin/soal/store', [
            'kode_kuis' => $this->quiz->kode_kuis,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_jenis_soal' => MasterReferensi::SOAL_PG,
            'teks_pertanyaan' => 'Pertanyaan 2 tentang peta yang sama',
            'jawaban_benar' => 'B',
            'correct_choice' => 'B',
            'pilihan' => [
                ['label' => 'A', 'teks_pilihan' => 'Opsi 1'],
                ['label' => 'B', 'teks_pilihan' => 'Opsi 2'],
            ],
            'foto_soal' => $image,
        ])->assertSessionHas('success');

        $this->assertSame(2, Soal::where('kode_kuis', $this->quiz->kode_kuis)->count());
    }

    public function test_duplicate_question_text_in_same_quiz_is_rejected(): void
    {
        $this->withoutMiddleware();

        Soal::create([
            'kode_kuis' => $this->quiz->kode_kuis,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_jenis_soal' => MasterReferensi::SOAL_PG,
            'teks_pertanyaan' => 'Pertanyaan unik pertama',
            'jawaban_benar' => 'A',
        ]);

        $response = $this->from('/admin/soal/create')->post('/admin/soal/store', [
            'kode_kuis' => $this->quiz->kode_kuis,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_jenis_soal' => MasterReferensi::SOAL_PG,
            'teks_pertanyaan' => 'Pertanyaan unik pertama',
            'jawaban_benar' => 'A',
            'correct_choice' => 'A',
            'pilihan' => [
                ['label' => 'A', 'teks_pilihan' => 'Opsi 1'],
                ['label' => 'B', 'teks_pilihan' => 'Opsi 2'],
            ],
        ]);

        $response->assertSessionHasErrors(['teks_pertanyaan']);
    }
}
