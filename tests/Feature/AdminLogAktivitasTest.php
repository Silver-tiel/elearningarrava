<?php

namespace Tests\Feature;

use App\Models\LogAktivitas;
use App\Models\MasterReferensi;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminLogAktivitasTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterDataSeeder::class);
    }

    private function createUser(string $name, string $nisn, string $roleCode, ?string $jenjangKode = null): User
    {
        return User::create([
            'nama_pengguna' => $name,
            'email' => strtolower(str_replace(' ', '.', $name)) . '@arrava.test',
            'password' => 'password',
            'nisn' => $nisn,
            'kode_tipe_pengguna' => $roleCode,
            'kode_jenjang' => $jenjangKode,
            'status_akun' => 'Aktif',
        ]);
    }

    public function test_admin_dapat_memfilter_log_aktivitas_berdasarkan_role_dan_jenjang(): void
    {
        $admin = $this->createUser('Admin Log', 'ADM-LOG-001', MasterReferensi::PERAN_ADMIN);
        $jenjang = MasterReferensi::jenjang()->orderBy('urutan')->firstOrFail();
        $jenjangLain = MasterReferensi::jenjang()->where('kode_referensi', '!=', $jenjang->kode_referensi)->firstOrFail();

        $siswa = $this->createUser('Siswa Sesuai Filter', 'SIS-LOG-001', MasterReferensi::PERAN_SISWA, $jenjang->kode_referensi);
        $siswaLain = $this->createUser('Siswa Jenjang Lain', 'SIS-LOG-002', MasterReferensi::PERAN_SISWA, $jenjangLain->kode_referensi);
        $guru = $this->createUser('Guru Sesuai Jenjang', 'GURU-LOG-001', MasterReferensi::PERAN_GURU, $jenjang->kode_referensi);

        LogAktivitas::catat($siswa, 'Aktivitas siswa terfilter');
        LogAktivitas::catat($siswaLain, 'Aktivitas siswa jenjang lain');
        LogAktivitas::catat($guru, 'Catatan guru tidak termasuk filter');

        $response = $this->actingAs($admin)->get(route('admin.log-aktivitas', [
            'tipe' => 'siswa',
            'jenjang' => $jenjang->kode_referensi,
        ]));

        $response->assertOk()
            ->assertSee('Aktivitas siswa terfilter')
            ->assertDontSee('Aktivitas siswa jenjang lain')
            ->assertDontSee('Catatan guru tidak termasuk filter');
    }

    public function test_overview_menampilkan_log_admin_siswa_dan_guru(): void
    {
        $admin = $this->createUser('Admin Overview', 'ADM-OVERVIEW-001', MasterReferensi::PERAN_ADMIN);
        $siswa = $this->createUser('Siswa Overview', 'SIS-OVERVIEW-001', MasterReferensi::PERAN_SISWA);
        $guru = $this->createUser('Guru Overview', 'GURU-OVERVIEW-001', MasterReferensi::PERAN_GURU);

        LogAktivitas::catat($admin, 'Aksi admin overview');
        LogAktivitas::catat($siswa, 'Aksi siswa overview');
        LogAktivitas::catat($guru, 'Aksi guru overview');

        $response = $this->actingAs($admin)->get(route('admin.log-aktivitas', ['tipe' => 'overview']));

        $response->assertOk()
            ->assertSee('Overview')
            ->assertSee('Siswa')
            ->assertSee('Guru')
            ->assertSee('Aksi admin overview')
            ->assertSee('Aksi siswa overview')
            ->assertSee('Aksi guru overview');
    }

    public function test_log_aktivitas_admin_tidak_dapat_diakses_guru(): void
    {
        $guru = $this->createUser('Guru Bukan Admin', 'GURU-LOG-002', MasterReferensi::PERAN_GURU);

        $this->actingAs($guru)
            ->get(route('admin.log-aktivitas'))
            ->assertForbidden();
    }
}
