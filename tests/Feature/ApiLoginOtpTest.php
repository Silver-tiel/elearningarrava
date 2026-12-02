<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RegistrationOtp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ApiLoginOtpTest extends TestCase
{
    use RefreshDatabase;

    private function createActiveStudent(): User
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);

        return User::create([
            'nama_pengguna' => 'Siswa Uji OTP',
            'email' => 'siswa-otp@arrava.test',
            'nisn' => '2026990001',
            'password' => Hash::make('password123'),
            'kode_tipe_pengguna' => \App\Models\MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => \App\Models\MasterReferensi::JENJANG_SMP,
            'status_akun' => 'Aktif',
        ]);
    }

    public function test_api_login_requires_otp_before_issuing_sanctum_token(): void
    {
        $student = $this->createActiveStudent();

        $loginRes = $this->postJson('/api/login', [
            'email' => $student->email,
            'password' => 'password123',
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('otp_required', true)
            ->assertJsonMissingPath('token');

        $loginId = $loginRes->json('login_id');
        $this->assertNotEmpty($loginId);

        // Wrong OTP returns 422
        $this->postJson('/api/login/otp', [
            'login_id' => $loginId,
            'code' => '000000',
        ])->assertStatus(422)
            ->assertJsonPath('success', false);

        // Correct OTP returns Sanctum token
        $code = $this->latestRegistrationCode();
        $verifyRes = $this->postJson('/api/login/otp', [
            'login_id' => $loginId,
            'code' => $code,
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['token', 'user']);

        // Re-using same login_id returns 410 Gone
        $this->postJson('/api/login/otp', [
            'login_id' => $loginId,
            'code' => $code,
        ])->assertStatus(410);

        // Issued token works for /api/me
        $this->withToken($verifyRes->json('token'))
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('user.id_pengguna', $student->id_pengguna);
    }

    public function test_api_login_otp_resend_enforces_cooldown_and_issues_new_code(): void
    {
        $student = $this->createActiveStudent();

        $loginRes = $this->postJson('/api/login', [
            'email' => $student->email,
            'password' => 'password123',
        ])->assertOk();

        $loginId = $loginRes->json('login_id');
        $firstCode = $this->latestRegistrationCode();

        // Immediate resend returns 429 cooldown
        $this->postJson('/api/login/otp/kirim-ulang', [
            'login_id' => $loginId,
        ])->assertStatus(429);

        // Travel past cooldown
        $this->travel(RegistrationOtp::COOLDOWN + 1)->seconds();

        $this->postJson('/api/login/otp/kirim-ulang', [
            'login_id' => $loginId,
        ])->assertOk()->assertJsonPath('success', true);

        $secondCode = $this->latestRegistrationCode();
        $this->assertNotSame($firstCode, $secondCode);

        // Old code is rejected, new code works
        $this->postJson('/api/login/otp', [
            'login_id' => $loginId,
            'code' => $firstCode,
        ])->assertStatus(422);

        $this->postJson('/api/login/otp', [
            'login_id' => $loginId,
            'code' => $secondCode,
        ])->assertOk()->assertJsonStructure(['token']);
    }
}
