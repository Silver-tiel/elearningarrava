<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RegistrationOtp;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MobilePasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private const RESET = '/api/lupa-password';

    public function test_unknown_email_does_not_send_mail(): void
    {
        $this->postJson(self::RESET, ['email' => 'unknown@arrava.test'])
            ->assertUnprocessable()->assertJsonPath('message', 'Email belum terdaftar');
        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());
    }

    public function test_wrong_code_limit_expiry_and_resend(): void
    {
        $request = $this->startReset($this->createUser());
        $first = $this->latestEmailOtp();
        $wrong = $first === '000000' ? '111111' : '000000';
        $this->postJson(self::RESET.'/otp/kirim-ulang', $request)
            ->assertStatus(429)->assertJsonPath('retry_after', 60);
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson(self::RESET.'/otp', $request + ['code' => $wrong])
                ->assertUnprocessable()->assertJsonPath('message', $attempt === 5
                    ? 'Batas 5 percobaan tercapai. Minta kode baru.'
                    : 'Kode OTP salah.');
        }
        $this->postJson(self::RESET.'/otp', $request + ['code' => $first])->assertUnprocessable();
        $this->travel(RegistrationOtp::LIFETIME)->seconds();
        $this->postJson(self::RESET.'/otp', $request + ['code' => $first])
            ->assertUnprocessable()->assertJsonPath('message', 'Kode OTP kedaluwarsa. Minta kode baru.');
        $this->postJson(self::RESET.'/otp/kirim-ulang', $request)
            ->assertOk()->assertJsonPath('request_id', $request['request_id']);
        $second = $this->latestEmailOtp();
        $this->assertNotSame($first, $second);
        $this->postJson(self::RESET.'/otp', $request + ['code' => $first])->assertUnprocessable();
        $this->postJson(self::RESET.'/otp', $request + ['code' => $second])->assertOk();
    }

    public function test_reset_token_is_bound_to_request_and_login_works_with_new_password(): void
    {
        $user = $this->createUser();
        $request = $this->startReset($user);
        $token = $this->postJson(self::RESET.'/otp', $request + ['code' => $this->latestEmailOtp()])
            ->assertOk()->json('reset_token');
        $credentials = ['password' => 'new-password', 'password_confirmation' => 'new-password'];
        $other = $this->startReset($this->createUser('other@arrava.test'));
        $this->postJson(self::RESET.'/baru', $other + ['reset_token' => $token] + $credentials)
            ->assertStatus(410);
        $verified = $request + ['reset_token' => $token];
        $this->postJson(self::RESET.'/baru', $verified + [
            'password' => 'new-password',
            'password_confirmation' => 'different',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->postJson(self::RESET.'/baru', $verified + $credentials)->assertOk();
        $this->postJson(self::RESET.'/baru', $verified + $credentials)->assertStatus(410);
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'old-password'])
            ->assertUnauthorized();
        $login = $this->postJson('/api/login', ['email' => $user->email, 'password' => 'new-password'])
            ->assertOk()->assertJsonPath('otp_required', true);
        $this->postJson('/api/login/otp', ['login_id' => $login->json('login_id'), 'code' => $this->latestEmailOtp()])
            ->assertOk()->assertJsonStructure(['token'])->assertJsonPath('user.id_pengguna', $user->getKey());
    }

    public function test_reset_token_expires(): void
    {
        $request = $this->startReset($this->createUser());
        $token = $this->postJson(self::RESET.'/otp', $request + ['code' => $this->latestEmailOtp()])
            ->assertOk()->json('reset_token');
        $this->travel(RegistrationOtp::LIFETIME)->seconds();
        $this->postJson(self::RESET.'/baru', $request + [
            'reset_token' => $token,
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertStatus(410);
    }

    private function createUser(string $email = 'reset@arrava.test'): User
    {
        $this->seed(MasterDataSeeder::class);

        return User::create([
            'nama_pengguna' => 'Siswa Reset',
            'email' => $email,
            'password' => 'old-password',
        ]);
    }

    private function startReset(User $user): array
    {
        $response = $this->postJson(self::RESET, ['email' => $user->email])
            ->assertOk()->assertJsonPath('expires_in', 300)->assertJsonPath('retry_after', 60);

        return ['request_id' => $response->json('request_id')];
    }
}
