@extends('layouts.app')

@section('header')
    <a href="{{ route('guru.presensi.index', ['tab' => 'pelaporan']) }}" class="text-sm font-medium text-sky-700">← Presensi</a>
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
    @endphp

    <main class="mx-auto max-w-6xl space-y-6 p-4 pb-20 sm:p-8">
        @include('guru.presensi._flash')

        <header class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-sm font-bold text-sky-700">Presensi dan laporan harian dalam satu sesi</p>
                <h2 class="mt-1 text-2xl font-black text-slate-900">{{ $sesi->kelas?->nama_tampilan ?? $sesi->jenjang?->nama_referensi }} • Kelas {{ $sesi->tingkatKelas?->nama_tingkat_kelas }}</h2>
                <p class="mt-1 text-sm text-slate-600">{{ $sesi->mapel?->nama_mapel }} · {{ $sesi->tanggal_sesi?->format('d M Y') }}</p>
                @if($sesi->kelas?->deskripsi_kelas)
                    <p class="mt-2 max-w-3xl whitespace-pre-line text-sm text-slate-600">{{ $sesi->kelas->deskripsi_kelas }}</p>
                @endif
            </div>
            <span class="rounded-full bg-slate-100 px-3 py-1.5 text-xs font-bold text-slate-700">{{ $sesi->statusTampil() }}</span>
        </header>

        <section class="grid grid-cols-2 gap-3 sm:grid-cols-5">
            @foreach([
                'hadir' => 'Hadir',
                'izin' => 'Izin',
                'sakit' => 'Sakit',
                'alpha' => 'Alpa',
                'belum_absen' => 'Belum absen',
            ] as $status => $label)
                <div class="rounded-xl border border-slate-200 bg-white p-4">
                    <p class="text-sm font-medium text-slate-500">{{ $label }}</p>
                    <p class="mt-1 text-2xl font-black text-slate-800">{{ $ringkasan[$status] ?? 0 }}</p>
                </div>
            @endforeach
        </section>

        <div class="flex flex-wrap gap-3">
            @if($sesi->bisaDipindai())
                <a href="{{ route('guru.presensi.scan', $sesi->kode_sesi) }}" class="rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-bold text-white hover:bg-sky-800">Lanjut scan</a>
            @elseif(!$sesi->isBuka() && auth()->user()->isGuru() && (string) auth()->id() === (string) $sesi->id_guru)
                <form method="POST" action="{{ route('guru.presensi.buka', $sesi->kode_sesi) }}">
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
                                <td class="px-4 py-3 font-semibold text-slate-800">{{ $record->siswa?->nama_pengguna ?? 'Akun siswa tidak tersedia' }}</td>
                                <td class="px-4 py-3">{{ $labels[$record->status_kehadiran] ?? $record->status_kehadiran }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ $record->waktu_scan?->format('H:i') ?? '—' }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ $record->keterangan_presensi ?: '—' }}</td>
                                <td class="px-4 py-3">
                                    @if(auth()->user()->isGuru() && (string) auth()->id() === (string) $sesi->id_guru)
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
                                    @else
                                        —
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-8 text-center text-slate-500">Belum ada siswa pada sesi ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        @if(auth()->user()->isGuru())
        <form method="POST" action="{{ route('guru.laporan-harian.update', $sesi->kode_sesi) }}" class="overflow-hidden rounded-2xl border border-slate-200 bg-white">
            @csrf
            @method('PUT')
            <div class="border-b border-slate-200 px-4 py-4">
                <h3 class="font-bold text-slate-900">Laporan harian, penilaian, dan Bintang Hari Ini</h3>
                <p class="mt-1 text-sm text-slate-500">Nilai dan catatan penilaian berlaku bagi siswa yang hadir. Keterangan presensi tetap dicatat terpisah.</p>
            </div>
            <div class="grid gap-4 border-b border-slate-200 p-4 sm:grid-cols-2">
                <div>
                    <label for="waktu_mulai" class="mb-1 block text-sm font-semibold text-slate-700">Jam mulai pelajaran</label>
                    <input id="waktu_mulai" name="waktu_mulai" type="time" required
                           value="{{ old('waktu_mulai', $sesi->waktu_mulai ? substr($sesi->waktu_mulai, 0, 5) : '') }}"
                           class="w-full rounded-lg border-slate-300">
                    @error('waktu_mulai')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="waktu_selesai" class="mb-1 block text-sm font-semibold text-slate-700">Jam selesai pelajaran</label>
                    <input id="waktu_selesai" name="waktu_selesai" type="time" required
                           value="{{ old('waktu_selesai', $sesi->waktu_selesai ? substr($sesi->waktu_selesai, 0, 5) : '') }}"
                           class="w-full rounded-lg border-slate-300">
                    @error('waktu_selesai')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="kode_kuis" class="mb-1 block text-sm font-semibold text-slate-700">Quiz harian (opsional)</label>
                    <select id="kode_kuis" name="kode_kuis" class="w-full rounded-lg border-slate-300 text-sm">
                        <option value="">Tanpa quiz harian (100% nilai guru)</option>
                        @foreach($quizOpsi ?? [] as $quizOpt)
                            <option value="{{ $quizOpt->kode_kuis }}" @selected((string) old('kode_kuis', $sesi->kode_kuis) === (string) $quizOpt->kode_kuis)>
                                {{ $quizOpt->judul_kuis }}
                            </option>
                        @endforeach
                    </select>
                    @error('kode_kuis')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="bobot_kuis" class="mb-1 block text-sm font-semibold text-slate-700">Bobot nilai quiz (%)</label>
                    <input id="bobot_kuis" name="bobot_kuis" type="number" min="0" max="100"
                           value="{{ old('bobot_kuis', $sesi->bobot_kuis ?? 30) }}"
                           class="w-full rounded-lg border-slate-300 text-sm">
                    <p class="mt-1 text-xs text-slate-500">Contoh: 30 berarti 70% nilai manual + 30% nilai quiz (jika quiz dikerjakan).</p>
                    @error('bobot_kuis')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
                @error('nilai')<p class="text-xs text-red-600 sm:col-span-2">{{ $message }}</p>@enderror
                @error('catatan_penilaian')<p class="text-xs text-red-600 sm:col-span-2">{{ $message }}</p>@enderror
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[560px] text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-bold uppercase text-slate-500">
                        <tr>
                            <th class="px-4 py-3">Siswa hadir</th>
                            <th class="px-4 py-3">Nilai Manual</th>
                            <th class="px-4 py-3">Nilai Quiz &amp; Akhir</th>
                            <th class="px-4 py-3">Catatan penilaian</th>
                            <th class="px-4 py-3">Bintang Hari Ini</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr>
                            <td colspan="5" class="px-4 py-3">
                                <label class="inline-flex items-center gap-2 text-sm text-slate-600">
                                    <input type="radio" name="id_siswa_bintang" value=""
                                           @checked(!old('id_siswa_bintang', $baris->firstWhere('status_bintang', true)?->id_siswa))>
                                    <span>Belum memilih bintang</span>
                                </label>
                            </td>
                        </tr>
                        @foreach($baris->where('status_kehadiran', 'hadir') as $record)
                            <tr>
                                <td class="px-4 py-3 font-semibold text-slate-800">{{ $record->siswa?->nama_pengguna ?? 'Siswa' }}</td>
                                <td class="px-4 py-3">
                                    <input type="number" name="nilai[{{ $record->id_siswa }}]" value="{{ old('nilai.'.$record->id_siswa, $record->nilai_presensi) }}"
                                           min="0" max="100" step="0.01" class="w-28 rounded-lg border-slate-300 text-sm" aria-label="Nilai {{ $record->siswa?->nama_pengguna }}">
                                </td>
                                <td class="px-4 py-3 text-xs text-slate-600">
                                    @php($nq = $nilaiQuizMap[(string) $record->id_siswa] ?? $record->nilai_kuis)
                                    @if($sesi->kode_kuis)
                                        <div>Quiz: <span class="font-semibold">{{ $nq !== null ? number_format((float) $nq, 1) : 'Belum mengerjakan' }}</span></div>
                                    @else
                                        <div class="text-slate-400">Tanpa quiz</div>
                                    @endif
                                    <div class="mt-0.5">Akhir: <span class="font-bold text-slate-900">{{ $record->nilai_harian_final !== null ? number_format((float) $record->nilai_harian_final, 1) : ($record->nilai_presensi ?? '—') }}</span></div>
                                </td>
                                <td class="px-4 py-3">
                                    <textarea name="catatan_penilaian[{{ $record->id_siswa }}]" rows="2" maxlength="1000"
                                              class="w-full min-w-56 rounded-lg border-slate-300 text-sm"
                                              aria-label="Catatan penilaian {{ $record->siswa?->nama_pengguna }}">{{ old('catatan_penilaian.'.$record->id_siswa, $record->catatan_penilaian) }}</textarea>
                                </td>
                                <td class="px-4 py-3">
                                    <label class="inline-flex items-center gap-2">
                                        <input type="radio" name="id_siswa_bintang" value="{{ $record->id_siswa }}" @checked((string) old('id_siswa_bintang', $baris->firstWhere('status_bintang', true)?->id_siswa) === (string) $record->id_siswa)>
                                        <span>Pilih</span>
                                    </label>
                                </td>
                            </tr>
                        @endforeach
                        @if($baris->where('status_kehadiran', 'hadir')->isEmpty())
                            <tr><td colspan="5" class="px-4 py-8 text-center text-slate-500">Belum ada siswa yang hadir.</td></tr>
                        @endif
                    </tbody>
                </table>
            </div>
            <div class="flex justify-end border-t border-slate-200 p-4">
                <button type="submit" class="rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-bold text-white hover:bg-sky-800">Simpan rekap dan laporan harian</button>
            </div>
        </form>
        @else
            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white">
                <div class="border-b border-slate-200 px-4 py-4">
                    <h3 class="font-bold text-slate-900">Nilai dan Bintang Hari Ini</h3>
                    <p class="mt-1 text-sm text-slate-500">
                        Jam pelajaran:
                        {{ $sesi->waktuSesi() !== '—' ? $sesi->waktuSesi() : 'Belum diisi' }}
                        @if($sesi->quiz)
                            • Quiz: <span class="font-semibold text-slate-700">{{ $sesi->quiz->judul_kuis }}</span> (Bobot {{ $sesi->bobot_kuis ?? 30 }}%)
                        @endif
                    </p>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[560px] text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-bold uppercase text-slate-500">
                            <tr><th class="px-4 py-3">Siswa hadir</th><th class="px-4 py-3">Nilai Manual</th><th class="px-4 py-3">Nilai Quiz</th><th class="px-4 py-3">Nilai Akhir</th><th class="px-4 py-3">Catatan penilaian</th><th class="px-4 py-3">Bintang</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($baris->where('status_kehadiran', 'hadir') as $record)
                                <tr>
                                    <td class="px-4 py-3 font-semibold text-slate-800">{{ $record->siswa?->nama_pengguna ?? 'Siswa' }}</td>
                                    <td class="px-4 py-3">{{ $record->nilai_presensi ?? '—' }}</td>
                                    <td class="px-4 py-3">{{ $record->nilai_kuis ?? '—' }}</td>
                                    <td class="px-4 py-3 font-bold text-slate-900">{{ $record->nilai_harian_final ?? $record->nilai_presensi ?? '—' }}</td>
                                    <td class="px-4 py-3 whitespace-pre-line">{{ $record->catatan_penilaian ?: '—' }}</td>
                                    <td class="px-4 py-3">{{ $record->status_bintang ? 'Bintang Hari Ini' : '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="px-4 py-8 text-center text-slate-500">Belum ada siswa yang hadir.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    </main>
@endsection
