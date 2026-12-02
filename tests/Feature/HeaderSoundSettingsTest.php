<?php

namespace Tests\Feature;

use App\Models\MasterReferensi;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HeaderSoundSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterDataSeeder::class);
    }

    public function test_header_siswa_memiliki_komponen_pengaturan_suara(): void
    {
        $siswa = User::create([
            'nama_pengguna' => 'Siswa Test',
            'email' => 'siswa@example.com',
            'password' => bcrypt('password123'),
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
        ]);

        $response = $this->actingAs($siswa)->get('/siswa/dashboard');

        $response->assertStatus(200);
        $response->assertSee('id="soundSettingsContainer"', false);
        $response->assertSee('id="soundSettingsTrigger"', false);
        $response->assertSee('Pengaturan Suara');
        $response->assertSee('id="soundVolumeRange"', false);
        $response->assertSee('Uji Efek Suara');
    }

    public function test_view_sound_settings_component_dapat_dirender_langsung(): void
    {
        $rendered = view('components.sound-settings')->render();

        $this->assertStringContainsString('soundSettingsContainer', $rendered);
        $this->assertStringContainsString('soundVolumeRange', $rendered);
        $this->assertStringContainsString('soundToggleCheckbox', $rendered);
        $this->assertStringContainsString('Uji Efek Suara', $rendered);
    }
}

