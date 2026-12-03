<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\RegistrationOtp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PasswordResetController extends Controller
{
    private const SESSION_KEY = 'password_reset_otp';

    public function request(Request $request)
    {
        return $this->page('email', ['email' => $request->session()->get(self::SESSION_KEY.'.email')]);
    }

    public function send(Request $request, RegistrationOtp $otp)
    {
        $validated = $request->validate(['email' => ['required', 'email', 'max:150']]);
        $user = User::where('email', $validated['email'])->first();

        if (!$user) {
            throw ValidationException::withMessages(['email' => 'Email belum terdaftar.']);
        }

        $pending = $request->session()->get(self::SESSION_KEY);
        $previous = ($pending['email'] ?? null) === $user->email ? ($pending['challenge'] ?? null) : null;
        $challenge = $otp->send($user->email, 'email', $previous, forPasswordReset: true);
        $request->session()->regenerate(true);
        $request->session()->put(self::SESSION_KEY, [
            'user_id' => $user->getKey(),
            'email' => $user->email,
            'password_fingerprint' => hash('sha256', $user->getAuthPassword()),
            'challenge' => $challenge,
        ]);

        return redirect()->route('password.otp');
    }

    public function showOtp(Request $request)
    {
        $pending = $request->session()->get(self::SESSION_KEY);

        if (!isset($pending['challenge'])) {
            return redirect()->route('password.request');
        }

        return $this->page('otp', ['email' => $pending['email']]);
    }

    public function verify(Request $request, RegistrationOtp $otp)
    {
        $pending = $request->session()->get(self::SESSION_KEY);
        $challenge = $pending['challenge'] ?? null;

        if (!$challenge) {
            return redirect()->route('password.request');
        }

        if ($challenge['expires_at'] <= now()->timestamp || $challenge['attempts'] >= 5) {
            return redirect()->route('password.request')
                ->withErrors(['email' => 'Kode kedaluwarsa atau batas percobaan tercapai. Minta kode baru.']);
        }

        $validated = $request->validate(['code' => ['required', 'digits:6']], [
            'code.required' => 'Masukkan kode OTP.',
            'code.digits' => 'Kode OTP harus terdiri dari 6 digit.',
        ]);

        if (!$otp->matches($challenge, $validated['code'])) {
            $request->session()->put(self::SESSION_KEY.'.challenge.attempts', $challenge['attempts'] + 1);

            return redirect()->route('password.otp')->withErrors(['code' => 'Kode OTP salah.']);
        }

        unset($pending['challenge']);
        $pending['verified_until'] = now()->timestamp + RegistrationOtp::LIFETIME;
        $request->session()->regenerate(true);
        $request->session()->put(self::SESSION_KEY, $pending);

        return redirect()->route('password.reset');
    }

    public function showReset(Request $request)
    {
        return $this->verifiedReset($request)
            ? $this->page('reset')
            : redirect()->route('password.request');
    }

    public function update(Request $request)
    {
        $pending = $this->verifiedReset($request);

        if (!$pending) {
            return redirect()->route('password.request')->withErrors(['email' => 'Verifikasi telah berakhir. Minta kode baru.']);
        }

        $validated = $request->validate([
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed'],
        ], [
            'password.required' => 'Masukkan kata sandi baru.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'password.max' => 'Kata sandi maksimal 72 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
        ]);

        if (strlen($validated['password']) > 72 || str_contains($validated['password'], "\0")) {
            throw ValidationException::withMessages(['password' => 'Gunakan kata sandi yang lebih pendek tanpa karakter kontrol NUL.']);
        }

        $updated = DB::transaction(function () use ($pending, $validated) {
            $user = User::lockForUpdate()->find($pending['user_id']);
            if (!$user || $user->email !== $pending['email']
                || !hash_equals($pending['password_fingerprint'], hash('sha256', $user->getAuthPassword()))) {
                return false;
            }

            $user->password = $validated['password'];
            $user->setRememberToken(Str::random(60));

            return $user->save();
        });

        $request->session()->forget(self::SESSION_KEY);
        $request->session()->regenerate(true);

        return $updated
            ? redirect()->route('login')->with('success', 'Kata sandi berhasil diubah. Silakan masuk dengan kata sandi baru.')
            : redirect()->route('password.request')->withErrors(['email' => 'Akun telah berubah. Minta kode baru.']);
    }

    private function verifiedReset(Request $request): ?array
    {
        $pending = $request->session()->get(self::SESSION_KEY);

        return ($pending['verified_until'] ?? 0) > now()->timestamp ? $pending : null;
    }

    private function page(string $step, array $data = [])
    {
        return response()->view('password-reset', ['step' => $step] + $data)
            ->header('Cache-Control', 'no-store');
    }
}
