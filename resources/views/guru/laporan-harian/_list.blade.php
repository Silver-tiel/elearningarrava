<section class="overflow-hidden rounded-2xl border border-[#DCEFFF] bg-white shadow-sm">
    <div class="overflow-x-auto">
        <table class="w-full min-w-[760px] text-left text-sm">
            <thead class="bg-[#F0F6FF] text-xs font-bold uppercase tracking-wide text-[#465673]">
                <tr>
                    <th class="px-4 py-3">Hari / tanggal</th>
                    <th class="px-4 py-3">Kelas / jenjang</th>
                    <th class="px-4 py-3">Rekap siswa</th>
                    <th class="px-4 py-3">Laporan harian</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($laporanSesi as $item)
                    @php
                        $jumlahHadir = $item->presensi->where('status_kehadiran', 'hadir')->count();
                        $jumlahDinilai = $item->presensi->where('status_kehadiran', 'hadir')->filter(fn ($record) => $record->nilai_presensi !== null)->count();
                        $jumlahSiswa = $item->presensi->count();
                        $jamTerisi = !empty($item->waktu_mulai) && !empty($item->waktu_selesai);
                    @endphp
                    <tr>
                        <td class="px-4 py-4 font-semibold text-slate-800">
                            {{ $item->tanggal_sesi?->locale('id')->translatedFormat('l') ?? '—' }}<br>
                            <span class="text-xs font-medium text-slate-500">{{ $item->tanggal_sesi?->format('d M Y') ?? '—' }}</span>
                        </td>
                        <td class="px-4 py-4 font-semibold text-slate-800">
                            {{ $item->kelas?->nama_tampilan ?? $item->jenjang?->nama_referensi ?? 'Jenjang tidak tersedia' }} • Kelas {{ $item->tingkatKelas?->nama_tingkat_kelas ?? '—' }}<br>
                            <span class="text-xs font-medium text-slate-500">{{ $item->mapel?->nama_mapel ?? 'Mata pelajaran tidak tersedia' }}</span>
                            @if($item->kelas?->deskripsi_kelas)
                                <p class="mt-1 max-w-sm whitespace-pre-line text-xs font-normal text-slate-500">{{ $item->kelas->deskripsi_kelas }}</p>
                            @endif
                        </td>
                        <td class="px-4 py-4 text-slate-600">{{ $jumlahHadir }}/{{ $jumlahSiswa }} hadir</td>
                        <td class="px-4 py-4">
                            @if($jamTerisi)
                                <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-bold text-emerald-700">Jam pelajaran tersimpan</span>
                            @else
                                <span class="rounded-full bg-amber-50 px-2.5 py-1 text-xs font-bold text-amber-700">Jam pelajaran belum diisi</span>
                            @endif
                            <p class="mt-2 text-xs font-medium text-slate-600">Nilai terisi: {{ $jumlahDinilai }}/{{ $jumlahHadir }} siswa hadir</p>
                        </td>
                        <td class="px-4 py-4 text-right">
                            <a href="{{ route('guru.presensi.rekap', $item->kode_sesi) }}"
                                class="inline-flex h-9 items-center rounded-lg bg-sky-700 px-3 text-xs font-bold text-white hover:bg-sky-800">
                                Buka rekap sesi
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-10 text-center font-semibold text-slate-500">Belum ada sesi presensi milik Anda.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($laporanSesi->hasPages())
        <div class="border-t border-slate-100 px-4 py-3">{{ $laporanSesi->links() }}</div>
    @endif
</section>
