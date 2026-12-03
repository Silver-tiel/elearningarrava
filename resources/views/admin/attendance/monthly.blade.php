@extends('layouts.app')

@section('header')
    <a href="{{ route('guru.presensi.index', ['tab' => 'guru']) }}" class="text-sm font-bold text-blue-600">← Presensi Guru</a>
@endsection

@section('content')
    <div class="mx-auto max-w-7xl space-y-5 p-4 pb-24 sm:p-8">
        @include('guru.presensi._flash')
        <div>
            <h2 class="text-2xl font-heading font-black text-[#082765]">Rekap Presensi Bulanan</h2>
            <p class="text-sm text-[#72839E]">Menampilkan jumlah sesi yang sudah final, tanpa perhitungan nominal gaji.</p>
        </div>

        <form method="GET" class="flex flex-wrap items-end gap-3 rounded-2xl border-2 border-[#DCEFFF] bg-white p-4">
            <div>
                <label for="bulan" class="mb-1 block text-sm font-bold text-[#465673]">Bulan</label>
                <input id="bulan" name="bulan" type="month" value="{{ request('bulan', $bulan->format('Y-m')) }}"
                       class="h-11 rounded-xl border border-slate-300 px-3">
            </div>
            <div>
                <label for="id_guru" class="mb-1 block text-sm font-bold text-[#465673]">Guru</label>
                <select id="id_guru" name="id_guru" class="h-11 min-w-56 rounded-xl border border-slate-300 px-3">
                    <option value="">Semua guru</option>
                    @foreach($guruList as $guru)
                        <option value="{{ $guru->id_pengguna }}" @selected($guruTerpilih === $guru->id_pengguna)>{{ $guru->nama_pengguna }}</option>
                    @endforeach
                </select>
            </div>
            <button class="h-11 rounded-xl bg-[#007FBE] px-5 font-bold text-white">Tampilkan</button>
        </form>

        <div class="space-y-4">
            @forelse($rekap as $baris)
                <section class="overflow-x-auto rounded-2xl border-2 border-[#DCEFFF] bg-white shadow-[0_4px_0_#B2E7FC]">
                    <div class="flex flex-wrap items-center justify-between gap-2 bg-[#F0F6FF] px-4 py-3">
                        <h3 class="font-heading font-black text-[#082765]">{{ $baris['guru']?->nama_pengguna ?? 'Guru tidak tersedia' }}</h3>
                        <p class="text-sm font-bold text-[#465673]">
                            Total diakui: {{ number_format($baris['jumlah_sesi_diakui'], 1, ',', '') }} sesi ·
                            {{ $baris['perlu_verifikasi'] }} perlu verifikasi · {{ $baris['tidak_hadir'] }} tidak hadir ·
                            {{ $baris['dibatalkan'] }} dibatalkan
                        </p>
                    </div>
                    <table class="w-full text-sm">
                        <thead class="text-left text-xs font-black text-[#465673]">
                            <tr>
                                <th class="px-4 py-3">Tanggal</th><th class="px-4 py-3">Kelas &amp; Mapel</th>
                                <th class="px-4 py-3">Waktu</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Diakui</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#DCEFFF]">
                            @foreach($baris['records'] as $presensi)
                                <tr>
                                    <td class="whitespace-nowrap px-4 py-3">{{ $presensi->tanggal_sesi->format('d/m/Y') }}</td>
                                    <td class="px-4 py-3">{{ $presensi->jadwalGuru?->kelas?->nama_tampilan }} · {{ $presensi->jadwalGuru?->mapel?->nama_mapel }}</td>
                                    <td class="whitespace-nowrap px-4 py-3">
                                        {{ $presensi->jadwalGuru?->waktuSesi() ?? (substr((string) $presensi->waktu_mulai_rencana, 0, 5).'–'.substr((string) $presensi->waktu_selesai_rencana, 0, 5)) }}
                                        @if($presensi->waktu_check_in) <span class="block text-xs text-slate-500">Masuk {{ $presensi->waktu_check_in->format('H:i') }}@if($presensi->waktu_check_out) · Pulang {{ $presensi->waktu_check_out->format('H:i') }}@endif</span> @endif
                                    </td>
                                    <td class="px-4 py-3">
                                        {{ str_replace('_', ' ', ucfirst($presensi->status_presensi)) }}
                                        @if($presensi->dikoreksi_oleh)
                                            <span class="mt-1 block text-xs text-slate-500">
                                                Diverifikasi {{ $presensi->dikorektor?->nama_pengguna ?? 'admin' }}: {{ $presensi->alasan_koreksi }}
                                            </span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 font-bold">{{ $presensi->jumlah_sesi_diakui !== null ? number_format((float) $presensi->jumlah_sesi_diakui, 1, ',', '') : '—' }}</td>
                                </tr>
                                @if($presensi->status_presensi === \App\Models\PresensiGuru::STATUS_PERLU_VERIFIKASI && $presensi->waktu_check_in)
                                    <tr>
                                        <td colspan="5" class="px-4 py-3">
                                            <form method="POST" action="{{ route('admin.attendance.scheduled.correct-check-out', $presensi) }}" class="flex flex-wrap items-end gap-2">
                                                @csrf @method('PATCH')
                                                <label class="text-xs font-semibold">Waktu pulang
                                                    <input name="waktu_check_out" type="datetime-local" required class="mt-1 h-10 rounded-lg border border-slate-300 px-2">
                                                </label>
                                                <label class="min-w-52 flex-1 text-xs font-semibold">Alasan
                                                    <input name="alasan_koreksi" type="text" required maxlength="1000" class="mt-1 h-10 w-full rounded-lg border border-slate-300 px-2">
                                                </label>
                                                <button class="h-10 rounded-lg bg-amber-600 px-3 text-xs font-bold text-white">Verifikasi pulang</button>
                                            </form>
                                        </td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </section>
            @empty
                <div class="rounded-2xl border-2 border-dashed border-[#B2E7FC] bg-white p-8 text-center font-semibold text-[#72839E]">
                    Belum ada catatan presensi untuk filter ini.
                </div>
            @endforelse
        </div>
    </div>
@endsection
