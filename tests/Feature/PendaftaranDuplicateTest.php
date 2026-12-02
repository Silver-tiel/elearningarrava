<?php

namespace Tests\Feature;

use App\Models\MasterReferensi;
use App\Models\TingkatKelas;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\TingkatKelasSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PendaftaranDuplicateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterDataSeeder::class);
        $this->seed(TingkatKelasSeeder::class);
    }

    public function test_duplicate_name_and_email_are_rejected(): void
    {
        $kelasSma = TingkatKelas::where('kode_jenjang', MasterReferensi::JENJANG_SMA)->firstOrFail();

        User::create([
            'nama_pengguna' => 'User Lama',
            'email' => 'lama@example.com',
            'password' => bcrypt('password123'),
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_tingkat_kelas' => $kelasSma->kode_tingkat_kelas,
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
        ]);

        $response = $this->from('/pendaftaran')->post('/pendaftaran', [
            'nama_pengguna' => 'User Lama',
            'email' => 'lama@example.com',
            'nisn' => '1234567899',
            'nomor_handphone' => '081234567890',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_tingkat_kelas' => $kelasSma->kode_tingkat_kelas,
        ]);

        $response->assertSessionHasErrors(['email']);
    }
}
