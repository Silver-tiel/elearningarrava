<?php

namespace Tests\Feature;

use App\Models\Jenjang;
use App\Models\LogAktivitas;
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

    private function createUser(string $name, string $nisn, int $type, ?int $jenjangId = null): User
    {
        return User::create([
            'nama' => $name,
            'email' => strtolower(str_replace(' ', '.', $name)) . '@arrava.test',
            'password' => 'password',
            'nisn' => $nisn,
            'id_tipeuser' => $type,
            'id_jenjang' => $jenjangId,
            'status_akun' => 'Aktif',
        ]);
    }

    public function test_admin_dapat_memfilter_log_aktivitas_berdasarkan_role_dan_jenjang(): void
    {
        $admin = $this->createUser('Admin Log', 'ADM-LOG-001', 1);
        $jenjang = Jenjang::query()->orderBy('id_jenjang')->firstOrFail();
        $jenjangLain = Jenjang::query()->where('id_jenjang', '!=', $jenjang->id_jenjang)->firstOrFail();

        $siswa = $this->createUser('Siswa Sesuai Filter', 'SIS-LOG-001', 3, $jenjang->id_jenjang);
        $siswaLain = $this->createUser('Siswa Jenjang Lain', 'SIS-LOG-002', 3, $jenjangLain->id_jenjang);
        $guru = $this->createUser('Guru Sesuai Jenjang', 'GURU-LOG-001', 2, $jenjang->id_jenjang);

        LogAktivitas::catat($siswa, 'Aktivitas siswa terfilter');
        LogAktivitas::catat($siswaLain, 'Aktivitas siswa jenjang lain');
        LogAktivitas::catat($guru, 'Catatan guru tidak termasuk filter');

        $response = $this->actingAs($admin)->get(route('admin.log-aktivitas', [
            'tipe' => 'siswa',
            'jenjang' => $jenjang->id_jenjang,
        ]));

        $response->assertOk()
            ->assertSee('Aktivitas siswa terfilter')
            ->assertDontSee('Aktivitas siswa jenjang lain')
            ->assertDontSee('Catatan guru tidak termasuk filter');
    }

    public function test_overview_menampilkan_log_admin_siswa_dan_guru(): void
    {
        $admin = $this->createUser('Admin Overview', 'ADM-OVERVIEW-001', 1);
        $siswa = $this->createUser('Siswa Overview', 'SIS-OVERVIEW-001', 3);
        $guru = $this->createUser('Guru Overview', 'GURU-OVERVIEW-001', 2);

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
        $guru = $this->createUser('Guru Bukan Admin', 'GURU-LOG-002', 2);

        $this->actingAs($guru)
            ->get(route('admin.log-aktivitas'))
            ->assertForbidden();
    }
}
