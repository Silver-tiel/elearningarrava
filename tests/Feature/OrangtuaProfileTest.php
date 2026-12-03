<?php

namespace Tests\Feature;

use App\Models\MasterReferensi;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrangtuaProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware();
        $this->seed(MasterDataSeeder::class);
    }

    public function test_parent_profile_page_uses_existing_settings_view_and_update_route(): void
    {
        $parent = $this->createParent();

        $this->actingAs($parent)
            ->withViewErrors([])
            ->get(route('orangtua.profile'))
            ->assertOk()
            ->assertSee('Pengaturan Akun')
            ->assertSee('action="' . route('orangtua.profile.update') . '"', false);
    }

    public function test_parent_can_update_profile_from_profile_page(): void
    {
        $parent = $this->createParent();

        $this->actingAs($parent)
            ->put(route('orangtua.profile.update'), [
                'nama' => 'Nama Orang Tua Baru',
                'email' => 'parent.updated@example.test',
                'nomor_hp' => '081234567890',
            ])
            ->assertRedirect(route('orangtua.profile'))
            ->assertSessionHas('success');

        $this->assertSame('Nama Orang Tua Baru', $parent->fresh()->nama_pengguna);
        $this->assertSame('parent.updated@example.test', $parent->fresh()->email);
    }

    private function createParent(): User
    {
        return User::create([
            'nama_pengguna' => 'Orang Tua',
            'email' => 'parent@example.test',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_ORTU,
            'status_akun' => 'Aktif',
        ]);
    }
}
