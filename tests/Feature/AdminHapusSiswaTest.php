<?php

namespace Tests\Feature;

use App\Models\MasterReferensi;
use App\Models\OrangtuaSiswa;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminHapusSiswaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterDataSeeder::class);
    }

    private function createUser(string $name, string $email, string $role): User
    {
        return User::create([
            'nama_pengguna' => $name,
            'email' => $email,
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => $role,
        ]);
    }

    public function test_deleting_student_also_deletes_parent_who_has_no_other_students(): void
    {
        $admin = $this->createUser('Admin Hapus', 'admin-hapus@example.test', MasterReferensi::PERAN_ADMIN);
        $parent = $this->createUser('Orang Tua Tunggal', 'parent-single@example.test', MasterReferensi::PERAN_ORTU);
        $student = $this->createUser('Siswa Tunggal', 'student-single@example.test', MasterReferensi::PERAN_SISWA);
        OrangtuaSiswa::create([
            'id_orangtua' => $parent->id_pengguna,
            'id_siswa' => $student->id_pengguna,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.daftar_siswa'))
            ->assertOk()
            ->assertSee(route('admin.siswa.destroy', $student->id_pengguna))
            ->assertSee('Hapus')
            ->assertSee('Hapus Akun Siswa?')
            ->assertDontSee('return confirm(');

        $response = $this->actingAs($admin)
            ->delete(route('admin.siswa.destroy', $student->id_pengguna));

        $response->assertRedirect(route('admin.daftar_siswa'));
        $response->assertSessionHas('success');
        $this->assertDatabaseMissing('pengguna', ['id_pengguna' => $student->id_pengguna]);
        $this->assertDatabaseMissing('pengguna', ['id_pengguna' => $parent->id_pengguna]);
        $this->assertDatabaseMissing('orangtua_siswa', ['id_orangtua' => $parent->id_pengguna]);
    }

    public function test_deleting_student_keeps_parent_who_still_has_another_student(): void
    {
        $admin = $this->createUser('Admin Anak', 'admin-anak@example.test', MasterReferensi::PERAN_ADMIN);
        $parent = $this->createUser('Orang Tua Bersama', 'parent-shared@example.test', MasterReferensi::PERAN_ORTU);
        $studentToDelete = $this->createUser('Siswa Dihapus', 'student-delete@example.test', MasterReferensi::PERAN_SISWA);
        $remainingStudent = $this->createUser('Siswa Tersisa', 'student-keep@example.test', MasterReferensi::PERAN_SISWA);

        foreach ([$studentToDelete, $remainingStudent] as $student) {
            OrangtuaSiswa::create([
                'id_orangtua' => $parent->id_pengguna,
                'id_siswa' => $student->id_pengguna,
            ]);
        }

        $response = $this->actingAs($admin)
            ->delete(route('admin.siswa.destroy', $studentToDelete->id_pengguna));

        $response->assertRedirect(route('admin.daftar_siswa'));
        $this->assertDatabaseMissing('pengguna', ['id_pengguna' => $studentToDelete->id_pengguna]);
        $this->assertDatabaseHas('pengguna', ['id_pengguna' => $parent->id_pengguna]);
        $this->assertDatabaseHas('pengguna', ['id_pengguna' => $remainingStudent->id_pengguna]);
        $this->assertDatabaseHas('orangtua_siswa', [
            'id_orangtua' => $parent->id_pengguna,
            'id_siswa' => $remainingStudent->id_pengguna,
        ]);
    }
}
