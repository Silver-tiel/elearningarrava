<?php

namespace App\Http\Controllers;

use App\Models\LogAktivitas;
use App\Models\MasterReferensi;
use App\Models\OrangtuaSiswa;
use App\Models\User;
use App\Services\RegistrationOtp;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PendaftaranController extends Controller
{
    public function showPendaftaranForm()
    {
        $jenjang = MasterReferensi::jenjang()->with([
            'tingkatKelas' => fn ($query) => $query->where('status_aktif', true),
        ])->get();

        return view('pendaftaran', ['jenjang' => $jenjang]);
    }

    public function UserBaru(Request $request, RegistrationOtp $otp)
    {
        $request->session()->put('registration', $this->startRegistration($request, $otp));

        return redirect()->route('pendaftaran.otp');
    }

    private function startRegistration(Request $request, RegistrationOtp $otp): array
    {
        if (! $request->has('nomor_handphone') && $request->has('nomor_hp')) {
            $request->merge(['nomor_handphone' => $request->input('nomor_hp')]);
        }

        if (! $request->has('kode_jenjang') && $request->has('id_jenjang')) {
            $request->merge(['kode_jenjang' => $request->input('id_jenjang')]);
        }

        if (! $request->has('kode_tingkat_kelas') && $request->has('id_tingkat_kelas')) {
            $request->merge(['kode_tingkat_kelas' => $request->input('id_tingkat_kelas')]);
        }

        if (! $request->has('nama_pengguna') && $request->has('nama')) {
            $request->merge(['nama_pengguna' => $request->input('nama')]);
        }

        $validated = $request->validate(
            [
                'nama_pengguna' => [
                    'required',
                    'string',
                    'min:2',
                    'max:50',
                    'regex:/^[a-zA-Z\s]+$/',
                ],
                'email' => [
                    'required',
                    'email',
                    'unique:pengguna,email',
                    'max:150',
                ],
                'nisn' => [
                    'required',
                    'string',
                    'min:10',
                    'max:10',
                    'regex:/^\d+$/',
                    'unique:pengguna,nisn',
                ],
                'nomor_handphone' => [
                    'required',
                    'string',
                    'min:10',
                    'max:20',
                    'regex:/^[0-9+\-\s]+$/',
                ],
                'password' => [
                    'required',
                    'string',
                    'min:8',
                    'max:255',
                    'confirmed',
                ],
                'kode_jenjang' => [
                    'required',
                    'string',
                    Rule::exists('master_referensi', 'kode_referensi')->where('grup_referensi', MasterReferensi::GRUP_JENJANG),
                ],
                'kode_tingkat_kelas' => [
                    'required',
                    'string',
                    Rule::exists('tingkat_kelas', 'kode_tingkat_kelas')->where(
                        fn ($query) => $query
                            ->where('kode_jenjang', $request->input('kode_jenjang'))
                            ->where('status_aktif', true)
                    ),
                ],
                'nama_orangtua' => [
                    'nullable',
                    'required_with:email_orangtua',
                    'string',
                    'min:2',
                    'max:50',
                ],
                'email_orangtua' => [
                    'nullable',
                    'required_with:nama_orangtua',
                    'email',
                    'different:email',
                    'max:150',
                ],
                'nomor_hp_orangtua' => [
                    'nullable',
                    'required_with:nama_orangtua',
                    'string',
                    'min:10',
                    'max:20',
                    'regex:/^[0-9+\-\s]+$/',
                ],
                'password_orangtua' => [
                    'nullable',
                    'string',
                    'min:8',
                    'max:255',
                ],
            ],
            [
                'nama_pengguna.required' => 'Nama lengkap siswa wajib diisi.',
                'nama_pengguna.regex' => 'Nama siswa hanya boleh berisi huruf dan spasi.',
                'email.required' => 'Alamat email siswa wajib diisi.',
                'email.email' => 'Format alamat email siswa tidak valid.',
                'email.unique' => 'Email siswa sudah terdaftar. Silakan gunakan email lain.',
                'nisn.required' => 'NISN wajib diisi.',
                'nisn.min' => 'NISN harus terdiri dari 10 digit.',
                'nisn.max' => 'NISN harus terdiri dari 10 digit.',
                'nisn.regex' => 'NISN hanya boleh berisi angka.',
                'nisn.unique' => 'NISN sudah terdaftar. Silakan gunakan NISN lain.',
                'nomor_handphone.required' => 'Nomor handphone siswa wajib diisi.',
                'nomor_handphone.min' => 'Nomor handphone siswa minimal 10 digit/karakter.',
                'nomor_handphone.max' => 'Nomor handphone siswa maksimal 20 digit/karakter.',
                'nomor_handphone.regex' => 'Format nomor handphone siswa tidak valid.',
                'password.required' => 'Kata sandi siswa wajib diisi.',
                'password.min' => 'Kata sandi minimal 8 karakter.',
                'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
                'kode_jenjang.required' => 'Jenjang pendidikan wajib dipilih.',
                'kode_jenjang.exists' => 'Jenjang pendidikan yang dipilih tidak valid.',
                'kode_tingkat_kelas.required' => 'Tingkat kelas wajib dipilih.',
                'kode_tingkat_kelas.exists' => 'Tingkat kelas tidak sesuai dengan jenjang yang dipilih.',
                'nama_orangtua.required' => 'Nama lengkap orang tua / wali wajib diisi.',
                'email_orangtua.required' => 'Alamat email orang tua wajib diisi.',
                'email_orangtua.email' => 'Format email orang tua tidak valid.',
                'email_orangtua.different' => 'Email orang tua tidak boleh sama dengan email siswa.',
                'nomor_hp_orangtua.required' => 'Nomor handphone orang tua wajib diisi.',
                'nomor_hp_orangtua.min' => 'Nomor handphone orang tua minimal 10 digit/karakter.',
                'nomor_hp_orangtua.max' => 'Nomor handphone orang tua maksimal 20 digit/karakter.',
                'nomor_hp_orangtua.regex' => 'Format nomor handphone orang tua tidak valid.',
                'password_orangtua.min' => 'Kata sandi orang tua minimal 8 karakter.',
            ]
        );

        $this->validateParentAccount($validated);
        $validated['password'] = Hash::make($validated['password']);
        $validated['password_orangtua'] = empty($validated['password_orangtua'])
            ? $validated['password']
            : Hash::make($validated['password_orangtua']);

        return [
            'data' => $validated,
            'otp' => $otp->send($validated['email'], 'email'),
            'expires_at' => now()->addMinutes(30)->timestamp,
        ];
    }

    public function showOtp(Request $request)
    {
        $pending = $this->pendingRegistration($request);
        if (! $pending) {
            return $this->expiredRegistration();
        }

        return response()->view('pendaftaran-otp', [
            'email' => $pending['data']['email'],
            'resendIn' => max(0, $pending['otp']['resend_at'] - now()->timestamp),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function resendOtp(Request $request, RegistrationOtp $otp)
    {
        $pending = $this->pendingRegistration($request);
        if (! $pending) {
            return $this->expiredRegistration();
        }

        if ($pending['otp']['resend_at'] > now()->timestamp) {
            return redirect()->route('pendaftaran.otp')->withErrors(['resend' => 'Tunggu hingga hitung mundur selesai.']);
        }

        $request->session()->put('registration.otp.resend_at', now()->timestamp + RegistrationOtp::COOLDOWN);
        $pending['otp'] = $otp->send($pending['data']['email'], 'resend', $pending['otp']);
        $request->session()->put('registration', $pending);

        return redirect()->route('pendaftaran.otp')->with('status', 'Kode baru sudah dikirim.');
    }

    public function verifyOtp(Request $request, RegistrationOtp $otp)
    {
        $pending = $this->pendingRegistration($request);
        if (! $pending) {
            return $this->expiredRegistration();
        }

        $error = $this->checkCode($pending['otp'], $this->validatedCode($request), $otp);
        if ($error) {
            $request->session()->put('registration', $pending);

            return redirect()->route('pendaftaran.otp')->withErrors(['code' => $error['message']]);
        }

        try {
            $response = redirect('/login')->with('success', $this->createAccounts($pending['data']));
        } catch (ValidationException $exception) {
            $response = redirect()->route('pendaftaran')->withErrors($exception->errors());
        } catch (UniqueConstraintViolationException) {
            $response = redirect()->route('pendaftaran')->withErrors(['email' => 'Data pendaftaran sudah digunakan. Periksa kembali data siswa.']);
        }

        $request->session()->forget('registration');

        return $response;
    }

    public function apiJenjang()
    {
        $jenjang = MasterReferensi::jenjang()->with([
            'tingkatKelas' => fn ($query) => $query->where('status_aktif', true),
        ])->get();

        return response()->json([
            'data' => $jenjang->map(fn (MasterReferensi $item) => [
                'kode_referensi' => $item->kode_referensi,
                'nama_referensi' => $item->nama_referensi,
                'tingkat_kelas' => $item->tingkatKelas->map(fn ($tingkat) => [
                    'kode_tingkat_kelas' => $tingkat->kode_tingkat_kelas,
                    'nama_tingkat_kelas' => $tingkat->nama_tingkat_kelas,
                    'urutan_tingkat' => (int) $tingkat->urutan_tingkat,
                ])->values(),
            ])->values(),
        ]);
    }

    public function apiStart(Request $request, RegistrationOtp $otp)
    {
        $pending = $this->startRegistration($request, $otp);
        $id = Str::random(64);
        Cache::put('mobile-registration:'.$id, $pending, new \DateTimeImmutable('@'.$pending['expires_at']));

        return response()->json([
            'success' => true,
            'registration_id' => $id,
            'email' => $pending['data']['email'],
            'retry_after' => $this->resendDelay($pending),
        ], 201);
    }

    public function apiVerify(Request $request, RegistrationOtp $otp)
    {
        $code = $this->validatedCode($request);

        return $this->withMobileRegistration($request, function (string $key, array $pending) use ($otp, $code) {
            $error = $this->checkCode($pending['otp'], $code, $otp);
            if ($error) {
                Cache::put($key, $pending, new \DateTimeImmutable('@'.$pending['expires_at']));

                return response()->json($error, 422);
            }

            try {
                $message = $this->createAccounts($pending['data']);
            } catch (UniqueConstraintViolationException) {
                Cache::forget($key);

                return response()->json(['message' => 'Data pendaftaran sudah digunakan. Periksa kembali data siswa.'], 409);
            } catch (ValidationException $exception) {
                Cache::forget($key);

                throw $exception;
            }

            Cache::forget($key);

            return response()->json(['success' => true, 'message' => $message]);
        });
    }

    public function apiResend(Request $request, RegistrationOtp $otp)
    {
        return $this->withMobileRegistration($request, function (string $key, array $pending) use ($otp) {
            $delay = $this->resendDelay($pending);
            if ($delay > 0) {
                return response()->json([
                    'message' => 'Tunggu hingga hitung mundur selesai.',
                    'retry_after' => $delay,
                ], 429);
            }

            $expiry = new \DateTimeImmutable('@'.$pending['expires_at']);
            $pending['otp']['resend_at'] = now()->timestamp + RegistrationOtp::COOLDOWN;
            Cache::put($key, $pending, $expiry);
            try {
                $pending['otp'] = $otp->send($pending['data']['email'], 'resend', $pending['otp']);
            } catch (ValidationException $exception) {
                return response()->json([
                    'message' => $exception->errors()['resend'][0],
                    'retry_after' => $this->resendDelay($pending),
                ], 422);
            }
            Cache::put($key, $pending, $expiry);

            return response()->json(['success' => true, 'retry_after' => $this->resendDelay($pending)]);
        });
    }

    private function withMobileRegistration(Request $request, callable $operation)
    {
        $id = $request->validate(['registration_id' => ['required', 'string', 'size:64', 'alpha_num:ascii']])['registration_id'];
        $key = 'mobile-registration:'.$id;

        return Cache::lock($key.':lock', 120)->block(5, function () use ($key, $operation) {
            $pending = Cache::get($key);
            if (! $pending || $pending['expires_at'] <= now()->timestamp) {
                return response()->json(['message' => 'Sesi verifikasi berakhir. Isi kembali formulir pendaftaran.'], 410);
            }

            return $operation($key, $pending);
        });
    }

    private function resendDelay(array $pending): int
    {
        return max(0, $pending['otp']['resend_at'] - now()->timestamp);
    }

    private function validatedCode(Request $request): string
    {
        return $request->validate(['code' => ['required', 'string', 'digits:6']], [
            'code.required' => 'Masukkan kode OTP.',
            'code.digits' => 'Kode OTP harus terdiri dari 6 digit.',
        ])['code'];
    }

    private function checkCode(array &$challenge, string $code, RegistrationOtp $otp): ?array
    {
        if ($challenge['expires_at'] <= now()->timestamp) {
            return ['message' => 'Kode OTP kedaluwarsa. Minta kode baru.'];
        }
        if ($challenge['attempts'] >= 5) {
            return ['message' => 'Batas percobaan tercapai. Minta kode baru.'];
        }
        if ($otp->matches($challenge, $code)) {
            return null;
        }
        $challenge['attempts']++;

        return ['message' => $challenge['attempts'] === 5
            ? 'Batas percobaan tercapai. Minta kode baru.'
            : 'Kode OTP salah. Periksa email lalu coba lagi.'];
    }

    private function pendingRegistration(Request $request): ?array
    {
        $pending = $request->session()->get('registration');
        if ($pending && $pending['expires_at'] > now()->timestamp) {
            return $pending;
        }

        return null;
    }

    private function expiredRegistration()
    {
        return redirect()->route('pendaftaran')->withErrors(['email' => 'Sesi verifikasi berakhir. Isi kembali formulir pendaftaran.']);
    }

    private function validateParentAccount(array $data): void
    {
        if (! empty($data['email_orangtua']) && User::where('email', $data['email_orangtua'])->where('kode_tipe_pengguna', '!=', MasterReferensi::PERAN_ORTU)->exists()) {
            throw ValidationException::withMessages([
                'email_orangtua' => 'Email ini sudah terdaftar sebagai akun siswa/guru. Gunakan email lain untuk orang tua.',
            ]);
        }
    }

    private function createAccounts(array $validated): string
    {
        $adaOrangtua = false;

        DB::transaction(function () use ($validated, &$adaOrangtua) {
            $this->validateParentAccount($validated);
            validator($validated, [
                'email' => ['unique:pengguna,email'],
                'nisn' => ['unique:pengguna,nisn'],
                'kode_jenjang' => [Rule::exists('master_referensi', 'kode_referensi')->where('grup_referensi', MasterReferensi::GRUP_JENJANG)],
                'kode_tingkat_kelas' => [
                    Rule::exists('tingkat_kelas', 'kode_tingkat_kelas')->where(
                        fn ($query) => $query
                            ->where('kode_jenjang', $validated['kode_jenjang'])
                            ->where('status_aktif', true)
                    ),
                ],
            ])->validate();

            $siswa = User::create([
                'nisn' => $validated['nisn'],
                'nama_pengguna' => $validated['nama_pengguna'],
                'email' => $validated['email'],
                'nomor_hp' => $validated['nomor_handphone'],
                'password' => $validated['password'],
                'kode_jenjang' => $validated['kode_jenjang'],
                'kode_tingkat_kelas' => $validated['kode_tingkat_kelas'],
                'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
                'status_akun' => 'Nonaktif',
            ]);
            LogAktivitas::catat($siswa, 'Mendaftar sebagai siswa. Akun menunggu aktivasi administrator.');

            if (! empty($validated['nama_orangtua']) && ! empty($validated['email_orangtua'])) {
                $adaOrangtua = true;
                $orangtua = User::where('email', $validated['email_orangtua'])->first();

                if ($orangtua) {
                    if (! $orangtua->isOrangtua()) {
                        throw ValidationException::withMessages([
                            'email_orangtua' => 'Email ini sudah terdaftar sebagai akun siswa/guru. Gunakan email lain untuk orang tua.',
                        ]);
                    }
                } else {
                    $kodeOt = 'OT-' . strtoupper(Str::random(8));
                    while (User::where('kode_identitas_lain', $kodeOt)->exists()) {
                        $kodeOt = 'OT-' . strtoupper(Str::random(8));
                    }

                    $orangtua = User::create([
                        'nama_pengguna' => $validated['nama_orangtua'],
                        'email' => $validated['email_orangtua'],
                        'kode_identitas_lain' => $kodeOt,
                        'nomor_hp' => $validated['nomor_hp_orangtua'] ?? null,
                        'password' => $validated['password_orangtua'],
                        'kode_jenjang' => $validated['kode_jenjang'],
                        'kode_tipe_pengguna' => MasterReferensi::PERAN_ORTU,
                        'status_akun' => 'Nonaktif',
                    ]);
                }

                if (Schema::hasTable('orangtua_siswa')) {
                    OrangtuaSiswa::firstOrCreate([
                        'id_orangtua' => $orangtua->id_pengguna,
                        'id_siswa' => $siswa->id_pengguna,
                    ]);
                }
            }
        });

        return $adaOrangtua
            ? 'Pendaftaran berhasil! Akun siswa dan orang tua menunggu aktivasi administrator sebelum dapat digunakan untuk login.'
            : 'Pendaftaran berhasil! Akun siswa menunggu aktivasi administrator sebelum dapat digunakan untuk login.';
    }
}
