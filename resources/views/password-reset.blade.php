@extends('layouts.auth')

@section('title', 'Lupa Kata Sandi - Arrava')

@section('auth_card')
    <section class="relative z-10 mx-auto my-auto w-full max-w-md rounded-xl border border-[#D8E7F8] bg-white p-6 sm:p-8">
        @if ($step === 'email')
            <h1 class="text-2xl font-bold">Lupa kata sandi</h1>
            <p class="mt-3 text-sm">Masukkan email akun Arrava untuk menerima kode OTP.</p>
            <form class="mt-5" method="POST" action="{{ route('password.email') }}">
                @csrf
                <label class="auth-label" for="email">Email</label>
                <input class="auth-field" id="email" name="email" type="email" autocomplete="email"
                    value="{{ old('email', $email) }}" maxlength="150" required autofocus>
                <button class="auth-submit mt-4 w-full rounded-lg px-4 py-2 font-semibold text-white" type="submit">
                    Kirim kode OTP
                </button>
            </form>
        @elseif ($step === 'otp')
            <h1 class="text-2xl font-bold">Verifikasi kode OTP</h1>
            <p class="mt-3 text-sm">
                Masukkan kode 6 digit yang dikirim ke <strong>{{ $email }}</strong>. Kode berlaku selama 5 menit.
            </p>
            <form class="mt-5" method="POST" action="{{ route('password.verify') }}">
                @csrf
                <label class="auth-label" for="code">Kode OTP</label>
                <input class="auth-field" id="code" name="code" type="text" inputmode="numeric"
                    autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required autofocus>
                <button class="auth-submit mt-4 w-full rounded-lg px-4 py-2 font-semibold text-white" type="submit">
                    Verifikasi kode
                </button>
            </form>
            <a class="mt-4 block text-sm underline" href="{{ route('password.request') }}">Minta kode baru atau ubah email</a>
        @else
            <h1 class="text-2xl font-bold">Buat kata sandi baru</h1>
            <p class="mt-3 text-sm">Gunakan minimal 8 karakter.</p>
            <form class="mt-5" method="POST" action="{{ route('password.update') }}">
                @csrf
                <label class="auth-label" for="password">Kata sandi baru</label>
                <input class="auth-field" id="password" name="password" type="password"
                    autocomplete="new-password" minlength="8" maxlength="72" required autofocus>
                <label class="auth-label mt-3" for="password_confirmation">Konfirmasi kata sandi baru</label>
                <input class="auth-field" id="password_confirmation" name="password_confirmation" type="password"
                    autocomplete="new-password" minlength="8" maxlength="72" required>
                <button class="auth-submit mt-4 w-full rounded-lg px-4 py-2 font-semibold text-white" type="submit">
                    Simpan kata sandi baru
                </button>
            </form>
        @endif

        @if ($errors->any())
            <p class="mt-3 text-sm text-red-700" role="alert">{{ $errors->first() }}</p>
        @endif
        <a class="mt-4 block text-sm underline" href="{{ route('login') }}">Kembali ke halaman login</a>
    </section>
@endsection
