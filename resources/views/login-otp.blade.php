@extends('layouts.auth')

@section('title', 'Verifikasi Login - Arrava')

@section('auth_card')
    <section class="relative z-10 mx-auto my-auto w-full max-w-md rounded-xl border border-[#D8E7F8] bg-white p-6 sm:p-8">
        <h1 class="text-2xl font-bold">Verifikasi login</h1>
        <p class="mt-3 text-sm">
            Masukkan kode 6 digit yang dikirim ke <strong>{{ $email }}</strong>. Kode berlaku selama 5 menit.
        </p>

        <form class="mt-5" method="POST" action="{{ route('login.otp.verify') }}">
            @csrf
            <label class="auth-label" for="code">Kode OTP</label>
            <input class="auth-field" id="code" name="code" type="text" inputmode="numeric"
                autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required autofocus
                @error('code') aria-invalid="true" aria-describedby="code-error" @enderror>
            @error('code')
                <p id="code-error" class="mt-2 text-sm text-red-700" role="alert">{{ $message }}</p>
            @enderror
            <button class="auth-submit mt-4 w-full rounded-lg px-4 py-2 font-semibold text-white" type="submit">
                Verifikasi dan masuk
            </button>
        </form>

        <a class="mt-4 inline-block text-sm font-semibold text-blue-700 underline" href="{{ route('login') }}">
            Kembali ke login untuk meminta kode baru
        </a>
    </section>
@endsection
