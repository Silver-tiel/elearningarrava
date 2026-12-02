@extends('layouts.app')

@section('header')
<div class="flex w-full flex-col gap-3 py-1 sm:flex-row sm:items-center sm:justify-between">
    <div class="flex items-center gap-3">
        <a href="{{ route('admin.orangtua') }}" class="flex h-9 w-9 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-600 shadow-sm transition hover:bg-slate-50 hover:text-blue-600" title="Kembali ke Daftar Orang Tua">
            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
        </a>
        <div>
            <div class="flex items-center gap-2 text-xs"><span class="font-semibold uppercase tracking-wider text-blue-600">Admin</span><span class="text-slate-300">•</span><span class="text-slate-500">Profil Orang Tua</span></div>
            <h1 class="text-lg font-bold leading-tight text-slate-900">{{ $orangtua->nama_pengguna }}</h1>
        </div>
    </div>
    <a href="{{ route('admin.orangtua') }}" class="inline-flex items-center justify-center rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-600 shadow-sm transition hover:bg-slate-50">Daftar Orang Tua</a>
</div>
@endsection

@section('content')
@php
    $siswaTerhubung = $orangtua->siswaList->pluck('siswa')->filter();
    $fotoOrangtua = $orangtua->foto_profil_url;
@endphp
<div class="mx-auto max-w-6xl space-y-6 p-4 sm:p-6 lg:p-8">
    <section class="relative overflow-hidden rounded-3xl border border-blue-100 bg-gradient-to-br from-slate-950 via-blue-950 to-indigo-950 p-6 text-white shadow-xl sm:p-8">
        <div class="pointer-events-none absolute -right-20 -top-24 h-72 w-72 rounded-full bg-cyan-400/15 blur-3xl"></div>
        <div class="pointer-events-none absolute -bottom-28 -left-20 h-72 w-72 rounded-full bg-indigo-400/20 blur-3xl"></div>
        <div class="relative flex flex-col items-center gap-6 sm:flex-row sm:items-start">
            @if($fotoOrangtua)
                <img src="{{ $fotoOrangtua }}" alt="Foto {{ $orangtua->nama_pengguna }}" class="h-28 w-28 shrink-0 rounded-3xl border-4 border-white/20 object-cover shadow-lg">
            @else
                <div class="flex h-28 w-28 shrink-0 items-center justify-center rounded-3xl border-4 border-white/20 bg-white/10 text-4xl font-black text-cyan-200 shadow-lg">{{ strtoupper(substr($orangtua->nama_pengguna ?: 'O', 0, 1)) }}</div>
            @endif
            <div class="min-w-0 flex-1 text-center sm:text-left">
                <span class="inline-flex rounded-full border border-cyan-300/30 bg-cyan-300/10 px-3 py-1 text-[11px] font-bold uppercase tracking-wider text-cyan-200">Profil Orang Tua</span>
                <h2 class="mt-3 text-2xl font-extrabold tracking-tight sm:text-3xl">{{ $orangtua->nama_pengguna }}</h2>
                @if($orangtua->nama_akun)<p class="mt-1 text-sm text-slate-300">{{ '@' . $orangtua->nama_akun }}</p>@endif
                <div class="mt-4 flex flex-col flex-wrap justify-center gap-x-5 gap-y-2 text-sm text-slate-200 sm:flex-row sm:justify-start">
                    <span class="inline-flex min-w-0 items-center justify-center gap-2 sm:justify-start">
                        <svg class="h-4 w-4 shrink-0 text-cyan-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                        <span class="break-all">{{ $orangtua->email ?: 'Email belum diisi' }}</span>
                    </span>
                    <span class="inline-flex items-center justify-center gap-2 sm:justify-start">
                        <svg class="h-4 w-4 shrink-0 text-cyan-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498A1 1 0 0121 15.72V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
                        {{ $orangtua->nomor_hp ?: 'Nomor HP belum diisi' }}
                    </span>
                </div>
            </div>
            <div class="shrink-0 rounded-2xl border border-white/15 bg-white/10 px-5 py-4 text-center">
                <p class="text-3xl font-black">{{ $siswaTerhubung->count() }}</p><p class="mt-1 text-xs font-semibold text-slate-300">Siswa Terhubung</p>
            </div>
        </div>
    </section>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <section class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
            <h3 class="border-b border-slate-100 pb-4 text-base font-bold text-slate-900">Informasi Profil</h3>
            <dl class="divide-y divide-slate-100">
                <div class="py-3"><dt class="text-xs font-medium text-slate-400">Nama Lengkap</dt><dd class="mt-1 text-sm font-semibold text-slate-700">{{ $orangtua->nama_pengguna ?: '-' }}</dd></div>
                <div class="py-3"><dt class="text-xs font-medium text-slate-400">Email</dt><dd class="mt-1 break-all text-sm font-semibold text-slate-700">{{ $orangtua->email ?: '-' }}</dd></div>
                <div class="py-3"><dt class="text-xs font-medium text-slate-400">Nomor HP</dt><dd class="mt-1 text-sm font-semibold text-slate-700">{{ $orangtua->nomor_hp ?: '-' }}</dd></div>
                <div class="py-3">
                    <dt class="text-xs font-medium text-slate-400">Tanggal Terdaftar</dt>
                    <dd class="mt-1 text-sm font-semibold text-slate-700">{{ $orangtua->created_at ? $orangtua->created_at->translatedFormat('d F Y, H:i') : '-' }}</dd>
                </div>
            </dl>
        </section>

        <section class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm lg:col-span-2">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
                <div><h3 class="text-base font-bold text-slate-900">Orang Tua dari Siswa</h3><p class="mt-1 text-xs text-slate-500">Siswa yang terhubung dengan akun orang tua ini.</p></div>
                <span class="rounded-full bg-blue-50 px-3 py-1 text-xs font-bold text-blue-700">{{ $siswaTerhubung->count() }} siswa</span>
            </div>
            @if($siswaTerhubung->isNotEmpty())
                <div class="mt-4 space-y-3">
                    @foreach($siswaTerhubung as $siswa)
                        <article class="flex flex-col gap-4 rounded-2xl border border-slate-100 bg-slate-50/70 p-4 sm:flex-row sm:items-center">
                            @if($siswa->foto_profil_url)
                                <img src="{{ $siswa->foto_profil_url }}" alt="Foto {{ $siswa->nama_pengguna }}" class="h-14 w-14 shrink-0 rounded-2xl object-cover">
                            @else
                                <div class="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl bg-blue-100 text-xl font-black text-blue-700">{{ strtoupper(substr($siswa->nama_pengguna ?: 'S', 0, 1)) }}</div>
                            @endif
                            <div class="min-w-0 flex-1">
                                <h4 class="truncate font-bold text-slate-900">{{ $siswa->nama_pengguna }}</h4>
                                <p class="mt-1 text-xs text-slate-500">
                                    @if($siswa->nisn)NISN {{ $siswa->nisn }} <span class="mx-1 text-slate-300">·</span>@endif
                                    {{ $siswa->jenjang->nama_referensi ?? 'Jenjang belum ditentukan' }}
                                    @if($siswa->tingkatKelas)<span class="mx-1 text-slate-300">·</span>{{ $siswa->tingkatKelas->nama_tingkat_kelas }}@endif
                                </p>
                            </div>
                            <a href="{{ route('admin.siswa.profil', $siswa->id_pengguna) }}" class="inline-flex shrink-0 items-center justify-center rounded-xl border border-blue-200 bg-white px-3.5 py-2 text-xs font-bold text-blue-700 transition hover:bg-blue-50">Lihat Profil Siswa</a>
                        </article>
                    @endforeach
                </div>
            @else
                <div class="mt-4 rounded-2xl border border-dashed border-slate-200 px-5 py-10 text-center">
                    <p class="font-semibold text-slate-700">Belum ada siswa yang terhubung</p>
                    <p class="mt-1 text-sm text-slate-500">Relasi siswa untuk akun orang tua ini belum tersedia.</p>
                </div>
            @endif
        </section>
    </div>
</div>
@endsection
