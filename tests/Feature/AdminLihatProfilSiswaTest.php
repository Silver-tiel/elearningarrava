<?php

namespace Tests\Feature;

use App\Models\Achievement;
use App\Models\HasilQuizModul;
use App\Models\MasterReferensi;
use App\Models\OrangtuaSiswa;
use App\Models\Quiz;
use App\Models\TingkatKelas;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\TingkatKelasSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminLihatProfilSiswaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware();
        $this->seed(MasterDataSeeder::class);
        $this->seed(TingkatKelasSeeder::class);

        Achievement::create([
            'nama_penghargaan' => 'Pemula Teladan',
            'minimal_poin_penghargaan' => 50,
            'status_aktif' => true,
        ]);
        Achievement::create([
            'nama_penghargaan' => 'Master Pengetahuan',
            'minimal_poin_penghargaan' => 200,
            'status_aktif' => true,
        ]);
    }

    public function test_admin_can_view_student_profile_page(): void
    {
        $admin = User::create([
            'nama_pengguna' => 'Super Admin',
            'email' => 'admin@arrava.id',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_ADMIN,
        ]);

        $kelasSma = TingkatKelas::where('kode_jenjang', MasterReferensi::JENJANG_SMA)
            ->where('urutan_tingkat', 10)
            ->firstOrFail();
        $siswa = User::create([
            'nama_pengguna' => 'Budi Sanjaya',
            'nama_akun' => 'budisanjaya',
            'email' => 'budi@example.com',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_tingkat_kelas' => $kelasSma->kode_tingkat_kelas,
            'nisn' => '0089281721',
            'nomor_hp' => '08123456789',
            'asal_sekolah' => 'SMAN 1 Futuristik',
            'status_akun' => 'Aktif',
        ]);

        $quiz = Quiz::create([
            'judul_kuis' => 'Kuis Fisika Kuantum',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'status_kuis' => 'Tersedia',
        ]);

        HasilQuizModul::create([
            'id_pengguna' => $siswa->id_pengguna,
            'kode_kuis' => $quiz->kode_kuis,
            'total_poin' => 100,
            'poin_didapat' => 90,
            'poin_profil_diberikan' => 150,
            'status_lulus' => true,
            'waktu_pengerjaan' => now()->subDay(),
        ]);

        $this->actingAs($admin);

        $response = $this->get(route('admin.siswa.profil', $siswa->id_pengguna));

        $response->assertOk();
        $response->assertSee('Budi Sanjaya');
        $response->assertSee('budisanjaya');
        $response->assertSee('0089281721');
        $response->assertSee('SMAN 1 Futuristik');
        $response->assertSee('Kelas 10');
        $response->assertSee('Kuis Fisika Kuantum');
        $response->assertSee('90%');
        $response->assertSee('LULUS');
        $response->assertSee('Grafik Tren Nilai dan Evaluasi Kuis');
        $response->assertSee('Rasio Hasil Kuis');
        $response->assertSee('quizTrendChart');
        $response->assertSee('performanceDonutChart');
    }

    public function test_admin_profile_view_returns_404_for_non_student(): void
    {
        $admin = User::create([
            'nama_pengguna' => 'Admin Utama',
            'email' => 'admin-check@arrava.id',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_ADMIN,
        ]);

        $guru = User::create([
            'nama_pengguna' => 'Guru Fisika',
            'email' => 'guru@example.com',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_GURU,
        ]);

        $this->actingAs($admin);

        $response = $this->get(route('admin.siswa.profil', $guru->id_pengguna));
        $response->assertNotFound();
    }

    public function test_data_siswa_list_shows_action_link_to_student_profile(): void
    {
        $admin = User::create([
            'nama_pengguna' => 'Admin Data',
            'email' => 'admin-list@arrava.id',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_ADMIN,
        ]);

        $kelasSmp = TingkatKelas::where('kode_jenjang', MasterReferensi::JENJANG_SMP)
            ->where('urutan_tingkat', 7)
            ->firstOrFail();
        $siswa = User::create([
            'nama_pengguna' => 'Siti Aisyah',
            'email' => 'siti@example.com',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SMP,
            'kode_tingkat_kelas' => $kelasSmp->kode_tingkat_kelas,
        ]);

        $this->actingAs($admin);

        $response = $this->get(route('admin.daftar_siswa'));

        $response->assertOk();
        $response->assertSee('Siti Aisyah');
        $response->assertSee('Kelas 7');
        $response->assertSee(route('admin.siswa.profil', $siswa->id_pengguna));
        $response->assertSee('Profil');
    }

    public function test_student_list_shows_twelve_cards_per_page(): void
    {
        $admin = User::create([
            'nama_pengguna' => 'Admin Pagination',
            'email' => 'admin-pagination@arrava.id',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_ADMIN,
        ]);

        foreach (range(1, 13) as $index) {
            User::create([
                'nama_pengguna' => "Siswa Pagination {$index}",
                'email' => "siswa-pagination-{$index}@example.com",
                'password' => bcrypt('password123'),
                'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            ]);
        }

        $this->actingAs($admin);

        $firstPage = $this->get(route('admin.daftar_siswa'));
        $firstPage->assertOk();
        $this->assertSame(12, substr_count($firstPage->getContent(), 'class="siswa-card"'));
        $firstPage->assertSee('Menampilkan 1-12 dari 13 siswa');

        $secondPage = $this->get(route('admin.daftar_siswa', ['page' => 2]));
        $secondPage->assertOk();
        $this->assertSame(1, substr_count($secondPage->getContent(), 'class="siswa-card"'));
        $secondPage->assertSee('Menampilkan 13-13 dari 13 siswa');
    }

    public function test_student_info_panel_shows_linked_parent_name(): void
    {
        $admin = User::create([
            'nama_pengguna' => 'Admin Data',
            'email' => 'admin-parent-list@arrava.id',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_ADMIN,
        ]);
        $parent = User::create([
            'nama_pengguna' => 'Orang Tua Siswa',
            'email' => 'parent-list@example.com',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_ORTU,
        ]);
        $student = User::create([
            'nama_pengguna' => 'Siswa Dengan Orang Tua',
            'email' => 'student-parent-list@example.com',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
        ]);
        OrangtuaSiswa::create([
            'id_orangtua' => $parent->id_pengguna,
            'id_siswa' => $student->id_pengguna,
        ]);

        $this->actingAs($admin)
            ->withViewErrors([])
            ->get(route('admin.daftar_siswa'))
            ->assertOk()
            ->assertSee('Orang Tua')
            ->assertSee('Orang Tua Siswa');
    }
}
