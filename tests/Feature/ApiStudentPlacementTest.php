<?php

namespace Tests\Feature;

use App\Models\MasterReferensi;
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
