<?php

namespace Tests\Feature;

use App\Models\MasterReferensi;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminGuruAccountTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterDataSeeder::class);
        Storage::fake('public');
    }

    private function createAdmin(): User
    {
        return User::create([
            'nama_pengguna' => 'Admin Test',
            'email' => 'admin_' . Str::random(8) . '@arrava.id',
            'password' => Hash::make('password'),
            'kode_identitas_lain' => 'ADM-' . Str::random(8),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_ADMIN,
            'status_akun' => 'Aktif',
        ]);
    }

    public function test_admin_dapat_melihat_halaman_tambah_guru_dengan_input_akun(): void
    {
        $admin = $this->createAdmin();

        $response = $this->actingAs($admin)->get(route('admin.guru.create'));

        $response->assertOk();
        $response->assertSee('Email Login');
        $response->assertSee('Password Akun');
        $response->assertSee('Foto Guru');
    }

    public function test_admin_berhasil_membuat_guru_dan_akun_user_guru_terbuat_dengan_foto(): void
    {
        $admin = $this->createAdmin();

        $nik = '3201' . str_pad((string) rand(1, 999999999999), 12, '0', STR_PAD_LEFT);
        $email = 'guru_' . Str::random(8) . '@arrava.id';
        $foto = UploadedFile::fake()->image('guru_foto.jpg', 300, 300);

        $data = [
            'nama_pengguna' => 'Budi Santoso',
            'nik' => $nik,
            'nomor_hp' => '081234567890',
            'email' => $email,
            'password' => 'rahasia123',
            'foto' => $foto,
        ];

        $response = $this->actingAs($admin)->post(route('admin.guru.store'), $data);

        $response->assertRedirect(route('admin.guru'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('pengguna', [
            'nama_pengguna' => 'Budi Santoso',
            'email' => $email,
            'nik' => $nik,
            'nomor_hp' => '081234567890',
            'kode_tipe_pengguna' => MasterReferensi::PERAN_GURU,
            'status_akun' => 'Aktif',
        ]);

        $guru = User::where('nik', $nik)->first();
        $this->assertNotNull($guru);
        $this->assertNotNull($guru->foto_profil);
        Storage::disk('public')->assertExists($guru->foto_profil);
    }

    public function test_guru_yang_dibuat_admin_dapat_login_ke_sistem(): void
    {
        $admin = $this->createAdmin();

        $nik = '3201' . str_pad((string) rand(1, 999999999999), 12, '0', STR_PAD_LEFT);
        $email = 'siti_' . Str::random(8) . '@arrava.id';

        $data = [
            'nama_pengguna' => 'Siti Aminah',
            'nik' => $nik,
            'nomor_hp' => '081234567891',
            'email' => $email,
            'password' => 'guruhebat123',
        ];

        $this->actingAs($admin)->post(route('admin.guru.store'), $data);

        $this->post(route('logout'));

        $started = $this->post(route('login.submit'), [
            'email' => $email,
            'password' => 'guruhebat123',
            'remember' => true,
        ])->assertRedirect(route('login.otp'));

        $recaller = auth()->guard('web')->getRecallerName();
        $started->assertCookieMissing($recaller);
        $this->assertGuest();

        $verified = $this->post(route('login.otp.verify'), ['code' => $this->latestEmailOtp()])
            ->assertRedirect('/admin');
        $verified->assertCookie($recaller);
        $this->assertAuthenticated();
        $this->assertTrue(auth()->user()->isGuru());

        session()->invalidate();
        auth()->forgetGuards();
        $this->withUnencryptedCookie($recaller, $verified->getCookie($recaller, false)->getValue())
            ->get(route('login'))->assertRedirect('/dashboard');
        $this->assertAuthenticated();
        $this->assertTrue(auth()->guard('web')->viaRemember());
    }

    public function test_admin_dapat_mengupdate_guru_dan_akun_login(): void
    {
        $admin = $this->createAdmin();

        $nik = '3201' . str_pad((string) rand(1, 999999999999), 12, '0', STR_PAD_LEFT);
        $emailLama = 'rudi_' . Str::random(8) . '@arrava.id';

        $dataAwal = [
            'nama_pengguna' => 'Rudi Hartono',
            'nik' => $nik,
            'nomor_hp' => '081234567892',
            'email' => $emailLama,
            'password' => 'passlama123',
        ];

        $this->actingAs($admin)->post(route('admin.guru.store'), $dataAwal);
        $guru = User::where('nik', $nik)->firstOrFail();

        $emailBaru = 'rudi_baru_' . Str::random(8) . '@arrava.id';
        $fotoBaru = UploadedFile::fake()->image('rudi_baru.png', 400, 400);

        $dataBaru = [
            'nama_pengguna' => 'Rudi Hartono S.Pd',
            'nik' => $nik,
            'nomor_hp' => '081299998888',
            'email' => $emailBaru,
            'password' => 'passbaru123',
            'foto' => $fotoBaru,
        ];

        $response = $this->actingAs($admin)->put(route('admin.guru.update', $guru->id_pengguna), $dataBaru);

        $response->assertRedirect(route('admin.guru'));

        $this->assertDatabaseHas('pengguna', [
            'id_pengguna' => $guru->id_pengguna,
            'email' => $emailBaru,
            'nama_pengguna' => 'Rudi Hartono S.Pd',
            'nomor_hp' => '081299998888',
        ]);

        $guru->refresh();
        Storage::disk('public')->assertExists($guru->foto_profil);
    }

    public function test_admin_menghapus_guru_dan_akun_user_ikut_terhapus(): void
    {
        $admin = $this->createAdmin();

        $nik = '3201' . str_pad((string) rand(1, 999999999999), 12, '0', STR_PAD_LEFT);
        $email = 'dewi_' . Str::random(8) . '@arrava.id';
        $foto = UploadedFile::fake()->image('dewi.jpg', 200, 200);

        $data = [
            'nama_pengguna' => 'Dewi Sartika',
            'nik' => $nik,
            'nomor_hp' => '081234567893',
            'email' => $email,
            'password' => 'password123',
            'foto' => $foto,
        ];

        $this->actingAs($admin)->post(route('admin.guru.store'), $data);
        $guru = User::where('nik', $nik)->firstOrFail();
        $fotoPath = $guru->foto_profil;

        Storage::disk('public')->assertExists($fotoPath);

        $response = $this->actingAs($admin)->delete(route('admin.guru.destroy', $guru->id_pengguna));

        $response->assertRedirect(route('admin.guru'));

        $this->assertDatabaseMissing('pengguna', [
            'nik' => $nik,
        ]);

        $this->assertDatabaseMissing('pengguna', [
            'email' => $email,
        ]);

        Storage::disk('public')->assertMissing($fotoPath);
    }

    public function test_halaman_index_guru_menampilkan_tampilan_card_photo(): void
    {
        $admin = $this->createAdmin();

        $nik = '3201' . str_pad((string) rand(1, 999999999999), 12, '0', STR_PAD_LEFT);
        $email = 'guru_card_' . Str::random(8) . '@arrava.id';

        User::create([
            'nama_pengguna' => 'Kakashi Hatake',
            'email' => $email,
            'password' => Hash::make('password123'),
            'nik' => $nik,
            'nomor_hp' => '081299988877',
            'kode_tipe_pengguna' => MasterReferensi::PERAN_GURU,
            'status_akun' => 'Aktif',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.guru'));

        $response->assertOk();
        $response->assertSee('Kakashi Hatake');
        $response->assertSee($email);
        $response->assertSee('Pengajar');
        $response->assertSee('guru-card');
    }
}
