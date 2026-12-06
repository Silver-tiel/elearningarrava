@extends('layouts.app')

@section('header')
<h1 class="text-lg font-bold text-gray-900">Manajemen Orang Tua</h1>
@endsection

@section('content')
<div class="mx-auto max-w-7xl space-y-6 p-4 sm:p-6 lg:p-8">
    <div>
        <h1 class="text-2xl font-bold text-slate-800">Direktori Orang Tua</h1>
        <p class="mt-1 text-sm text-slate-500">Lihat profil orang tua dan siswa yang terhubung.</p>
    </div>

    <form method="GET" action="{{ route('admin.orangtua') }}" class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
        <label for="parent-search" class="mb-2 block text-sm font-bold text-slate-700">Cari orang tua atau siswa</label>
        <div class="flex flex-col gap-2 sm:flex-row">
            <input id="parent-search" type="search" name="search" value="{{ $search }}"
                placeholder="Nama, email, nomor HP, atau nama siswa..."
                class="min-w-0 flex-1 rounded-xl border border-slate-200 px-4 py-2.5 text-sm text-slate-700 outline-none transition focus:border-blue-400 focus:ring-2 focus:ring-blue-100">
            <button type="submit" class="rounded-xl bg-blue-600 px-5 py-2.5 text-sm font-bold text-white transition hover:bg-blue-700">Cari</button>
            @if($search !== '')
                <a href="{{ route('admin.orangtua') }}" class="rounded-xl border border-slate-200 px-5 py-2.5 text-center text-sm font-semibold text-slate-600 hover:bg-slate-50">Reset</a>
            @endif
        </div>
        <p class="mt-3 text-xs font-semibold text-slate-500">
            {{ $filteredParentCount }} orang tua ditemukan
            @if($orangtuaList->total() > 0)
                <span class="font-normal">· Menampilkan {{ $orangtuaList->firstItem() }}–{{ $orangtuaList->lastItem() }} dari {{ $orangtuaList->total() }}</span>
            @endif
        </p>
    </form>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
        @forelse($orangtuaList as $orangtua)
            @php
                $siswaTerhubung = $orangtua->siswaList->pluck('siswa')->filter();
                $fotoOrangtua = $orangtua->foto_profil_url;
            @endphp
            <article class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm transition hover:-translate-y-0.5 hover:shadow-lg">
                <div class="h-2 bg-gradient-to-r from-blue-500 via-cyan-400 to-indigo-500"></div>
                <div class="p-5">
                    <div class="flex items-start gap-4">
                        @if($fotoOrangtua)
                            <img src="{{ $fotoOrangtua }}" alt="Foto {{ $orangtua->nama_pengguna }}" class="h-16 w-16 shrink-0 rounded-2xl object-cover ring-2 ring-blue-100">
                        @else
                            <div class="flex h-16 w-16 shrink-0 items-center justify-center rounded-2xl bg-blue-50 text-2xl font-black text-blue-600 ring-2 ring-blue-100">
                                {{ strtoupper(substr($orangtua->nama_pengguna ?: 'O', 0, 1)) }}
                            </div>
                        @endif
                        <div class="min-w-0 flex-1">
                            <h2 class="truncate text-lg font-extrabold text-slate-900">{{ $orangtua->nama_pengguna }}</h2>
                            <p class="mt-0.5 truncate text-xs text-slate-500">{{ $orangtua->nama_akun ? '@' . $orangtua->nama_akun : 'Akun Orang Tua' }}</p>
                            <span class="mt-2 inline-flex rounded-full border border-blue-100 bg-blue-50 px-2.5 py-1 text-[11px] font-bold text-blue-700">
                                {{ $siswaTerhubung->count() }} siswa terhubung
                            </span>
                        </div>
                    </div>
                    <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                        @if(($orangtua->status_akun ?? 'Aktif') === 'Nonaktif')
                            <span class="inline-flex rounded-full border border-rose-200 bg-rose-50 px-2.5 py-1 text-[11px] font-bold text-rose-700">Nonaktif</span>
                        @else
                            <span class="inline-flex rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-1 text-[11px] font-bold text-emerald-700">Aktif</span>
                        @endif
                        <form method="POST" action="{{ route('admin.orangtua.status', $orangtua->id_pengguna) }}">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="search" value="{{ $search }}">
                            <input type="hidden" name="status" value="{{ ($orangtua->status_akun ?? 'Aktif') === 'Nonaktif' ? 'Aktif' : 'Nonaktif' }}">
                            <button type="submit"
                                class="rounded-lg px-3 py-1.5 text-xs font-bold transition {{ ($orangtua->status_akun ?? 'Aktif') === 'Nonaktif' ? 'bg-emerald-600 text-white hover:bg-emerald-700' : 'border border-slate-200 bg-white text-slate-600 hover:bg-slate-50' }}">
                                {{ ($orangtua->status_akun ?? 'Aktif') === 'Nonaktif' ? 'Aktifkan Akun' : 'Nonaktifkan' }}
                            </button>
                        </form>
                    </div>
                    <div class="mt-5 space-y-2.5 border-t border-slate-100 pt-4 text-sm">
                        <p class="flex min-w-0 items-center gap-2 text-slate-600">
                            <svg class="h-4 w-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                            </svg>
                            <span class="truncate">{{ $orangtua->email ?: 'Email belum diisi' }}</span>
                        </p>
                        <p class="flex items-center gap-2 text-slate-600">
                            <svg class="h-4 w-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498A1 1 0 0121 15.72V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/>
                            </svg>
                            <span>{{ $orangtua->nomor_hp ?: 'Nomor HP belum diisi' }}</span>
                        </p>
                    </div>
                    <div class="mt-4">
                        <p class="mb-2 text-[11px] font-extrabold uppercase tracking-wider text-slate-400">Orang tua dari</p>
                        @if($siswaTerhubung->isNotEmpty())
                            <div class="flex flex-wrap gap-1.5">
                                @foreach($siswaTerhubung->take(3) as $siswa)
                                    <span class="max-w-full truncate rounded-lg bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700">{{ $siswa->nama_pengguna }}</span>
                                @endforeach
                                @if($siswaTerhubung->count() > 3)
                                    <span class="rounded-lg bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-500">+{{ $siswaTerhubung->count() - 3 }} lainnya</span>
                                @endif
                            </div>
                        @else
                            <p class="text-xs text-slate-400">Belum terhubung dengan siswa.</p>
                        @endif
                    </div>
                    <a href="{{ route('admin.orangtua.profil', $orangtua->id_pengguna) }}"
                        class="mt-5 inline-flex w-full items-center justify-center gap-2 rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-bold text-white transition hover:bg-blue-700">
                        Lihat Profil
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                    </a>
                </div>
            </article>
        @empty
            <div class="col-span-full rounded-3xl border border-dashed border-slate-300 bg-white px-6 py-14 text-center">
                <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-blue-50 text-blue-600">
                    <svg class="h-7 w-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M16 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2m12-13a4 4 0 11-8 0 4 4 0 018 0zm2 5h4m-2-2v4"/>
                    </svg>
                </div>
                <h2 class="mt-4 text-lg font-bold text-slate-800">Data orang tua tidak ditemukan</h2>
                <p class="mt-1 text-sm text-slate-500">{{ $search !== '' ? 'Coba gunakan kata kunci pencarian lain.' : 'Belum ada akun orang tua yang terdaftar.' }}</p>
            </div>
        @endforelse
    </div>

    @if($orangtuaList->hasPages())
        <div>{{ $orangtuaList->links() }}</div>
    @endif
</div>
@endsection