@extends('layouts.app')

@section('header')
    <a href="{{ route('guru.presensi.index', ['tab' => 'pelaporan']) }}" class="text-sm font-semibold text-sky-700">← Pelaporan Harian</a>
@endsection

@section('content')
    @php
        $siswaBintang = old('id_siswa_bintang', $hadir->firstWhere('is_bintang', true)?->id_siswa);
    @endphp

    <main class="mx-auto max-w-4xl space-y-5 p-4 pb-20 sm:p-8">
        @include('guru.presensi._flash')

        <header>
            <p class="text-sm font-bold text-sky-700">Laporan sesi presensi</p>
            <h2 class="mt-1 text-2xl font-black text-slate-900">{{ $sesi->jenjang?->nama_tipe }} • Kelas {{ $sesi->tingkatKelas?->nama }}</h2>
            <p class="mt-1 text-sm text-slate-600">{{ $sesi->mapel?->nama_mapel }} · {{ $sesi->tanggal?->locale('id')->translatedFormat('l, d F Y') }}</p>
        </header>

        <section class="grid grid-cols-2 gap-3 sm:grid-cols-5">
            @foreach([
                'hadir' => 'Hadir',
                'izin' => 'Izin',
                'sakit' => 'Sakit',
                'alpa' => 'Alpa',
                'belum_absen' => 'Belum absen',
            ] as $status => $label)
                <div class="rounded-xl border border-slate-200 bg-white p-4">
                    <p class="text-xs font-semibold text-slate-500">{{ $label }}</p>
                    <p class="mt-1 text-xl font-black text-slate-800">{{ $ringkasan[$status] }}</p>
                </div>
            @endforeach
        </section>

        <form method="POST" action="{{ route('guru.laporan-harian.update', $sesi->id_sesi) }}" class="space-y-5">
            @csrf
            @method('PUT')

            <section class="rounded-2xl border border-slate-200 bg-white p-5">
                <h3 class="font-bold text-slate-800">Informasi pembelajaran</h3>
                <dl class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div>
                        <dt class="text-xs font-semibold uppercase text-slate-400">Guru</dt>
                        <dd class="mt-1 font-bold text-slate-800">{{ auth()->user()->nama }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase text-slate-400">Mata pelajaran dari sesi</dt>
                        <dd class="mt-1 font-bold text-slate-800">{{ $sesi->mapel?->nama_mapel }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase text-slate-400">Jenjang dan tingkat kelas</dt>
                        <dd class="mt-1 font-bold text-slate-800">{{ $sesi->jenjang?->nama_tipe }} • Kelas {{ $sesi->tingkatKelas?->nama }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase text-slate-400">Tanggal sesi</dt>
                        <dd class="mt-1 font-bold text-slate-800">{{ $sesi->tanggal?->locale('id')->translatedFormat('l, d F Y') }}</dd>
                    </div>
                </dl>
            </section>

            <section class="space-y-4 rounded-2xl border border-slate-200 bg-white p-5">
                <h3 class="font-bold text-slate-800">Jam pelajaran</h3>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="waktu_mulai" class="mb-1 block text-sm font-semibold text-slate-700">Waktu mulai</label>
                        <input id="waktu_mulai" name="waktu_mulai" type="time" required
                               value="{{ old('waktu_mulai', $laporan?->waktu_mulai ? substr($laporan->waktu_mulai, 0, 5) : '') }}"
                               class="w-full rounded-lg border-slate-300">
                        @error('waktu_mulai')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="waktu_selesai" class="mb-1 block text-sm font-semibold text-slate-700">Waktu selesai</label>
                        <input id="waktu_selesai" name="waktu_selesai" type="time" required
                               value="{{ old('waktu_selesai', $laporan?->waktu_selesai ? substr($laporan->waktu_selesai, 0, 5) : '') }}"
                               class="w-full rounded-lg border-slate-300">
                        @error('waktu_selesai')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                    </div>
                </div>
            </section>

            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white">
                <div class="border-b border-slate-100 p-5">
                    <h3 class="font-bold text-slate-800">Siswa bintang (opsional)</h3>
                    <p class="mt-1 text-sm text-slate-500">Pilih dari siswa yang berstatus hadir pada sesi ini.</p>
                </div>
                <div class="divide-y divide-slate-100">
                    @forelse($hadir as $record)
                        <label class="flex cursor-pointer items-center gap-3 px-5 py-3 hover:bg-amber-50/60">
                            <input type="radio" name="id_siswa_bintang" value="{{ $record->id_siswa }}"
                                   @checked((string) $siswaBintang === (string) $record->id_siswa)
                                   class="h-4 w-4 border-slate-300 text-amber-500 focus:ring-amber-500">
                            <span class="font-semibold text-slate-800">{{ $record->siswa?->nama ?? 'Siswa' }}</span>
                            <span class="ml-auto text-xs text-slate-500">Hadir</span>
                        </label>
                    @empty
                        <p class="p-5 text-sm text-slate-500">Belum ada siswa yang hadir. Laporan tetap dapat disimpan.</p>
                    @endforelse
                </div>
                @error('id_siswa_bintang')<p class="px-5 pb-3 text-xs text-red-600">{{ $message }}</p>@enderror
            </section>

            <div class="flex justify-end gap-3">
                <a href="{{ route('guru.laporan-harian.index') }}" class="inline-flex h-10 items-center rounded-lg border border-slate-300 px-4 text-sm font-semibold text-slate-700">Batal</a>
                <button type="submit" class="inline-flex h-10 items-center rounded-lg bg-sky-700 px-5 text-sm font-bold text-white hover:bg-sky-800">Simpan laporan</button>
            </div>
        </form>
    </main>
@endsection
