<?php

namespace Tests\Feature;

use App\Models\Mapel;
use App\Models\MasterReferensi;
use App\Models\Modul;
use App\Models\Quiz;
use App\Models\Soal;
use App\Models\TingkatKelas;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\TingkatKelasSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminStudentStyleFilterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterDataSeeder::class);
        $this->seed(TingkatKelasSeeder::class);
    }

    private function createAdmin(): User
    {
        return User::create([
            'nama_pengguna' => 'Admin Filter',
            'email' => 'admin.filter@arrava.test',
            'password' => Hash::make('password'),
            'kode_identitas_lain' => 'ADM-FILT-001',
            'kode_tipe_pengguna' => MasterReferensi::PERAN_ADMIN,
            'status_akun' => 'Aktif',
        ]);
    }

    public function test_halaman_modul_admin_menampilkan_filter_gaya_siswa_dan_mendukung_filter_mapel(): void
    {
        $admin = $this->createAdmin();

        $mapel = Mapel::firstOrFail();

        Modul::create([
            'judul_modul' => 'Modul Pecahan Terbit',
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_mapel' => $mapel->kode_mapel,
            'status_modul' => 'Tersedia',
        ]);

        Modul::create([
            'judul_modul' => 'Modul Aljabar Draft',
            'kode_tipe_modul' => MasterReferensi::MODUL_PDF,
            'kode_jenjang' => MasterReferensi::JENJANG_SMP,
            'status_modul' => 'Draf',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.modul'));

        $response->assertOk();
        $response->assertSee('bg-[#007FBE]', false);
        $response->assertSee('border-[#DCEFFF]', false);
        $response->assertSee('Modul Pecahan Terbit');
        $response->assertSee('Modul Aljabar Draft');
        $response->assertSee('Semua Mapel');
        $response->assertSee($mapel->nama_mapel);

        $filteredByMapel = $this->actingAs($admin)->get(route('admin.modul', [
            'mapel' => $mapel->kode_mapel,
        ]));

        $filteredByMapel->assertOk();
        $filteredByMapel->assertSee('Modul Pecahan Terbit');
        $filteredByMapel->assertDontSee('Modul Aljabar Draft');
    }

    public function test_halaman_guru_admin_menampilkan_filter_gaya_siswa_dan_atribut_kontak(): void
    {
        $admin = $this->createAdmin();

        User::create([
            'nama_pengguna' => 'Guru Aktif Uji',
            'email' => 'guru.aktif@arrava.test',
            'password' => Hash::make('password'),
            'nik' => '3201000000000001',
            'nomor_hp' => '081234567890',
            'kode_tipe_pengguna' => MasterReferensi::PERAN_GURU,
            'status_akun' => 'Aktif',
        ]);

        User::create([
            'nama_pengguna' => 'Guru Tanpa Telepon Uji',
            'email' => 'guru.notelepon@arrava.test',
            'password' => Hash::make('password'),
            'nik' => '3201000000000002',
            'nomor_hp' => null,
            'kode_tipe_pengguna' => MasterReferensi::PERAN_GURU,
            'status_akun' => 'Aktif',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.guru'));

        $response->assertOk();
        $response->assertSee('Guru Aktif Uji');
        $response->assertSee('Guru Tanpa Telepon Uji');
        $response->assertSee('Ada Telepon');
        $response->assertSee('data-has-telepon="1"', false);
    }

    public function test_halaman_daftar_siswa_menampilkan_choice_chip_dan_mendukung_filter_umum_serta_nisn(): void
    {
        $admin = $this->createAdmin();
        $kelasSd = TingkatKelas::where('kode_jenjang', MasterReferensi::JENJANG_SD)->firstOrFail();

        User::create([
            'nama_pengguna' => 'Siswa SD Uji',
            'email' => 'siswa.sd@arrava.test',
            'password' => Hash::make('password'),
            'nisn' => '10000001',
            'kode_tingkat_kelas' => $kelasSd->kode_tingkat_kelas,
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'status_akun' => 'Aktif',
        ]);

        User::create([
            'nama_pengguna' => 'Siswa Umum Nonaktif',
            'email' => 'siswa.umum@arrava.test',
            'password' => Hash::make('password'),
            'nisn' => '99008877',
            'kode_tingkat_kelas' => null,
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => null,
            'status_akun' => 'Nonaktif',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.daftar_siswa'));
        $response->assertOk();
        $response->assertSee('Semua Jenjang');
        $response->assertSee('Semua Status');
        $response->assertSee('Umum');
        $response->assertSee('Siswa SD Uji');
        $response->assertSee('Siswa Umum Nonaktif');

        $umumOnly = $this->actingAs($admin)->get(route('admin.daftar_siswa', [
            'kelas' => 'Umum',
            'status' => 'Nonaktif',
        ]));
        $umumOnly->assertOk();
        $umumOnly->assertSee('Siswa Umum Nonaktif');
        $umumOnly->assertDontSee('Siswa SD Uji');

        $byNisn = $this->actingAs($admin)->get(route('admin.daftar_siswa', [
            'search' => '99008877',
        ]));
        $byNisn->assertOk();
        $byNisn->assertSee('Siswa Umum Nonaktif');
        $byNisn->assertDontSee('Siswa SD Uji');
    }

    public function test_halaman_quiz_admin_menampilkan_choice_chip_dan_mendukung_filter_mode_serta_jenjang(): void
    {
        $admin = $this->createAdmin();

        Quiz::create([
            'kode_kuis' => 'QZ-WG01',
            'judul_kuis' => 'Kuis Wayground SD',
            'kode_tipe_kuis' => MasterReferensi::KUIS_HARIAN,
            'kode_tingkat_kuis' => MasterReferensi::TINGKAT_MUDAH,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'mode_pengerjaan' => 'wayground',
            'status_kuis' => 'Tersedia',
        ]);

        Quiz::create([
            'kode_kuis' => 'QZ-KL01',
            'judul_kuis' => 'Kuis Klasik SMP',
            'kode_tipe_kuis' => MasterReferensi::KUIS_HARIAN,
            'kode_tingkat_kuis' => MasterReferensi::TINGKAT_SEDANG,
            'kode_jenjang' => MasterReferensi::JENJANG_SMP,
            'mode_pengerjaan' => 'biasa',
            'durasi_total_menit' => 15,
            'status_kuis' => 'Tersedia',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.quiz'));
        $response->assertOk();
        $response->assertSee('Wayground');
        $response->assertSee('Klasik');
        $response->assertSee('Semua Tingkat');
        $response->assertSee('Semua Mapel');
        $response->assertSee('Matematika');
        $response->assertSee('Kuis Wayground SD');
        $response->assertSee('Kuis Klasik SMP');

        $filteredModeAndJenjang = $this->actingAs($admin)->get(route('admin.quiz', [
            'mode' => 'biasa',
            'jenjang' => MasterReferensi::JENJANG_SMP,
        ]));
        $filteredModeAndJenjang->assertOk();
        $filteredModeAndJenjang->assertSee('Kuis Klasik SMP');
        $filteredModeAndJenjang->assertDontSee('Kuis Wayground SD');
    }

    public function test_halaman_bank_soal_menampilkan_filter_gaya_siswa_dan_semua_tipe_soal(): void
    {
        $admin = $this->createAdmin();

        $quiz = Quiz::create([
            'kode_kuis' => 'QZ-SOAL1',
            'judul_kuis' => 'Kuis Bank Soal',
            'kode_tipe_kuis' => MasterReferensi::KUIS_HARIAN,
            'kode_tingkat_kuis' => MasterReferensi::TINGKAT_MUDAH,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'mode_pengerjaan' => 'wayground',
            'status_kuis' => 'Tersedia',
        ]);

        Soal::create([
            'kode_soal' => 'SL-001',
            'kode_kuis' => $quiz->kode_kuis,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_jenis_soal' => MasterReferensi::SOAL_PG,
            'teks_pertanyaan' => 'Pertanyaan Pilihan Ganda Uji',
            'jawaban_benar' => 'A',
        ]);

        Soal::create([
            'kode_soal' => 'SL-002',
            'kode_kuis' => $quiz->kode_kuis,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_jenis_soal' => MasterReferensi::SOAL_BS,
            'teks_pertanyaan' => 'Pertanyaan Benar Salah Uji',
            'jawaban_benar' => 'Benar',
        ]);

        Soal::create([
            'kode_soal' => 'SL-003',
            'kode_kuis' => $quiz->kode_kuis,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_jenis_soal' => MasterReferensi::SOAL_ESAI,
            'teks_pertanyaan' => 'Pertanyaan Isian Bergambar Uji',
            'jawaban_benar' => 'Jakarta',
            'foto_soal' => 'soal/contoh.png',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.soal'));

        $response->assertOk();
        $response->assertSee('Pilihan Ganda');
        $response->assertSee('Benar/Salah');
        $response->assertSee('Isian');
        $response->assertSee('Bergambar');
        $response->assertSee('Pertanyaan Pilihan Ganda Uji');
        $response->assertSee('Pertanyaan Benar Salah Uji');
        $response->assertSee('Pertanyaan Isian Bergambar Uji');
        $response->assertSee('data-type="pilihan_ganda"', false);
        $response->assertSee('data-type="benar_salah"', false);
        $response->assertSee('data-type="isian"', false);
        $response->assertSee('data-has-image="1"', false);
    }
}

