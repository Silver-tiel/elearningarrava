<?php

namespace Tests\Feature;

use App\Models\DungeonLaporanSoal;
use App\Models\Mapel;
use App\Models\MasterReferensi;
use App\Models\OrangtuaSiswa;
use App\Models\Quiz;
use App\Models\Soal;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DungeonAdminAndModerationTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $guru;
    protected User $siswa;
    protected User $orangtua;
    protected Mapel $mapel;
    protected Quiz $dungeonQuiz;
    protected Quiz $regularQuiz;
    protected Soal $soal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterDataSeeder::class);

        $this->mapel = Mapel::first() ?? Mapel::create(['kode_mapel' => 'MTK', 'nama_mapel' => 'Matematika', 'kode_jenjang' => MasterReferensi::JENJANG_SD]);

        $this->admin = User::create([
            'nama_pengguna' => 'Admin Dungeon',
            'email' => 'admin-mod@example.com',
            'nisn' => 'ADM777',
            'password' => Hash::make('password'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_ADMIN,
            'status_akun' => 'Aktif',
        ]);

        $this->guru = User::create([
            'nama_pengguna' => 'Guru Dungeon',
            'email' => 'guru-mod@example.com',
            'nisn' => 'GRU777',
            'password' => Hash::make('password'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_GURU,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'status_akun' => 'Aktif',
        ]);

        $this->siswa = User::create([
            'nama_pengguna' => 'Siswa Dungeon',
            'email' => 'siswa-mod@example.com',
            'nisn' => 'SIS777',
            'password' => Hash::make('password'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'status_akun' => 'Aktif',
        ]);

        $this->orangtua = User::create([
            'nama_pengguna' => 'Orangtua Siswa',
            'email' => 'ortu-mod@example.com',
            'nisn' => 'ORT777',
            'password' => Hash::make('password'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_ORTU,
            'status_akun' => 'Aktif',
        ]);

        OrangtuaSiswa::create([
            'id_orangtua' => $this->orangtua->id_pengguna,
            'id_siswa' => $this->siswa->id_pengguna,
        ]);

        $this->dungeonQuiz = Quiz::create([
            'judul_kuis' => 'Dungeon Matematika SD',
            'kode_tipe_kuis' => MasterReferensi::KUIS_DUNGEON,
            'kode_tingkat_kuis' => MasterReferensi::TINGKAT_MUDAH,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_mapel' => $this->mapel->kode_mapel,
            'id_pembuat' => $this->admin->id_pengguna,
            'durasi_total_menit' => 0,
            'status_kuis' => 'Tersedia',
        ]);

        $this->regularQuiz = Quiz::create([
            'judul_kuis' => 'Kuis Harian Biasa',
            'kode_tipe_kuis' => MasterReferensi::KUIS_HARIAN,
            'kode_tingkat_kuis' => MasterReferensi::TINGKAT_MUDAH,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_mapel' => $this->mapel->kode_mapel,
            'id_pembuat' => $this->guru->id_pengguna,
            'durasi_total_menit' => 10,
            'status_kuis' => 'Tersedia',
        ]);

        $this->soal = Soal::create([
            'kode_kuis' => $this->dungeonQuiz->kode_kuis,
            'kode_jenis_soal' => MasterReferensi::SOAL_PG,
            'teks_pertanyaan' => 'Pertanyaan yang akan dilaporkan',
            'tingkat_soal' => 'mudah',
            'jawaban_benar' => 'A',
            'id_penulis' => $this->admin->id_pengguna,
            'status_aktif' => true,
        ]);
    }

    public function test_admin_and_guru_can_access_dungeon_management(): void
    {
        $this->actingAs($this->admin);
        $resAdmin = $this->get('/admin/dungeon/bank');
        $resAdmin->assertStatus(200);

        $resLapAdmin = $this->get('/admin/dungeon/laporan');
        $resLapAdmin->assertStatus(200);

        $this->actingAs($this->guru);
        $resGuru = $this->get('/admin/dungeon/bank');
        $resGuru->assertStatus(200);

        // Guru dan Admin juga langsung melihat panel manajemen soal di halaman /dungeon.
        $resDungeonGuru = $this->get('/dungeon?jenjang=' . MasterReferensi::JENJANG_SD);
        $resDungeonGuru->assertStatus(200);
        $resDungeonGuru->assertSee('Kelola Soal');
        $resDungeonGuru->assertSee('Mudah');
        $resDungeonGuru->assertSee('Sedang');
        $resDungeonGuru->assertSee('Sulit');
    }

    public function test_student_cannot_access_admin_dungeon_management(): void
    {
        $this->actingAs($this->siswa);

        $resBank = $this->get('/admin/dungeon/bank');
        $resBank->assertStatus(403);
    }

    public function test_admin_can_resolve_reported_question(): void
    {
        $this->actingAs($this->admin);

        DungeonLaporanSoal::create([
            'kode_soal' => $this->soal->kode_soal,
            'id_pengguna' => $this->siswa->id_pengguna,
            'alasan_laporan' => 'Ada kesalahan kunci',
            'status_laporan' => 'menunggu',
        ]);

        $idLaporan = "{$this->soal->kode_soal}__{$this->siswa->id_pengguna}";

        // Nonaktifkan
        $response = $this->postJson("/admin/dungeon/laporan/{$idLaporan}/putuskan", [
            'tindakan' => 'nonaktifkan',
            'catatan' => 'Disetujui untuk dinonaktifkan',
        ]);

        $response->assertStatus(200)->assertJsonPath('success', true);
        $laporanFresh = DungeonLaporanSoal::where('kode_soal', $this->soal->kode_soal)
            ->where('id_pengguna', $this->siswa->id_pengguna)
            ->firstOrFail();
        $this->assertEquals('selesai', $laporanFresh->status_laporan);
        $this->assertFalse((bool) $this->soal->fresh()->status_aktif);

        // Pulihkan
        $resPulihkan = $this->postJson("/admin/dungeon/laporan/{$idLaporan}/putuskan", [
            'tindakan' => 'pulihkan',
        ]);
        $resPulihkan->assertStatus(200)->assertJsonPath('success', true);
        $this->assertEquals('selesai', $laporanFresh->fresh()->status_laporan);
        $this->assertTrue((bool) $this->soal->fresh()->status_aktif);
    }

    public function test_admin_can_toggle_soal_status(): void
    {
        $this->actingAs($this->admin);

        $this->assertTrue((bool) $this->soal->status_aktif);

        // Toggle to false
        $res = $this->postJson("/admin/dungeon/soal/{$this->soal->kode_soal}/toggle");
        $res->assertStatus(200)->assertJsonPath('aktif', false);
        $this->assertFalse((bool) $this->soal->fresh()->status_aktif);

        // Toggle back to true
        $res2 = $this->postJson("/admin/dungeon/soal/{$this->soal->kode_soal}/toggle");
        $res2->assertStatus(200)->assertJsonPath('aktif', true);
        $this->assertTrue((bool) $this->soal->fresh()->status_aktif);
    }

    public function test_parent_dashboard_excludes_dungeon_from_available_quizzes(): void
    {
        $this->actingAs($this->orangtua);

        $response = $this->get('/orangtua/dashboard');
        $response->assertStatus(200);

        // Total kuis ada 2 di database: 1 biasa, 1 dungeon.
        // Dashboard orang tua harus menghitung kuis tersedia = 1 (karena bukanDungeon).
        $data = $response->viewData('stats');
        $this->assertEquals(1, $data['total_quiz_tersedia']);
    }

    public function test_weekly_report_command_runs_successfully(): void
    {
        $this->artisan('dungeon:weekly-report')
            ->assertExitCode(0);
    }
}
