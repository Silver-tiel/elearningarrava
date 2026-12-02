<?php

namespace Tests\Feature;

use App\Models\HasilQuizModul;
use App\Models\Kelas;
use App\Models\MasterReferensi;
use App\Models\Modul;
use App\Models\OrangtuaSiswa;
use App\Models\Presensi;
use App\Models\ProgresModulSiswa;
use App\Models\Quiz;
use App\Models\SesiPresensi;
use App\Models\TingkatKelas;
use App\Models\User;
use App\Services\NotifikasiPresensiService;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class NotifikasiPresensiTest extends TestCase
{
    use RefreshDatabase;

    private User $siswa;

    private User $orangtua;

    private User $admin;

    private Kelas $kelas;

    private TingkatKelas $tingkatKelas;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterDataSeeder::class);
        $this->tingkatKelas = TingkatKelas::firstOrCreate(
            ['kode_tingkat_kelas' => 'KLS-01'],
            [
                'kode_jenjang' => MasterReferensi::JENJANG_SD,
                'nama_tingkat_kelas' => 'Kelas 1',
                'urutan_tingkat' => 1,
                'status_aktif' => true,
            ]
        );

        // 1. Buat User Siswa (kode_jenjang = JNJ-SD)
        $this->siswa = User::create([
            'nama_pengguna' => 'Budi Siswa',
            'nama_akun' => 'budi_siswa',
            'email' => 'budi@test.com',
            'nisn' => '1234567890',
            'password' => bcrypt('password'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => $this->tingkatKelas->kode_tingkat_kelas,
            'status_akun' => 'Aktif',
        ]);

        // 2. Buat User Orang Tua (PERAN-ORTU)
        $this->orangtua = User::create([
            'nama_pengguna' => 'Pak Joko',
            'nama_akun' => 'pak_joko',
            'email' => 'joko@test.com',
            'kode_identitas_lain' => 'OT-9876543210',
            'password' => bcrypt('password'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_ORTU,
            'status_akun' => 'Aktif',
        ]);

        // Hubungkan orang tua dengan siswa
        OrangtuaSiswa::create([
            'id_orangtua' => $this->orangtua->id_pengguna,
            'id_siswa' => $this->siswa->id_pengguna,
        ]);

        // 3. Buat User Admin
        $this->admin = User::create([
            'nama_pengguna' => 'Admin Arrava',
            'nama_akun' => 'admin_arrava',
            'email' => 'admin@test.com',
            'kode_identitas_lain' => 'ADM-1122334455',
            'password' => bcrypt('password'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_ADMIN,
            'status_akun' => 'Aktif',
        ]);

        // 4. Buat Kelas Aktif Hari Ini
        $this->kelas = Kelas::create([
            'nama_kelas' => 'Kelas 1 SD - Matematika',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => $this->tingkatKelas->kode_tingkat_kelas,
            'tahun_ajaran' => '2026/2027',
            'status_aktif' => true,
            'hari_jadwal' => null, // setiap hari aktif
            'jam_batas' => '08:00',
        ]);
    }

    private function createSessionWithAttendance(string $date, string $attendanceStatus, ?string $gradeKode = null): SesiPresensi
    {
        $session = SesiPresensi::create([
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => $gradeKode ?? $this->tingkatKelas->kode_tingkat_kelas,
            'id_guru' => $this->admin->id_pengguna,
            'judul_sesi' => 'Presensi Siswa',
            'pertemuan_ke' => 1,
            'tanggal_sesi' => $date,
            'status_sesi' => 'buka',
        ]);

        Presensi::create([
            'kode_sesi' => $session->kode_sesi,
            'id_siswa' => $this->siswa->id_pengguna,
            'status_kehadiran' => $attendanceStatus,
        ]);

        return $session;
    }

    public function test_notifikasi_menandakan_absen_muncul_untuk_roster_hari_ini_yang_belum_absen(): void
    {
        $this->createSessionWithAttendance(now()->toDateString(), 'belum_absen');

        $notifs = NotifikasiPresensiService::untukSiswa($this->siswa);
        $hariIniNotif = collect($notifs)->firstWhere('kategori', 'hari_ini');

        $this->assertNotNull($hariIniNotif);
        $this->assertSame('Presensi Hari Ini', $hariIniNotif['judul']);
        $this->assertStringContainsString('SD · Kelas 1', $hariIniNotif['pesan']);
    }

    public function test_notifikasi_menandakan_absen_tidak_muncul_jika_siswa_sudah_hadir(): void
    {
        $this->createSessionWithAttendance(now()->toDateString(), 'hadir');

        $notifs = NotifikasiPresensiService::untukSiswa($this->siswa);
        $hariIniNotif = collect($notifs)->firstWhere('kategori', 'hari_ini');
        $this->assertNull($hariIniNotif, 'Notifikasi hari ini tidak boleh muncul jika siswa sudah hadir');
    }

    public function test_notifikasi_melewatkan_absensi_muncul_jika_sesi_kemarin_tidak_dihadiri(): void
    {
        $this->createSessionWithAttendance(now()->subDay()->toDateString(), 'alpha');

        $notifs = NotifikasiPresensiService::untukSiswa($this->siswa);
        $terlewatNotif = collect($notifs)->firstWhere('kategori', 'terlewat');

        $this->assertNotNull($terlewatNotif);
        $this->assertSame('Melewatkan Presensi', $terlewatNotif['judul']);
        $this->assertStringContainsString('Kamu melewatkan presensi', $terlewatNotif['pesan']);
    }

    public function test_riwayat_notifikasi_tidak_berubah_saat_siswa_naik_kelas(): void
    {
        $this->createSessionWithAttendance(now()->subDay()->toDateString(), 'alpha');
        $tingkatBaru = TingkatKelas::firstOrCreate(
            ['kode_tingkat_kelas' => 'KLS-02'],
            [
                'kode_jenjang' => MasterReferensi::JENJANG_SD,
                'nama_tingkat_kelas' => 'Kelas 2',
                'urutan_tingkat' => 2,
                'status_aktif' => true,
            ]
        );
        $this->siswa->update(['kode_tingkat_kelas' => $tingkatBaru->kode_tingkat_kelas]);

        $notifs = NotifikasiPresensiService::untukSiswa($this->siswa);

        $this->assertNotNull(collect($notifs)->firstWhere('kategori', 'terlewat'));
    }

    public function test_notifikasi_orangtua_memantau_presensi_ananda(): void
    {
        $this->createSessionWithAttendance(now()->toDateString(), 'belum_absen');
        $notifs = NotifikasiPresensiService::untukOrangtua($this->orangtua);

        $this->assertNotEmpty($notifs);
        $notifAnak = collect($notifs)->firstWhere('anak_id', $this->siswa->id_pengguna);
        $this->assertNotNull($notifAnak);
        $this->assertStringContainsString('Budi Siswa', $notifAnak['judul']);
    }

    public function test_dashboard_siswa_menampilkan_widget_notifikasi_presensi(): void
    {
        $response = $this->actingAs($this->siswa)->get(route('siswa.dashboard'));

        $response->assertStatus(200);
        $response->assertSee('notifikasiPresensiRoot');
        $response->assertSee('Notifikasi Presensi');
        $response->assertSee('notifClearAllBtn');
        $response->assertSee('Tandai semua dibaca');
    }

    public function test_dashboard_orangtua_menampilkan_widget_notifikasi_presensi(): void
    {
        $response = $this->actingAs($this->orangtua)->get(route('orangtua.dashboard'));

        $response->assertStatus(200);
        $response->assertSee('notifikasiPresensiRoot');
        $response->assertSee('Notifikasi Presensi');
    }

    public function test_dashboard_orangtua_tanpa_siswa_terhubung_berhasil_render(): void
    {
        $orangtuaBaru = User::create([
            'nama_pengguna' => 'Orangtua Tanpa Anak',
            'nama_akun' => 'orangtua_tanpa_anak',
            'email' => 'orangtua.alone@example.com',
            'kode_identitas_lain' => 'OT-9998887776',
            'password' => bcrypt('password'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_ORTU,
            'status_akun' => 'Aktif',
        ]);

        $response = $this->actingAs($orangtuaBaru)->get(route('orangtua.dashboard'));

        $response->assertStatus(200);
    }

    public function test_halaman_admin_tidak_menampilkan_icon_notifikasi(): void
    {
        $response = $this->actingAs($this->admin)->get(route('admin'));

        $response->assertStatus(200);
        $response->assertDontSee('Icon Notifikasi');
        $response->assertDontSee('notifikasiPresensiRoot');
        $response->assertSee('data-dashboard-tab="overview"', false);
        $response->assertSee('data-dashboard-tab="siswa"', false);
        $response->assertSee('data-dashboard-tab="guru"', false);
    }

    public function test_dashboard_hanya_mengambil_query_yang_dibutuhkan_oleh_tampilan(): void
    {
        DB::enableQueryLog();

        try {
            DB::flushQueryLog();
            $this->actingAs($this->admin)->get(route('admin'))->assertOk();
            $overviewQueries = strtolower(implode(' ', array_column(DB::getQueryLog(), 'query')));

            $this->assertStringNotContainsString('hasil_kuis', $overviewQueries);
            $this->assertStringNotContainsString('progres_modul_siswa', $overviewQueries);
            $this->assertStringNotContainsString('sesi_presensi', $overviewQueries);

            DB::flushQueryLog();
            $this->actingAs($this->admin)->get(route('admin', ['view' => 'siswa']))->assertOk();
            $studentQueries = strtolower(implode(' ', array_column(DB::getQueryLog(), 'query')));

            $this->assertStringContainsString('hasil_kuis', $studentQueries);
            $this->assertStringContainsString('progres_modul_siswa', $studentQueries);
            $this->assertStringContainsString('sesi_presensi', $studentQueries);
        } finally {
            DB::disableQueryLog();
        }
    }

    public function test_dashboard_admin_menghitung_penyelesaian_siswa_per_hari_dalam_minggu_kalender(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-18 12:00:00'));

        try {
            $quiz = Quiz::create([
                'judul_kuis' => 'Kuis Grafik Mingguan',
                'kode_tipe_kuis' => MasterReferensi::KUIS_HARIAN,
                'kode_tingkat_kuis' => MasterReferensi::TINGKAT_MUDAH,
                'kode_jenjang' => MasterReferensi::JENJANG_SD,
            ]);

            foreach ([
                ['user' => $this->siswa, 'waktu' => '2026-11-16 08:00:00'],
                ['user' => $this->siswa, 'waktu' => '2026-11-16 09:00:00'],
                ['user' => $this->siswa, 'waktu' => '2026-11-22 18:00:00'],
                ['user' => $this->siswa, 'waktu' => '2026-11-15 23:59:00'],
                ['user' => $this->orangtua, 'waktu' => '2026-11-17 10:00:00'],
            ] as $hasil) {
                HasilQuizModul::create([
                    'id_pengguna' => $hasil['user']->id_pengguna,
                    'kode_kuis' => $quiz->kode_kuis,
                    'total_poin' => 10,
                    'poin_didapat' => 8,
                    'status_lulus' => true,
                    'waktu_pengerjaan' => $hasil['waktu'],
                ]);
            }

            foreach ([
                ['judul' => 'Modul Grafik Selasa', 'waktu' => '2026-11-17 11:00:00'],
                ['judul' => 'Modul Grafik Jumat', 'waktu' => '2026-11-20 11:00:00'],
                ['judul' => 'Modul di Luar Minggu', 'waktu' => '2026-11-15 11:00:00'],
            ] as $item) {
                $modul = Modul::create([
                    'judul_modul' => $item['judul'],
                    'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
                    'kode_jenjang' => MasterReferensi::JENJANG_SD,
                ]);

                ProgresModulSiswa::create([
                    'id_siswa' => $this->siswa->id_pengguna,
                    'kode_modul' => $modul->kode_modul,
                    'status_tuntas' => true,
                    'waktu_tuntas' => $item['waktu'],
                ]);
            }

            $this->actingAs($this->admin)
                ->get(route('admin', ['view' => 'siswa']))
                ->assertOk()
                ->assertSee('Penyelesaian Belajar Minggu Ini')
                ->assertSee('Senin sampai Minggu')
                ->assertViewHas('grafikPenyelesaianMingguan', function ($hari): bool {
                    $this->assertSame([
                        '2026-11-16',
                        '2026-11-17',
                        '2026-11-18',
                        '2026-11-19',
                        '2026-11-20',
                        '2026-11-21',
                        '2026-11-22',
                    ], $hari->pluck('tanggal')->all());
                    $this->assertSame([2, 0, 0, 0, 0, 0, 1], $hari->pluck('kuis')->all());
                    $this->assertSame([0, 1, 0, 0, 1, 0, 0], $hari->pluck('modul')->all());

                    return true;
                });
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_dashboard_admin_merangkum_nilai_keaktifan_progres_presensi_dan_pendaftaran(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-18 12:00:00'));

        try {
            $this->siswa->forceFill([
                'created_at' => now()->subDays(2),
                'updated_at' => now()->subDays(2),
            ])->save();

            $siswaKedua = User::create([
                'nama_pengguna' => 'Siswa Kedua',
                'nama_akun' => 'siswa_kedua',
                'email' => 'siswa.kedua@test.com',
                'nisn' => '1234567891',
                'password' => bcrypt('password'),
                'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
                'kode_jenjang' => MasterReferensi::JENJANG_SD,
                'status_akun' => 'Aktif',
            ]);
            $quiz = Quiz::create([
                'judul_kuis' => 'Kuis Statistik Dashboard',
                'kode_tipe_kuis' => MasterReferensi::KUIS_HARIAN,
                'kode_tingkat_kuis' => MasterReferensi::TINGKAT_MUDAH,
                'kode_jenjang' => MasterReferensi::JENJANG_SD,
            ]);

            foreach ([
                ['siswa' => $this->siswa, 'nilai' => 80, 'lulus' => true],
                ['siswa' => $this->siswa, 'nilai' => 40, 'lulus' => false],
                ['siswa' => $siswaKedua, 'nilai' => 60, 'lulus' => false],
            ] as $hasil) {
                HasilQuizModul::create([
                    'id_pengguna' => $hasil['siswa']->id_pengguna,
                    'kode_kuis' => $quiz->kode_kuis,
                    'total_poin' => 100,
                    'poin_didapat' => $hasil['nilai'],
                    'status_lulus' => $hasil['lulus'],
                    'waktu_pengerjaan' => now()->subDay(),
                ]);
            }

            $modulPertama = Modul::create([
                'judul_modul' => 'Modul Tuntas Statistik',
                'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
                'kode_jenjang' => MasterReferensi::JENJANG_SD,
                'status_modul' => 'Tersedia',
            ]);
            Modul::create([
                'judul_modul' => 'Modul Belum Tuntas Statistik',
                'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
                'kode_jenjang' => MasterReferensi::JENJANG_SD,
                'status_modul' => 'Tersedia',
            ]);
            ProgresModulSiswa::create([
                'id_siswa' => $this->siswa->id_pengguna,
                'kode_modul' => $modulPertama->kode_modul,
                'status_tuntas' => true,
                'waktu_tuntas' => now()->subDay(),
            ]);

            $sesiSelesai = SesiPresensi::create([
                'kode_kelas' => $this->kelas->kode_kelas,
                'id_guru' => $this->admin->id_pengguna,
                'judul_sesi' => 'Sesi Selesai',
                'pertemuan_ke' => 1,
                'tanggal_sesi' => now()->subDay()->toDateString(),
                'status_sesi' => 'tutup',
            ]);
            SesiPresensi::create([
                'kode_kelas' => $this->kelas->kode_kelas,
                'id_guru' => $this->admin->id_pengguna,
                'judul_sesi' => 'Sesi Belum Selesai',
                'pertemuan_ke' => 2,
                'tanggal_sesi' => now()->toDateString(),
                'status_sesi' => 'buka',
            ]);
            Presensi::create([
                'kode_sesi' => $sesiSelesai->kode_sesi,
                'id_siswa' => $this->siswa->id_pengguna,
                'id_guru_pemindai' => $this->admin->id_pengguna,
                'status_kehadiran' => 'hadir',
                'waktu_scan' => now()->subDay(),
            ]);

            $this->actingAs($this->admin)
                ->get(route('admin', ['view' => 'siswa']))
                ->assertOk()
                ->assertViewHas('jumlahSubmitKuis', 3)
                ->assertViewHas('rataNilaiKuis', 60.0)
                ->assertViewHas('persentaseLulusKuis', 33.3)
                ->assertViewHas('siswaAktifMingguIni', 2)
                ->assertViewHas('siswaAktif14HariIni', 2)
                ->assertViewHas('siswaTidakAktif14Hari', 0)
                ->assertViewHas('jumlahSiswaAktif', 2)
                ->assertViewHas('sesiPresensiSelesai', 1)
                ->assertViewHas('persentaseHadirMingguan', 50.0)
                ->assertViewHas('progressPerJenjang', function ($progress): bool {
                    $sd = $progress->firstWhere('jenjang', 'SD');
                    $this->assertSame(25.0, $sd['persentase']);
                    $this->assertSame(2, $sd['jumlah_siswa']);
                    $this->assertSame(2, $sd['jumlah_modul']);

                    return true;
                })
                ->assertSee('Hasil Kuis Minggu Ini')
                ->assertSee('Keaktifan Siswa')
                ->assertSee('Progres Modul per Jenjang')
                ->assertSee('Kehadiran Minggu Ini')
                ->assertDontSee('Pertumbuhan Pendaftaran');

            $this->actingAs($this->admin)
                ->get(route('admin', ['view' => 'overview']))
                ->assertOk()
                ->assertSee('Overview')
                ->assertSee('Pertumbuhan Pendaftaran')
                ->assertDontSee('Hasil Kuis Minggu Ini')
                ->assertViewHas('registrasiBulanan', function ($registration): bool {
                    $bulanIni = $registration->last();
                    $this->assertSame(2, $bulanIni['siswa']);
                    $this->assertSame(0, $bulanIni['guru']);

                    return true;
                });

            $this->actingAs($this->admin)
                ->get(route('admin', ['view' => 'guru', 'fragment' => 1]))
                ->assertOk()
                ->assertSee('id="dashboard-panel"', false)
                ->assertSee('Ringkasan Guru')
                ->assertSee('Pendaftaran Guru')
                ->assertDontSee('Hasil Kuis Minggu Ini');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_halaman_lain_siswa_tidak_menampilkan_widget_notifikasi(): void
    {
        $response = $this->actingAs($this->siswa)->get(route('siswa.modul'));

        $response->assertStatus(200);
        $response->assertDontSee('notifikasiPresensiRoot');
    }

    public function test_halaman_quiz_siswa_tidak_menampilkan_niere(): void
    {
        $response = $this->actingAs($this->siswa)->get(route('siswa.quiz'));

        $response->assertStatus(200);
        $response->assertDontSee('niere-widget-container');
    }

    public function test_endpoint_check_notifikasi_realtime_mengembalikan_json(): void
    {
        $response = $this->actingAs($this->siswa)->get(route('notifikasi.check'));

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'success',
            'userId',
            'userName',
            'role',
            'notifikasi',
            'serverReadIds',
        ]);
    }

    public function test_endpoint_mark_read_notifikasi_berhasil(): void
    {
        $response = $this->actingAs($this->siswa)->postJson(route('notifikasi.mark_read'), [
            'id' => 'absen-today-1-2026-11-08',
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
        ]);
    }
}
