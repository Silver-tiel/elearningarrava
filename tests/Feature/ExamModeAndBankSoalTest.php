<?php

namespace Tests\Feature;

use App\Models\MasterReferensi;
use App\Models\Quiz;
use App\Models\Soal;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class ExamModeAndBankSoalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware();
        $this->seed(MasterDataSeeder::class);
    }

    private function makeAdmin(): User
    {
        return User::create([
            'nama_pengguna' => 'Admin Test',
            'email' => 'admin@test.com',
            'password' => bcrypt('password'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_ADMIN,
        ]);
    }

    private function makeStudent(int $suffix = 2): User
    {
        return User::create([
            'nama_pengguna' => 'Siswa ' . $suffix,
            'email' => "siswa{$suffix}@test.com",
            'password' => bcrypt('password'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
        ]);
    }

    public function test_exam_mode_hides_token_from_student_html_and_api_and_enforces_schedule_and_single_attempt(): void
    {
        $student = $this->makeStudent(2);
        $admin = $this->makeAdmin();

        $exam = Quiz::create([
            'judul_kuis' => 'Ujian Tengah Semester Rahasia',
            'kode_tipe_kuis' => MasterReferensi::KUIS_HARIAN, // bahkan jika tidak diset manual ke ULANGAN, token mengaktifkannya
            'kode_tingkat_kuis' => MasterReferensi::TINGKAT_MUDAH,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_mapel' => 'MTK',
            'token_kuis' => 'UJIAN2026',
            'waktu_mulai' => now()->addHour(),
            'waktu_kadaluarsa' => now()->addHours(3),
            'opsi_pratinjau' => 'lengkap', // harus dipaksa ke ringkas oleh model isPreviewLengkap
            'acak_soal' => true,
            'tampilkan_hasil_ujian' => false,
            'status_kuis' => 'Tersedia',
        ]);

        RateLimiter::clear("quiz-token-{$exam->kode_kuis}-{$student->id_pengguna}");

        Soal::create([
            'kode_kuis' => $exam->kode_kuis,
            'kode_mapel' => 'MTK',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_jenis_soal' => MasterReferensi::SOAL_ESAI,
            'teks_pertanyaan' => 'Soal Rahasia Ujian Nomor 1',
            'jawaban_benar' => '42',
            'poin_soal' => 10,
        ]);

        $this->assertTrue($exam->isModeUjian());
        $this->assertTrue($exam->belumDimulai());
        $this->assertFalse($exam->isPreviewLengkap());

        // 1. HTML daftar quiz siswa TIDAK boleh membocorkan token via data-token atau teks halaman
        $this->actingAs($student);
        $listHtml = $this->get(route('siswa.quiz'))->assertOk();
        $listHtml->assertDontSee('UJIAN2026');
        $listHtml->assertDontSee('data-token');

        // 2. API quizzes menyembunyikan token dari siswa, namun menampilkan ke admin
        $studentJson = $this->getJson('/api/quizzes')->assertOk();
        $studentQuiz = collect($studentJson->json('data'))->firstWhere('kode_kuis', $exam->kode_kuis);
        $this->assertNotNull($studentQuiz);
        $this->assertNull($studentQuiz['token_kuis']);
        $this->assertTrue($studentQuiz['is_exam_mode']);

        $this->actingAs($admin);
        $adminJson = $this->getJson('/api/quizzes')->assertOk();
        $adminQuiz = collect($adminJson->json('data'))->firstWhere('kode_kuis', $exam->kode_kuis);
        $this->assertNotNull($adminQuiz);
        $this->assertSame('UJIAN2026', $adminQuiz['token_kuis']);

        // 3. Siswa tidak bisa mulai atau verifikasi token sebelum waktu_mulai
        $this->actingAs($student);
        $this->postJson("/api/quizzes/{$exam->kode_kuis}/verify-token", ['token' => 'UJIAN2026'])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('data.valid', false);

        // 4. Buka jadwal ujian (sedang berlangsung) -> token salah berulang kali memicu rate limiter
        $exam->update(['waktu_mulai' => now()->subMinutes(10)]);
        for ($i = 0; $i < 5; $i++) {
            $this->postJson("/api/quizzes/{$exam->kode_kuis}/verify-token", ['token' => 'SALAH'])
                ->assertStatus(422);
        }
        $this->postJson("/api/quizzes/{$exam->kode_kuis}/verify-token", ['token' => 'UJIAN2026'])
            ->assertStatus(429);

        RateLimiter::clear("quiz-token-{$exam->kode_kuis}-{$student->id_pengguna}");

        // 5. Submit 1x lewat API dengan evaluasi disembunyikan (tampilkan_hasil_ujian = false & masih aktif)
        $soal = $exam->soal()->firstOrFail();
        $submitRes = $this->postJson("/api/quizzes/{$exam->kode_kuis}/submit", [
            'answers' => [$soal->kode_soal => '42'],
        ])->assertOk();

        $this->assertSame([], $submitRes->json('data.evaluasi'));

        // 6. Mode Ujian membatasi 1 kali percobaan -> percobaan kedua ditolak
        $this->postJson("/api/quizzes/{$exam->kode_kuis}/verify-token", ['token' => 'UJIAN2026'])
            ->assertStatus(422);
        $this->postJson("/api/quizzes/{$exam->kode_kuis}/submit", [
            'answers' => [$soal->kode_soal => '42'],
        ])->assertStatus(422);

        // 7. Token quiz tetap kadaluarsa saat melewati waktu_kadaluarsa
        $exam->update(['waktu_kadaluarsa' => now()->subMinute()]);
        $this->assertTrue($exam->fresh()->sudahKadaluarsa());
    }

    public function test_exam_mode_shuffles_questions_deterministically_per_student(): void
    {
        $studentA = $this->makeStudent(10);
        $studentB = $this->makeStudent(11);

        $exam = Quiz::create([
            'judul_kuis' => 'Ujian Acak Deterministik',
            'kode_tipe_kuis' => MasterReferensi::KUIS_ULANGAN,
            'kode_tingkat_kuis' => MasterReferensi::TINGKAT_MUDAH,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'token_kuis' => 'ACAK99',
            'acak_soal' => true,
        ]);

        foreach (range(1, 8) as $num) {
            Soal::create([
                'kode_kuis' => $exam->kode_kuis,
                'kode_jenis_soal' => MasterReferensi::SOAL_ESAI,
                'teks_pertanyaan' => "Soal {$num}",
                'jawaban_benar' => (string) $num,
            ]);
        }

        $firstOrderA = $exam->getOrderedSoalForUser($studentA->id_pengguna)->pluck('kode_soal')->all();
        $secondOrderA = $exam->getOrderedSoalForUser($studentA->id_pengguna)->pluck('kode_soal')->all();
        $orderB = $exam->getOrderedSoalForUser($studentB->id_pengguna)->pluck('kode_soal')->all();

        $this->assertCount(8, $firstOrderA);
        $this->assertSame($firstOrderA, $secondOrderA);
        $this->assertNotSame($firstOrderA, $orderB);
    }

    public function test_bank_soal_quality_gate_isolation_and_crud_operations(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin);

        // 1. Quality Gate: PG tanpa opsi/kunci dianggap tidak layak
        $incomplete = Soal::create([
            'kode_kuis' => null,
            'kode_mapel' => 'MTK',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_jenis_soal' => MasterReferensi::SOAL_PG,
            'teks_pertanyaan' => 'Soal PG belum lengkap',
            'jawaban_benar' => '',
        ]);
        $checkIncomplete = $incomplete->cekKelayakan();
        $this->assertFalse($checkIncomplete['layak']);
        $this->assertNotEmpty($checkIncomplete['masalah']);

        // 2. Store Batch via Kahoot Bank Builder mengisi jawaban_benar PG + kategori_bank
        $this->post(route('soal.store'), [
            'kode_mapel' => 'MTK',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kategori_bank' => 'ujian',
            'soal' => [[
                'pertanyaan' => 'Berapa 5 + 5?',
                'jenis_soal' => 'kuis',
                'tingkat_soal' => 'mudah',
                'poin' => 10,
                'durasi_detik' => 20,
                'pilihan' => [
                    ['label' => 'A', 'teks_pilihan' => '9', 'is_correct' => '0'],
                    ['label' => 'B', 'teks_pilihan' => '10', 'is_correct' => '1'],
                    ['label' => 'C', 'teks_pilihan' => '11', 'is_correct' => '0'],
                    ['label' => 'D', 'teks_pilihan' => '12', 'is_correct' => '0'],
                ],
            ]],
        ])->assertRedirect(route('admin.soal'));

        $soalUjian = Soal::where('teks_pertanyaan', 'Berapa 5 + 5?')->firstOrFail();
        $this->assertSame('B', $soalUjian->jawaban_benar);
        $this->assertSame('ujian', $soalUjian->kategori_bank);
        $this->assertTrue($soalUjian->cekKelayakan()['layak']);

        // 3. Buat soal umum lewat Import CSV (cek kunci PG tersimpan sebagai label 'C', Benar/Salah 'A', & tolak duplikat)
        $csv = "pertanyaan;jenis;tingkat;opsi_a;opsi_b;opsi_c;opsi_d;kunci;poin;durasi;peruntukan\n"
            . "Hasil 3 x 4 adalah;pilihan_ganda;mudah;9;10;12;14;C;10;20;umum\n"
            . "Hasil  3 x 4  adalah;pilihan_ganda;mudah;9;10;12;14;C;10;20;umum\n"
            . "Indonesia terletak di Asia Tenggara;benar_salah;mudah;Benar;Salah;;;Benar;10;20;umum\n";
        $csvFile = UploadedFile::fake()->createWithContent('import.csv', $csv);

        $this->post(route('soal.import.csv'), [
            'csv_file' => $csvFile,
            'kode_mapel' => 'MTK',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kategori_bank' => 'umum',
        ])->assertRedirect(route('admin.soal'));

        $soalPgCsv = Soal::where('teks_pertanyaan', 'Hasil 3 x 4 adalah')->firstOrFail();
        $this->assertSame('C', $soalPgCsv->jawaban_benar);
        $this->assertSame(1, Soal::where('teks_pertanyaan', 'like', '%3 x 4%')->count()); // duplikat spasi ditolak

        $soalTfCsv = Soal::where('teks_pertanyaan', 'Indonesia terletak di Asia Tenggara')->firstOrFail();
        $this->assertSame('A', $soalTfCsv->jawaban_benar);

        // 4. apiBankSoal?for_dungeon=1 mengecualikan soal Khusus Ujian
        $dungeonApi = $this->getJson('/api/soal/bank-data?sumber=bank&for_dungeon=1')->assertOk();
        $returnedIds = collect($dungeonApi->json('data'))->pluck('kode_soal')->all();
        $this->assertNotContains($soalUjian->kode_soal, $returnedIds);
        $this->assertContains($soalPgCsv->kode_soal, $returnedIds);

        // 5. Assign ke Dungeon memblokir soal Khusus Ujian, namun mengizinkan soal Umum
        $dungeonQuiz = Quiz::create([
            'judul_kuis' => 'Dungeon Matematika',
            'kode_tipe_kuis' => MasterReferensi::KUIS_DUNGEON,
            'kode_tingkat_kuis' => MasterReferensi::TINGKAT_MUDAH,
            'kode_mapel' => 'MTK',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
        ]);

        $this->postJson('/api/soal/assign-to-quiz', [
            'kode_kuis' => $dungeonQuiz->kode_kuis,
            'soal_ids' => [$soalUjian->kode_soal, $soalPgCsv->kode_soal],
        ])->assertOk()->assertJsonPath('inserted', 1)->assertJsonPath('skipped', 1);

        // 6. Filter unused_only tidak lagi menampilkan soal yang sudah dipakai di kuis
        $unusedApi = $this->getJson('/api/soal/bank-data?sumber=bank&unused_only=1')->assertOk();
        $unusedIds = collect($unusedApi->json('data'))->pluck('kode_soal')->all();
        $this->assertNotContains($soalPgCsv->kode_soal, $unusedIds);
        $this->assertContains($soalUjian->kode_soal, $unusedIds);

        // 7. Batch update & duplicate
        $this->post(route('soal.batch.update'), [
            'soal_ids' => [$soalTfCsv->kode_soal],
            'kategori_bank' => 'ujian',
        ])->assertRedirect();
        $this->assertSame('ujian', $soalTfCsv->fresh()->kategori_bank);

        $this->post(route('soal.duplicate', $soalUjian->kode_soal))->assertRedirect();
        $this->assertTrue(Soal::where('teks_pertanyaan', '[Salinan] Berapa 5 + 5?')->where('kategori_bank', 'ujian')->exists());
    }
}

