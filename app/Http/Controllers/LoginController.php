<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\RegistrationOtp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LoginController extends Controller
{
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

        $user = $guard->getLastAttempted();
        if ((int) $user->id_tipeuser === 3 && $user->status_akun === 'Nonaktif') {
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

        $pending = $request->session()->get('login_otp');
        if (!$pending) {
            return redirect()->route('login');
        }

        return response()->view('login-otp', ['email' => $pending['email']])
            ->header('Cache-Control', 'no-store');
    }

    public function verifyOtp(Request $request, RegistrationOtp $otp)
    {
        if (Auth::check()) {
            return redirect('/dashboard');
        }

        $pending = $request->session()->get('login_otp');
        if (!$pending) {
            return redirect()->route('login');
        }

        $challenge = $pending['challenge'];
        if ($challenge['expires_at'] <= now()->timestamp) {
            $request->session()->forget('login_otp');

            return redirect()->route('login')->withErrors(['email' => 'Kode OTP kedaluwarsa. Masuk kembali untuk meminta kode baru.']);
        }

        $validated = $request->validate(['code' => ['required', 'digits:6']], [
            'code.required' => 'Masukkan kode OTP.',
            'code.digits' => 'Kode OTP harus terdiri dari 6 digit.',
        ]);

        if (!$otp->matches($challenge, $validated['code'])) {
            if (++$challenge['attempts'] >= 5) {
                $request->session()->forget('login_otp');

                return redirect()->route('login')->withErrors(['email' => 'Batas percobaan OTP tercapai. Masuk kembali untuk meminta kode baru.']);
            }

            $request->session()->put('login_otp.challenge', $challenge);

            return redirect()->route('login.otp')->withErrors(['code' => 'Kode OTP salah. Periksa email lalu coba lagi.']);
        }

        $request->session()->forget('login_otp');
        $user = User::find($pending['user_id']);
        if (!$user || $user->email !== $pending['email']
            || !hash_equals($pending['password_fingerprint'], hash('sha256', $user->getAuthPassword()))
            || ((int) $user->id_tipeuser === 3 && $user->status_akun === 'Nonaktif')) {
            return redirect()->route('login')->withErrors(['email' => 'Login tidak dapat dilanjutkan. Silakan masuk kembali.']);
        }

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

    private function dashboard(User $user): string
    {
        return match ((int) $user->id_tipeuser) {
            1, 2 => '/admin',
            4 => '/orangtua/dashboard',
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
