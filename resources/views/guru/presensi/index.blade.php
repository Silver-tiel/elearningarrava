@extends('layouts.app')

@section('header')
    <h1 class="font-heading text-lg font-black text-[#082765]">Presensi</h1>
@endsection

@section('content')
    @php
        $isAdminPresensi = auth()->user()->isAdmin();
    @endphp

    @if($isAdminPresensi)
        @include('admin.attendance._tabs', [
            'activeTab' => $adminPresensiTab,
            'tabTitles' => [
                'kelas' => 'Manajemen Kelas',
                'siswa' => 'Presensi Siswa',
                'guru' => 'Presensi Guru',
            ],
        ])

        @if($adminPresensiTab === 'kelas')
            @include('admin.kelas._list', ['kelasList' => $kelasList])
        @elseif($adminPresensiTab === 'guru')
            @include('admin.attendance._scheduled-presences', [
                'presensiHariIni' => $presensiHariIni,
                'tanggal' => $tanggalPresensiGuru,
            ])
        @endif
    @endif

    @if(!$isAdminPresensi)
        <div class="mx-auto max-w-7xl px-4 pt-5 sm:px-8">
            <nav aria-label="Tampilan presensi" class="mb-6 flex flex-wrap gap-2 rounded-2xl border-2 border-[#DCEFFF] bg-white p-2 shadow-[0_4px_0_#B2E7FC]">
                @foreach([
                    'presensi' => 'Presensi',
                    'pelaporan' => 'Pelaporan Harian',
                    'mentor' => 'Absen Mentor',
                ] as $key => $label)
                    <a href="{{ route('guru.presensi.index', ['tab' => $key]) }}"
                       aria-current="{{ $activeTab === $key ? 'page' : 'false' }}"
                       class="rounded-xl border-2 px-4 py-2.5 text-sm font-black transition {{ $activeTab === $key ? 'border-[#007FBE] bg-[#DDF3FF] text-[#007FBE] shadow-[0_2px_0_#B2E7FC]' : 'border-transparent text-[#465673] hover:border-[#DCEFFF] hover:bg-[#F0F6FF]' }}">
                        {{ $label }}
                    </a>
                @endforeach
            </nav>

            @if($activeTab === 'pelaporan')
                @include('guru.laporan-harian._list', ['laporanSesi' => $laporanSesi])
            @elseif($activeTab === 'mentor')
                @include('attendance._scanner', ['embedded' => true])
            @endif
        </div>
    @endif

    @if(!$isAdminPresensi || $adminPresensiTab === 'siswa')
        <main class="mx-auto max-w-7xl space-y-7 px-4 pb-24 sm:px-8">
            @include('guru.presensi._flash')

            <section>
                <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h2 class="font-heading text-xl font-black text-[#082765]">Sesi Presensi Hari Ini</h2>
                        <p class="text-sm font-semibold text-[#72839E]">{{ now()->locale('id')->translatedFormat('l, d F Y') }}</p>
                    </div>
                </div>

                @php
                    $jumlahSesiTotal = $sesiHariIni->count();
                    $jumlahSesiTerbuka = $sesiHariIni->filter(fn ($sesi) => $sesi->statusTampil() === 'dibuka')->count();
                    $jumlahSesiSelesai = $jumlahSesiTotal - $jumlahSesiTerbuka;
                @endphp
                <div class="mb-4 grid gap-3 sm:grid-cols-3">
                    <div class="rounded-xl border-2 border-[#DCEFFF] bg-white px-4 py-3 shadow-[0_2px_0_#DCEFFF]">
                        <p class="text-xs font-bold text-[#72839E]">Total sesi</p>
                        <p class="mt-1 font-heading text-xl font-black text-[#082765]">{{ $jumlahSesiTotal }}</p>
                    </div>
                    <div class="rounded-xl border-2 border-emerald-100 bg-emerald-50 px-4 py-3">
                        <p class="text-xs font-bold text-emerald-700">Sesi terbuka</p>
                        <p class="mt-1 font-heading text-xl font-black text-emerald-800">{{ $jumlahSesiTerbuka }}</p>
                    </div>
                    <div class="rounded-xl border-2 border-slate-200 bg-slate-50 px-4 py-3">
                        <p class="text-xs font-bold text-slate-600">Selesai / ditutup</p>
                        <p class="mt-1 font-heading text-xl font-black text-slate-800">{{ $jumlahSesiSelesai }}</p>
                    </div>
                </div>

                <div class="grid gap-3 md:grid-cols-2">
                    @forelse($sesiHariIni as $sesi)
                        @php($statusSesi = $sesi->statusTampil())
                        <article class="rounded-2xl border-2 border-[#DCEFFF] bg-white p-5 shadow-[0_4px_0_#B2E7FC] transition hover:-translate-y-0.5 hover:shadow-[0_6px_0_#B2E7FC]">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <p class="text-xs font-black uppercase tracking-wide text-[#007FBE]">
                                        {{ $sesi->kelas?->nama_kelas ?? $sesi->jenjang?->nama_referensi }} • Kelas {{ $sesi->tingkatKelas?->nama_tingkat_kelas }}
                                    </p>
                                    <h3 class="mt-1 font-heading text-lg font-black text-[#082765]">{{ $sesi->mapel?->nama_mapel }}</h3>
                                    <p class="mt-1 text-sm font-semibold text-[#465673]">
                                        {{ $sesi->waktuSesi() !== '—' ? $sesi->waktuSesi() : 'Waktu tidak tercatat' }}
                                        @if($isAdminPresensi && $sesi->guru)
                                            · {{ $sesi->guru->nama_pengguna }}
                                        @endif
                                    </p>
                                    <p class="mt-1 text-sm font-semibold text-[#465673]">
                                        {{ $sesi->hadir_count }} hadir dari {{ $sesi->total_siswa }} siswa
                                    </p>
                                </div>
                                <span class="rounded-full border px-3 py-1 text-xs font-black {{ $statusSesi === 'dibuka' ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-slate-200 bg-slate-100 text-slate-700' }}">
                                    {{ $statusSesi === 'dibuka' ? 'Dibuka' : ($statusSesi === 'kadaluarsa' ? 'Waktu berakhir' : 'Ditutup') }}
                                </span>
                            </div>
                            <div class="mt-4 flex flex-wrap gap-2">
                                <a href="{{ route('guru.presensi.scan', $sesi->kode_sesi) }}" class="rounded-xl border-2 border-[#005580] bg-[#007FBE] px-4 py-2 text-sm font-black text-white shadow-[0_3px_0_#005580] transition hover:bg-[#00679A] active:translate-y-0.5 active:shadow-[0_1px_0_#005580]">Buka sesi</a>
                                <a href="{{ route('guru.presensi.rekap', $sesi->kode_sesi) }}" class="rounded-xl border-2 border-[#B2E7FC] bg-white px-4 py-2 text-sm font-black text-[#007FBE] shadow-[0_3px_0_#B2E7FC] transition hover:bg-[#F0F6FF] active:translate-y-0.5 active:shadow-[0_1px_0_#B2E7FC]">Lihat rekap</a>
                            </div>
                        </article>
                    @empty
                        <div class="rounded-2xl border-2 border-dashed border-[#B2E7FC] bg-gradient-to-b from-[#DDF3FF]/70 to-white p-8 text-center text-sm font-bold text-[#465673] md:col-span-2">
                            <p>Belum ada sesi presensi hari ini.</p>
                            <p class="mt-1 text-xs font-semibold text-[#72839E]">
                                @if($isAdminPresensi)
                                    Sesi akan dibuat otomatis berdasarkan jadwal mengajar yang aktif.
                                @else
                                    Sesi terjadwal Anda akan muncul otomatis pada hari mengajar.
                                @endif
                            </p>
                        </div>
                    @endforelse
                </div>
            </section>

            @if($riwayatPerTanggal->isNotEmpty())
                <details class="rounded-2xl border-2 border-[#DCEFFF] bg-white p-5 shadow-[0_4px_0_#B2E7FC]">
                    <summary class="cursor-pointer font-heading font-black text-[#082765]">Riwayat sesi sebelumnya</summary>
                    <div class="mt-4 space-y-4">
                        @foreach($riwayatPerTanggal as $tanggal => $daftarSesi)
                            <div>
                                <h3 class="mb-2 text-sm font-black text-[#465673]">{{ \Illuminate\Support\Carbon::parse($tanggal)->locale('id')->translatedFormat('l, d F Y') }}</h3>
                                <ul class="space-y-2">
                                    @foreach($daftarSesi as $sesi)
                                        <li class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-[#DCEFFF] bg-[#F0F6FF]/60 px-4 py-3 text-sm">
                                            <span class="font-bold text-[#12233F]">{{ $sesi->jenjang?->nama_referensi }} • Kelas {{ $sesi->tingkatKelas?->nama_tingkat_kelas }} · {{ $sesi->mapel?->nama_mapel }}</span>
                                            <a href="{{ route('guru.presensi.rekap', $sesi->kode_sesi) }}" class="font-black text-[#007FBE] hover:underline">Rekap</a>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endforeach
                    </div>
                </details>
            @endif
        </main>
    @endif

@endsection
