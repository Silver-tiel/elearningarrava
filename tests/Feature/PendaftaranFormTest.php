<?php

namespace Tests\Feature;

use App\Models\MasterReferensi;
use App\Models\TingkatKelas;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\TingkatKelasSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PendaftaranFormTest extends TestCase
{
    use RefreshDatabase;

    private string $kodeTingkatSd;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterDataSeeder::class);
        $this->seed(TingkatKelasSeeder::class);
        $this->kodeTingkatSd = TingkatKelas::where('kode_jenjang', MasterReferensi::JENJANG_SD)->firstOrFail()->kode_tingkat_kelas;
    }

    private function dataValid(array $ubah = []): array
    {
        return array_merge([
            'nama' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'nisn' => '1234567890',
            'nomor_handphone' => '081234567890',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'id_jenjang' => MasterReferensi::JENJANG_SD,
            'id_tingkat_kelas' => $this->kodeTingkatSd,
        ], $ubah);
    }

    public function test_nama_kolom_di_formulir_sama_dengan_yang_divalidasi_controller(): void
    {
        $html = $this->get('/pendaftaran')->assertOk()->getContent();

        foreach (array_keys($this->dataValid()) as $field) {
            $this->assertStringContainsString(
                'name="' . $field . '"',
                $html,
                "Formulir pendaftaran tidak punya kolom bernama '{$field}'."
            );
        }
    }

    public function test_pendaftaran_siswa_berhasil_dan_langsung_punya_token_qr(): void
    {
        $this->post('/pendaftaran', $this->dataValid())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('pendaftaran.otp'));
        $this->assertDatabaseCount('pengguna', 0);
        $this->post(route('pendaftaran.otp.verify'), ['code' => $this->latestRegistrationCode()])
            ->assertRedirect('/login');

        $siswa = User::where('email', 'budi@example.com')->firstOrFail();

        $this->assertSame(MasterReferensi::PERAN_SISWA, $siswa->kode_tipe_pengguna);
        $this->assertSame('081234567890', $siswa->nomor_hp);
        $this->assertNotEmpty($siswa->token_qr);
        $this->assertSame(36, strlen($siswa->token_qr));
        $this->assertNotNull($siswa->waktu_buat_qr);
    }

    public function test_kode_bisa_dikirim_ulang_setelah_satu_menit_dan_membatalkan_kode_lama(): void
    {
        $this->freezeTime();
        $this->post('/pendaftaran', $this->dataValid())->assertRedirect(route('pendaftaran.otp'));
        $firstCode = $this->latestRegistrationCode();
        $this->get(route('pendaftaran.otp'))
            ->assertOk()->assertSee('budi@example.com')->assertSee('data-wait="60"', false);
        $this->post(route('pendaftaran.otp.verify'), ['code' => $firstCode === '000000' ? '000001' : '000000'])
            ->assertSessionHasErrors('code');
        $this->post(route('pendaftaran.otp.resend'))->assertSessionHasErrors('resend');
        $this->assertSame($firstCode, $this->latestRegistrationCode());

        $this->travel(60)->seconds();
        $this->get(route('pendaftaran.otp'))->assertSee('data-wait="0"', false);
        $this->post(route('pendaftaran.otp.resend'))->assertSessionHas('status', 'Kode baru sudah dikirim.');
        $this->get(route('pendaftaran.otp'))->assertSee('data-wait="60"', false);
        $this->post(route('pendaftaran.otp.verify'), ['code' => $firstCode])->assertSessionHasErrors('code');
        $this->assertDatabaseCount('pengguna', 0);

        $payload = ['code' => $this->latestRegistrationCode()];
        $this->post(route('pendaftaran.otp.verify'), $payload)->assertRedirect('/login');
        $this->post(route('pendaftaran.otp.verify'), $payload)->assertRedirect(route('pendaftaran'));
        $this->assertDatabaseCount('pengguna', 1);
    }

    public function test_kode_kedaluwarsa_tidak_membuat_akun(): void
    {
        $this->post('/pendaftaran', $this->dataValid())->assertRedirect(route('pendaftaran.otp'));
        $this->travel(5)->minutes();
        $this->post(route('pendaftaran.otp.verify'), ['code' => $this->latestRegistrationCode()])
            ->assertSessionHasErrors('code');
        $this->assertDatabaseCount('pengguna', 0);
    }

    public function test_nomor_handphone_kosong_ditolak(): void
    {
        $this->from('/pendaftaran')
            ->post('/pendaftaran', $this->dataValid(['nomor_handphone' => '']))
            ->assertSessionHasErrors('nomor_handphone');

        $this->assertSame(0, User::count());
    }
}
