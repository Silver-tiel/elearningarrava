<?php

namespace Tests\Feature;

use App\Models\Jenjang;
use App\Models\LaporanHarian;
use App\Models\Mapel;
use App\Models\PresensiSiswa;
use App\Models\SesiPresensi;
use App\Models\TingkatKelas;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PresensiQrTest extends TestCase
{
    use RefreshDatabase;

    private Jenjang $sd;

    private Jenjang $smp;

    private TingkatKelas $kelasSatu;

    private TingkatKelas $kelasDua;

    private TingkatKelas $kelasTujuh;

    private Mapel $matematika;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('tipeuser')->insertOrIgnore([
            ['id_tipeUser' => 1, 'nama_tipe' => 'admin', 'created_at' => now(), 'updated_at' => now()],
            ['id_tipeUser' => 2, 'nama_tipe' => 'guru', 'created_at' => now(), 'updated_at' => now()],
            ['id_tipeUser' => 3, 'nama_tipe' => 'siswa', 'created_at' => now(), 'updated_at' => now()],
            ['id_tipeUser' => 4, 'nama_tipe' => 'orangtua', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->sd = Jenjang::create(['nama_tipe' => 'SD']);
        $this->smp = Jenjang::create(['nama_tipe' => 'SMP']);
        $this->kelasSatu = TingkatKelas::create([
            'id_jenjang' => $this->sd->id_jenjang,
            'nama' => 'Kelas 1',
            'urutan' => 1,
            'aktif' => true,
        ]);
        $this->kelasDua = TingkatKelas::create([
            'id_jenjang' => $this->sd->id_jenjang,
            'nama' => 'Kelas 2',
            'urutan' => 2,
            'aktif' => true,
        ]);
        $this->kelasTujuh = TingkatKelas::create([
            'id_jenjang' => $this->smp->id_jenjang,
            'nama' => 'Kelas 7',
            'urutan' => 7,
            'aktif' => true,
        ]);
        $this->matematika = Mapel::create([
            'nama_mapel' => 'Matematika',
            'id_jenjang' => $this->sd->id_jenjang,
        ]);
        Mapel::create(['nama_mapel' => 'Mapel Umum']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_mulai_dua_kali_menggunakan_sesi_yang_sama_dan_mengisi_roster(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-02 08:00:00'));
        $guru = $this->user(2, 'Guru Satu');
        $siswaAktif = $this->user(3, 'Siswa Aktif', $this->kelasSatu);
        $this->user(3, 'Siswa Kelas Lain', $this->kelasDua);
        $siswaNonaktif = $this->user(3, 'Siswa Nonaktif', $this->kelasSatu);
        $siswaNonaktif->forceFill(['status_akun' => 'Nonaktif'])->save();

        $payload = [
            'id_jenjang' => $this->sd->id_jenjang,
            'id_tingkat_kelas' => $this->kelasSatu->id_tingkat,
            'id_mapel' => $this->matematika->id_mapel,
        ];

        $this->actingAs($guru)->post(route('guru.presensi.mulai'), $payload)->assertRedirect();
        $sesiPertama = SesiPresensi::firstOrFail();
        $this->actingAs($guru)->post(route('guru.presensi.mulai'), $payload)
            ->assertRedirect(route('guru.presensi.scan', $sesiPertama->id_sesi));

        $this->assertSame(1, SesiPresensi::count());
        $this->assertSame(
            [$siswaAktif->id_user],
            PresensiSiswa::where('id_sesi_presensi', $sesiPertama->id_sesi)->pluck('id_siswa')->all()
        );
    }

    public function test_validasi_menolak_tingkat_kelas_dari_jenjang_lain(): void
    {
        $guru = $this->user(2, 'Guru Validasi');

        $this->from(route('guru.presensi.index'))
            ->actingAs($guru)
            ->post(route('guru.presensi.mulai'), [
                'id_jenjang' => $this->sd->id_jenjang,
                'id_tingkat_kelas' => $this->kelasTujuh->id_tingkat,
                'id_mapel' => $this->matematika->id_mapel,
            ])
            ->assertSessionHasErrors('id_tingkat_kelas');

        $this->assertSame(0, SesiPresensi::count());
    }

    public function test_dropdown_menampilkan_tingkat_dan_mapel_berdasarkan_jenjang(): void
    {
        $guru = $this->user(2, 'Guru Dropdown');

        $this->actingAs($guru)
            ->get(route('guru.presensi.index'))
            ->assertOk()
            ->assertSee('data-jenjang="'.$this->sd->id_jenjang.'"', false)
            ->assertSee('data-jenjang="'.$this->smp->id_jenjang.'"', false)
            ->assertSee('Mulai Presensi');
    }

    public function test_siswa_jenjang_atau_kelas_lain_ditolak_saat_scan(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-02 08:00:00'));
        $guru = $this->user(2, 'Guru Scan');
        $siswaSatu = $this->user(3, 'Siswa Kelas Satu', $this->kelasSatu);
        $orangLuar = $this->user(3, 'Siswa SMP', $this->kelasTujuh);
        $sesi = $this->mulai($guru);

        $this->actingAs($guru)
            ->postJson(route('guru.presensi.proses', $sesi->id_sesi), ['token' => $orangLuar->qrPayload()])
            ->assertStatus(422)
            ->assertJsonPath('status', 'bukan_anggota');

        $this->assertDatabaseHas('presensi_siswa', [
            'id_sesi_presensi' => $sesi->id_sesi,
            'id_siswa' => $siswaSatu->id_user,
            'status' => 'belum_absen',
        ]);
        $this->assertDatabaseMissing('presensi_siswa', [
            'id_sesi_presensi' => $sesi->id_sesi,
            'id_siswa' => $orangLuar->id_user,
        ]);
    }

    public function test_scan_ganda_tidak_mengubah_waktu_scan(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-02 08:00:00'));
        $guru = $this->user(2, 'Guru Scan Ganda');
        $siswa = $this->user(3, 'Siswa Scan Ganda', $this->kelasSatu);
        $sesi = $this->mulai($guru);

        $route = route('guru.presensi.proses', $sesi->id_sesi);
        $this->actingAs($guru)->postJson($route, ['token' => $siswa->qrPayload()])
            ->assertOk()
            ->assertJsonPath('status', 'hadir');
        $waktuPertama = PresensiSiswa::where('id_sesi_presensi', $sesi->id_sesi)
            ->where('id_siswa', $siswa->id_user)
            ->value('waktu_scan');

        Carbon::setTestNow(Carbon::parse('2026-12-02 08:05:00'));
        $this->actingAs($guru)->postJson($route, ['token' => $siswa->qrPayload()])
            ->assertOk()
            ->assertJsonPath('status', 'duplikat')
            ->assertJsonPath('pesan', 'Siswa sudah absen.');

        $this->assertEquals(
            $waktuPertama,
            PresensiSiswa::where('id_sesi_presensi', $sesi->id_sesi)->where('id_siswa', $siswa->id_user)->value('waktu_scan')
        );
    }

    public function test_siswa_baru_muncul_setelah_sesi_dibuka_kembali(): void
    {
        $guru = $this->user(2, 'Guru Sinkron');
        $sesi = $this->mulai($guru);
        $siswaBaru = $this->user(3, 'Siswa Baru', $this->kelasSatu);

        $this->actingAs($guru)->post(route('guru.presensi.tutup', $sesi->id_sesi))->assertRedirect();
        $this->actingAs($guru)->post(route('guru.presensi.buka', $sesi->id_sesi))->assertRedirect();

        $this->assertDatabaseHas('presensi_siswa', [
            'id_sesi_presensi' => $sesi->id_sesi,
            'id_siswa' => $siswaBaru->id_user,
            'status' => 'belum_absen',
        ]);
    }

    public function test_sesi_lama_tidak_bisa_dibuka_kembali_atau_menyinkronkan_roster_baru(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 08:00:00'));
        $guru = $this->user(2, 'Guru Sesi Lama');
        $siswaLama = $this->user(3, 'Siswa Lama', $this->kelasSatu);
        $sesi = $this->mulai($guru);

        $this->actingAs($guru)
            ->post(route('guru.presensi.tutup', $sesi->id_sesi))
            ->assertRedirect();

        Carbon::setTestNow(Carbon::parse('2026-12-02 08:00:00'));
        $siswaBaru = $this->user(3, 'Siswa Baru Hari Ini', $this->kelasSatu);

        $this->actingAs($guru)
            ->post(route('guru.presensi.buka', $sesi->id_sesi))
            ->assertRedirect(route('guru.presensi.rekap', $sesi->id_sesi))
            ->assertSessionHasErrors('sesi');

        $this->assertSame('tutup', $sesi->fresh()->status);
        $this->assertDatabaseHas('presensi_siswa', [
            'id_sesi_presensi' => $sesi->id_sesi,
            'id_siswa' => $siswaLama->id_user,
        ]);
        $this->assertDatabaseMissing('presensi_siswa', [
            'id_sesi_presensi' => $sesi->id_sesi,
            'id_siswa' => $siswaBaru->id_user,
        ]);
    }

    public function test_menutup_sesi_mengubah_belum_absen_menjadi_alpa(): void
    {
        $guru = $this->user(2, 'Guru Tutup');
        $siswa = $this->user(3, 'Siswa Alpa', $this->kelasSatu);
        $sesi = $this->mulai($guru);

        $this->actingAs($guru)->post(route('guru.presensi.tutup', $sesi->id_sesi))->assertRedirect();

        $this->assertSame('tutup', $sesi->fresh()->status);
        $this->assertDatabaseHas('presensi_siswa', [
            'id_sesi_presensi' => $sesi->id_sesi,
            'id_siswa' => $siswa->id_user,
            'status' => 'alpa',
        ]);
        $this->actingAs($guru)
            ->postJson(route('guru.presensi.proses', $sesi->id_sesi), ['token' => $siswa->qrPayload()])
            ->assertStatus(422)
            ->assertJsonPath('status', 'sesi_ditutup');
    }

    public function test_guru_dapat_mengubah_status_manual_dan_keterangan(): void
    {
        $guru = $this->user(2, 'Guru Manual');
        $siswa = $this->user(3, 'Siswa Manual', $this->kelasSatu);
        $sesi = $this->mulai($guru);

        $this->actingAs($guru)
            ->patch(route('guru.presensi.siswa.status', [$sesi->id_sesi, $siswa->id_user]), [
                'status' => 'sakit',
                'keterangan' => 'Surat dokter diterima',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('presensi_siswa', [
            'id_sesi_presensi' => $sesi->id_sesi,
            'id_siswa' => $siswa->id_user,
            'status' => 'sakit',
            'keterangan' => 'Surat dokter diterima',
        ]);
    }

    public function test_guru_hanya_dapat_mengelola_sesinya_sendiri(): void
    {
        $pemilik = $this->user(2, 'Guru Pemilik');
        $guruLain = $this->user(2, 'Guru Lain');
        $sesi = $this->mulai($pemilik);

        $this->actingAs($guruLain)->get(route('guru.presensi.scan', $sesi->id_sesi))->assertForbidden();
        $this->actingAs($guruLain)->post(route('guru.presensi.tutup', $sesi->id_sesi))->assertForbidden();
    }

    public function test_laporan_harian_mengambil_mapel_dan_rekap_dari_sesi(): void
    {
        $guru = $this->user(2, 'Guru Laporan');
        $siswa = $this->user(3, 'Siswa Laporan', $this->kelasSatu);
        $sesi = $this->mulai($guru);
        PresensiSiswa::where('id_sesi_presensi', $sesi->id_sesi)
            ->where('id_siswa', $siswa->id_user)
            ->update(['status' => 'hadir', 'waktu_scan' => now()]);

        $this->actingAs($guru)
            ->get(route('guru.laporan-harian.edit', $sesi->id_sesi))
            ->assertOk()
            ->assertSee('Matematika')
            ->assertSee('Hadir');

        $payload = [
            'waktu_mulai' => '08:00',
            'waktu_selesai' => '09:00',
        ];
        $this->actingAs($guru)->put(route('guru.laporan-harian.update', $sesi->id_sesi), $payload)->assertRedirect();
        $this->actingAs($guru)->put(route('guru.laporan-harian.update', $sesi->id_sesi), $payload)->assertRedirect();

        $this->assertSame(1, LaporanHarian::where('id_sesi_presensi', $sesi->id_sesi)->count());
        $this->assertDatabaseHas('laporan_harian', [
            'id_sesi' => $sesi->id_sesi,
            'id_sesi_presensi' => $sesi->id_sesi,
            'id_guru' => $guru->id_user,
            'id_mapel' => $this->matematika->id_mapel,
            'waktu_mulai' => '08:00',
            'waktu_selesai' => '09:00',
        ]);
    }

    public function test_guru_tidak_dapat_mengisi_laporan_sesi_guru_lain(): void
    {
        $pemilik = $this->user(2, 'Guru Pemilik Laporan');
        $guruLain = $this->user(2, 'Guru Lain Laporan');
        $sesi = $this->mulai($pemilik);

        $this->actingAs($guruLain)->get(route('guru.laporan-harian.edit', $sesi->id_sesi))->assertForbidden();
    }

    private function mulai(User $guru): SesiPresensi
    {
        $this->actingAs($guru)
            ->post(route('guru.presensi.mulai'), [
                'id_jenjang' => $this->sd->id_jenjang,
                'id_tingkat_kelas' => $this->kelasSatu->id_tingkat,
                'id_mapel' => $this->matematika->id_mapel,
            ])
            ->assertRedirect();

        return SesiPresensi::firstOrFail();
    }

    private function user(int $tipe, string $nama, ?TingkatKelas $tingkat = null): User
    {
        return User::create([
            'nama' => $nama,
            'email' => strtolower(str_replace(' ', '', $nama)).'@example.com',
            'nisn' => str_pad((string) random_int(1, 999999999999), 12, '0', STR_PAD_LEFT),
            'password' => bcrypt('password123'),
            'id_tipeuser' => $tipe,
            'id_jenjang' => $tingkat?->id_jenjang,
            'id_tingkat_kelas' => $tingkat?->id_tingkat,
        ]);
    }
}
