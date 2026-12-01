@extends('layouts.app')

@section('header')
    <a href="{{ route('guru.presensi.index') }}" class="text-sm font-medium text-sky-700">← Presensi</a>
@endsection

@section('content')
    @php
        $labels = [
            'hadir' => 'Hadir',
            'izin' => 'Izin',
            'sakit' => 'Sakit',
            'alpa' => 'Alpa',
            'belum_absen' => 'Belum absen',
        ];
    @endphp

    <main class="mx-auto max-w-6xl space-y-6 p-4 pb-20 sm:p-8">
        @include('guru.presensi._flash')

        <header class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-sm font-bold text-sky-700">Rekap presensi</p>
                <h2 class="mt-1 text-2xl font-black text-slate-900">{{ $sesi->jenjang?->nama_tipe }} • Kelas {{ $sesi->tingkatKelas?->nama }}</h2>
                <p class="mt-1 text-sm text-slate-600">{{ $sesi->mapel?->nama_mapel }} · {{ $sesi->tanggal?->format('d M Y') }}</p>
            </div>
            <span class="rounded-full bg-slate-100 px-3 py-1.5 text-xs font-bold text-slate-700">{{ $sesi->statusTampil() }}</span>
        </header>

        @if(auth()->user()->isGuru())
            <a href="{{ route('guru.laporan-harian.edit', $sesi->id_sesi) }}" class="inline-flex rounded-lg border border-sky-200 bg-sky-50 px-4 py-2.5 text-sm font-bold text-sky-800 hover:bg-sky-100">
                {{ $sesi->laporanHarian()->exists() ? 'Lihat / ubah laporan harian' : 'Buat laporan harian' }}
            </a>
        @endif

        <section class="grid grid-cols-2 gap-3 sm:grid-cols-5">
            @foreach([
                'hadir' => 'Hadir',
                'izin' => 'Izin',
                'sakit' => 'Sakit',
                'alpa' => 'Alpa',
                'belum_absen' => 'Belum absen',
            ] as $status => $label)
                <div class="rounded-xl border border-slate-200 bg-white p-4">
                    <p class="text-sm font-medium text-slate-500">{{ $label }}</p>
                    <p class="mt-1 text-2xl font-black text-slate-800">{{ $ringkasan[$status] }}</p>
                </div>
            @endforeach
        </section>

        <div class="flex flex-wrap gap-3">
            @if($sesi->bisaDipindai())
                <a href="{{ route('guru.presensi.scan', $sesi->id_sesi) }}" class="rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-bold text-white hover:bg-sky-800">Lanjut scan</a>
            @elseif(!$sesi->isBuka() && auth()->user()->isGuru() && (int) auth()->id() === (int) $sesi->id_guru)
                <form method="POST" action="{{ route('guru.presensi.buka', $sesi->id_sesi) }}">
                    @csrf
                    <button class="rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-bold text-white hover:bg-sky-800">Buka kembali sesi</button>
                </form>
            @endif
        </div>

        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white">
            <div class="border-b border-slate-200 px-4 py-4">
                <h3 class="font-bold text-slate-900">Daftar siswa</h3>
                <p class="mt-1 text-sm text-slate-500">Perubahan status manual tetap tercatat bersama sesi ini.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[780px] text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-bold uppercase text-slate-500">
                        <tr>
                            <th class="px-4 py-3">Siswa</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Waktu scan</th>
                            <th class="px-4 py-3">Keterangan</th>
                            <th class="px-4 py-3">Ubah status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($baris as $record)
                            <tr>
                                <td class="px-4 py-3 font-semibold text-slate-800">{{ $record->siswa?->nama ?? 'Akun siswa tidak tersedia' }}</td>
                                <td class="px-4 py-3">{{ $labels[$record->status] ?? $record->status }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ $record->waktu_scan?->format('H:i') ?? '—' }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ $record->keterangan ?: '—' }}</td>
                                <td class="px-4 py-3">
                                    <form method="POST" action="{{ route('guru.presensi.siswa.status', [$sesi->id_sesi, $record->id_siswa]) }}" class="flex min-w-[360px] gap-2">
                                        @csrf
                                        @method('PATCH')
                                        <select name="status" required class="w-28 rounded-lg border-slate-300 text-xs">
                                            <option value="" selected disabled>Pilih</option>
                                            @foreach(['hadir', 'izin', 'sakit', 'alpa'] as $status)
                                                <option value="{{ $status }}">{{ $labels[$status] }}</option>
                                            @endforeach
                                        </select>
                                        <input name="keterangan" maxlength="1000" class="min-w-0 flex-1 rounded-lg border-slate-300 text-xs" placeholder="Keterangan" value="{{ $record->keterangan }}">
                                        <button class="rounded-lg bg-slate-800 px-3 py-2 text-xs font-bold text-white">Simpan</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-8 text-center text-slate-500">Belum ada siswa pada sesi ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <form method="POST" action="{{ route('guru.presensi.nilai', $sesi->id_sesi) }}" class="overflow-hidden rounded-2xl border border-slate-200 bg-white">
            @csrf
            <div class="border-b border-slate-200 px-4 py-4">
                <h3 class="font-bold text-slate-900">Nilai dan siswa bintang</h3>
                <p class="mt-1 text-sm text-slate-500">Nilai dan siswa bintang hanya berlaku untuk siswa yang hadir.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[560px] text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-bold uppercase text-slate-500">
                        <tr>
                            <th class="px-4 py-3">Siswa hadir</th>
                            <th class="px-4 py-3">Nilai</th>
                            <th class="px-4 py-3">Siswa bintang</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($baris->where('status', 'hadir') as $record)
                            <tr>
                                <td class="px-4 py-3 font-semibold text-slate-800">{{ $record->siswa?->nama ?? 'Siswa' }}</td>
                                <td class="px-4 py-3">
                                    <input type="number" name="nilai[{{ $record->id_siswa }}]" value="{{ old('nilai.'.$record->id_siswa, $record->nilai) }}"
                                           min="0" max="100" step="0.01" class="w-28 rounded-lg border-slate-300 text-sm" aria-label="Nilai {{ $record->siswa?->nama }}">
                                </td>
                                <td class="px-4 py-3">
                                    <label class="inline-flex items-center gap-2">
                                        <input type="radio" name="id_siswa_bintang" value="{{ $record->id_siswa }}" @checked(old('id_siswa_bintang', $record->is_bintang ? $record->id_siswa : null) == $record->id_siswa)>
                                        <span>Pilih</span>
                                    </label>
                                </td>
                            </tr>
                        @endforeach
                        @if($baris->where('status', 'hadir')->isEmpty())
                            <tr><td colspan="3" class="px-4 py-8 text-center text-slate-500">Belum ada siswa yang hadir.</td></tr>
                        @endif
                    </tbody>
                </table>
            </div>
            <div class="flex justify-end border-t border-slate-200 p-4">
                <button type="submit" class="rounded-lg bg-slate-800 px-4 py-2.5 text-sm font-bold text-white">Simpan nilai</button>
            </div>
        </form>
    </main>
@endsection
