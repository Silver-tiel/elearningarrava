<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_unregistered_email_does_not_receive_reset_code(): void
    {
        $this->from(route('password.request'))->post(route('password.email'), [
            'email' => 'unknown@arrava.test',
        ])->assertRedirect(route('password.request'))->assertSessionHasErrors(['email' => 'Email belum terdaftar.']);

        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());
    }

    public function test_reset_requires_verified_otp_and_can_only_be_completed_once(): void
    {
        $this->seed(\Database\Seeders\MasterDataSeeder::class);
        $user = User::create([
            'nama_pengguna' => 'Siswa Reset',
            'email' => 'reset@arrava.test',
            'password' => 'old-password',
        ]);

        $password = ['password' => 'new-password', 'password_confirmation' => 'new-password'];
        $this->get(route('login'))->assertOk()->assertSee('Lupa kata sandi?');
        $this->get(route('password.request'))->assertOk();
        $this->post(route('password.email'), ['email' => $user->email])->assertRedirect(route('password.otp'));
        $this->get(route('password.otp'))->assertOk()->assertSee($user->email);

        $this->post(route('password.update'), $password)->assertRedirect(route('password.request'));
        $this->assertTrue(Hash::check('old-password', $user->fresh()->password));

        $code = $this->latestEmailOtp();
        $wrongCode = $code === '000000' ? '111111' : '000000';
        $this->post(route('password.verify'), ['code' => $wrongCode])->assertSessionHasErrors('code');
        $this->post(route('password.verify'), ['code' => $code])->assertRedirect(route('password.reset'));
        $this->get(route('password.reset'))->assertOk();
        $this->post(route('password.update'), $password)->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('new-password', $user->fresh()->password));
        $this->assertGuest();
        $this->post(route('password.verify'), ['code' => $code])->assertRedirect(route('password.request'));
        $this->post(route('password.update'), $password)->assertRedirect(route('password.request'));
    }
}
