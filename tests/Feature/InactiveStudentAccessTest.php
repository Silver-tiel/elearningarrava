<?php

namespace Tests\Feature;

use App\Models\MasterReferensi;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class InactiveStudentAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterDataSeeder::class);
    }

    public function test_inactive_student_cannot_log_in_through_web_or_api(): void
    {
        $student = $this->createStudent('Nonaktif');

        $this->from(route('login'))->post(route('login.submit'), [
            'email' => $student->email,
            'password' => 'password123',
        ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();

        $this->postJson('/api/login', [
            'email' => $student->email,
            'password' => 'password123',
        ])
            ->assertForbidden()
            ->assertJsonPath('success', false);
    }

    public function test_inactive_parent_cannot_log_in_through_web_or_api(): void
    {
        $parent = User::create([
            'nama_pengguna' => 'Orang Tua Nonaktif',
            'email' => uniqid('orangtua-', true) . '@example.com',
            'password' => Hash::make('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_ORTU,
            'status_akun' => 'Nonaktif',
        ]);

        $this->from(route('login'))->post(route('login.submit'), [
            'email' => $parent->email,
            'password' => 'password123',
        ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();

        $this->postJson('/api/login', [
            'email' => $parent->email,
            'password' => 'password123',
        ])
            ->assertForbidden()
            ->assertJsonPath('success', false);
    }

    public function test_inactive_parent_is_logged_out_when_status_changes_during_session(): void
    {
        $parent = User::create([
            'nama_pengguna' => 'Orang Tua Dinonaktifkan',
            'email' => uniqid('orangtua-session-', true) . '@example.com',
            'password' => Hash::make('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_ORTU,
            'status_akun' => 'Aktif',
        ]);

        $this->actingAs($parent);
        $parent->status_akun = 'Nonaktif';
        $parent->save();

        $this->get(route('orangtua.dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_inactive_student_is_logged_out_when_status_changes_during_session(): void
    {
        $student = $this->createStudent('Aktif');

        $this->actingAs($student);
        $student->status_akun = 'Nonaktif';
        $student->save();

        $this->get(route('siswa.profil'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_active_student_can_still_log_in(): void
    {
        $student = $this->createStudent('Aktif');

        $this->post(route('login.submit'), [
            'email' => $student->email,
            'password' => 'password123',
        ])->assertRedirect(route('login.otp'));
        $this->assertGuest();

        $this->get(route('login.otp'))->assertOk()->assertSee('Verifikasi login')->assertSee($student->email);

        $code = $this->latestEmailOtp();
        $this->post(route('login.otp.verify'), ['code' => $code === '000000' ? '000001' : '000000'])
            ->assertRedirect(route('login.otp'))->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->post(route('login.otp.verify'), ['code' => $code])
            ->assertRedirect('/siswa/dashboard')->assertSessionMissing('login_otp');

        $this->assertAuthenticatedAs($student);
    }

    public function test_login_otp_can_be_resent_after_cooldown_and_expiration(): void
    {
        $this->freezeSecond();
        $student = $this->createStudent('Aktif');
        $this->post(route('login.submit'), [
            'email' => $student->email,
            'password' => 'password123',
        ])->assertRedirect(route('login.otp'));

        $originalCode = $this->latestEmailOtp();
        $this->get(route('login.otp'))->assertOk()->assertSee('Kirim ulang tersedia dalam 60 detik.');
        $this->travel(59)->seconds();
        $this->post(route('login.otp.resend'))
            ->assertRedirect(route('login.otp'))->assertSessionHasErrors('resend');
        $this->assertSame($originalCode, $this->latestEmailOtp());

        $this->travel(1)->seconds();
        $this->post(route('login.otp.resend'))
            ->assertRedirect(route('login.otp'))->assertSessionHas('status');
        $secondCode = $this->latestEmailOtp();
        $this->assertNotSame($originalCode, $secondCode);
        $this->post(route('login.otp.verify'), ['code' => $originalCode])
            ->assertRedirect(route('login.otp'))->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->travel(5)->minutes();
        $this->post(route('login.otp.verify'), ['code' => $secondCode])
            ->assertRedirect(route('login.otp'))->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->post(route('login.otp.resend'))
            ->assertRedirect(route('login.otp'))->assertSessionHas('status');
        $this->post(route('login.otp.verify'), ['code' => $this->latestEmailOtp()])
            ->assertRedirect('/siswa/dashboard')->assertSessionMissing('login_otp');
        $this->assertAuthenticatedAs($student);
    }

    public function test_api_login_returns_token_without_otp(): void
    {
        $student = $this->createStudent('Aktif');
        $challenge = $this->postJson('/api/login', [
            'email' => $student->email,
            'password' => 'password123',
        ])->assertOk()->assertJsonPath('otp_required', true)->assertJsonStructure(['login_id']);

        $login = $this->postJson('/api/login/otp', [
            'login_id' => $challenge->json('login_id'),
            'code' => $this->latestRegistrationCode(),
        ])->assertOk()->assertJsonStructure(['token'])
            ->assertJsonPath('user.id_pengguna', $student->id_pengguna);

        $this->withToken($login->json('token'))->getJson('/api/me')
            ->assertOk()->assertJsonPath('user.id_pengguna', $student->id_pengguna);
    }

    private function createStudent(string $status): User
    {
        return User::create([
            'nama_pengguna' => 'Siswa Tes',
            'email' => uniqid('siswa-', true) . '@example.com',
            'password' => Hash::make('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'status_akun' => $status,
        ]);
    }
}
