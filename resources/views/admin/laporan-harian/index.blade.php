@extends('layouts.app')

@section('header')
<h1 class="text-lg font-bold text-slate-800">Rekap Laporan Harian Guru</h1>
@endsection

@section('content')
<div class="mx-auto max-w-7xl p-4 sm:p-6 lg:p-8">
    <div class="mb-6">
        <h2 class="text-2xl font-black text-[#082765]">Rekap Laporan Harian Guru</h2>
        <p class="mt-1 text-sm text-[#72839E]">Data mentor, kehadiran siswa, nilai, dan Bintang Hari Ini dihimpun dari sesi presensi.</p>
    </div>

    <form method="GET" action="{{ route('admin.laporan-harian') }}" class="mb-5 flex flex-wrap items-end gap-3 rounded-2xl border border-[#DCEFFF] bg-white p-4">
        <div>
            <label for="tanggal" class="mb-1 block text-xs font-bold text-slate-600">Tanggal</label>
            <input id="tanggal" name="tanggal" type="date" value="{{ request('tanggal', $tanggal) }}" class="rounded-lg border-slate-300 text-sm focus:border-sky-600 focus:ring-sky-600">
        </div>
        <div>
            <label for="id_guru" class="mb-1 block text-xs font-bold text-slate-600">Guru</label>
            <select id="id_guru" name="id_guru" class="min-w-52 rounded-lg border-slate-300 text-sm focus:border-sky-600 focus:ring-sky-600">
                <option value="">Semua guru</option>
                @foreach($guruList as $guru)
                    <option value="{{ $guru->id_pengguna }}" @selected((string) request('id_guru') === (string) $guru->id_pengguna)>{{ $guru->nama_pengguna }}</option>
                @endforeach
            </select>
        </div>
        <button class="h-10 rounded-lg bg-sky-700 px-4 text-sm font-bold text-white hover:bg-sky-800">Terapkan</button>
        <a href="{{ route('admin.laporan-harian') }}" class="inline-flex h-10 items-center rounded-lg border border-slate-300 px-4 text-sm font-semibold text-slate-700">Reset</a>
        <a href="{{ route('admin.laporan-harian.export', ['tanggal' => $tanggal]) }}"
           class="inline-flex h-10 items-center rounded-lg bg-emerald-700 px-4 text-sm font-bold text-white hover:bg-emerald-800">
            Unduh Excel harian
        </a>
    </form>

    <section class="mb-5 overflow-hidden rounded-2xl border border-[#DCEFFF] bg-white shadow-sm">
        <div class="border-b border-[#DCEFFF] bg-[#F0F6FF] px-4 py-3">
            <h3 class="font-bold text-[#082765]">Kehadiran mentor · {{ \Illuminate\Support\Carbon::parse($tanggal)->locale('id')->translatedFormat('l, d F Y') }}</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[640px] text-left text-sm">
                <thead class="text-xs font-bold uppercase text-[#465673]">
                    <tr>
                        <th class="px-4 py-3">Mentor / guru</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Waktu check-in</th>
                        <th class="px-4 py-3">Sesi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($mentorKehadiran as $mentor)
                        <tr>
                            <td class="px-4 py-3 font-semibold text-slate-800">{{ $mentor['nama'] }}</td>
                            <td class="px-4 py-3">{{ $mentor['status'] }}</td>
                            <td class="px-4 py-3">{{ $mentor['waktu'] ?? '—' }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ $mentor['sesi'] ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-6 text-center text-slate-500">Belum ada data mentor.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="overflow-hidden rounded-2xl border border-[#DCEFFF] bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[1000px] text-left text-sm">
                <thead class="bg-[#F0F6FF] text-xs font-bold uppercase tracking-wide text-[#465673]">
                    <tr>
                        <th class="px-4 py-3">Hari / tanggal</th>
                        <th class="px-4 py-3">Guru</th>
                        <th class="px-4 py-3">Jenjang / kelas</th>
                        <th class="px-4 py-3">Mata pelajaran</th>
                        <th class="px-4 py-3">Jam pelajaran</th>
                        <th class="px-4 py-3">Kehadiran siswa</th>
                        <th class="px-4 py-3">Bintang Hari Ini</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($sesiPresensi as $item)
                        @php
                            $barisPresensi = $item->presensi;
                            $bintang = $barisPresensi->first(fn ($record) => $record->status_bintang);
                        @endphp
                        <tr>
                            <td class="px-4 py-4 font-semibold text-slate-800">
                                {{ $item->tanggal_sesi?->locale('id')->translatedFormat('l') ?? '—' }}<br>
                                <span class="text-xs font-medium text-slate-500">{{ $item->tanggal_sesi?->format('d M Y') ?? '—' }}</span>
                            </td>
                            <td class="px-4 py-4 font-semibold text-slate-800">{{ $item->guru?->nama_pengguna ?? '—' }}</td>
                            <td class="px-4 py-4 font-semibold text-slate-800">
                                {{ $item->jenjang?->nama_referensi ?? 'Jenjang tidak tersedia' }} • Kelas {{ $item->tingkatKelas?->nama_tingkat_kelas ?? '—' }}
                            </td>
                            <td class="px-4 py-4 text-slate-700">{{ $item->mapel?->nama_mapel ?? '—' }}</td>
                            <td class="px-4 py-4 text-slate-700">
                                @if($item->waktu_mulai && $item->waktu_selesai)
                                    {{ substr($item->waktu_mulai, 0, 5) }}–{{ substr($item->waktu_selesai, 0, 5) }}
                                @else
                                    <span class="text-amber-700">Jam belum diisi</span>
                                @endif
                            </td>
                            <td class="px-4 py-4 text-xs text-slate-700">
                                Hadir {{ $barisPresensi->where('status_kehadiran', 'hadir')->count() }}/{{ $barisPresensi->count() }}<br>
                                Izin {{ $barisPresensi->where('status_kehadiran', 'izin')->count() }} ·
                                Sakit {{ $barisPresensi->where('status_kehadiran', 'sakit')->count() }} ·
                                Alfa {{ $barisPresensi->where('status_kehadiran', 'alpha')->count() }} ·
                                Belum {{ $barisPresensi->where('status_kehadiran', 'belum_absen')->count() }}
                            </td>
                            <td class="px-4 py-4 font-semibold text-amber-700">{{ $bintang?->siswa?->nama_pengguna ?? 'Belum dipilih' }}</td>
                            <td class="px-4 py-4 text-right">
                                <a href="{{ route('guru.presensi.rekap', $item->kode_sesi) }}" class="inline-flex h-9 items-center rounded-lg bg-sky-700 px-3 text-xs font-bold text-white hover:bg-sky-800">
                                    Lihat siswa
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-4 py-10 text-center font-semibold text-slate-500">Belum ada sesi presensi yang sesuai filter.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($sesiPresensi->hasPages())
            <div class="border-t border-slate-100 px-4 py-3">{{ $sesiPresensi->links() }}</div>
        @endif
    </section>
</div>
@endsection
