<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\RegistrationOtp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    private const OTP_LOGIN_WINDOW = 15 * 60;

    /**
     * Login Flutter - Tahap 1 (validasi kredensial & kirim OTP).
     */
    public function login(Request $request, RegistrationOtp $otp)
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $validated['email'])->first();

        if (!$user || !Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Email atau password salah.',
            ], 401);
        }

        if ((int) $user->id_tipeuser === 3 && $user->status_akun === 'Nonaktif') {
            return response()->json([
                'success' => false,
                'message' => 'Akun Anda dinonaktifkan. Silakan hubungi administrator.',
            ], 403);
        }

        $challenge = $otp->send($user->email, 'email', forLogin: true);
        $loginId = Str::random(64);
        $expiresAt = now()->timestamp + self::OTP_LOGIN_WINDOW;

        Cache::put('mobile-login-otp:' . $loginId, [
            'user_id' => $user->getKey(),
            'email' => $user->email,
            'password_fingerprint' => hash('sha256', $user->getAuthPassword()),
            'expires_at' => $expiresAt,
            'challenge' => $challenge,
        ], new \DateTimeImmutable('@' . $expiresAt));

        return response()->json([
            'success' => true,
            'otp_required' => true,
            'message' => 'Kode OTP telah dikirim ke email Anda.',
            'login_id' => $loginId,
            'email' => $user->email,
            'retry_after' => max(0, $challenge['resend_at'] - now()->timestamp),
        ]);
    }

    /**
     * Login Flutter - Tahap 2 (verifikasi OTP & terbitkan token Sanctum).
     */
    public function verifyOtp(Request $request, RegistrationOtp $otp)
    {
        $code = $request->validate([
            'code' => ['required', 'string', 'digits:6'],
        ], [
            'code.required' => 'Masukkan kode OTP.',
            'code.digits' => 'Kode OTP harus terdiri dari 6 digit.',
        ])['code'];

        return $this->withMobileLogin($request, function (string $key, array $pending) use ($otp, $code) {
            $challenge = &$pending['challenge'];

            if ($challenge['expires_at'] <= now()->timestamp) {
                return response()->json([
                    'success' => false,
                    'message' => 'Kode OTP kedaluwarsa. Minta kode baru.',
                ], 422);
            }

            if ($challenge['attempts'] >= 5) {
                return response()->json([
                    'success' => false,
                    'message' => 'Batas percobaan tercapai. Minta kode baru.',
                ], 422);
            }

            if (!$otp->matches($challenge, $code)) {
                $challenge['attempts']++;
                Cache::put($key, $pending, new \DateTimeImmutable('@' . $pending['expires_at']));

                return response()->json([
                    'success' => false,
                    'message' => $challenge['attempts'] >= 5
                        ? 'Batas percobaan tercapai. Minta kode baru.'
                        : 'Kode OTP salah. Periksa email lalu coba lagi.',
                ], 422);
            }

            $user = $this->resolveOtpUser($pending);
            if (!$user) {
                Cache::forget($key);

                return response()->json([
                    'success' => false,
                    'message' => 'Akun tidak ditemukan atau tidak aktif.',
                ], 403);
            }

            Cache::forget($key);
            $user->load(['tipeUser', 'jenjang', 'tingkatKelas']);
            $token = $user->createToken('flutter-app', ['*'], now()->addDays(30))->plainTextToken;

            return response()->json([
                'success' => true,
                'message' => 'Login berhasil.',
                'token' => $token,
                'user' => $this->formatUser($user),
            ]);
        });
    }

    /**
     * Kirim ulang kode OTP login Flutter.
     */
    public function resendOtp(Request $request, RegistrationOtp $otp)
    {
        return $this->withMobileLogin($request, function (string $key, array $pending) use ($otp) {
            $delay = max(0, $pending['challenge']['resend_at'] - now()->timestamp);
            if ($delay > 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tunggu hingga hitung mundur selesai.',
                    'retry_after' => $delay,
                ], 429);
            }

            $user = $this->resolveOtpUser($pending);
            if (!$user) {
                Cache::forget($key);

                return response()->json([
                    'success' => false,
                    'message' => 'Akun tidak ditemukan atau tidak aktif.',
                ], 403);
            }

            $expiry = new \DateTimeImmutable('@' . $pending['expires_at']);
            $pending['challenge']['resend_at'] = now()->timestamp + RegistrationOtp::COOLDOWN;
            Cache::put($key, $pending, $expiry);

            try {
                $pending['challenge'] = $otp->send($user->email, 'resend', $pending['challenge'], forLogin: true);
            } catch (ValidationException $exception) {
                return response()->json([
                    'success' => false,
                    'message' => $exception->errors()['resend'][0],
                    'retry_after' => max(0, $pending['challenge']['resend_at'] - now()->timestamp),
                ], 422);
            }

            Cache::put($key, $pending, $expiry);

            return response()->json([
                'success' => true,
                'message' => 'Kode baru sudah dikirim.',
                'retry_after' => max(0, $pending['challenge']['resend_at'] - now()->timestamp),
            ]);
        });
    }

    private function withMobileLogin(Request $request, callable $operation)
    {
        $id = $request->validate([
            'login_id' => ['required', 'string', 'size:64', 'alpha_num:ascii'],
        ])['login_id'];
        $key = 'mobile-login-otp:' . $id;

        return Cache::lock($key . ':lock', 120)->block(5, function () use ($key, $operation) {
            $pending = Cache::get($key);
            if (!$pending || $pending['expires_at'] <= now()->timestamp) {
                return response()->json([
                    'success' => false,
                    'message' => 'Sesi verifikasi login berakhir. Silakan login ulang.',
                ], 410);
            }

            return $operation($key, $pending);
        });
    }

    private function resolveOtpUser(array $pending): ?User
    {
        $user = User::find($pending['user_id'] ?? null);
        if (!$user || $user->email !== ($pending['email'] ?? null)) {
            return null;
        }
        if (!hash_equals((string) ($pending['password_fingerprint'] ?? ''), hash('sha256', $user->getAuthPassword()))) {
            return null;
        }
        if ((int) $user->id_tipeuser === 3 && $user->status_akun === 'Nonaktif') {
            return null;
        }

        return $user;
    }

    private function formatUser(User $user): array
    {
        return [
            'id_user' => $user->id_user,
            'nama' => $user->nama,
            'email' => $user->email,
            'nisn' => $user->nisn,
            'id_tipeuser' => $user->id_tipeuser,
            'id_jenjang' => $user->id_jenjang,
            'id_tingkat_kelas' => $user->id_tingkat_kelas ? (int) $user->id_tingkat_kelas : null,
            'nama_tingkat_kelas' => $user->tingkatKelas->nama ?? null,
            'status_akun' => $user->status_akun,
            'foto_profil' => $user->foto_profil,
            'hero_theme' => $user->resolvedHeroTheme(),
        ];
    }

    /**
     * Data user yang sedang login.
     */
    public function me(Request $request)
    {
        $user = $request->user();

        return response()->json([
            'success' => true,
            'user' => [
                'id_user' => $user->id_user,
                'nama' => $user->nama,
                'email' => $user->email,
                'nisn' => $user->nisn,
                'id_tipeuser' => $user->id_tipeuser,
                'id_jenjang' => $user->id_jenjang,
                'id_tingkat_kelas' => $user->id_tingkat_kelas ? (int) $user->id_tingkat_kelas : null,
                'nama_tingkat_kelas' => $user->tingkatKelas->nama ?? null,
                'status_akun' => $user->status_akun,
                'foto_profil' => $user->foto_profil,
                'hero_theme' => $user->resolvedHeroTheme(),
            ],
        ]);
    }

    /**
     * Logout Flutter.
     */
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Logout berhasil.',
        ]);
    }
}
