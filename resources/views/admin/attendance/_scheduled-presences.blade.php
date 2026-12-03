<div class="mx-auto w-full max-w-7xl px-4 pb-24 sm:px-8">
    @include('guru.presensi._flash')

    <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="text-2xl font-heading font-black text-[#082765]">Presensi Guru Hari Ini</h2>
            <p class="text-sm font-semibold text-[#72839E]">{{ $tanggal->locale('id')->translatedFormat('l, d F Y') }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('admin.attendance.monthly') }}"
               class="inline-flex h-11 items-center rounded-xl bg-[#007FBE] px-4 text-sm font-bold text-white">Rekap Bulanan</a>
        </div>
    </div>

    <div class="overflow-x-auto rounded-2xl border-2 border-[#DCEFFF] bg-white shadow-[0_4px_0_#B2E7FC]">
        <table class="w-full text-sm">
            <thead class="bg-[#F0F6FF] text-left text-xs font-black text-[#465673]">
                <tr>
                    <th class="px-4 py-3">Guru</th>
                    <th class="px-4 py-3">Kelas &amp; Mapel</th>
                    <th class="px-4 py-3">Waktu</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3 text-center">Sesi diakui</th>
                    <th class="px-4 py-3 text-right">QR</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-[#DCEFFF]">
                @forelse($presensiHariIni as $presensi)
                    @php
                        $status = [
                            \App\Models\PresensiGuru::STATUS_TERJADWAL => ['Menunggu check-in', 'bg-slate-100 text-slate-700'],
                            \App\Models\PresensiGuru::STATUS_BELUM_PULANG => ['Menunggu check-out', 'bg-blue-100 text-blue-800'],
                            \App\Models\PresensiGuru::STATUS_SELESAI => ['Selesai', 'bg-green-100 text-green-800'],
                            \App\Models\PresensiGuru::STATUS_PERLU_VERIFIKASI => ['Perlu verifikasi', 'bg-amber-100 text-amber-800'],
                            \App\Models\PresensiGuru::STATUS_TIDAK_HADIR => ['Tidak hadir', 'bg-rose-100 text-rose-800'],
                            \App\Models\PresensiGuru::STATUS_DIBATALKAN => ['Dibatalkan', 'bg-slate-100 text-slate-600'],
                        ][$presensi->status_presensi] ?? ['Tidak diketahui', 'bg-slate-100 text-slate-700'];
                    @endphp
                    <tr>
                        <td class="px-4 py-3 font-bold text-[#082765]">{{ $presensi->guru?->nama_pengguna ?? '—' }}</td>
                        <td class="px-4 py-3 text-[#465673]">
                            {{ $presensi->jadwalGuru?->kelas?->nama_tampilan ?? 'Kelas tidak tersedia' }}<br>
                            <span class="text-xs text-[#72839E]">{{ $presensi->jadwalGuru?->mapel?->nama_mapel ?? 'Mapel tidak tersedia' }}</span>
                        </td>
                        <td class="whitespace-nowrap px-4 py-3 text-[#465673]">
                            {{ $presensi->jadwalGuru?->waktuSesi() ?? (substr((string) $presensi->waktu_mulai_rencana, 0, 5).'–'.substr((string) $presensi->waktu_selesai_rencana, 0, 5)) }}
                            @if($presensi->waktu_check_in)
                                <span class="block text-xs text-[#72839E]">Masuk {{ $presensi->waktu_check_in->format('H:i') }}@if($presensi->waktu_check_out) · Pulang {{ $presensi->waktu_check_out->format('H:i') }}@endif</span>
                            @endif
                            @if($presensi->terlambat_menit > 0)
                                <span class="block text-xs font-bold text-amber-700">Terlambat {{ $presensi->terlambat_menit }} menit</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <span class="inline-block rounded-full px-2.5 py-1 text-xs font-bold {{ $status[1] }}">{{ $status[0] }}</span>
                            @if($presensi->pulang_cepat)
                                <span class="mt-1 block text-xs font-semibold text-amber-700">Pulang lebih awal</span>
                            @endif
                            @if($presensi->dikoreksi_oleh)
                                <span class="mt-1 block text-xs font-semibold text-slate-600">
                                    Check-out diverifikasi {{ $presensi->dikorektor?->nama_pengguna ?? 'admin' }}: {{ $presensi->alasan_koreksi }}
                                </span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-center font-bold text-[#082765]">
                            {{ $presensi->jumlah_sesi_diakui !== null ? number_format((float) $presensi->jumlah_sesi_diakui, 1, ',', '') : '—' }}
                        </td>
                        <td class="px-4 py-3 text-right">
                            @if($presensi->status_presensi !== \App\Models\PresensiGuru::STATUS_DIBATALKAN)
                                <a href="{{ route('admin.attendance.scheduled.qr', $presensi) }}"
                                   class="inline-flex h-10 items-center rounded-lg border border-blue-200 px-3 text-sm font-bold text-blue-700 hover:bg-blue-50">Lihat QR</a>
                            @else
                                <span class="text-xs font-semibold text-slate-400">QR nonaktif</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-10 text-center text-sm font-semibold text-[#72839E]">
                            Belum ada jadwal guru hari ini. Tambahkan jadwal melalui halaman Kelola Kelas.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($presensiHariIni instanceof \Illuminate\Contracts\Pagination\Paginator)
        <div class="mt-4">{{ $presensiHariIni->links() }}</div>
    @endif
</div>
