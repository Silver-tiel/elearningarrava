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
            'alpha' => 'Alpa',
            'belum_absen' => 'Belum absen',
        ];
        $labelRiwayat = [
            'hadir' => 'Hadir',
            'duplikat' => 'Sudah absen',
            'tidak_valid' => 'QR tidak valid',
            'bukan_anggota' => 'Jenjang/kelas berbeda',
            'belum_terdaftar' => 'Belum terdaftar',
            'tidak_aktif' => 'Akun nonaktif',
            'sesi_ditutup' => 'Sesi ditutup',
            'kedaluwarsa' => 'Sesi kedaluwarsa',
        ];
    @endphp

    <div id="scan-app"
         data-url="{{ route('guru.presensi.proses', $sesi->kode_sesi) }}"
         data-csrf="{{ csrf_token() }}"
         data-buka="{{ $sesi->bisaDipindai() ? '1' : '0' }}"
         class="mx-auto max-w-5xl space-y-5 p-4 pb-20 sm:p-8">
        @include('guru.presensi._flash')

        <header>
            <h2 class="text-2xl font-black text-slate-900">{{ $sesi->jenjang?->nama_referensi }} • Kelas {{ $sesi->tingkatKelas?->nama_tingkat_kelas }}</h2>
            <p class="mt-1 text-sm text-slate-600">{{ $sesi->mapel?->nama_mapel }} · {{ $sesi->tanggal_sesi?->format('d M Y') }}</p>
        </header>

        @if(!$sesi->isBuka())
            <div role="alert" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-amber-900">
                Sesi ini ditutup. Pemindaian dinonaktifkan sampai sesi dibuka kembali.
            </div>
        @elseif(!$sesi->isHariIni())
            <div role="alert" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-amber-900">
                Sesi ini bukan sesi hari ini, sehingga QR tidak dapat dipindai.
            </div>
        @endif

        <div class="grid grid-cols-2 gap-2 text-center sm:grid-cols-5" aria-live="polite">
            @foreach([
                'hadir' => ['Hadir', 'n-hadir'],
                'izin' => ['Izin', 'n-izin'],
                'sakit' => ['Sakit', 'n-sakit'],
                'alpha' => ['Alpa', 'n-alpa'],
                'belum_absen' => ['Belum absen', 'n-belum'],
            ] as $status => [$label, $id])
                <div class="rounded-xl border border-slate-200 bg-white p-3">
                    <p class="text-2xl font-black text-slate-800" id="{{ $id }}">{{ $ringkasan[$status] ?? 0 }}</p>
                    <p class="text-xs font-semibold text-slate-600">{{ $label }}</p>
                </div>
            @endforeach
        </div>

        <section class="space-y-3 rounded-2xl border border-slate-200 bg-white p-4 sm:p-5">
            <div class="relative aspect-square overflow-hidden rounded-xl bg-slate-900 sm:aspect-[4/3]">
                <video id="kamera" class="absolute inset-0 h-full w-full object-cover" playsinline muted></video>
                <div id="kamera-kosong" class="absolute inset-0 flex items-center justify-center p-6 text-center text-slate-300">
                    Tekan <b class="mx-1">Mulai Scan</b> untuk mengaktifkan kamera.
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <button id="btn-mulai" type="button" @disabled(!$sesi->bisaDipindai()) class="h-12 rounded-xl bg-sky-700 font-bold text-white hover:bg-sky-800 disabled:opacity-50">Mulai Scan</button>
                <button id="btn-stop" type="button" disabled class="h-12 rounded-xl bg-slate-200 font-bold text-slate-800 disabled:opacity-50">Berhenti</button>
            </div>
            <div id="hasil" role="status" aria-live="assertive" class="hidden rounded-xl border-2 p-4">
                <p id="hasil-judul" class="text-lg font-bold"></p>
                <p id="hasil-detail" class="text-sm"></p>
            </div>
            <form id="form-manual" class="rounded-xl border border-slate-200 p-4" autocomplete="off">
                <label for="token-manual" class="mb-1 block text-sm font-semibold text-slate-700">Input token QR manual</label>
                <div class="flex gap-2">
                    <input id="token-manual" type="text" maxlength="80" inputmode="text" autocapitalize="off" spellcheck="false"
                           class="h-12 min-w-0 flex-1 rounded-lg border-slate-300" placeholder="ARV1.…" @disabled(!$sesi->bisaDipindai())>
                    <button type="submit" class="rounded-lg bg-slate-800 px-5 font-bold text-white disabled:opacity-50" @disabled(!$sesi->bisaDipindai())>Kirim</button>
                </div>
            </form>
        </section>

        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white">
            <div class="border-b border-slate-200 px-4 py-4">
                <h3 class="font-bold text-slate-900">Daftar siswa dan status</h3>
                <p class="mt-1 text-sm text-slate-500">Siswa baru masuk daftar saat sesi dibuka atau dibuka kembali.</p>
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
                                <td class="px-4 py-3 font-semibold text-slate-800">{{ $record->siswa?->nama_pengguna ?? 'Akun siswa tidak tersedia' }}</td>
                                <td class="px-4 py-3">{{ $labels[$record->status_kehadiran] ?? $record->status_kehadiran }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ $record->waktu_scan?->format('H:i') ?? '—' }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ $record->keterangan_presensi ?: '—' }}</td>
                                <td class="px-4 py-3">
                                    <form method="POST" action="{{ route('guru.presensi.siswa.status', [$sesi->kode_sesi, $record->id_siswa]) }}" class="flex min-w-[360px] gap-2">
                                        @csrf
                                        @method('PATCH')
                                        <select name="status" required class="w-28 rounded-lg border-slate-300 text-xs">
                                            <option value="" selected disabled>Pilih</option>
                                            @foreach(['hadir', 'izin', 'sakit', 'alpha'] as $status)
                                                <option value="{{ $status }}">{{ $labels[$status] }}</option>
                                            @endforeach
                                        </select>
                                        <input name="keterangan" maxlength="1000" class="min-w-0 flex-1 rounded-lg border-slate-300 text-xs" placeholder="Keterangan" value="{{ $record->keterangan_presensi }}">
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

        <section class="rounded-2xl border border-slate-200 bg-white p-4">
            <div class="mb-3 flex items-center justify-between gap-3">
                <h3 class="font-bold text-slate-900">Riwayat scan terbaru</h3>
                <span class="text-xs text-slate-500">Maksimal 10 scan</span>
            </div>
            <ul id="riwayat" class="space-y-2">
                @foreach($riwayat as $item)
                    <li class="flex items-center justify-between gap-3 rounded-lg bg-slate-50 px-3 py-2 text-sm">
                        <span class="font-medium">{{ $item['nama'] ?? 'QR tidak dikenal' }}</span>
                        <span class="text-slate-500">{{ $labelRiwayat[$item['hasil']] ?? $item['hasil'] }} · {{ $item['waktu'] }}</span>
                    </li>
                @endforeach
            </ul>
            <p id="riwayat-kosong" class="py-4 text-center text-sm text-slate-400 {{ $riwayat->isEmpty() ? '' : 'hidden' }}">Belum ada pemindaian pada sesi ini.</p>
        </section>

        <div class="flex flex-wrap gap-3">
            @if($sesi->isBuka())
                <form method="POST" action="{{ route('guru.presensi.tutup', $sesi->kode_sesi) }}" onsubmit="return confirm('Tutup sesi dan tetapkan siswa belum absen sebagai alpa?')">
                    @csrf
                    <button type="submit" class="rounded-lg bg-slate-800 px-4 py-2.5 font-bold text-white">Tutup Sesi</button>
                </form>
            @elseif(auth()->user()->isGuru() && (string) auth()->id() === (string) $sesi->id_guru)
                <form method="POST" action="{{ route('guru.presensi.buka', $sesi->kode_sesi) }}">
                    @csrf
                    <button type="submit" class="rounded-lg bg-sky-700 px-4 py-2.5 font-bold text-white">Buka kembali sesi</button>
                </form>
            @endif
            <a href="{{ route('guru.presensi.rekap', $sesi->kode_sesi) }}" class="rounded-lg border border-slate-300 px-4 py-2.5 font-bold text-slate-700">Lihat rekap</a>
        </div>
    </div>

    @if(file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite('resources/js/presensi-scan.js')
    @else
        <script>
            window.__scanFallbackMsg = 'Kamera belum tersedia. Gunakan input token manual.';
        </script>
    @endif
@endsection
