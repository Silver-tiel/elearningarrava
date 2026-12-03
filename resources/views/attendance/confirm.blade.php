@extends('layouts.app')

@section('header')
<h1 class="text-lg font-bold text-slate-800">Absen Mentor</h1>
@endsection

@section('content')
<div class="p-4 sm:p-8 max-w-xl mx-auto space-y-4">
    @include('attendance._flash')

    @if($presensiGuru)
        @php
            $jadwal = $presensiGuru->jadwalGuru;
            $mulai = $presensiGuru->startsAt();
            $selesai = $presensiGuru->endsAt();
            $menungguMasuk = $presensiGuru->status_presensi === \App\Models\PresensiGuru::STATUS_TERJADWAL;
            $menungguPulang = $presensiGuru->status_presensi === \App\Models\PresensiGuru::STATUS_BELUM_PULANG
                && $presensiGuru->waktu_check_out === null;
        @endphp
        <div class="rounded-3xl border border-gray-100 bg-white p-6 shadow-sm">
            <p class="text-sm text-slate-500">Presensi jadwal guru</p>
            <h2 class="mt-1 text-2xl font-bold text-slate-800">{{ $jadwal?->kelas?->nama_tampilan }} · {{ $jadwal?->mapel?->nama_mapel }}</h2>
            <p class="mt-1 text-slate-500">{{ $mulai->translatedFormat('d M Y, H:i') }}–{{ $selesai->format('H:i') }}</p>
            <p class="mt-2 text-sm text-slate-600">Presensi dicatat atas nama akun: <b>{{ auth()->user()->nama_pengguna }}</b>.</p>

            @if($menungguMasuk && now()->lt($mulai))
                <div role="alert" class="mt-6 rounded-xl border border-amber-200 bg-amber-50 p-4 text-amber-900">Presensi belum dimulai. Mulai pukul {{ $mulai->format('H:i') }}.</div>
            @elseif($menungguMasuk && now()->gt($selesai))
                <div role="alert" class="mt-6 rounded-xl border border-red-200 bg-red-50 p-4 text-red-800">Waktu check-in sesi ini sudah berakhir.</div>
            @elseif($menungguMasuk || $menungguPulang)
                <form method="POST" action="{{ route('attendance.check-in') }}" class="mt-6">
                    @csrf
                    <input type="hidden" name="token" value="{{ $token }}">
                    <button type="submit" class="h-16 w-full rounded-xl bg-blue-600 text-xl font-bold text-white hover:bg-blue-700">
                        {{ $menungguMasuk ? 'Check-in sekarang' : 'Check-out sekarang' }}
                    </button>
                </form>
            @elseif($presensiGuru->status_presensi === \App\Models\PresensiGuru::STATUS_PERLU_VERIFIKASI)
                <div role="alert" class="mt-6 rounded-xl border border-amber-200 bg-amber-50 p-4 text-amber-900">Presensi belum lengkap dan sedang menunggu verifikasi admin.</div>
            @else
                <div role="alert" class="mt-6 rounded-xl border border-slate-200 bg-slate-50 p-4 text-slate-700">Presensi sesi ini sudah ditutup atau sudah selesai.</div>
            @endif
        </div>
        <a href="{{ route('guru.presensi.index', ['tab' => 'mentor']) }}" class="block text-center font-medium text-blue-600 underline">Kembali ke halaman scan</a>
    @elseif(!$session)
        <div role="alert" class="rounded-2xl border border-red-200 bg-red-50 p-6 text-red-800">
            <p class="font-bold text-lg mb-1">QR tidak dikenali</p>
            <p>Token pada tautan ini tidak valid. Minta admin menampilkan QR yang benar.</p>
        </div>
        <a href="{{ route('attendance.scan') }}" class="block w-full h-14 leading-[3.5rem] text-center rounded-xl bg-blue-600 text-white font-bold">Buka halaman scan</a>
    @else
        <div class="bg-white rounded-3xl border border-gray-100 shadow-sm p-6">
            <p class="text-sm text-slate-500">Sesi absensi</p>
            <h2 class="text-2xl font-bold text-slate-800">{{ $session->judul_sesi }}</h2>
            <p class="text-slate-500 mt-1">{{ $session->startsAt()->format('d M Y, H:i') }} – {{ $session->batas_kadaluarsa?->format('H:i') }}</p>

            @if($status === \App\Models\SesiPresensi::STATUS_BUKA && $session->hasStarted())
                <form method="POST" action="{{ route('attendance.check-in') }}" class="mt-6">
                    @csrf
                    <input type="hidden" name="token" value="{{ $token }}">
                    <button type="submit" class="w-full h-16 rounded-xl bg-blue-600 text-white text-xl font-bold hover:bg-blue-700">Check-in sekarang</button>
                </form>
                <p class="text-xs text-slate-500 mt-3 text-center">Kehadiran dicatat atas nama akun Anda: <b>{{ auth()->user()->nama_pengguna }}</b>.</p>
            @elseif($status === \App\Models\SesiPresensi::STATUS_BUKA)
                <div role="alert" class="mt-6 rounded-xl border border-amber-200 bg-amber-50 p-4 text-amber-900">Sesi belum dimulai. Mulai pukul {{ $session->startsAt()->format('H:i') }}.</div>
            @elseif($status === \App\Models\SesiPresensi::STATUS_TUTUP)
                <div role="alert" class="mt-6 rounded-xl border border-red-200 bg-red-50 p-4 text-red-800">Sesi ini sudah ditutup oleh admin.</div>
            @else
                <div role="alert" class="mt-6 rounded-xl border border-red-200 bg-red-50 p-4 text-red-800">Sesi ini sudah berakhir.</div>
            @endif
        </div>
        <a href="{{ route('guru.presensi.index', ['tab' => 'mentor']) }}" class="block text-center text-blue-600 font-medium underline">Kembali ke halaman scan</a>
    @endif
</div>
@endsection
