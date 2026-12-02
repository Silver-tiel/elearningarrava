@php
    $badge = [
        \App\Models\SesiPresensi::STATUS_BUKA => ['Aktif', 'bg-green-100 text-green-800'],
        \App\Models\SesiPresensi::STATUS_TUTUP => ['Ditutup', 'bg-slate-200 text-slate-700'],
        \App\Models\SesiPresensi::STATUS_KADALUARSA => ['Berakhir', 'bg-amber-100 text-amber-800'],
    ];
@endphp

@include('attendance._flash')

<div class="flex flex-wrap items-center justify-between gap-3 mb-6">
    <div>
        <h2 class="text-2xl font-bold text-slate-800">Presensi Guru</h2>
        <p class="text-sm text-slate-500 mt-1">Kelola sesi QR untuk mentor/guru melakukan check-in.</p>
    </div>
    <a href="{{ route('admin.attendance.create') }}" class="h-12 px-6 inline-flex items-center rounded-xl bg-blue-600 text-white font-semibold hover:bg-blue-700">Buat Sesi Baru</a>
</div>

<div class="bg-white rounded-2xl border border-gray-100 overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-slate-50 text-slate-600 text-left">
            <tr>
                <th class="px-4 py-3">Judul</th>
                <th class="px-4 py-3">Waktu</th>
                <th class="px-4 py-3">Terlambat setelah</th>
                <th class="px-4 py-3">Status</th>
                <th class="px-4 py-3 text-center">Hadir</th>
                <th class="px-4 py-3 text-center">Terlambat</th>
                <th class="px-4 py-3"><span class="sr-only">Aksi</span></th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            @forelse($sessions as $s)
                @php
                    $st = $s->effectiveStatus();
                    $stBadge = $badge[$st] ?? $badge[\App\Models\SesiPresensi::STATUS_KADALUARSA];
                @endphp
                <tr>
                    <td class="px-4 py-3 font-medium text-slate-800">{{ $s->judul_sesi }}</td>
                    <td class="px-4 py-3 text-slate-600 whitespace-nowrap">
                        {{ $s->startsAt()->format('d M Y H:i') }}<br>
                        <span class="text-xs text-slate-500">s/d {{ $s->batas_kadaluarsa?->format('d M Y H:i') }}</span>
                    </td>
                    <td class="px-4 py-3 text-slate-600">{{ $s->toleransi_telat_menit !== null ? $s->toleransi_telat_menit . ' menit' : '—' }}</td>
                    <td class="px-4 py-3"><span class="inline-block px-2 py-1 rounded-full text-xs font-semibold {{ $stBadge[1] }}">{{ $stBadge[0] }}</span></td>
                    <td class="px-4 py-3 text-center">{{ $s->hadir_count }}</td>
                    <td class="px-4 py-3 text-center">{{ $s->terlambat_count }}</td>
                    <td class="px-4 py-3">
                        <div class="flex flex-wrap items-center justify-end gap-2">
                            <a href="{{ route('admin.attendance.qr', $s) }}" class="h-10 px-3 inline-flex items-center rounded-lg border border-blue-200 text-blue-700 font-medium hover:bg-blue-50">QR</a>
                            <a href="{{ route('admin.attendance.report', $s) }}" class="h-10 px-3 inline-flex items-center rounded-lg border border-slate-300 text-slate-700 font-medium hover:bg-slate-50">Rekap</a>
                            @if($st === \App\Models\SesiPresensi::STATUS_BUKA)
                                <form method="POST" action="{{ route('admin.attendance.close', $s) }}" data-judul="{{ $s->judul_sesi }}"
                                      onsubmit="return confirm('Tutup sesi &quot;' + this.dataset.judul + '&quot;? Mentor tidak bisa check-in lagi.')">
                                    @csrf @method('PATCH')
                                    <button class="h-10 px-3 rounded-lg text-red-600 hover:bg-red-50 font-medium">Tutup</button>
                                </form>
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="px-4 py-10 text-center text-slate-500">Belum ada sesi presensi guru. Klik "Buat Sesi Baru".</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $sessions->links() }}</div>
