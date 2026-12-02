<?php

namespace Tests\Feature;

use App\Models\Mapel;
use App\Models\MasterReferensi;
use App\Models\PilihanSoal;
use App\Models\Quiz;
use App\Models\Soal;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DungeonSecurityAndIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected User $siswa;
    protected User $guru;
    protected User $admin;
    protected Quiz $regularQuiz;
    protected Quiz $dungeonQuiz;
    protected Soal $dungeonSoal;
    protected Soal $regularSoal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterDataSeeder::class);

        $mapel = Mapel::first() ?? Mapel::create(['kode_mapel' => 'MTK', 'nama_mapel' => 'Matematika', 'kode_jenjang' => MasterReferensi::JENJANG_SD]);

        $this->admin = User::create([
            'nama_pengguna' => 'Admin Sistem',
            'email' => 'admin-dungeon@example.com',
            'nisn' => 'ADM001',
            'password' => Hash::make('password'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_ADMIN,
            'status_akun' => 'Aktif',
        ]);

        $this->guru = User::create([
            'nama_pengguna' => 'Guru Penguji',
            'email' => 'guru-dungeon@example.com',
            'nisn' => 'GRU001',
            'password' => Hash::make('password'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_GURU,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'status_akun' => 'Aktif',
        ]);

        $this->siswa = User::create([
            'nama_pengguna' => 'Siswa Penguji',
            'email' => 'siswa-dungeon@example.com',
            'nisn' => 'SIS001',
            'password' => Hash::make('password'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'status_akun' => 'Aktif',
        ]);

        // Buat Kuis Biasa
        $this->regularQuiz = Quiz::create([
            'judul_kuis' => 'Kuis Biasa Matematika SD',
            'deskripsi_kuis' => 'Kuis latihan biasa',
            'kode_tipe_kuis' => MasterReferensi::KUIS_HARIAN,
            'kode_tingkat_kuis' => MasterReferensi::TINGKAT_MUDAH,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_mapel' => $mapel->kode_mapel,
            'id_pembuat' => $this->guru->id_pengguna,
            'durasi_total_menit' => 15,
            'status_kuis' => 'Tersedia',
        ]);

        $this->regularSoal = Soal::create([
            'kode_kuis' => $this->regularQuiz->kode_kuis,
            'kode_jenis_soal' => MasterReferensi::SOAL_PG,
            'teks_pertanyaan' => 'Berapa 1 + 1?',
            'jawaban_benar' => '2',
            'poin_soal' => 10,
            'durasi_detik' => 20,
        ]);

        PilihanSoal::create([
            'kode_soal' => $this->regularSoal->kode_soal,
            'label_pilihan' => 'A',
            'teks_pilihan' => '2',
            'status_benar' => true,
        ]);

        PilihanSoal::create([
            'kode_soal' => $this->regularSoal->kode_soal,
            'label_pilihan' => 'B',
            'teks_pilihan' => '3',
            'status_benar' => false,
        ]);

        // Buat Kuis Dungeon
        $this->dungeonQuiz = Quiz::create([
            'judul_kuis' => 'Dungeon Matematika SD',
            'deskripsi_kuis' => 'Dungeon Soal Matematika SD',
            'kode_tipe_kuis' => MasterReferensi::KUIS_DUNGEON,
            'kode_tingkat_kuis' => MasterReferensi::TINGKAT_MUDAH,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_mapel' => $mapel->kode_mapel,
            'id_pembuat' => $this->admin->id_pengguna,
            'durasi_total_menit' => 0,
            'status_kuis' => 'Tersedia',
        ]);

        $this->dungeonSoal = Soal::create([
            'kode_kuis' => $this->dungeonQuiz->kode_kuis,
            'kode_jenis_soal' => MasterReferensi::SOAL_PG,
            'teks_pertanyaan' => 'Berapa 5 x 5 di Dungeon?',
            'jawaban_benar' => '25',
            'tingkat_soal' => 'mudah',
            'status_aktif' => true,
            'poin_soal' => 10,
            'durasi_detik' => 20,
        ]);

        PilihanSoal::create([
            'kode_soal' => $this->dungeonSoal->kode_soal,
            'label_pilihan' => 'A',
            'teks_pilihan' => '25',
            'status_benar' => true,
        ]);

        PilihanSoal::create([
            'kode_soal' => $this->dungeonSoal->kode_soal,
            'label_pilihan' => 'B',
            'teks_pilihan' => '20',
            'status_benar' => false,
        ]);
    }

    public function test_katalog_quiz_web_tidak_menampilkan_kuis_dungeon(): void
    {
        $response = $this->actingAs($this->siswa)->get(route('siswa.quiz'));

        $response->assertStatus(200);
        $response->assertSee('Kuis Biasa Matematika SD');
        $response->assertDontSee('Dungeon Matematika SD');
    }

    public function test_siswa_tidak_bisa_mengakses_detail_kuis_dungeon(): void
    {
        $response = $this->actingAs($this->siswa)->get(route('siswa.quiz.detail', $this->dungeonQuiz->kode_kuis));

        $response->assertStatus(404);
    }

    public function test_siswa_tidak_bisa_memulai_kuis_dungeon_lewat_jalur_biasa(): void
    {
        $response = $this->actingAs($this->siswa)->post(route('siswa.quiz.mulai', $this->dungeonQuiz->kode_kuis));

        $response->assertStatus(404);
    }

    public function test_siswa_tidak_bisa_mengerjakan_kuis_dungeon_lewat_jalur_biasa(): void
    {
        $response = $this->actingAs($this->siswa)->get(route('siswa.quiz.kerjakan', $this->dungeonQuiz->kode_kuis));

        $response->assertStatus(404);
    }

    public function test_api_quizzes_tidak_memuat_kuis_dungeon(): void
    {
        $response = $this->actingAs($this->siswa, 'sanctum')->getJson('/api/quizzes');

        $response->assertStatus(200);
        $response->assertJsonMissing(['judul_kuis' => 'Dungeon Matematika SD']);
        $response->assertJsonFragment(['judul_kuis' => 'Kuis Biasa Matematika SD']);
    }

    public function test_api_show_kuis_dungeon_mengembalikan_404_untuk_siswa(): void
    {
        $response = $this->actingAs($this->siswa, 'sanctum')->getJson('/api/quizzes/' . $this->dungeonQuiz->kode_kuis);

        $response->assertStatus(404);
    }

    public function test_api_question_bank_tidak_membocorkan_soal_dungeon(): void
    {
        $response = $this->actingAs($this->guru, 'sanctum')->getJson('/api/quizzes/questions/bank');

        $response->assertStatus(200);
        $response->assertJsonMissing(['teks_pertanyaan' => 'Berapa 5 x 5 di Dungeon?']);
    }

    public function test_api_verify_token_menolak_kuis_dungeon(): void
    {
        $response = $this->actingAs($this->siswa, 'sanctum')->postJson('/api/quizzes/' . $this->dungeonQuiz->kode_kuis . '/verify-token', [
            'token' => 'ABCDEF',
        ]);

        $response->assertStatus(404);
    }

    public function test_api_submit_quiz_menolak_kuis_dungeon(): void
    {
        $response = $this->actingAs($this->siswa, 'sanctum')->postJson('/api/quizzes/' . $this->dungeonQuiz->kode_kuis . '/submit', [
            'answers' => [],
        ]);

        $response->assertStatus(404);
    }

    public function test_modul_menolak_dikaitkan_dengan_kuis_dungeon(): void
    {
        // Web store attempt
        $responseWeb = $this->actingAs($this->guru)->post(route('admin.modul.store'), [
            'judul_modul' => 'Modul Uji Dungeon',
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => 'KLS-01',
            'kode_kuis' => $this->dungeonQuiz->kode_kuis,
            'file_link' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        ]);

        $responseWeb->assertSessionHasErrors(['kode_kuis']);

        // API store attempt
        $responseApi = $this->actingAs($this->guru, 'sanctum')->postJson('/api/modules', [
            'judul_modul' => 'Modul API Uji Dungeon',
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => 'KLS-01',
            'kode_kuis' => $this->dungeonQuiz->kode_kuis,
            'file_link' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        ]);

        $responseApi->assertStatus(422);
    }

    public function test_api_show_tidak_membocorkan_kunci_jawaban_kepada_siswa(): void
    {
        // Siswa memanggil API show kuis biasa
        $responseSiswa = $this->actingAs($this->siswa, 'sanctum')->getJson('/api/quizzes/' . $this->regularQuiz->kode_kuis);

        $responseSiswa->assertStatus(200);
        $dataSiswa = $responseSiswa->json('data.soal.0');

        $this->assertNull($dataSiswa['jawaban_benar'], 'Jawaban benar harus null untuk siswa');
        foreach ($dataSiswa['pilihan'] as $pilihan) {
            $this->assertFalse($pilihan['status_benar'], 'status_benar harus false untuk siswa');
        }

        // Guru memanggil API show kuis biasa
        $responseGuru = $this->actingAs($this->guru, 'sanctum')->getJson('/api/quizzes/' . $this->regularQuiz->kode_kuis);

        $responseGuru->assertStatus(200);
        $dataGuru = $responseGuru->json('data.soal.0');

        $this->assertEquals('2', $dataGuru['jawaban_benar'], 'Guru harus tetap dapat melihat jawaban benar');
        $correctChoice = collect($dataGuru['pilihan'])->firstWhere('label_pilihan', 'A');
        $this->assertTrue($correctChoice['status_benar'], 'Guru harus tetap dapat melihat kunci jawaban di pilihan');
    }
}
