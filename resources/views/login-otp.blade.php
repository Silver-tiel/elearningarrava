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

        <form class="mt-4" method="POST" action="{{ route('login.otp.resend') }}">
            @csrf
            @if (session('status'))
                <p class="mb-2 text-sm text-green-700" role="status">{{ session('status') }}</p>
            @endif
            @error('resend')
                <p class="mb-2 text-sm text-red-700" role="alert">{{ $message }}</p>
            @enderror
            <button id="resend-otp" type="submit" data-wait="{{ $resendIn }}" aria-describedby="resend-countdown"
                class="rounded-lg border border-[#082765] px-3 py-2 text-sm font-semibold disabled:cursor-not-allowed disabled:opacity-60"
                @disabled($resendIn > 0)>
                Kirim ulang kode
            </button>
            <p id="resend-countdown" class="mt-2 text-sm text-[#536DA1]">
                @if ($resendIn > 0)
                    Kirim ulang tersedia dalam {{ $resendIn }} detik.
                @endif
            </p>
        </form>
    </section>
@endsection

@section('scripts')
    <script>
        const resendButton = document.getElementById('resend-otp');
        const resendCountdown = document.getElementById('resend-countdown');
        const resendReadyAt = Date.now() + Number(resendButton.dataset.wait) * 1000;

        function updateResendCountdown() {
            const remaining = Math.max(0, Math.ceil((resendReadyAt - Date.now()) / 1000));
            resendButton.disabled = remaining > 0;
            resendCountdown.textContent = remaining > 0 ? `Kirim ulang tersedia dalam ${remaining} detik.` : '';
            if (remaining > 0) window.setTimeout(updateResendCountdown, 250);
        }

        updateResendCountdown();
    </script>
@endsection
