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

class DungeonQuestionFormAndValidationTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $guru1;
    protected User $guru2;
    protected Quiz $dungeonQuiz;
    protected Quiz $ujianQuiz;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterDataSeeder::class);

        $mapel = Mapel::first() ?? Mapel::create(['kode_mapel' => 'MTK', 'nama_mapel' => 'Matematika', 'kode_jenjang' => MasterReferensi::JENJANG_SD]);

        $this->admin = User::create([
            'nama_pengguna' => 'Admin Sistem',
            'email' => 'admin-q@example.com',
            'nisn' => 'ADM001',
            'password' => Hash::make('password'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_ADMIN,
            'status_akun' => 'Aktif',
        ]);

        $this->guru1 = User::create([
            'nama_pengguna' => 'Guru Penulis Satu',
            'email' => 'guru1-q@example.com',
            'nisn' => 'GRU001',
            'password' => Hash::make('password'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_GURU,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'status_akun' => 'Aktif',
        ]);

        $this->guru2 = User::create([
            'nama_pengguna' => 'Guru Penulis Dua',
            'email' => 'guru2-q@example.com',
            'nisn' => 'GRU002',
            'password' => Hash::make('password'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_GURU,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'status_akun' => 'Aktif',
        ]);

        // Kuis Dungeon SD Matematika (pembuat adalah admin)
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

        // Kuis Ulangan SD Matematika
        $this->ujianQuiz = Quiz::create([
            'judul_kuis' => 'Ulangan Harian Matematika SD',
            'deskripsi_kuis' => 'Kuis ulangan harian',
            'kode_tipe_kuis' => MasterReferensi::KUIS_ULANGAN,
            'kode_tingkat_kuis' => MasterReferensi::TINGKAT_MUDAH,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_mapel' => $mapel->kode_mapel,
            'id_pembuat' => $this->guru1->id_pengguna,
            'durasi_total_menit' => 30,
            'status_kuis' => 'Tersedia',
        ]);

        // Buat satu soal di kuis ulangan
        Soal::create([
            'kode_kuis' => $this->ujianQuiz->kode_kuis,
            'kode_jenis_soal' => MasterReferensi::SOAL_PG,
            'teks_pertanyaan' => 'Berapa luas persegi dengan sisi 4 cm?',
            'jawaban_benar' => 'A',
            'poin_soal' => 10,
            'durasi_detik' => 20,
        ]);
    }

    public function test_tingkat_soal_wajib_diisi_saat_kuis_bertipe_dungeon(): void
    {
        $response = $this->actingAs($this->guru1)->post(route('soal.store'), [
            'kode_kuis' => $this->dungeonQuiz->kode_kuis,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_jenis_soal' => MasterReferensi::SOAL_PG,
            'teks_pertanyaan' => 'Berapakah 2 + 2?',
            'correct_choice' => 'A',
            'pilihan' => [
                ['label' => 'A', 'teks_pilihan' => '4'],
                ['label' => 'B', 'teks_pilihan' => '5'],
            ],
            // tingkat_soal sengaja dikosongkan
        ]);

        $response->assertSessionHasErrors(['tingkat_soal']);
    }

    public function test_soal_benar_salah_pada_dungeon_hanya_boleh_tingkat_mudah(): void
    {
        // 1. Coba buat Benar/Salah di tingkat Sedang -> harus ditolak
        $responseSedang = $this->actingAs($this->guru1)->post(route('soal.store'), [
            'kode_kuis' => $this->dungeonQuiz->kode_kuis,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_jenis_soal' => MasterReferensi::SOAL_BS, // Benar/Salah
            'tingkat_soal' => 'sedang',
            'teks_pertanyaan' => 'Apakah 10 adalah bilangan genap?',
            'correct_choice' => 'A',
        ]);

        $responseSedang->assertSessionHasErrors(['kode_jenis_soal']);

        // 2. Coba buat Benar/Salah di tingkat Mudah -> harus berhasil
        $responseMudah = $this->actingAs($this->guru1)->post(route('soal.store'), [
            'kode_kuis' => $this->dungeonQuiz->kode_kuis,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_jenis_soal' => MasterReferensi::SOAL_BS, // Benar/Salah
            'tingkat_soal' => 'mudah',
            'teks_pertanyaan' => 'Apakah 10 adalah bilangan genap?',
            'correct_choice' => 'A',
        ]);

        $responseMudah->assertRedirect(route('admin.soal'));
        $this->assertDatabaseHas('soal', [
            'kode_kuis' => $this->dungeonQuiz->kode_kuis,
            'teks_pertanyaan' => 'Apakah 10 adalah bilangan genap?',
            'tingkat_soal' => 'mudah',
            'id_penulis' => $this->guru1->id_pengguna,
            'status_aktif' => true,
        ]);
    }

    public function test_penulis_dan_status_aktif_terisi_otomatis(): void
    {
        $response = $this->actingAs($this->guru1)->post(route('soal.store'), [
            'kode_kuis' => $this->dungeonQuiz->kode_kuis,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_jenis_soal' => MasterReferensi::SOAL_PG,
            'tingkat_soal' => 'sulit',
            'teks_pertanyaan' => 'Hitunglah akar kuadrat dari 144!',
            'correct_choice' => 'A',
            'pilihan' => [
                ['label' => 'A', 'teks_pilihan' => '12', 'tetap_di_bawah' => 0],
                ['label' => 'B', 'teks_pilihan' => '14', 'tetap_di_bawah' => 0],
                ['label' => 'C', 'teks_pilihan' => 'Semua jawaban salah', 'tetap_di_bawah' => 1],
            ],
        ]);

        $response->assertRedirect(route('admin.soal'));

        $soal = Soal::where('teks_pertanyaan', 'Hitunglah akar kuadrat dari 144!')->firstOrFail();
        $this->assertEquals($this->guru1->id_pengguna, $soal->id_penulis);
        $this->assertTrue((bool) $soal->status_aktif);
        $this->assertEquals('sulit', $soal->tingkat_soal);

        // Verifikasi pilihan_soal.tetap_di_bawah
        $pilihanC = PilihanSoal::where('kode_soal', $soal->kode_soal)->where('label_pilihan', 'C')->firstOrFail();
        $this->assertTrue((bool) $pilihanC->tetap_di_bawah);
    }

    public function test_anti_duplikasi_dalam_satu_kuis_dungeon_tetap_menolak_soal_sama(): void
    {
        // Masukkan soal pertama
        Soal::create([
            'kode_kuis' => $this->dungeonQuiz->kode_kuis,
            'kode_jenis_soal' => MasterReferensi::SOAL_PG,
            'tingkat_soal' => 'mudah',
            'teks_pertanyaan' => 'Berapakah 7 x 8?',
            'jawaban_benar' => 'A',
            'poin_soal' => 10,
        ]);

        // Coba masukkan soal dengan pertanyaan yang sama persis di kuis Dungeon yang sama
        $response = $this->actingAs($this->guru1)->post(route('soal.store'), [
            'kode_kuis' => $this->dungeonQuiz->kode_kuis,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_jenis_soal' => MasterReferensi::SOAL_PG,
            'tingkat_soal' => 'sedang',
            'teks_pertanyaan' => 'Berapakah 7 x 8?',
            'correct_choice' => 'A',
            'pilihan' => [
                ['label' => 'A', 'teks_pilihan' => '56'],
                ['label' => 'B', 'teks_pilihan' => '54'],
            ],
        ]);

        $response->assertSessionHasErrors(['teks_pertanyaan']);
    }

    public function test_duplikasi_antar_kuis_untuk_dungeon_hanya_memberi_peringatan_dan_tidak_menolak(): void
    {
        // Soal 'Berapa luas persegi dengan sisi 4 cm?' sudah ada di kuis Ulangan Harian
        // Saat dimasukkan ke kuis Dungeon, sistem TIDAK boleh menolak, tetapi memberi peringatan
        $response = $this->actingAs($this->guru1)->post(route('soal.store'), [
            'kode_kuis' => $this->dungeonQuiz->kode_kuis,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_jenis_soal' => MasterReferensi::SOAL_PG,
            'tingkat_soal' => 'mudah',
            'teks_pertanyaan' => 'Berapa luas persegi dengan sisi 4 cm?',
            'correct_choice' => 'A',
            'pilihan' => [
                ['label' => 'A', 'teks_pilihan' => '16 cm2'],
                ['label' => 'B', 'teks_pilihan' => '8 cm2'],
            ],
        ]);

        $response->assertRedirect(route('admin.soal'));
        $response->assertSessionHas('warning_dungeon');

        $this->assertDatabaseHas('soal', [
            'kode_kuis' => $this->dungeonQuiz->kode_kuis,
            'teks_pertanyaan' => 'Berapa luas persegi dengan sisi 4 cm?',
            'tingkat_soal' => 'mudah',
        ]);
    }

    public function test_dungeon_quiz_boleh_disimpan_tanpa_soal(): void
    {
        // Admin membuat kuis dungeon baru tanpa soal sama sekali
        $response = $this->actingAs($this->admin)->post(route('admin.quiz.store'), [
            'judul_kuis' => 'Dungeon Baru Tanpa Soal',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => 'KLS-01',
            'kode_tipe_kuis' => MasterReferensi::KUIS_DUNGEON,
            'mode_pengerjaan' => 'wayground',
            'soal' => [],
        ]);

        $response->assertRedirect(route('admin.quiz'));
        $this->assertDatabaseHas('kuis', [
            'judul_kuis' => 'Dungeon Baru Tanpa Soal',
        ]);
    }

    public function test_hak_akses_guru_hanya_dapat_mengedit_dan_menghapus_soal_buatannya_sendiri_di_dungeon(): void
    {
        // Guru 1 membuat soal di dungeon
        $soalGuru1 = Soal::create([
            'kode_kuis' => $this->dungeonQuiz->kode_kuis,
            'kode_jenis_soal' => MasterReferensi::SOAL_PG,
            'tingkat_soal' => 'sedang',
            'id_penulis' => $this->guru1->id_pengguna,
            'teks_pertanyaan' => 'Pertanyaan milik Guru 1',
            'jawaban_benar' => 'A',
            'poin_soal' => 20,
        ]);

        PilihanSoal::create([
            'kode_soal' => $soalGuru1->kode_soal,
            'label_pilihan' => 'A',
            'teks_pilihan' => 'Jawaban Benar',
            'status_benar' => true,
        ]);
        PilihanSoal::create([
            'kode_soal' => $soalGuru1->kode_soal,
            'label_pilihan' => 'B',
            'teks_pilihan' => 'Jawaban Salah',
            'status_benar' => false,
        ]);

        // Guru 1 dapat mengedit soal miliknya
        $responseEditGuru1 = $this->actingAs($this->guru1)->get(route('soal.edit', $soalGuru1->kode_soal));
        $responseEditGuru1->assertStatus(200);

        // Guru 2 TIDAK BISA mengedit soal milik Guru 1 (HTTP 403)
        $responseEditGuru2 = $this->actingAs($this->guru2)->get(route('soal.edit', $soalGuru1->kode_soal));
        $responseEditGuru2->assertStatus(403);

        // Guru 2 TIDAK BISA mengupdate soal milik Guru 1
        $responseUpdateGuru2 = $this->actingAs($this->guru2)->put(route('soal.update', $soalGuru1->kode_soal), [
            'kode_kuis' => $this->dungeonQuiz->kode_kuis,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_jenis_soal' => MasterReferensi::SOAL_PG,
            'tingkat_soal' => 'sedang',
            'teks_pertanyaan' => 'Pertanyaan yang diubah oleh Guru 2',
            'correct_choice' => 'A',
            'pilihan' => [
                ['label' => 'A', 'teks_pilihan' => '1'],
                ['label' => 'B', 'teks_pilihan' => '2'],
            ],
        ]);
        $responseUpdateGuru2->assertStatus(403);

        // Admin DAPAT mengupdate soal siapapun di Dungeon
        $responseUpdateAdmin = $this->actingAs($this->admin)->put(route('soal.update', $soalGuru1->kode_soal), [
            'kode_kuis' => $this->dungeonQuiz->kode_kuis,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_jenis_soal' => MasterReferensi::SOAL_PG,
            'tingkat_soal' => 'sedang',
            'teks_pertanyaan' => 'Pertanyaan yang diupdate Admin',
            'correct_choice' => 'A',
            'pilihan' => [
                ['label' => 'A', 'teks_pilihan' => '1'],
                ['label' => 'B', 'teks_pilihan' => '2'],
            ],
        ]);
        $responseUpdateAdmin->assertRedirect(route('admin.soal'));
        $this->assertDatabaseHas('soal', [
            'kode_soal' => $soalGuru1->kode_soal,
            'teks_pertanyaan' => 'Pertanyaan yang diupdate Admin',
        ]);

        // Guru 2 TIDAK BISA menghapus soal milik Guru 1
        $responseHapusGuru2 = $this->actingAs($this->guru2)->delete(route('soal.destroy', $soalGuru1->kode_soal));
        $responseHapusGuru2->assertStatus(403);

        // Guru 1 BISA menghapus soal miliknya sendiri
        $responseHapusGuru1 = $this->actingAs($this->guru1)->delete(route('soal.destroy', $soalGuru1->kode_soal));
        $responseHapusGuru1->assertRedirect(route('admin.soal'));
        $this->assertDatabaseMissing('soal', [
            'kode_soal' => $soalGuru1->kode_soal,
        ]);
    }
}
