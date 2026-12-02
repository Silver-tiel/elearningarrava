@extends('layouts.app')

@section('header')
    <h1 class="text-lg font-bold text-slate-800">Kelas</h1>
@endsection

@section('content')
    <div class="p-4 sm:p-8 max-w-7xl pb-24">
        @include('guru.presensi._flash')

        <div class="mb-6">
            <h2 class="text-2xl font-heading font-black text-[#082765]">Kelola Kelas</h2>
            <p class="text-xs sm:text-sm font-medium text-[#72839E] mt-1 leading-relaxed">
                Peserta dikelola secara khusus untuk setiap kelas. Guru pengampu wajib ditetapkan agar dapat mengelola presensi.
            </p>
            <a href="{{ route('guru.presensi.index', ['tab' => 'siswa']) }}"
                class="mt-4 inline-flex h-10 items-center rounded-xl bg-[#007FBE] px-4 text-sm font-bold text-white shadow-[0_3px_0_#005580] transition hover:bg-[#00679A]">
                Kembali ke Presensi
            </a>
        </div>

        <div class="bg-white rounded-2xl sm:rounded-3xl border-2 border-[#DCEFFF] overflow-x-auto shadow-[0_4px_0_#B2E7FC]">
            <table class="w-full text-sm">
                <thead class="bg-[#F0F6FF] text-[#465673] text-left text-xs font-black">
                    <tr>
                        <th class="px-4 py-3">Kelas</th>
                        <th class="px-4 py-3">Jenjang</th>
                        <th class="px-4 py-3">Tingkat</th>
                        <th class="px-4 py-3 text-center">Peserta</th>
                        <th class="px-4 py-3 text-center">Guru</th>
                        <th class="px-4 py-3">Jadwal</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3"><span class="sr-only">Aksi</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#DCEFFF]">
                    @forelse($kelasList as $k)
                        <tr class="hover:bg-[#F0F6FF]/60 transition">
                            <td class="px-4 py-3 font-heading font-black text-[#082765]">{{ $k->nama_tampilan }}</td>
                            <td class="px-4 py-3 text-[#465673]">{{ $k->jenjang->nama_referensi ?? '—' }}</td>
                            <td class="px-4 py-3 text-[#465673]">{{ $k->tingkatKelas->nama_tingkat_kelas ?? '—' }}</td>
                            <td class="px-4 py-3 text-center font-bold text-[#082765]">
                                {{ $k->peserta_count }}</td>
                            <td class="px-4 py-3 text-center font-bold text-[#082765]">{{ $k->guru_count }}</td>
                            <td class="px-4 py-3 text-[#72839E] text-xs font-medium">{{ $k->ringkasJadwal() }}</td>
                            <td class="px-4 py-3">
                                @if(!$k->status_aktif)
                                    <span
                                        class="inline-block px-2.5 py-1 rounded-full text-[11px] font-black bg-slate-100 text-slate-600 border border-slate-200">Nonaktif</span>
                                @elseif($k->aktifHariIni())
                                    <span
                                        class="inline-block px-2.5 py-1 rounded-full text-[11px] font-black bg-[#DCFCE7] text-[#059669] border border-[#BBF7D0]">Aktif
                                        hari ini</span>
                                @else
                                    <span
                                        class="inline-block px-2.5 py-1 rounded-full text-[11px] font-black bg-amber-50 text-amber-700 border border-amber-200">Di
                                        luar jadwal</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                <a href="{{ route('admin.kelas.show', $k->kode_kelas) }}"
                                    class="inline-flex items-center h-9 px-3.5 rounded-xl border-2 border-[#B2E7FC] bg-white hover:bg-[#F0F6FF] text-[#007FBE] text-xs font-bold shadow-[0_2px_0_#B2E7FC] active:translate-y-0.5 transition">Kelola</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-4 py-8 text-center text-[#72839E] text-sm font-bold">Belum ada kelas.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection