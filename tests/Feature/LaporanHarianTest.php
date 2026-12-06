<?php

namespace Tests\Feature;

use App\Models\Kelas;
use App\Models\Mapel;
use App\Models\MasterReferensi;
use App\Models\Presensi;
use App\Models\SesiPresensi;
use App\Models\TingkatKelas;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LaporanHarianTest extends TestCase
{
    use RefreshDatabase;

    private string $kodeJenjang;

    private TingkatKelas $tingkat;

    private Mapel $mapel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterDataSeeder::class);

        $this->kodeJenjang = MasterReferensi::JENJANG_SD;
        $this->tingkat = TingkatKelas::firstOrCreate(
            ['kode_tingkat_kelas' => 'KLS-01'],
            [
                'kode_jenjang' => $this->kodeJenjang,
                'nama_tingkat_kelas' => 'Kelas 1',
                'urutan_tingkat' => 1,
                'status_aktif' => true,
            ]
        );
        $this->mapel = Mapel::firstOrFail();
    }

    public function test_rekap_satu_sesi_menyimpan_jam_nilai_dan_bintang(): void
    {
        $guru = $this->user(MasterReferensi::PERAN_GURU, 'Guru Satu');
        [$sesi, $siswa] = $this->buatSesi($guru);
        Presensi::where('kode_sesi', $sesi->kode_sesi)
            ->where('id_siswa', $siswa->id_pengguna)
            ->update(['status_kehadiran' => 'hadir', 'waktu_scan' => now()]);

        $this->actingAs($guru)
            ->get(route('guru.laporan-harian.edit', $sesi->kode_sesi))
            ->assertRedirect(route('guru.presensi.rekap', $sesi->kode_sesi));

        $this->actingAs($guru)
            ->put(route('guru.laporan-harian.update', $sesi->kode_sesi), [
                'waktu_mulai' => '08:00',
                'waktu_selesai' => '09:30',
                'nilai' => [$siswa->id_pengguna => 87.5],
                'catatan_penilaian' => [$siswa->id_pengguna => 'Mampu memahami materi dengan baik.'],
                'id_siswa_bintang' => $siswa->id_pengguna,
            ])
            ->assertRedirect(route('guru.presensi.rekap', $sesi->kode_sesi));

        $this->assertDatabaseHas('sesi_presensi', [
            'kode_sesi' => $sesi->kode_sesi,
            'id_guru' => $guru->id_pengguna,
            'kode_mapel' => $this->mapel->kode_mapel,
            'waktu_mulai' => '08:00',
            'waktu_selesai' => '09:30',
        ]);
        $this->assertDatabaseHas('presensi', [
            'kode_sesi' => $sesi->kode_sesi,
            'id_siswa' => $siswa->id_pengguna,
            'nilai_presensi' => 87.5,
            'catatan_penilaian' => 'Mampu memahami materi dengan baik.',
            'status_bintang' => true,
        ]);
    }

    public function test_laporan_guru_menampilkan_deskripsi_kelas_dan_catatan_penilaian(): void
    {
        $guru = $this->user(MasterReferensi::PERAN_GURU, 'Guru Deskripsi');
        [$sesi, $siswa] = $this->buatSesi($guru);
        $kelas = Kelas::create([
            'nama_kelas' => 'Kelas Eksperimen',
            'kode_jenjang' => $this->kodeJenjang,
            'kode_tingkat_kelas' => $this->tingkat->kode_tingkat_kelas,
            'tahun_ajaran' => '2026/2027',
            'deskripsi_kelas' => 'Kelas berfokus pada pemahaman konsep.',
        ]);
        $sesi->update(['kode_kelas' => $kelas->kode_kelas]);
        Presensi::where('kode_sesi', $sesi->kode_sesi)
            ->where('id_siswa', $siswa->id_pengguna)
            ->update(['catatan_penilaian' => 'Perlu latihan tambahan.']);

        $this->actingAs($guru)
            ->get(route('guru.presensi.index', ['tab' => 'pelaporan']))
            ->assertOk()
            ->assertSee('Kelas berfokus pada pemahaman konsep.');

        $this->actingAs($guru)
            ->get(route('guru.presensi.rekap', $sesi->kode_sesi))
            ->assertOk()
            ->assertSee('Kelas berfokus pada pemahaman konsep.')
            ->assertSee('Perlu latihan tambahan.');

        $admin = $this->user(MasterReferensi::PERAN_ADMIN, 'Admin Deskripsi');
        $this->actingAs($admin)
            ->get(route('admin.laporan-harian'))
            ->assertOk()
            ->assertSee('Kelas berfokus pada pemahaman konsep.');

        $this->actingAs($admin)
            ->get(route('admin.laporan-harian.export', ['tanggal' => $sesi->tanggal_sesi->toDateString()]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_halaman_laporan_guru_membuka_tab_rekap(): void
    {
        $guru = $this->user(MasterReferensi::PERAN_GURU, 'Guru Satu');

        $this->actingAs($guru)
            ->get(route('guru.laporan-harian.index'))
            ->assertRedirect(route('guru.presensi.index', ['tab' => 'pelaporan']));
    }

    public function test_sesi_guru_tidak_memerlukan_penugasan_kelas_manual(): void
    {
        $guru = $this->user(MasterReferensi::PERAN_GURU, 'Guru Dua');
        [$sesi] = $this->buatSesi($guru);

        $this->actingAs($guru)
            ->put(route('guru.laporan-harian.update', $sesi->kode_sesi), [
                'waktu_mulai' => '08:00',
                'waktu_selesai' => '09:30',
            ])
            ->assertRedirect(route('guru.presensi.rekap', $sesi->kode_sesi));

        $this->assertDatabaseHas('sesi_presensi', [
            'kode_sesi' => $sesi->kode_sesi,
            'id_guru' => $guru->id_pengguna,
            'waktu_mulai' => '08:00',
            'waktu_selesai' => '09:30',
        ]);
    }

    public function test_siswa_yang_tidak_hadir_tidak_bisa_dipilih_sebagai_bintang(): void
    {
        $guru = $this->user(MasterReferensi::PERAN_GURU, 'Guru Tiga');
        [$sesi, $siswa] = $this->buatSesi($guru);
        Presensi::where('kode_sesi', $sesi->kode_sesi)
            ->where('id_siswa', $siswa->id_pengguna)
            ->update(['status_kehadiran' => 'izin']);

        $this->actingAs($guru)
            ->from(route('guru.presensi.rekap', $sesi->kode_sesi))
            ->put(route('guru.laporan-harian.update', $sesi->kode_sesi), [
                'waktu_mulai' => '08:00',
                'waktu_selesai' => '09:30',
                'id_siswa_bintang' => $siswa->id_pengguna,
            ])
            ->assertSessionHasErrors('id_siswa_bintang');

        $this->actingAs($guru)
            ->from(route('guru.presensi.rekap', $sesi->kode_sesi))
            ->put(route('guru.laporan-harian.update', $sesi->kode_sesi), [
                'waktu_mulai' => '08:00',
                'waktu_selesai' => '09:30',
                'catatan_penilaian' => [$siswa->id_pengguna => 'Catatan untuk siswa izin.'],
            ])
            ->assertSessionHasErrors('catatan_penilaian');

        $this->assertNull($sesi->fresh()->waktu_mulai);
    }

    public function test_admin_dapat_melihat_rekap_dan_guru_tidak_dapat_mengaksesnya(): void
    {
        $guru = $this->user(MasterReferensi::PERAN_GURU, 'Guru Empat');
        $admin = $this->user(MasterReferensi::PERAN_ADMIN, 'Admin Satu');
        [$sesi, $siswa] = $this->buatSesi($guru);

        $this->actingAs($guru)
            ->put(route('guru.laporan-harian.update', $sesi->kode_sesi), [
                'waktu_mulai' => '08:00',
                'waktu_selesai' => '09:30',
                'id_siswa_bintang' => $siswa->id_pengguna,
            ])
            ->assertRedirect();

        $this->actingAs($guru)->get(route('admin.laporan-harian'))->assertForbidden();

        $this->actingAs($admin)
            ->get(route('admin.laporan-harian'))
            ->assertOk()
            ->assertSee('Guru Empat')
            ->assertSee('Kelas 1')
            ->assertSee($this->mapel->nama_mapel)
            ->assertSee('Siswa Aktif');
    }

    private function user(string $role, string $name): User
    {
        return User::create([
            'nama_pengguna' => $name,
            'email' => strtolower(str_replace(' ', '.', $name)).'@example.com',
            'nisn' => str_pad((string) (abs(crc32($name)) % 10000000000), 10, '0', STR_PAD_LEFT),
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => $role,
            'status_akun' => 'Aktif',
        ]);
    }

    private function buatSesi(User $guru): array
    {
        $siswa = $this->user(MasterReferensi::PERAN_SISWA, 'Siswa Aktif');
        $siswa->forceFill([
            'kode_jenjang' => $this->kodeJenjang,
            'kode_tingkat_kelas' => $this->tingkat->kode_tingkat_kelas,
        ])->save();

        $sesi = SesiPresensi::create([
            'kode_kelas' => null,
            'kode_jenjang' => $this->kodeJenjang,
            'kode_tingkat_kelas' => $this->tingkat->kode_tingkat_kelas,
            'kode_mapel' => $this->mapel->kode_mapel,
            'id_guru' => $guru->id_pengguna,
            'judul_sesi' => 'Presensi hari ini',
            'tanggal_sesi' => now()->toDateString(),
            'status_sesi' => 'tutup',
        ]);
        Presensi::create([
            'kode_sesi' => $sesi->kode_sesi,
            'id_siswa' => $siswa->id_pengguna,
            'status_kehadiran' => 'hadir',
            'waktu_scan' => now(),
        ]);

        return [$sesi, $siswa];
    }
}
