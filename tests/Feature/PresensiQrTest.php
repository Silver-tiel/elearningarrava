<?php

namespace Tests\Feature;

use App\Models\Mapel;
use App\Models\MasterReferensi;
use App\Models\Presensi;
use App\Models\SesiPresensi;
use App\Models\TingkatKelas;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PresensiQrTest extends TestCase
{
    use RefreshDatabase;

    private string $sd;

    private string $smp;

    private TingkatKelas $kelasSatu;

    private TingkatKelas $kelasDua;

    private TingkatKelas $kelasTujuh;

    private Mapel $matematika;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterDataSeeder::class);

        $this->sd = MasterReferensi::JENJANG_SD;
        $this->smp = MasterReferensi::JENJANG_SMP;
        $this->kelasSatu = TingkatKelas::firstOrCreate(
            ['kode_tingkat_kelas' => 'KLS-01'],
            ['kode_jenjang' => $this->sd, 'nama_tingkat_kelas' => 'Kelas 1', 'urutan_tingkat' => 1, 'status_aktif' => true]
        );
        $this->kelasDua = TingkatKelas::firstOrCreate(
            ['kode_tingkat_kelas' => 'KLS-02'],
            ['kode_jenjang' => $this->sd, 'nama_tingkat_kelas' => 'Kelas 2', 'urutan_tingkat' => 2, 'status_aktif' => true]
        );
        $this->kelasTujuh = TingkatKelas::firstOrCreate(
            ['kode_tingkat_kelas' => 'KLS-07'],
            ['kode_jenjang' => $this->smp, 'nama_tingkat_kelas' => 'Kelas 7', 'urutan_tingkat' => 7, 'status_aktif' => true]
        );
        $this->matematika = Mapel::where('kode_mapel', 'MTK')->firstOrFail();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_mulai_dua_kali_menggunakan_sesi_yang_sama_dan_mengisi_roster(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-02 08:00:00'));
        $guru = $this->user(MasterReferensi::PERAN_GURU, 'Guru Satu');
        $siswaAktif = $this->user(MasterReferensi::PERAN_SISWA, 'Siswa Aktif', $this->kelasSatu);
        $this->user(MasterReferensi::PERAN_SISWA, 'Siswa Kelas Lain', $this->kelasDua);
        $siswaNonaktif = $this->user(MasterReferensi::PERAN_SISWA, 'Siswa Nonaktif', $this->kelasSatu);
        $siswaNonaktif->forceFill(['status_akun' => 'Nonaktif'])->save();

        $payload = [
            'kode_jenjang' => $this->sd,
            'kode_tingkat_kelas' => $this->kelasSatu->kode_tingkat_kelas,
            'kode_mapel' => $this->matematika->kode_mapel,
        ];

        $this->actingAs($guru)->post(route('guru.presensi.mulai'), $payload)->assertRedirect();
        $sesiPertama = SesiPresensi::firstOrFail();
        $this->actingAs($guru)->post(route('guru.presensi.mulai'), $payload)
            ->assertRedirect(route('guru.presensi.scan', $sesiPertama->kode_sesi));

        $this->assertSame(1, SesiPresensi::count());
        $this->assertSame(
            [$siswaAktif->id_pengguna],
            Presensi::where('kode_sesi', $sesiPertama->kode_sesi)->pluck('id_siswa')->all()
        );
    }

    public function test_validasi_menolak_tingkat_kelas_dari_jenjang_lain(): void
    {
        $guru = $this->user(MasterReferensi::PERAN_GURU, 'Guru Validasi');

        $this->from(route('guru.presensi.index'))
            ->actingAs($guru)
            ->post(route('guru.presensi.mulai'), [
                'kode_jenjang' => $this->sd,
                'kode_tingkat_kelas' => $this->kelasTujuh->kode_tingkat_kelas,
                'kode_mapel' => $this->matematika->kode_mapel,
            ])
            ->assertSessionHasErrors('kode_tingkat_kelas');

        $this->assertSame(0, SesiPresensi::count());
    }

    public function test_dropdown_menampilkan_tingkat_dan_mapel_berdasarkan_jenjang(): void
    {
        $guru = $this->user(MasterReferensi::PERAN_GURU, 'Guru Dropdown');

        $this->actingAs($guru)
            ->get(route('guru.presensi.index'))
            ->assertOk()
            ->assertSee('data-jenjang="'.$this->sd.'"', false)
            ->assertSee('data-jenjang="'.$this->smp.'"', false)
            ->assertSee('Mulai Presensi');
    }

    public function test_siswa_jenjang_atau_kelas_lain_ditolak_saat_scan(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-02 08:00:00'));
        $guru = $this->user(MasterReferensi::PERAN_GURU, 'Guru Scan');
        $siswaSatu = $this->user(MasterReferensi::PERAN_SISWA, 'Siswa Kelas Satu', $this->kelasSatu);
        $orangLuar = $this->user(MasterReferensi::PERAN_SISWA, 'Siswa SMP', $this->kelasTujuh);
        $sesi = $this->mulai($guru);

        $this->actingAs($guru)
            ->postJson(route('guru.presensi.proses', $sesi->kode_sesi), ['token' => $orangLuar->qrPayload()])
            ->assertStatus(422)
            ->assertJsonPath('status', 'bukan_anggota');

        $this->assertDatabaseHas('presensi', [
            'kode_sesi' => $sesi->kode_sesi,
            'id_siswa' => $siswaSatu->id_pengguna,
            'status_kehadiran' => 'belum_absen',
        ]);
        $this->assertDatabaseMissing('presensi', [
            'kode_sesi' => $sesi->kode_sesi,
            'id_siswa' => $orangLuar->id_pengguna,
        ]);
    }

    public function test_scan_ganda_tidak_mengubah_waktu_scan(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-02 08:00:00'));
        $guru = $this->user(MasterReferensi::PERAN_GURU, 'Guru Scan Ganda');
        $siswa = $this->user(MasterReferensi::PERAN_SISWA, 'Siswa Scan Ganda', $this->kelasSatu);
        $sesi = $this->mulai($guru);

        $route = route('guru.presensi.proses', $sesi->kode_sesi);
        $this->actingAs($guru)->postJson($route, ['token' => $siswa->qrPayload()])
            ->assertOk()
            ->assertJsonPath('status', 'hadir');
        $waktuPertama = Presensi::where('kode_sesi', $sesi->kode_sesi)
            ->where('id_siswa', $siswa->id_pengguna)
            ->value('waktu_scan');

        Carbon::setTestNow(Carbon::parse('2026-12-02 08:05:00'));
        $this->actingAs($guru)->postJson($route, ['token' => $siswa->qrPayload()])
            ->assertOk()
            ->assertJsonPath('status', 'duplikat')
            ->assertJsonPath('pesan', 'Siswa sudah absen.');

        $this->assertEquals(
            $waktuPertama,
            Presensi::where('kode_sesi', $sesi->kode_sesi)->where('id_siswa', $siswa->id_pengguna)->value('waktu_scan')
        );
    }

    public function test_siswa_baru_muncul_setelah_sesi_dibuka_kembali(): void
    {
        $guru = $this->user(MasterReferensi::PERAN_GURU, 'Guru Sinkron');
        $sesi = $this->mulai($guru);
        $siswaBaru = $this->user(MasterReferensi::PERAN_SISWA, 'Siswa Baru', $this->kelasSatu);

        $this->actingAs($guru)->post(route('guru.presensi.tutup', $sesi->kode_sesi))->assertRedirect();
        $this->actingAs($guru)->post(route('guru.presensi.buka', $sesi->kode_sesi))->assertRedirect();

        $this->assertDatabaseHas('presensi', [
            'kode_sesi' => $sesi->kode_sesi,
            'id_siswa' => $siswaBaru->id_pengguna,
            'status_kehadiran' => 'belum_absen',
        ]);
    }

    public function test_sesi_lama_tidak_bisa_dibuka_kembali_atau_menyinkronkan_roster_baru(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 08:00:00'));
        $guru = $this->user(MasterReferensi::PERAN_GURU, 'Guru Sesi Lama');
        $siswaLama = $this->user(MasterReferensi::PERAN_SISWA, 'Siswa Lama', $this->kelasSatu);
        $sesi = $this->mulai($guru);

        $this->actingAs($guru)
            ->post(route('guru.presensi.tutup', $sesi->kode_sesi))
            ->assertRedirect();

        Carbon::setTestNow(Carbon::parse('2026-12-02 08:00:00'));
        $siswaBaru = $this->user(MasterReferensi::PERAN_SISWA, 'Siswa Baru Hari Ini', $this->kelasSatu);

        $this->actingAs($guru)
            ->post(route('guru.presensi.buka', $sesi->kode_sesi))
            ->assertRedirect(route('guru.presensi.rekap', $sesi->kode_sesi))
            ->assertSessionHasErrors('sesi');

        $this->assertSame('tutup', $sesi->fresh()->status_sesi);
        $this->assertDatabaseHas('presensi', [
            'kode_sesi' => $sesi->kode_sesi,
            'id_siswa' => $siswaLama->id_pengguna,
        ]);
        $this->assertDatabaseMissing('presensi', [
            'kode_sesi' => $sesi->kode_sesi,
            'id_siswa' => $siswaBaru->id_pengguna,
        ]);
    }

    public function test_menutup_sesi_mengubah_belum_absen_menjadi_alpa(): void
    {
        $guru = $this->user(MasterReferensi::PERAN_GURU, 'Guru Tutup');
        $siswa = $this->user(MasterReferensi::PERAN_SISWA, 'Siswa Alpa', $this->kelasSatu);
        $sesi = $this->mulai($guru);

        $this->actingAs($guru)->post(route('guru.presensi.tutup', $sesi->kode_sesi))->assertRedirect();

        $this->assertSame('tutup', $sesi->fresh()->status_sesi);
        $this->assertDatabaseHas('presensi', [
            'kode_sesi' => $sesi->kode_sesi,
            'id_siswa' => $siswa->id_pengguna,
            'status_kehadiran' => 'alpha',
        ]);
        $this->actingAs($guru)
            ->postJson(route('guru.presensi.proses', $sesi->kode_sesi), ['token' => $siswa->qrPayload()])
            ->assertStatus(422)
            ->assertJsonPath('status', 'sesi_ditutup');
    }

    public function test_guru_dapat_mengubah_status_manual_dan_keterangan(): void
    {
        $guru = $this->user(MasterReferensi::PERAN_GURU, 'Guru Manual');
        $siswa = $this->user(MasterReferensi::PERAN_SISWA, 'Siswa Manual', $this->kelasSatu);
        $sesi = $this->mulai($guru);

        $this->actingAs($guru)
            ->patch(route('guru.presensi.siswa.status', [$sesi->kode_sesi, $siswa->id_pengguna]), [
                'status_kehadiran' => 'sakit',
                'keterangan' => 'Surat dokter diterima',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('presensi', [
            'kode_sesi' => $sesi->kode_sesi,
            'id_siswa' => $siswa->id_pengguna,
            'status_kehadiran' => 'sakit',
            'keterangan_presensi' => 'Surat dokter diterima',
        ]);
    }

    public function test_mengubah_status_ke_tidak_hadir_menghapus_nilai_dan_bintang(): void
    {
        $guru = $this->user(MasterReferensi::PERAN_GURU, 'Guru Koreksi Nilai');
        $siswa = $this->user(MasterReferensi::PERAN_SISWA, 'Siswa Koreksi Nilai', $this->kelasSatu);
        $sesi = $this->mulai($guru);
        Presensi::where('kode_sesi', $sesi->kode_sesi)
            ->where('id_siswa', $siswa->id_pengguna)
            ->update(['status_kehadiran' => 'hadir', 'nilai_presensi' => 90, 'status_bintang' => true]);

        $this->actingAs($guru)
            ->patch(route('guru.presensi.siswa.status', [$sesi->kode_sesi, $siswa->id_pengguna]), [
                'status_kehadiran' => 'izin',
                'keterangan' => 'Izin keluarga',
            ])
            ->assertRedirect();

        $record = Presensi::where('kode_sesi', $sesi->kode_sesi)
            ->where('id_siswa', $siswa->id_pengguna)
            ->firstOrFail();
        $this->assertSame('izin', $record->status_kehadiran);
        $this->assertNull($record->nilai_presensi);
        $this->assertFalse($record->status_bintang);
    }

    public function test_guru_hanya_dapat_mengelola_sesinya_sendiri(): void
    {
        $pemilik = $this->user(MasterReferensi::PERAN_GURU, 'Guru Pemilik');
        $guruLain = $this->user(MasterReferensi::PERAN_GURU, 'Guru Lain');
        $sesi = $this->mulai($pemilik);

        $this->actingAs($guruLain)->get(route('guru.presensi.scan', $sesi->kode_sesi))->assertForbidden();
        $this->actingAs($guruLain)->post(route('guru.presensi.tutup', $sesi->kode_sesi))->assertForbidden();
    }

    public function test_laporan_harian_mengambil_mapel_dan_rekap_dari_sesi(): void
    {
        $guru = $this->user(MasterReferensi::PERAN_GURU, 'Guru Laporan');
        $siswa = $this->user(MasterReferensi::PERAN_SISWA, 'Siswa Laporan', $this->kelasSatu);
        $sesi = $this->mulai($guru);
        Presensi::where('kode_sesi', $sesi->kode_sesi)
            ->where('id_siswa', $siswa->id_pengguna)
            ->update(['status_kehadiran' => 'hadir', 'waktu_scan' => now()]);

        $this->actingAs($guru)
            ->get(route('guru.laporan-harian.edit', $sesi->kode_sesi))
            ->assertRedirect(route('guru.presensi.rekap', $sesi->kode_sesi));

        $this->actingAs($guru)
            ->get(route('guru.presensi.rekap', $sesi->kode_sesi))
            ->assertOk()
            ->assertSee('Matematika')
            ->assertSee('Hadir')
            ->assertSee('Bintang Hari Ini');

        $payload = [
            'waktu_mulai' => '08:00',
            'waktu_selesai' => '09:00',
            'nilai' => [$siswa->id_pengguna => 87.5],
            'id_siswa_bintang' => $siswa->id_pengguna,
        ];
        $this->actingAs($guru)->put(route('guru.laporan-harian.update', $sesi->kode_sesi), $payload)
            ->assertRedirect(route('guru.presensi.rekap', $sesi->kode_sesi));
        $this->actingAs($guru)->put(route('guru.laporan-harian.update', $sesi->kode_sesi), $payload)
            ->assertRedirect(route('guru.presensi.rekap', $sesi->kode_sesi));

        $this->assertSame(1, SesiPresensi::where('kode_sesi', $sesi->kode_sesi)->count());
        $this->assertDatabaseHas('sesi_presensi', [
            'kode_sesi' => $sesi->kode_sesi,
            'id_guru' => $guru->id_pengguna,
            'kode_mapel' => $this->matematika->kode_mapel,
            'waktu_mulai' => '08:00',
            'waktu_selesai' => '09:00',
        ]);
        $this->assertDatabaseHas('presensi', [
            'kode_sesi' => $sesi->kode_sesi,
            'id_siswa' => $siswa->id_pengguna,
            'nilai_presensi' => 87.5,
            'status_bintang' => true,
        ]);
    }

    public function test_admin_melihat_rekap_sesi_dan_mengunduh_excel_harian_dua_sheet(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-02 08:00:00'));
        $admin = $this->user(MasterReferensi::PERAN_ADMIN, 'Admin Rekap Harian');
        $guru = $this->user(MasterReferensi::PERAN_GURU, 'Mentor Hadir Rekap');
        $siswa = $this->user(MasterReferensi::PERAN_SISWA, 'Siswa Rekap Excel', $this->kelasSatu);
        $sesi = $this->mulai($guru);
        Presensi::where('kode_sesi', $sesi->kode_sesi)
            ->where('id_siswa', $siswa->id_pengguna)
            ->update(['status_kehadiran' => 'hadir', 'nilai_presensi' => 95, 'status_bintang' => true, 'waktu_scan' => now()]);

        $attendanceSession = SesiPresensi::create([
            'id_guru' => $admin->id_pengguna,
            'judul_sesi' => 'Check-in Mentor Pagi',
            'tanggal_sesi' => now()->toDateString(),
            'waktu_mulai' => now()->subMinutes(30)->format('H:i:s'),
            'waktu_selesai' => now()->addHour()->format('H:i:s'),
            'batas_kadaluarsa' => now()->addHour(),
            'token_sesi' => str_repeat('a', 64),
            'status_sesi' => SesiPresensi::STATUS_BUKA,
        ]);
        Presensi::create([
            'kode_sesi' => $attendanceSession->kode_sesi,
            'id_siswa' => $guru->id_pengguna,
            'waktu_scan' => now()->subMinutes(10),
            'status_kehadiran' => Presensi::STATUS_HADIR,
        ]);

        $this->actingAs($admin)
            ->get(route('guru.presensi.rekap', $sesi->kode_sesi))
            ->assertOk()
            ->assertSee('Siswa Rekap Excel')
            ->assertSee('95.00')
            ->assertSee('Bintang Hari Ini');

        $this->actingAs($admin)
            ->get(route('admin.laporan-harian', ['tanggal' => '2026-12-02']))
            ->assertOk()
            ->assertSee('Mentor Hadir Rekap')
            ->assertSee('Check-in Mentor Pagi')
            ->assertSee('Siswa Rekap Excel')
            ->assertSee('Bintang Hari Ini');

        $response = $this->actingAs($admin)
            ->get(route('admin.laporan-harian.export', ['tanggal' => '2026-12-02']))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->assertHeader('Content-Disposition', 'attachment; filename="rekap-presensi-harian-2026-12-02.xlsx"');

        $this->assertStringStartsWith("PK\x03\x04", $response->getContent());
    }

    public function test_guru_tidak_dapat_mengisi_laporan_sesi_guru_lain(): void
    {
        $pemilik = $this->user(MasterReferensi::PERAN_GURU, 'Guru Pemilik Laporan');
        $guruLain = $this->user(MasterReferensi::PERAN_GURU, 'Guru Lain Laporan');
        $sesi = $this->mulai($pemilik);

        $this->actingAs($guruLain)->get(route('guru.laporan-harian.edit', $sesi->kode_sesi))->assertForbidden();
    }

    private function mulai(User $guru): SesiPresensi
    {
        $this->actingAs($guru)
            ->post(route('guru.presensi.mulai'), [
                'kode_jenjang' => $this->sd,
                'kode_tingkat_kelas' => $this->kelasSatu->kode_tingkat_kelas,
                'kode_mapel' => $this->matematika->kode_mapel,
            ])
            ->assertRedirect();

        return SesiPresensi::firstOrFail();
    }

    private function user(string $tipe, string $nama, ?TingkatKelas $tingkat = null): User
    {
        return User::create([
            'nama_pengguna' => $nama,
            'email' => strtolower(str_replace(' ', '', $nama)).'@example.com',
            'nisn' => str_pad((string) random_int(1, 999999999999), 12, '0', STR_PAD_LEFT),
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => $tipe,
            'kode_jenjang' => $tingkat?->kode_jenjang,
            'kode_tingkat_kelas' => $tingkat?->kode_tingkat_kelas,
        ]);
    }
}
