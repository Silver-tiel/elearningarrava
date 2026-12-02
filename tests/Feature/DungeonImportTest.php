<?php

namespace Tests\Feature;

use App\Models\Mapel;
use App\Models\MasterReferensi;
use App\Models\PilihanSoal;
use App\Models\Quiz;
use App\Models\Soal;
use App\Models\User;
use Database\Seeders\MapelSeeder;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DungeonImportTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $guru;
    protected User $siswa;
    protected Mapel $mapelMatematika;
    protected Quiz $regularQuiz;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterDataSeeder::class);
        $this->seed(MapelSeeder::class);

        $this->mapelMatematika = Mapel::findOrFail('MTK');

        $this->admin = User::create([
            'nama_pengguna' => 'Admin Import',
            'email' => 'admin-import@example.com',
            'nisn' => 'ADM991',
            'password' => Hash::make('password'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_ADMIN,
            'status_akun' => 'Aktif',
        ]);

        $this->guru = User::create([
            'nama_pengguna' => 'Guru Import',
            'email' => 'guru-import@example.com',
            'nisn' => 'GRU991',
            'password' => Hash::make('password'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_GURU,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'status_akun' => 'Aktif',
        ]);

        $this->siswa = User::create([
            'nama_pengguna' => 'Siswa Test',
            'email' => 'siswa-import@example.com',
            'nisn' => 'SIS991',
            'password' => Hash::make('password'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'status_akun' => 'Aktif',
        ]);

        // Buat Kuis Biasa dengan 2 soal (1 PG, 1 Benar/Salah)
        $this->regularQuiz = Quiz::create([
            'judul_kuis' => 'Kuis Harian Operasi Hitung SD',
            'deskripsi_kuis' => 'Latihan penjumlahan',
            'kode_tipe_kuis' => MasterReferensi::KUIS_HARIAN,
            'kode_tingkat_kuis' => MasterReferensi::TINGKAT_SEDANG,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_mapel' => $this->mapelMatematika->kode_mapel,
            'id_pembuat' => $this->guru->id_pengguna,
            'durasi_total_menit' => 20,
            'status_kuis' => 'Tersedia',
        ]);

        $soal1 = Soal::create([
            'kode_kuis' => $this->regularQuiz->kode_kuis,
            'kode_jenis_soal' => MasterReferensi::SOAL_PG,
            'teks_pertanyaan' => 'Berapa 12 + 15?',
            'jawaban_benar' => '27',
            'poin_soal' => 10,
            'durasi_detik' => 20,
        ]);
        PilihanSoal::create(['kode_soal' => $soal1->kode_soal, 'label_pilihan' => 'A', 'teks_pilihan' => '25', 'status_benar' => false]);
        PilihanSoal::create(['kode_soal' => $soal1->kode_soal, 'label_pilihan' => 'B', 'teks_pilihan' => '27', 'status_benar' => true]);

        $soal2 = Soal::create([
            'kode_kuis' => $this->regularQuiz->kode_kuis,
            'kode_jenis_soal' => MasterReferensi::SOAL_BS, // Benar/Salah
            'teks_pertanyaan' => '20 adalah bilangan genap.',
            'jawaban_benar' => 'Benar',
            'poin_soal' => 10,
            'durasi_detik' => 15,
        ]);
        PilihanSoal::create(['kode_soal' => $soal2->kode_soal, 'label_pilihan' => 'A', 'teks_pilihan' => 'Benar', 'status_benar' => true]);
        PilihanSoal::create(['kode_soal' => $soal2->kode_soal, 'label_pilihan' => 'B', 'teks_pilihan' => 'Salah', 'status_benar' => false]);
    }

    public function test_guru_can_import_questions_from_regular_quiz_into_dungeon(): void
    {
        $this->actingAs($this->guru);

        $response = $this->post(route('dungeon.impor', $this->mapelMatematika->kode_mapel), [
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_kuis_asal' => $this->regularQuiz->kode_kuis,
            'tingkat_soal' => 'otomatis',
        ]);

        $response->assertRedirect(route('dungeon.index', ['jenjang' => MasterReferensi::JENJANG_SD]));
        $response->assertSessionHas('success');

        // Pastikan kuis dungeon Matematika SD terisi 2 soal
        $dungeonQuiz = Quiz::where('kode_mapel', $this->mapelMatematika->kode_mapel)
            ->where('kode_jenjang', MasterReferensi::JENJANG_SD)
            ->where('kode_tipe_kuis', MasterReferensi::KUIS_DUNGEON)
            ->first();

        $this->assertNotNull($dungeonQuiz);
        $this->assertEquals(2, $dungeonQuiz->soal()->count());

        // Soal PG otomatis mendapat tingkat 'sedang' (mengikuti tingkat kuis asal)
        $soalPg = $dungeonQuiz->soal()->where('kode_jenis_soal', MasterReferensi::SOAL_PG)->first();
        $this->assertEquals('sedang', $soalPg->tingkat_soal);
        $this->assertEquals($this->guru->id_pengguna, $soalPg->id_penulis);
        $this->assertTrue((bool) $soalPg->status_aktif);

        // Soal Benar/Salah otomatis dipaksa menjadi tingkat 'mudah' sesuai aturan Dungeon
        $soalBs = $dungeonQuiz->soal()->where('kode_jenis_soal', MasterReferensi::SOAL_BS)->first();
        $this->assertEquals('mudah', $soalBs->tingkat_soal);
    }

    public function test_siswa_cannot_import_questions_to_dungeon(): void
    {
        $this->actingAs($this->siswa);

        $response = $this->post(route('dungeon.impor', $this->mapelMatematika->kode_mapel), [
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_kuis_asal' => $this->regularQuiz->kode_kuis,
            'tingkat_soal' => 'mudah',
        ]);

        $response->assertStatus(403);
    }
}
