<?php

namespace Tests\Feature;

use App\Models\MasterReferensi;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class LogoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterDataSeeder::class);
    }

    public function test_logout_via_post_berhasil_dan_redirect_ke_login(): void
    {
        $user = User::create([
            'nama_pengguna' => 'Test User',
            'email' => 'user@example.com',
            'password' => bcrypt('password123'),
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
        ]);

        $this->actingAs($user);
        $this->assertTrue(Auth::check());

        $response = $this->post('/logout');

        $response->assertRedirect('/login');
        $this->assertFalse(Auth::check());
    }

    public function test_logout_via_get_berhasil_dan_redirect_ke_login(): void
    {
        $user = User::create([
            'nama_pengguna' => 'Test User 2',
            'email' => 'user2@example.com',
            'password' => bcrypt('password123'),
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
        ]);

        $this->actingAs($user);
        $this->assertTrue(Auth::check());

        $response = $this->get('/logout');

        $response->assertRedirect('/login');
        $this->assertFalse(Auth::check());
    }

    public function test_logout_saat_tidak_login_tetap_redirect_ke_login(): void
    {
        $response = $this->post('/logout');
        $response->assertRedirect('/login');

        $responseGet = $this->get('/logout');
        $responseGet->assertRedirect('/login');
    }
}

