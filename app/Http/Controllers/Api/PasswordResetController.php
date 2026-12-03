<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\RegistrationOtp;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PasswordResetController extends Controller
{
    private const REQUEST_LIFETIME = 900;

    public function send(Request $request, RegistrationOtp $otp)
    {
        $email = $request->validate(['email' => ['required', 'email', 'max:150']], [
            'email.required' => 'Masukkan email.',
            'email.email' => 'Masukkan alamat email yang valid.',
            'email.max' => 'Email maksimal 150 karakter.',
        ])['email'];
        $user = User::where('email', $email)->first();
        if (!$user) {
            return $this->error('Email belum terdaftar', 422);
        }

        $key = $this->key($user->getKey());

        return Cache::lock($key.':lock', 120)->block(5, function () use ($key, $user, $otp) {
            $previous = Cache::get($key);
            $pending = [
                'request_id' => Crypt::encryptString($user->getKey().'|'.Str::random(32)),
                'email' => $user->email,
                'password_fingerprint' => hash('sha256', $user->getAuthPassword()),
            ];

            return $this->sendCode($key, $pending, $otp, $previous['challenge'] ?? null);
        });
    }

    public function resend(Request $request, RegistrationOtp $otp)
    {
        return $this->withRequest($request, function ($key, $pending, $userId) use ($otp) {
            if (isset($pending['token_hash']) || !$this->sameAccount(User::find($userId), $pending)) {
                return $this->expired();
            }

            return $this->sendCode($key, $pending, $otp, $pending['challenge']);
        });
    }

    public function verify(Request $request, RegistrationOtp $otp)
    {
        $code = $request->validate(['code' => ['required', 'string', 'digits:6']], [
            'code.required' => 'Masukkan kode OTP.',
            'code.digits' => 'Kode OTP harus terdiri dari 6 digit.',
        ])['code'];

        return $this->withRequest($request, function ($key, $pending, $userId) use ($otp, $code) {
            if (isset($pending['token_hash']) || !$this->sameAccount(User::find($userId), $pending)) {
                return $this->expired();
            }

            $challenge = &$pending['challenge'];
            if ($challenge['expires_at'] <= now()->timestamp) {
                return $this->error('Kode OTP kedaluwarsa. Minta kode baru.', 422);
            }
            if ($challenge['attempts'] >= 5) {
                return $this->error('Batas 5 percobaan tercapai. Minta kode baru.', 422);
            }
            if (!$otp->matches($challenge, $code)) {
                $challenge['attempts']++;
                $this->store($key, $pending);

                return $this->error($challenge['attempts'] === 5
                    ? 'Batas 5 percobaan tercapai. Minta kode baru.'
                    : 'Kode OTP salah.', 422);
            }

            $token = Str::random(64);
            $pending['token_hash'] = hash('sha256', $token);
            $pending['expires_at'] = now()->timestamp + RegistrationOtp::LIFETIME;
            $this->store($key, $pending);

            return $this->success(['reset_token' => $token]);
        });
    }

    public function update(Request $request)
    {
        $input = $request->validate([
            'reset_token' => ['required', 'string', 'size:64', 'alpha_num:ascii'],
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed'],
        ], [
            'reset_token.*' => 'Token reset tidak valid.',
            'password.required' => 'Masukkan kata sandi baru.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'password.max' => 'Kata sandi maksimal 72 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
        ]);
        if (strlen($input['password']) > 72 || str_contains($input['password'], "\0")) {
            return $this->error('Gunakan kata sandi maksimal 72 byte tanpa karakter NUL.', 422);
        }

        return $this->withRequest($request, function ($key, $pending, $userId) use ($input) {
            if (!hash_equals($pending['token_hash'] ?? '', hash('sha256', $input['reset_token']))) {
                return $this->expired();
            }

            $updated = DB::transaction(function () use ($userId, $pending, $input) {
                $user = User::lockForUpdate()->find($userId);
                if (!$this->sameAccount($user, $pending)) {
                    return false;
                }

                $user->password = $input['password'];
                $user->setRememberToken(Str::random(60));

                return $user->save();
            });
            if (!$updated) {
                return $this->expired();
            }

            Cache::forget($key);

            return $this->success(['message' => 'Kata sandi berhasil diubah.']);
        });
    }

    private function sendCode(string $key, array $pending, RegistrationOtp $otp, ?array $previous)
    {
        $delay = ($previous['resend_at'] ?? 0) - now()->timestamp;
        if ($delay > 0) {
            return $this->error('Tunggu hingga hitung mundur selesai.', 429, ['retry_after' => $delay]);
        }

        $delay = ($previous['resend_at'] ?? 0) - now()->timestamp;
        if ($delay > 0) {
            return $this->error('Tunggu sebelum meminta kode baru.', 429, ['retry_after' => $delay]);
        }

        try {
            $pending['challenge'] = $otp->send($pending['email'], 'email', $previous, forPasswordReset: true);
        } catch (ValidationException $exception) {
            return $this->error($exception->errors()['email'][0], 422);
        }

        $pending['expires_at'] = now()->timestamp + self::REQUEST_LIFETIME;
        $this->store($key, $pending);

        return $this->success([
            'request_id' => $pending['request_id'],
            'expires_in' => RegistrationOtp::LIFETIME,
            'retry_after' => RegistrationOtp::COOLDOWN,
        ]);
    }

    private function withRequest(Request $request, callable $operation)
    {
        $id = $request->validate(['request_id' => ['required', 'string', 'max:1024']], [
            'request_id.*' => 'Permintaan reset tidak valid.',
        ])['request_id'];
        try {
            [$userId] = explode('|', Crypt::decryptString($id), 2);
        } catch (DecryptException) {
            return $this->expired();
        }

        $key = $this->key($userId);

        return Cache::lock($key.':lock', 120)->block(5, function () use ($key, $id, $userId, $operation) {
            $pending = Cache::get($key);
            if (!$pending || $pending['expires_at'] <= now()->timestamp || !hash_equals($pending['request_id'], $id)) {
                return $this->expired();
            }

            return $operation($key, $pending, $userId);
        });
    }

    private function sameAccount(?User $user, array $pending): bool
    {
        return $user && $user->email === $pending['email']
            && hash_equals($pending['password_fingerprint'], hash('sha256', $user->getAuthPassword()));
    }

    private function key(string $userId): string
    {
        return 'mobile-password-reset:'.hash('sha256', $userId);
    }

    private function store(string $key, array $pending): void
    {
        Cache::put($key, $pending, new \DateTimeImmutable('@'.$pending['expires_at']));
    }

    private function expired()
    {
        return $this->error('Permintaan reset telah berakhir. Minta kode baru.', 410);
    }

    private function success(array $data)
    {
        return response()->json(['success' => true] + $data)->header('Cache-Control', 'no-store');
    }

    private function error(string $message, int $status, array $data = [])
    {
        return response()->json(['success' => false, 'message' => $message] + $data, $status);
    }
}
