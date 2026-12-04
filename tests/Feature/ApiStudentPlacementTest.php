<?php

namespace Tests\Feature;

use App\Models\MasterReferensi;
use App\Models\OrangtuaSiswa;
use App\Models\TingkatKelas;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\TingkatKelasSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiStudentPlacementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware();
        $this->seed(MasterDataSeeder::class);
        $this->seed(TingkatKelasSeeder::class);
    }

    public function test_admin_can_update_a_students_jenjang_and_level_through_the_api(): void
    {
        $student = $this->createUser('Siswa SD', MasterReferensi::PERAN_SISWA);
        $admin = $this->createUser('Admin', MasterReferensi::PERAN_ADMIN);
        $level = TingkatKelas::where('kode_jenjang', MasterReferensi::JENJANG_SMP)
            ->firstOrFail();

        $this->actingAs($admin)
            ->patchJson(route('api.students.update-jenjang', $student->id_pengguna), [
                'kode_jenjang' => MasterReferensi::JENJANG_SMP,
                'kode_tingkat_kelas' => $level->kode_tingkat_kelas,
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'jenjang' => 'SMP',
                'kode_tingkat_kelas' => $level->kode_tingkat_kelas,
                'nama_tingkat_kelas' => $level->nama_tingkat_kelas,
            ]);

        $this->assertSame(
            MasterReferensi::JENJANG_SMP,
            $student->fresh()->kode_jenjang
        );
        $this->assertSame($level->kode_tingkat_kelas, $student->fresh()->kode_tingkat_kelas);
    }

    public function test_api_rejects_a_level_that_does_not_belong_to_the_selected_jenjang(): void
    {
        $student = $this->createUser('Siswa SD', MasterReferensi::PERAN_SISWA);
        $admin = $this->createUser('Admin', MasterReferensi::PERAN_ADMIN);
        $level = TingkatKelas::where('kode_jenjang', MasterReferensi::JENJANG_SD)
            ->firstOrFail();

        $this->actingAs($admin)
            ->patchJson(route('api.students.update-jenjang', $student->id_pengguna), [
                'kode_jenjang' => MasterReferensi::JENJANG_SMP,
                'kode_tingkat_kelas' => $level->kode_tingkat_kelas,
            ])
            ->assertUnprocessable();

        $this->assertSame(
            MasterReferensi::JENJANG_SD,
            $student->fresh()->kode_jenjang
        );
    }

    public function test_admin_can_load_student_details_with_linked_parent_names(): void
    {
        $student = $this->createUser('Siswa SD', MasterReferensi::PERAN_SISWA);
        $student->update(['nisn' => '1234567890']);
        $parent = $this->createUser('Orang Tua Siswa', MasterReferensi::PERAN_ORTU);
        $admin = $this->createUser('Admin', MasterReferensi::PERAN_ADMIN);
        OrangtuaSiswa::create([
            'id_orangtua' => $parent->id_pengguna,
            'id_siswa' => $student->id_pengguna,
        ]);

        $this->actingAs($admin)
            ->getJson(route('api.students.show', $student->id_pengguna))
            ->assertOk()
            ->assertJsonPath('data.id_pengguna', $student->id_pengguna)
            ->assertJsonPath('data.nama_pengguna', 'Siswa SD')
            ->assertJsonPath('data.nisn', '1234567890')
            ->assertJsonPath('data.orangtua.0', 'Orang Tua Siswa');
    }

    public function test_admin_can_change_student_status_through_the_api(): void
    {
        $student = $this->createUser('Siswa SD', MasterReferensi::PERAN_SISWA);
        $admin = $this->createUser('Admin', MasterReferensi::PERAN_ADMIN);

        $this->actingAs($admin)
            ->patchJson(route('api.students.update-status', $student->id_pengguna), [
                'status' => 'Nonaktif',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame('Nonaktif', $student->fresh()->status_akun);

        $this->patchJson(route('api.students.update-status', $student->id_pengguna), [
            'status' => 'Aktif',
        ])->assertOk();

        $this->assertSame('Aktif', $student->fresh()->status_akun);
    }

    private function createUser(string $name, string $roleCode): User
    {
        return User::create([
            'nama_pengguna' => $name,
            'email' => strtolower(str_replace(' ', '.', $name)).'@example.test',
            'password' => bcrypt('password'),
            'kode_tipe_pengguna' => $roleCode,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
        ]);
    }
}
