<?php

namespace Tests\Feature;

use App\Models\MasterReferensi;
use App\Models\TingkatKelas;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\TingkatKelasSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BulkStudentJenjangTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware();
        $this->seed(MasterDataSeeder::class);
        $this->seed(TingkatKelasSeeder::class);
    }

    public function test_admin_can_load_student_list_with_filter_count(): void
    {
        $this->createUser('Siswa SD', MasterReferensi::PERAN_SISWA, MasterReferensi::JENJANG_SD);
        $admin = $this->createUser('Admin', MasterReferensi::PERAN_ADMIN, MasterReferensi::JENJANG_SD);

        $this->withViewErrors([])
            ->actingAs($admin)
            ->get(route('admin.daftar_siswa'))
            ->assertOk()
            ->assertSee('Terapkan ke semua hasil filter (1 siswa)')
            ->assertSee('Jenjang tujuan')
            ->assertSee('method="POST"', false)
            ->assertSee('action="' . route('admin.siswa.jenjang.massal') . '">', false)
            ->assertSee('name="_token"', false);
    }

    public function test_admin_status_update_returns_refreshed_student_counts(): void
    {
        $this->createUser('Siswa Aktif', MasterReferensi::PERAN_SISWA, MasterReferensi::JENJANG_SD, 'Aktif');
        $inactiveStudent = $this->createUser('Siswa Nonaktif', MasterReferensi::PERAN_SISWA, MasterReferensi::JENJANG_SD, 'Nonaktif');
        $admin = $this->createUser('Admin', MasterReferensi::PERAN_ADMIN, MasterReferensi::JENJANG_SD);

        $this->actingAs($admin)
            ->patchJson(route('admin.siswa.status', $inactiveStudent->id_pengguna), ['status' => 'Aktif'])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'total_aktif' => 2,
                'total_nonaktif' => 0,
            ]);

        $this->assertSame('Aktif', $inactiveStudent->fresh()->status_akun);
    }

    public function test_admin_can_update_only_selected_student_accounts(): void
    {
        $selectedStudent = $this->createUser('Siswa Dipilih', MasterReferensi::PERAN_SISWA, MasterReferensi::JENJANG_SD);
        $otherStudent = $this->createUser('Siswa Lain', MasterReferensi::PERAN_SISWA, MasterReferensi::JENJANG_SD);
        $admin = $this->createUser('Admin', MasterReferensi::PERAN_ADMIN, MasterReferensi::JENJANG_SD);
        $kelasSmp = TingkatKelas::where('kode_jenjang', MasterReferensi::JENJANG_SMP)->firstOrFail();

        $this->post(route('admin.siswa.jenjang.massal'), [
            'kode_jenjang' => MasterReferensi::JENJANG_SMP,
            'kode_tingkat_kelas' => $kelasSmp->kode_tingkat_kelas,
            'all_filtered' => '0',
            'student_ids' => [$selectedStudent->id_pengguna],
        ])->assertRedirect(route('admin.daftar_siswa'))
            ->assertSessionHas('success');

        $this->assertSame(MasterReferensi::JENJANG_SMP, $selectedStudent->fresh()->kode_jenjang);
        $this->assertSame(MasterReferensi::JENJANG_SD, $otherStudent->fresh()->kode_jenjang);
        $this->assertSame(MasterReferensi::JENJANG_SD, $admin->fresh()->kode_jenjang);
    }

    public function test_admin_can_update_all_students_matching_current_filters(): void
    {
        $matchingStudent = $this->createUser('Siswa SD Aktif', MasterReferensi::PERAN_SISWA, MasterReferensi::JENJANG_SD, 'Aktif');
        $otherGradeStudent = $this->createUser('Siswa SMP Aktif', MasterReferensi::PERAN_SISWA, MasterReferensi::JENJANG_SMP, 'Aktif');
        $inactiveStudent = $this->createUser('Siswa SD Nonaktif', MasterReferensi::PERAN_SISWA, MasterReferensi::JENJANG_SD, 'Nonaktif');
        $kelasSmp = TingkatKelas::where('kode_jenjang', MasterReferensi::JENJANG_SMP)->firstOrFail();

        $this->post(route('admin.siswa.jenjang.massal'), [
            'kode_jenjang' => MasterReferensi::JENJANG_SMP,
            'kode_tingkat_kelas' => $kelasSmp->kode_tingkat_kelas,
            'all_filtered' => '1',
            'kelas' => 'SD',
            'status' => 'Aktif',
        ])->assertRedirect(route('admin.daftar_siswa', ['kelas' => 'SD', 'status' => 'Aktif']))
            ->assertSessionHas('success');

        $this->assertSame(MasterReferensi::JENJANG_SMP, $matchingStudent->fresh()->kode_jenjang);
        $this->assertSame(MasterReferensi::JENJANG_SMP, $otherGradeStudent->fresh()->kode_jenjang);
        $this->assertSame(MasterReferensi::JENJANG_SD, $inactiveStudent->fresh()->kode_jenjang);
    }

    private function createUser(string $name, string $roleCode, ?string $jenjangKode, ?string $status = 'Aktif'): User
    {
        return User::create([
            'nama_pengguna' => $name,
            'email' => strtolower(str_replace(' ', '.', $name)) . '@example.test',
            'password' => bcrypt('password'),
            'kode_tipe_pengguna' => $roleCode,
            'kode_jenjang' => $jenjangKode,
            'status_akun' => $status,
        ]);
    }
}
