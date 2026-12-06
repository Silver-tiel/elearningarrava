<?php

namespace App\Http\Controllers;

use App\Models\MasterReferensi;
use App\Models\User;
use App\Services\RegistrationOtp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    private const OTP_LOGIN_WINDOW = 15 * 60;

    public function showLoginForm()
    {
        return Auth::check() ? redirect('/dashboard') : view('login');
    }

    public function login(Request $request, RegistrationOtp $otp)
    {
        if (Auth::check()) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => true, 'redirect' => url('/dashboard')]);
            }

            return redirect('/dashboard');
        }

        $request->session()->forget('login_otp');
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $guard = Auth::guard('web');
        if (!$guard->validate($credentials)) {
            return $this->loginError($request, 'Email atau password salah.', 422);
        }

        /** @var User $user */
        $user = $guard->getLastAttempted();
        if ($this->isInactiveAccount($user)) {
            return $this->loginError($request, 'Akun Anda dinonaktifkan. Silakan hubungi administrator.', 403);
        }

        $challenge = $otp->send($user->email, 'email', forLogin: true);
        $request->session()->regenerate(true);
        $request->session()->put('login_otp', [
            'user_id' => $user->getKey(),
            'email' => $user->email,
            'password_fingerprint' => hash('sha256', $user->getAuthPassword()),
            'remember' => $request->boolean('remember'),
            'started_with_json' => $request->expectsJson() || $request->ajax(),
            'expires_at' => now()->timestamp + self::OTP_LOGIN_WINDOW,
            'challenge' => $challenge,
        ]);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['otp_required' => true, 'redirect' => route('login.otp')]);
        }

        return redirect()->route('login.otp');
    }

    public function showOtp(Request $request)
    {
        if (Auth::check()) {
            return redirect('/dashboard');
        }

        $pending = $this->pendingOtp($request);
        if (!$pending) {
            return redirect()->route('login');
        }

        return response()->view('login-otp', [
            'email' => $pending['email'],
            'resendIn' => max(0, $pending['challenge']['resend_at'] - now()->timestamp),
        ])
            ->header('Cache-Control', 'no-store');
    }

    public function resendOtp(Request $request, RegistrationOtp $otp)
    {
        if (Auth::check()) {
            return redirect('/dashboard');
        }

        $pending = $this->pendingOtp($request);
        if (!$pending) {
            return redirect()->route('login');
        }

        $challenge = $pending['challenge'];
        if ($challenge['resend_at'] > now()->timestamp) {
            return redirect()->route('login.otp')->withErrors(['resend' => 'Tunggu hingga hitung mundur selesai.']);
        }

        $user = $this->otpUser($pending);
        if (!$user) {
            return $this->invalidOtpAccount($request);
        }

        $request->session()->put('login_otp.challenge.resend_at', now()->timestamp + RegistrationOtp::COOLDOWN);
        try {
            $newChallenge = $otp->send($user->email, 'resend', $challenge, forLogin: true);
        } catch (ValidationException $exception) {
            return redirect()->route('login.otp')->withErrors($exception->errors());
        }

        $request->session()->put('login_otp.challenge', $newChallenge);

        return redirect()->route('login.otp')->with('status', 'Kode baru sudah dikirim.');
    }

    public function verifyOtp(Request $request, RegistrationOtp $otp)
    {
        if (Auth::check()) {
            return redirect('/dashboard');
        }

        $pending = $this->pendingOtp($request);
        if (!$pending) {
            return redirect()->route('login');
        }

        $challenge = $pending['challenge'];
        if ($challenge['expires_at'] <= now()->timestamp) {
            return redirect()->route('login.otp')->withErrors(['code' => 'Kode OTP kedaluwarsa. Gunakan tombol Kirim ulang kode.']);
        }

        if ($challenge['attempts'] >= 5) {
            return redirect()->route('login.otp')->withErrors(['code' => 'Batas percobaan OTP tercapai. Gunakan tombol Kirim ulang kode.']);
        }

        $validated = $request->validate(['code' => ['required', 'digits:6']], [
            'code.required' => 'Masukkan kode OTP.',
            'code.digits' => 'Kode OTP harus terdiri dari 6 digit.',
        ]);

        if (!$otp->matches($challenge, $validated['code'])) {
            $challenge['attempts']++;
            $request->session()->put('login_otp.challenge', $challenge);

            return redirect()->route('login.otp')->withErrors(['code' => $challenge['attempts'] >= 5
                ? 'Batas percobaan OTP tercapai. Gunakan tombol Kirim ulang kode.'
                : 'Kode OTP salah. Periksa email lalu coba lagi.']);
        }

        $user = $this->otpUser($pending);
        if (!$user) {
            return $this->invalidOtpAccount($request);
        }

        $request->session()->forget('login_otp');
        Auth::guard('web')->setRememberDuration(30 * 24 * 60)->login($user, $pending['remember']);
        $request->session()->regenerate();

        $dashboard = $this->dashboard($user);
        if ($pending['started_with_json']) {
            $intended = $request->session()->pull('url.intended');
            if (is_string($intended) && parse_url($intended, PHP_URL_PATH) === '/attendance/check-in') {
                return redirect($intended);
            }

            return redirect($dashboard);
        }

        return redirect()->intended($dashboard);
    }

    private function pendingOtp(Request $request): ?array
    {
        $pending = $request->session()->get('login_otp');
        if (($pending['expires_at'] ?? 0) <= now()->timestamp) {
            $request->session()->forget('login_otp');

            return null;
        }

        return $pending;
    }

    private function otpUser(array $pending): ?User
    {
        $user = User::find($pending['user_id']);
        if (!$user || $user->email !== $pending['email']
            || !hash_equals($pending['password_fingerprint'], hash('sha256', $user->getAuthPassword()))
            || $this->isInactiveAccount($user)) {
            return null;
        }

        return $user;
    }

    private function isInactiveAccount(User $user): bool
    {
        return ($user->isSiswa() || $user->isOrangtua()) && $user->status_akun === 'Nonaktif';
    }

    private function invalidOtpAccount(Request $request)
    {
        $request->session()->forget('login_otp');

        return redirect()->route('login')->withErrors(['email' => 'Login tidak dapat dilanjutkan. Silakan masuk kembali.']);
    }

    private function dashboard(User $user): string
    {
        return match ($user->kode_tipe_pengguna) {
            MasterReferensi::PERAN_ADMIN, MasterReferensi::PERAN_GURU => '/admin',
            MasterReferensi::PERAN_ORTU => '/orangtua/dashboard',
            default => '/siswa/dashboard',
        };
    }

    private function loginError(Request $request, string $message, int $status)
    {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['success' => false, 'message' => $message], $status);
        }

        return back()->withErrors(['email' => $message])->onlyInput('email');
    }
}
