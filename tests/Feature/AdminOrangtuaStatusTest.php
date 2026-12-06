<?php

namespace Tests\Feature;

use App\Models\MasterReferensi;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminOrangtuaStatusTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterDataSeeder::class);
    }

    public function test_admin_can_activate_new_parent_account(): void
    {
        $admin = $this->createUser('Admin Akun', 'admin-akun@example.test', MasterReferensi::PERAN_ADMIN, 'Aktif');
        $parent = $this->createUser('Orang Tua Baru', 'parent-new@example.test', MasterReferensi::PERAN_ORTU, 'Nonaktif');

        $this->actingAs($admin)
            ->get(route('admin.orangtua'))
            ->assertOk()
            ->assertSee('Nonaktif')
            ->assertSee('Aktifkan Akun');

        $this->actingAs($admin)
            ->patch(route('admin.orangtua.status', $parent->id_pengguna), ['status' => 'Aktif'])
            ->assertRedirect(route('admin.orangtua'));

        $this->assertSame('Aktif', $parent->fresh()->status_akun);

        Auth::logout();
        $this->post(route('login.submit'), [
            'email' => $parent->email,
            'password' => 'password123',
        ])->assertRedirect(route('login.otp'));
    }

    private function createUser(string $name, string $email, string $role, string $status): User
    {
        return User::create([
            'nama_pengguna' => $name,
            'email' => $email,
            'password' => Hash::make('password123'),
            'kode_tipe_pengguna' => $role,
            'status_akun' => $status,
        ]);
    }
}
