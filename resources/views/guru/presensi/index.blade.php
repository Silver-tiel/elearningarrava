    @extends('layouts.app')

@section('header')
<h1 class="text-lg font-bold text-slate-800">Presensi</h1>
@endsection


@section('content')

@php $isAdminPresensi = auth()->user()->isAdmin(); @endphp
@if($isAdminPresensi)
    @include('admin.attendance._tabs', ['activeTab' => $adminPresensiTab])

    @if($adminPresensiTab === 'overview')
        <div class="p-4 sm:p-8 max-w-7xl">
            <div class="mb-6">
                <h2 class="text-2xl font-heading font-black text-[#082765]">Ringkasan Presensi</h2>
                <p class="mt-1 text-sm font-medium text-[#72839E]">Pantau kehadiran siswa dan kelola sesi presensi guru dari satu halaman.</p>
            </div>
            <div class="grid gap-4 sm:grid-cols-3">
                <a href="{{ route('guru.presensi.index', ['tab' => 'siswa']) }}" class="rounded-2xl border-2 border-[#DCEFFF] bg-white p-5 shadow-[0_3px_0_#B2E7FC] transition hover:border-[#007FBE]">
                    <span class="text-sm font-bold text-[#72839E]">Kelas presensi siswa</span>
                    <span class="mt-2 block text-3xl font-black text-[#082765]">{{ $totalKelas }}</span>
                    <span class="mt-1 block text-xs font-medium text-[#72839E]">{{ $sesiHariIni->count() }} sesi hari ini</span>
                    <span class="mt-4 inline-flex text-sm font-black text-[#007FBE]">Lihat presensi siswa →</span>
                </a>
                <a href="{{ route('guru.presensi.index', ['tab' => 'guru']) }}" class="rounded-2xl border-2 border-[#DCEFFF] bg-white p-5 shadow-[0_3px_0_#B2E7FC] transition hover:border-[#007FBE]">
                    <span class="text-sm font-bold text-[#72839E]">Sesi presensi guru</span>
                    <span class="mt-2 block text-3xl font-black text-[#082765]">{{ $totalMentorSessions }}</span>
                    <span class="mt-1 block text-xs font-medium text-[#72839E]">{{ $activeMentorSessions }} sesi sedang aktif</span>
                    <span class="mt-4 inline-flex text-sm font-black text-[#007FBE]">Kelola presensi guru →</span>
                </a>
                <div class="rounded-2xl border-2 border-[#DCEFFF] bg-white p-5 shadow-[0_3px_0_#B2E7FC]">
                    <span class="text-sm font-bold text-[#72839E]">Sistem presensi siswa</span>
                    <span class="mt-2 block text-lg font-black text-[#082765]">Otomatis per kelas</span>
                    <span class="mt-1 block text-xs font-medium leading-relaxed text-[#72839E]">Jadwal kelas dan riwayat kehadiran tersedia pada tab Siswa.</span>
                </div>
            </div>
        </div>
    @elseif($adminPresensiTab === 'guru')
        <div class="p-4 sm:p-8 max-w-7xl">
            @include('admin.attendance._sessions', ['sessions' => $attendanceSessions])
        </div>
    @endif
@endif

@if(!$isAdminPresensi || $adminPresensiTab === 'siswa')
@php
    /**
     * @var int $totalKelas
     * @var \Illuminate\Support\Collection<int, \App\Models\SesiPresensi> $sesiHariIni
     * @var \Illuminate\Support\Collection<string, \Illuminate\Support\Collection<int, \App\Models\SesiPresensi>> $riwayatPerTanggal
     * @var string $rentang
     * @var int|null $hari
     * @var array<int, string> $namaHari
     */
    $hariIniStr = now()->toDateString();
    $isGuruDashboard = auth()->user()->isGuru();
    $tabQuery = $isAdminPresensi
        ? ['tab' => 'siswa']
        : ($isGuruDashboard ? ['tab' => 'presensi'] : []);
    $sessionSummaryPerDate = [];
    foreach ($riwayatPerTanggal as $tgl => $sesiList) {
        $sessionSummaryPerDate[$tgl] = [
            'count' => $sesiList->count(),
            'presensi_count' => $sesiList->sum('presensi_count'),
            'kelas' => $sesiList->map(fn($s) => $s->kelas?->nama_tampilan ?? '-')->values()->all(),
        ];
    }
    $sessionSummaryPerDate[$hariIniStr] = [
        'count' => $sesiHariIni->count(),
        'presensi_count' => $sesiHariIni->sum('presensi_count'),
        'kelas' => $sesiHariIni->map(fn($s) => $s->kelas?->nama_tampilan ?? '-')->values()->all(),
    ];
@endphp
<div class="mx-auto w-full max-w-7xl p-4 pb-24 sm:p-8">
    @include('guru.presensi._flash')

    @if(auth()->user()->isGuru())
        <nav aria-label="Tampilan presensi" class="mb-6 flex flex-wrap gap-2 rounded-2xl border-2 border-[#DCEFFF] bg-white p-2 shadow-[0_4px_0_#B2E7FC]">
            @foreach([
                ['key' => 'presensi', 'label' => 'Presensi'],
                ['key' => 'pelaporan', 'label' => 'Pelaporan Harian'],
                ['key' => 'mentor', 'label' => 'Absen Mentor'],
            ] as $menu)
                <a
                    href="{{ route('guru.presensi.index', ['tab' => $menu['key']]) }}"
                    data-presensi-tab="{{ $menu['key'] }}"
                    data-no-page-loader
                    aria-current="{{ $activeTab === $menu['key'] ? 'page' : 'false' }}"
                    class="flex-1 rounded-xl border px-4 py-3 transition sm:flex-none {{ $activeTab === $menu['key'] ? 'border-[#007FBE] bg-[#DDF3FF] text-[#007FBE] shadow-[0_2px_0_#B2E7FC]' : 'border-transparent text-[#465673] hover:border-[#DCEFFF] hover:bg-[#F0F6FF]' }}"
                >
                    <span class="block text-sm font-black">{{ $menu['label'] }}</span>
                </a>
            @endforeach
        </nav>

        <section
            data-presensi-panel="pelaporan"
            @if($activeTab !== 'pelaporan') hidden style="display: none" @endif
        >
            <div class="mb-4">
                <h3 class="text-xl font-heading font-black text-[#082765]">Pelaporan Harian Guru</h3>
                <p class="mt-1 text-sm font-medium text-[#72839E]">Lengkapi laporan berdasarkan sesi presensi yang Anda ampu.</p>
            </div>
            @include('guru.laporan-harian._list', ['laporanSesi' => $laporanSesi])
        </section>

        <section
            data-presensi-panel="mentor"
            @if($activeTab !== 'mentor') hidden style="display: none" @endif
        >
            @include('attendance._scanner', ['embedded' => true])
        </section>
    @endif

    @if(auth()->user()->isGuru())
        <section
            data-presensi-panel="presensi"
            @if($activeTab !== 'presensi') hidden style="display: none" @endif
        >
    @endif
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
        {{-- ============ KOLOM KIRI: DAFTAR KELAS & RIWAYAT PRESENSI ============ --}}
        <div class="lg:col-span-7 xl:col-span-8 min-w-0">

            {{-- HEADER PRESENSI & TOMBOL ADMIN --}}
            <div class="mb-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h2 class="text-2xl font-heading font-black text-[#082765]">Presensi Kelas</h2>
                    <p class="text-xs sm:text-sm font-medium text-[#72839E] mt-1 leading-relaxed">
                        Sesi presensi dibuat <b>otomatis</b> pada hari aktif kelas dan hanya bisa dipindai <b>hari itu saja</b>, sesuai jadwal dan masa berlaku kelas. Admin dapat mengatur jam tutup harian; jika kosong, sesi berlaku sampai akhir hari.
                    </p>
                </div>

                {{-- TOMBOL KHUSUS ADMIN --}}
                @if(auth()->user()->isAdmin())
    <button type="button"
            onclick="openSlideOver()"
            class="shrink-0 bg-[#0f2e5a] hover:bg-blue-800 text-white font-bold py-2.5 px-4 rounded-xl shadow-sm transition duration-200 flex items-center gap-2">
        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
            <path fill-rule="evenodd" d="M10 3a1 1 0 011 1v5h5a1 1 0 110 2h-5v5a1 1 0 11-2 0v-5H4a1 1 0 110-2h5V4a1 1 0 011-1z" clip-rule="evenodd" />
        </svg>
        Buat Kelas
    </button>
@endif
            </div>




            @if($totalKelas === 0)
                <div class="rounded-2xl border-2 border-amber-200 bg-amber-50 p-5 text-amber-900 font-bold shadow-[0_3px_0_#fde68a]">
                    Anda belum ditugaskan ke kelas mana pun. Hubungi admin untuk penugasan kelas.
                </div>
            @else
                {{-- ============ KELAS HARI INI ============ --}}
                <div class="mb-10">
                    <div class="flex items-center justify-between mb-3">
                        <div>
                            <h3 class="font-heading font-black text-base text-[#082765]">Kelas hari ini</h3>
                            <p class="text-xs font-bold text-[#72839E]">{{ now()->locale('id')->translatedFormat('l, d F Y') }}</p>
                        </div>
                    </div>
                    <div class="space-y-3.5">
                        @forelse($sesiHariIni as $sesi)
                            @php /** @var \App\Models\SesiPresensi $sesi */ @endphp
                            <div class="bg-white rounded-2xl sm:rounded-3xl border-2 border-[#DCEFFF] p-5 flex flex-wrap items-center justify-between gap-3 shadow-[0_4px_0_#B2E7FC] hover:shadow-[0_6px_0_#007FBE] hover:border-[#007FBE] hover:-translate-y-0.5 transition-all">
                                <div class="min-w-0">
                                    <p class="font-heading font-black text-base text-[#082765] truncate">{{ $sesi->kelas?->nama_tampilan ?? '-' }}</p>
                                    <p class="text-xs font-bold text-[#72839E] mt-0.5">{{ $sesi->kelas?->ringkasJadwal() ?? '-' }} · <span class="text-[#007FBE]">{{ $sesi->presensi_count }} tercatat</span></p>
                                </div>
                                <div class="flex items-center gap-2">
                                    @if(!$sesi->isBuka() || $sesi->waktuTutupPresensiTerlewati())
                                        <span class="px-3 py-1 rounded-full text-[11px] font-black bg-slate-100 text-slate-600 border border-slate-200">Ditutup</span>
                                    @elseif(!$sesi->bisaDipindai())
                                        <span class="px-3 py-1 rounded-full text-[11px] font-black bg-amber-50 text-amber-700 border border-amber-200">Kelas Tidak Aktif</span>
                                    @else
                                        <span class="px-3 py-1 rounded-full text-[11px] font-black bg-[#DCFCE7] text-[#059669] border border-[#BBF7D0]">Dibuka</span>
                                    @endif
                                    @if($sesi->bisaDipindai())
                                        <a href="{{ route('guru.presensi.scan', $sesi->id_sesi) }}" class="h-10 px-4 inline-flex items-center gap-1.5 rounded-xl bg-[#007FBE] hover:bg-[#00679A] text-white text-xs font-black shadow-[0_3px_0_#005580] active:translate-y-0.5 active:shadow-none transition">
                                            <span>📷</span> Scan
                                        </a>
                                    @endif
                                    <a href="{{ route('guru.presensi.rekap', $sesi->id_sesi) }}" class="h-10 px-4 inline-flex items-center gap-1.5 rounded-xl border-2 border-[#B2E7FC] bg-white hover:bg-[#F0F6FF] text-[#007FBE] text-xs font-bold shadow-[0_2px_0_#B2E7FC] active:translate-y-0.5 active:shadow-none transition">
                                        <span>📊</span> Rekap
                                    </a>
                                    @if(auth()->user()->isAdmin())
                                        <a href="{{ route('admin.kelas.show', $sesi->id_kelas) }}" class="h-10 px-4 inline-flex items-center rounded-xl border-2 border-[#B2E7FC] bg-white hover:bg-[#F0F6FF] text-[#007FBE] text-xs font-bold shadow-[0_2px_0_#B2E7FC] active:translate-y-0.5 transition">
                                            Kelola
                                        </a>
                                    @endif
                                </div>
                            </div>
                        @empty
                            <div class="rounded-2xl border-2 border-[#DCEFFF] bg-white p-5 text-[#72839E] text-xs sm:text-sm font-bold shadow-[0_3px_0_#B2E7FC] text-center">
                                Tidak ada kelas yang aktif hari ini (di luar jadwal atau masa berlaku).
                            </div>
                        @endforelse
                    </div>
                </div>

                {{-- ============ RIWAYAT ============ --}}
                <div class="flex flex-wrap items-end justify-between gap-2 mb-3">
                    <div>
                        <h3 class="font-heading font-black text-base text-[#082765]">Riwayat Presensi</h3>
                        <p class="text-xs font-bold text-[#72839E]">
                            {{ $rentang === 'bulan' ? '30 hari terakhir' : 'Minggu ini (Senin sampai kemarin)' }}
                        </p>
                    </div>
                    @if($rentang === 'minggu')
                        <a href="{{ route('guru.presensi.index', array_merge($tabQuery, ['rentang' => 'bulan', 'hari' => $hari])) }}"
                           class="h-9 px-3.5 inline-flex items-center rounded-xl border-2 border-[#B2E7FC] bg-white hover:bg-[#F0F6FF] text-[#007FBE] text-xs font-bold shadow-[0_2px_0_#B2E7FC] active:translate-y-0.5 transition">Tampilkan riwayat 1 bulan</a>
                    @else
                        <a href="{{ route('guru.presensi.index', array_merge($tabQuery, ['hari' => $hari])) }}"
                           class="h-9 px-3.5 inline-flex items-center rounded-xl border-2 border-[#B2E7FC] bg-white hover:bg-[#F0F6FF] text-[#007FBE] text-xs font-bold shadow-[0_2px_0_#B2E7FC] active:translate-y-0.5 transition">Kembali ke minggu ini</a>
                    @endif
                </div>

                <nav aria-label="Filter hari" class="flex flex-wrap gap-2 mb-4">
                    <a href="{{ route('guru.presensi.index', array_merge($tabQuery, ['rentang' => $rentang === 'bulan' ? 'bulan' : null])) }}"
                       @if($hari === null) aria-current="page" @endif
                       class="h-9 px-4 inline-flex items-center rounded-xl text-xs transition {{ $hari === null ? 'bg-[#007FBE] text-white font-black shadow-[0_2px_0_#005580]' : 'bg-white text-[#465673] font-bold border-2 border-[#DCEFFF] hover:border-[#007FBE] hover:text-[#007FBE] shadow-[0_2px_0_#DCEFFF]' }}">Semua</a>
                    @foreach($namaHari as $angka => $nama)
                        <a href="{{ route('guru.presensi.index', array_merge($tabQuery, ['rentang' => $rentang === 'bulan' ? 'bulan' : null, 'hari' => $angka])) }}"
                           @if($hari === $angka) aria-current="page" @endif
                           class="h-9 px-4 inline-flex items-center rounded-xl text-xs transition {{ $hari === $angka ? 'bg-[#007FBE] text-white font-black shadow-[0_2px_0_#005580]' : 'bg-white text-[#465673] font-bold border-2 border-[#DCEFFF] hover:border-[#007FBE] hover:text-[#007FBE] shadow-[0_2px_0_#DCEFFF]' }}">{{ $nama }}</a>
                    @endforeach
                </nav>

                <div class="space-y-5">
                    @forelse($riwayatPerTanggal as $tanggal => $sesiPerHari)
                        <section aria-label="{{ $tanggal }}">
                            <h4 class="text-xs font-black text-[#082765] uppercase tracking-wider mb-2">{{ \Illuminate\Support\Carbon::parse($tanggal)->locale('id')->translatedFormat('l, d F Y') }}</h4>
                            <div class="space-y-2.5">
                                @foreach($sesiPerHari as $sesi)
                                    @php /** @var \App\Models\SesiPresensi $sesi */ @endphp
                                    <div class="bg-white rounded-2xl border-2 border-[#DCEFFF] p-4 flex flex-wrap items-center justify-between gap-3 shadow-[0_3px_0_#B2E7FC] hover:border-[#007FBE] transition">
                                        <div class="min-w-0">
                                            <p class="font-heading font-black text-sm text-[#082765] truncate">{{ $sesi->kelas?->nama ?? '-' }}</p>
                                            <p class="text-xs font-bold text-[#72839E]">{{ $sesi->judul }} · <span class="text-[#007FBE]">{{ $sesi->presensi_count }} tercatat</span></p>
                                        </div>
                                        <div class="flex items-center gap-2">
                                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black bg-slate-100 text-slate-600 border border-slate-200">{{ $sesi->statusTampil() === 'ditutup' ? 'Ditutup' : 'Kedaluwarsa' }}</span>
                                            <a href="{{ route('guru.presensi.rekap', $sesi->id_sesi) }}" class="h-9 px-3.5 inline-flex items-center rounded-xl border-2 border-[#B2E7FC] bg-white hover:bg-[#F0F6FF] text-[#007FBE] text-xs font-bold shadow-[0_2px_0_#B2E7FC] active:translate-y-0.5 transition">Rekap</a>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </section>
                    @empty
                        <div class="rounded-2xl border-2 border-[#DCEFFF] bg-white p-6 text-[#72839E] text-xs sm:text-sm font-bold shadow-[0_3px_0_#B2E7FC] text-center">
                            Tidak ada riwayat{{ $hari ? ' pada hari ' . $namaHari[$hari] : '' }} {{ $rentang === 'bulan' ? 'dalam 30 hari terakhir' : 'minggu ini' }}.
                        </div>
                    @endforelse
                </div>
            @endif
        </div>

        {{-- ============ KOLOM KANAN: WIDGET KALENDER TEMA ARRAVA ============ --}}
        <div class="lg:col-span-5 xl:col-span-4 space-y-6 lg:sticky lg:top-24">

            <!-- CARD KALENDER ARRAVA -->
            <div class="bg-white rounded-3xl border border-slate-200/90 shadow-sm overflow-hidden flex flex-col">
                <!-- Header Kalender dengan Gradien Arrava & Live Clock -->
                <div class="bg-gradient-to-br from-[#0875F9] via-[#0C55C8] to-[#082765] text-white p-5 relative overflow-hidden">
                    <!-- Dekorasi Lingkaran Halus -->
                    <div class="absolute -right-6 -bottom-6 w-28 h-28 bg-white/10 rounded-full blur-xl pointer-events-none"></div>
                    <div class="absolute right-3 top-3 opacity-15 pointer-events-none">
                        <svg class="w-16 h-16 text-white" fill="currentColor" viewBox="0 0 24 24">
                            <path d="M19 4h-1V2h-2v2H8V2H6v2H5c-1.11 0-1.99.9-1.99 2L3 20c0 1.1.89 2 2 2h14c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 16H5V9h14v11z"/>
                        </svg>
                    </div>

                    <div class="relative z-10">
                        <!-- Top Row: Badge & Jam Digital -->
                        <div class="flex items-center justify-between gap-2 mb-3">
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold bg-white/15 text-white backdrop-blur-md border border-white/20 shadow-2xs">
                                <span class="w-2 h-2 rounded-full bg-[#FFBE35] animate-pulse"></span>
                                <span>Kalender Presensi</span>
                            </span>
                            <span id="calendarClock" class="font-mono text-xs font-semibold text-white/90 bg-white/10 px-2.5 py-1 rounded-lg border border-white/10 backdrop-blur-xs">
                                --:-- WIB
                            </span>
                        </div>

                        <!-- Bulan, Tahun & Navigasi -->
                        <div class="flex items-center justify-between mt-2">
                            <div>
                                <h4 id="calendarMonthYear" class="text-xl font-extrabold tracking-tight text-white leading-tight">
                                    {{ now()->locale('id')->translatedFormat('F Y') }}
                                </h4>
                                <p id="calendarTodayLabel" class="text-xs text-blue-100/90 font-medium mt-0.5">
                                    {{ now()->locale('id')->translatedFormat('l, d F Y') }}
                                </p>
                            </div>

                            <div class="flex items-center gap-1 bg-white/15 p-1 rounded-xl backdrop-blur-md border border-white/20">
                                <button id="calPrevBtn" type="button" title="Bulan Sebelumnya"
                                        class="w-7 h-7 flex items-center justify-center rounded-lg text-white hover:bg-white/25 active:scale-95 transition">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 19l-7-7 7-7"/>
                                    </svg>
                                </button>
                                <button id="calTodayBtn" type="button" title="Kembali ke Hari Ini"
                                        class="px-2 h-7 text-[11px] font-bold text-white hover:bg-white/25 rounded-lg transition active:scale-95">
                                    Hari Ini
                                </button>
                                <button id="calNextBtn" type="button" title="Bulan Berikutnya"
                                        class="w-7 h-7 flex items-center justify-center rounded-lg text-white hover:bg-white/25 active:scale-95 transition">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/>
                                    </svg>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Body Kalender (Grid Tanggal) -->
                <div class="p-5">
                    <!-- Label Nama Hari -->
                    <div class="grid grid-cols-7 gap-1 text-center mb-2">
                        <span class="text-[11px] font-bold text-rose-500 py-1">Min</span>
                        <span class="text-[11px] font-bold text-slate-400 py-1">Sen</span>
                        <span class="text-[11px] font-bold text-slate-400 py-1">Sel</span>
                        <span class="text-[11px] font-bold text-slate-400 py-1">Rab</span>
                        <span class="text-[11px] font-bold text-slate-400 py-1">Kam</span>
                        <span class="text-[11px] font-bold text-slate-400 py-1">Jum</span>
                        <span class="text-[11px] font-bold text-slate-400 py-1">Sab</span>
                    </div>

                    <!-- Grid Tanggal Dinamis -->
                    <div id="calendarDaysGrid" class="grid grid-cols-7 gap-1 text-center">
                        <!-- Di-generate otomatis melalui JavaScript -->
                    </div>

                    <!-- Legenda Kalender -->
                    <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-[11px] text-slate-400">
                        <div class="flex items-center gap-1.5">
                            <span class="w-2 h-2 rounded-full bg-blue-600 ring-2 ring-blue-100"></span>
                            <span>Hari Ini</span>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <span class="w-2 h-2 rounded-full bg-[#FFBE35]"></span>
                            <span>Ada Sesi Presensi</span>
                        </div>
                    </div>
                </div>

                <!-- Panel Detail Tanggal yang Diklik -->
                <div id="calendarSelectedDetail" class="px-5 pb-5 pt-0">
                    <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-100 transition">
                        <div class="flex items-center justify-between mb-1.5">
                            <span id="detailDateTitle" class="text-xs font-bold text-slate-700">
                                {{ now()->locale('id')->translatedFormat('l, d F Y') }}
                            </span>
                            <span id="detailBadge" class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-blue-100 text-blue-700">
                                Hari Ini
                            </span>
                        </div>
                        <p id="detailDescription" class="text-xs text-slate-500 leading-relaxed">
                            @if($sesiHariIni->isNotEmpty())
                                Terdapat <b>{{ $sesiHariIni->count() }} kelas</b> aktif hari ini: {{ $sesiHariIni->map(fn($s) => $s->kelas?->nama ?? '-')->join(', ') }}.
                            @else
                                Tidak ada kelas aktif hari ini.
                            @endif
                        </p>
                    </div>
                </div>
            </div>

            <!-- CARD AKTIVITAS & RINGKASAN HARI INI BERTEMA ARRAVA -->
            <div class="bg-gradient-to-br from-indigo-50/80 via-blue-50/50 to-white rounded-3xl border border-indigo-100/90 p-5 shadow-xs relative overflow-hidden">
                <div class="flex items-start justify-between gap-3 relative z-10">
                    <div>
                        <span class="inline-flex items-center gap-1 text-[11px] font-bold text-indigo-700 uppercase tracking-wider">
                            <svg class="w-3.5 h-3.5 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                            </svg>
                            <span>Status Presensi</span>
                        </span>
                        <h5 class="text-base font-bold text-slate-800 mt-1">Aktivitas Hari Ini</h5>
                        <p class="text-xs text-slate-500 mt-0.5">Ringkasan cepat sesi presensi yang Anda ampu.</p>
                    </div>

                    <div class="w-11 h-11 rounded-2xl bg-white border border-indigo-100 shadow-xs flex items-center justify-center shrink-0">
                        <img src="{{ asset('assets/sidebar/sidebarQuizIcon.webp') }}" alt="Arrava Icon" class="w-7 h-7 object-contain">
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-2 mt-4 pt-4 border-t border-indigo-100/60 relative z-10">
                    <div class="bg-white/90 backdrop-blur-xs rounded-2xl p-3 border border-indigo-50 shadow-2xs">
                        <span class="text-[11px] font-medium text-slate-400 block">Kelas Hari Ini</span>
                        <span class="text-lg font-extrabold text-blue-600 mt-0.5 block">{{ $sesiHariIni->count() }} Kelas</span>
                    </div>
                    <div class="bg-white/90 backdrop-blur-xs rounded-2xl p-3 border border-indigo-50 shadow-2xs">
                        <span class="text-[11px] font-medium text-slate-400 block">Siswa Hadir</span>
                        <span class="text-lg font-extrabold text-emerald-600 mt-0.5 block">{{ $sesiHariIni->sum('presensi_count') }} Siswa</span>
                    </div>
                </div>
            </div>

        </div>
    </div>
    @if(auth()->user()->isGuru())
        </section>
    @endif
</div>

{{-- ========================================== --}}
{{-- SLIDE-OVER KELOLA KELAS --}}
{{-- ========================================== --}}
@if(auth()->user()->isAdmin())
<div id="slideOverContainer" class="relative z-50 hidden" aria-labelledby="slide-over-title" role="dialog" aria-modal="true">
    <!-- Background Gelap -->
    <div id="slideOverBackdrop" class="fixed inset-0 bg-gray-900/50 backdrop-blur-sm transition-opacity duration-300 ease-in-out opacity-0" onclick="closeSlideOver()"></div>

    <div class="fixed inset-0 overflow-hidden">
        <div class="absolute inset-0 overflow-hidden">
            <div class="pointer-events-none fixed inset-y-0 right-0 flex max-w-full pl-10">

                <!-- Panel Slide-Over -->
                <div id="slideOverPanel" class="pointer-events-auto w-screen max-w-md transform transition-transform duration-300 ease-in-out translate-x-full">
                    <div class="flex h-full flex-col overflow-y-scroll bg-white shadow-2xl">

                        <!-- Header -->
                        <div class="bg-gray-50 px-4 py-6 sm:px-6 border-b border-gray-200">
                            <div class="flex items-start justify-between">
                                <h2 class="text-lg font-bold text-gray-900">Buat Kelas Baru</h2>
                                <button type="button" onclick="closeSlideOver()" class="text-gray-400 hover:text-gray-500">
                                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </button>
                            </div>
                        </div>

                        <!-- Body -->
                        <div class="relative flex-1 px-4 py-6 sm:px-6">

    {{-- TAMPILKAN PESAN ERROR JIKA ADA --}}
@if ($errors->any())
    <div class="bg-red-50 border-l-4 border-red-500 text-red-700 p-4 mb-4 rounded text-sm">
        <ul class="list-disc pl-5">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

{{-- FORM TAMBAH KELAS --}}
<form action="{{ route('admin.kelas.store') }}" method="POST" class="mb-8 space-y-4">
    @csrf

    <div>
        <label for="id_jenjang" class="block text-sm font-medium text-gray-700">Jenjang <span class="text-red-500">*</span></label>
        <select id="id_jenjang" name="id_jenjang" required class="mt-1 w-full border-gray-300 rounded-lg shadow-sm focus:border-blue-500 focus:ring-blue-500 border p-2 bg-white">
            <option value="">-- Pilih Jenjang --</option>
            @foreach($jenjangs as $jenjang)
                <option value="{{ $jenjang->id_jenjang }}" {{ old('id_jenjang') == $jenjang->id_jenjang ? 'selected' : '' }}>
                    {{ $jenjang->nama_tipe }}
                </option>
            @endforeach
        </select>
        <p class="mt-1 text-xs text-gray-500">Pilih jenjang untuk menampilkan tingkat kelas yang tersedia.</p>
    </div>

    <div>
        <label for="id_tingkat_kelas" class="block text-sm font-medium text-gray-700">Tingkat kelas <span class="text-red-500">*</span></label>
        <select id="id_tingkat_kelas" name="id_tingkat_kelas" required
                class="mt-1 w-full border-gray-300 rounded-lg shadow-sm focus:border-blue-500 focus:ring-blue-500 border p-2 bg-white">
            <option value="">-- Pilih tingkat kelas --</option>
            @foreach($tingkatKelasList as $tingkat)
                <option value="{{ $tingkat->id_tingkat }}" data-jenjang="{{ $tingkat->id_jenjang }}"
                        @selected(old('id_tingkat_kelas') == $tingkat->id_tingkat)>
                    {{ $tingkat->nama }} ({{ $tingkat->jenjang?->nama_tipe }})
                </option>
            @endforeach
        </select>
        <p class="mt-1 text-xs text-gray-500">Siswa aktif yang terdaftar pada tingkat ini otomatis menjadi peserta.</p>
        @if($tingkatKelasList->isEmpty())
            <p class="mt-2 text-xs font-semibold text-amber-700">Tidak ada tingkat kelas yang tersedia. Tingkat yang sudah memiliki kelas tidak dapat dipilih ulang.</p>
        @endif
    </div>

    <div>
        <label for="nama-kelas" class="block text-sm font-medium text-gray-700">Nama kelas <span class="text-red-500">*</span></label>
        <input id="nama-kelas" name="nama" type="text" value="{{ old('nama') }}" maxlength="255" required
               placeholder="Contoh: 5 SD – Tematik & Berhitung"
               class="mt-1 w-full border-gray-300 rounded-lg shadow-sm focus:border-blue-500 focus:ring-blue-500 border p-2">
        <p class="mt-1 text-xs text-gray-500">Nama akan ditampilkan dengan awalan “Kelas”, seperti pada kartu presensi.</p>
        <p id="kelas-terpilih-preview" class="mt-1 text-xs font-semibold text-[#082765]">Tampilan: Kelas …</p>
    </div>

    <div>
        <label class="block text-sm font-medium text-gray-700">Guru Pengampu <span class="text-red-500">*</span></label>
        <select name="id_guru" required class="mt-1 w-full border-gray-300 rounded-lg shadow-sm focus:border-blue-500 focus:ring-blue-500 border p-2 bg-white">
            <option value="">-- Pilih Guru --</option>
            @foreach($gurus as $guru)
                <option value="{{ $guru->id_user }}" {{ old('id_guru') == $guru->id_user ? 'selected' : '' }}>
                    {{ $guru->nama }}
                </option>
            @endforeach
        </select>
    </div>

    <div>
        <label for="deskripsi-kelas" class="block text-sm font-medium text-gray-700">Deskripsi kelas <span class="text-gray-400">(opsional)</span></label>
        <textarea id="deskripsi-kelas" name="deskripsi" rows="3" maxlength="5000"
                  placeholder="Informasi kelas yang akan membantu guru saat mengisi laporan harian."
                  class="mt-1 w-full border-gray-300 rounded-lg shadow-sm focus:border-blue-500 focus:ring-blue-500 border p-2">{{ old('deskripsi') }}</textarea>
    </div>

    <div>
        <label for="jam-tutup-presensi" class="block text-sm font-medium text-gray-700">Jam tutup presensi harian <span class="text-gray-400">(opsional)</span></label>
        <input id="jam-tutup-presensi" name="jam_tutup_presensi" type="time" value="{{ old('jam_tutup_presensi') }}"
               class="mt-1 w-full border-gray-300 rounded-lg shadow-sm focus:border-blue-500 focus:ring-blue-500 border p-2">
        <p class="mt-1 text-xs text-gray-500">Setelah waktu ini scan ditolak pada hari tersebut. Jika kosong, sesi tetap berlaku sampai akhir hari.</p>
    </div>

    <button type="submit" @disabled($tingkatKelasList->isEmpty()) class="w-full bg-blue-600 hover:bg-blue-700 text-white font-semibold py-2 px-4 rounded-lg transition mt-2 disabled:cursor-not-allowed disabled:opacity-50">
        Simpan Kelas
    </button>
</form>

<script>
    (() => {
        const jenjang = document.getElementById('id_jenjang');
        const tingkat = document.getElementById('id_tingkat_kelas');
        const preview = document.getElementById('kelas-terpilih-preview');
        const nama = document.getElementById('nama-kelas');
        if (!jenjang || !tingkat) return;

        const filterTingkat = () => {
            Array.from(tingkat.options).forEach((option) => {
                if (!option.value) return;
                const cocok = option.dataset.jenjang === jenjang.value;
                option.hidden = !cocok;
                option.disabled = !cocok;
            });
            if (tingkat.selectedOptions[0]?.disabled) tingkat.value = '';
        };

        const updatePreview = () => {
            if (!preview) return;
            const value = nama?.value.trim() ?? '';
            const namaLengkap = /^kelas(?:\s|$)/i.test(value)
                ? `Kelas${value.length > 5 ? ` ${value.slice(5).trim()}` : ''}`
                : `Kelas ${value || '…'}`;
            preview.textContent = `Tampilan: ${namaLengkap}`;
        };

        jenjang.addEventListener('change', filterTingkat);
        nama?.addEventListener('input', updatePreview);
        filterTingkat();
        updatePreview();
    })();
</script>

</div>

                    </div>
                </div>

            </div>
        </div>
    </div>
</div>
@endif

{{-- SCRIPT KALENDER INTERAKTIF ARRAVA --}}
<script>
    (function() {
        // Data Sesi Presensi per Tanggal dari Controller
        const sessionData = @json($sessionSummaryPerDate);

        // State Tanggal
        const serverToday = new Date('{{ now()->format("Y-m-d\\TH:i:s") }}');
        let currentYear = serverToday.getFullYear();
        let currentMonth = serverToday.getMonth(); // 0 - 11
        let selectedDateStr = '{{ $hariIniStr }}';

        const monthNames = [
            'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
        ];
        const dayNames = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

        // Format dua digit helper
        function padZero(num) {
            return num < 10 ? '0' + num : num;
        }

        // Update Jam Digital
        function updateClock() {
            const now = new Date();
            const clockEl = document.getElementById('calendarClock');
            if (clockEl) {
                const h = padZero(now.getHours());
                const m = padZero(now.getMinutes());
                const s = padZero(now.getSeconds());
                clockEl.textContent = `${h}:${m}:${s} WIB`;
            }
        }
        setInterval(updateClock, 1000);
        updateClock();

        // Render Kalender Grid
        function renderCalendar() {
            const monthYearEl = document.getElementById('calendarMonthYear');
            const gridEl = document.getElementById('calendarDaysGrid');
            if (!monthYearEl || !gridEl) return;

            monthYearEl.textContent = `${monthNames[currentMonth]} ${currentYear}`;

            gridEl.innerHTML = '';

            const firstDayIndex = new Date(currentYear, currentMonth, 1).getDay(); // 0: Minggu
            const lastDate = new Date(currentYear, currentMonth + 1, 0).getDate();
            const prevMonthLastDate = new Date(currentYear, currentMonth, 0).getDate();

            // Tanggal dari bulan sebelumnya (dimmed)
            for (let i = firstDayIndex; i > 0; i--) {
                const dayNum = prevMonthLastDate - i + 1;
                const cell = document.createElement('div');
                cell.className = 'h-9 w-9 mx-auto flex items-center justify-center text-xs text-slate-300 font-medium select-none';
                cell.textContent = dayNum;
                gridEl.appendChild(cell);
            }

            // Tanggal bulan saat ini
            for (let day = 1; day <= lastDate; day++) {
                const dateKey = `${currentYear}-${padZero(currentMonth + 1)}-${padZero(day)}`;
                const isToday = (
                    day === serverToday.getDate() &&
                    currentMonth === serverToday.getMonth() &&
                    currentYear === serverToday.getFullYear()
                );
                const isSelected = (dateKey === selectedDateStr);
                const hasSession = !!sessionData[dateKey];

                const btn = document.createElement('button');
                btn.type = 'button';
                btn.setAttribute('data-date', dateKey);

                let baseClass = 'h-9 w-9 mx-auto rounded-xl flex flex-col items-center justify-center text-xs transition relative group focus:outline-none ';

                if (isSelected) {
                    baseClass += 'bg-gradient-to-tr from-[#0875F9] to-indigo-600 text-white font-extrabold shadow-md shadow-blue-500/30 ring-2 ring-blue-300 scale-105 z-10';
                } else if (isToday) {
                    baseClass += 'bg-blue-50 text-blue-700 font-bold border border-blue-200 hover:bg-blue-100 hover:scale-105';
                } else {
                    baseClass += 'text-slate-700 font-semibold hover:bg-indigo-50 hover:text-indigo-600';
                }

                btn.className = baseClass;
                btn.innerHTML = `<span>${day}</span>`;

                // Titik indikator jika ada sesi presensi pada tanggal tersebut
                if (hasSession) {
                    const dot = document.createElement('span');
                    if (isSelected) {
                        dot.className = 'w-1.5 h-1.5 rounded-full bg-[#FFBE35] ring-1 ring-white mt-0.5';
                    } else {
                        dot.className = 'w-1.5 h-1.5 rounded-full bg-[#FFBE35] mt-0.5';
                    }
                    btn.appendChild(dot);
                }

                btn.addEventListener('click', function() {
                    selectedDateStr = dateKey;
                    renderCalendar();
                    updateDetailPanel(dateKey, isToday);
                });

                gridEl.appendChild(btn);
            }
        }

        // Update Detail Panel Saat Tanggal Dipilih
        function updateDetailPanel(dateKey, isToday) {
            const titleEl = document.getElementById('detailDateTitle');
            const badgeEl = document.getElementById('detailBadge');
            const descEl = document.getElementById('detailDescription');
            if (!titleEl || !badgeEl || !descEl) return;

            const parts = dateKey.split('-');
            const d = new Date(parseInt(parts[0]), parseInt(parts[1]) - 1, parseInt(parts[2]));
            const dayName = dayNames[d.getDay()];
            const monthName = monthNames[d.getMonth()];

            titleEl.textContent = `${dayName}, ${padZero(d.getDate())} ${monthName} ${d.getFullYear()}`;

            if (isToday) {
                badgeEl.textContent = 'Hari Ini';
                badgeEl.className = 'text-[10px] font-bold px-2 py-0.5 rounded-full bg-blue-100 text-blue-700';
            } else if (d > serverToday) {
                badgeEl.textContent = 'Mendatang';
                badgeEl.className = 'text-[10px] font-bold px-2 py-0.5 rounded-full bg-slate-100 text-slate-600';
            } else {
                badgeEl.textContent = 'Riwayat';
                badgeEl.className = 'text-[10px] font-bold px-2 py-0.5 rounded-full bg-amber-100 text-amber-800';
            }

            const data = sessionData[dateKey];
            if (data && data.count > 0) {
                const kelasList = data.kelas.join(', ');
                descEl.innerHTML = `Terdapat <b>${data.count} sesi kelas</b> (${kelasList}) · <b>${data.presensi_count} siswa</b> tercatat hadir.`;
            } else {
                descEl.innerHTML = `Tidak ada catatan sesi presensi pada tanggal ini.`;
            }
        }

        // Navigasi Bulan
        document.getElementById('calPrevBtn')?.addEventListener('click', function() {
            currentMonth--;
            if (currentMonth < 0) {
                currentMonth = 11;
                currentYear--;
            }
            renderCalendar();
        });

        document.getElementById('calNextBtn')?.addEventListener('click', function() {
            currentMonth++;
            if (currentMonth > 11) {
                currentMonth = 0;
                currentYear++;
            }
            renderCalendar();
        });

        document.getElementById('calTodayBtn')?.addEventListener('click', function() {
            currentYear = serverToday.getFullYear();
            currentMonth = serverToday.getMonth();
            selectedDateStr = '{{ $hariIniStr }}';
            renderCalendar();
            updateDetailPanel(selectedDateStr, true);
        });

        // Inisialisasi awal
        renderCalendar();
    })();

    // ==========================================
    // FUNGSI SLIDE OVER KELOLA KELAS
    // ==========================================
    function openSlideOver() {
        const container = document.getElementById('slideOverContainer');
        const backdrop = document.getElementById('slideOverBackdrop');
        const panel = document.getElementById('slideOverPanel');

        if(!container) return; // Mencegah error jika bukan admin

        container.classList.remove('hidden');

        setTimeout(() => {
            backdrop.classList.remove('opacity-0');
            backdrop.classList.add('opacity-100');

            panel.classList.remove('translate-x-full');
            panel.classList.add('translate-x-0');
        }, 10);
    }

    function closeSlideOver() {
        const container = document.getElementById('slideOverContainer');
        const backdrop = document.getElementById('slideOverBackdrop');
        const panel = document.getElementById('slideOverPanel');

        if(!container) return;

        backdrop.classList.remove('opacity-100');
        backdrop.classList.add('opacity-0');

        panel.classList.remove('translate-x-0');
        panel.classList.add('translate-x-full');

        setTimeout(() => {
            container.classList.add('hidden');
        }, 300);
    }

    (() => {
        const tabs = Array.from(document.querySelectorAll('[data-presensi-tab]'));
        const panels = Array.from(document.querySelectorAll('[data-presensi-panel]'));
        if (tabs.length === 0 || panels.length === 0) return;

        const activeTabClasses = 'border-[#007FBE] bg-[#DDF3FF] text-[#007FBE] shadow-[0_2px_0_#B2E7FC]';
        const inactiveTabClasses = 'border-transparent text-[#465673] hover:border-[#DCEFFF] hover:bg-[#F0F6FF]';

        const showTab = (tabName, updateHistory = true) => {
            const selectedTab = tabs.find((tab) => tab.dataset.presensiTab === tabName);
            if (!selectedTab) return;

            tabs.forEach((tab) => {
                const isActive = tab === selectedTab;
                tab.setAttribute('aria-current', isActive ? 'page' : 'false');
                tab.className = `flex-1 rounded-xl border px-4 py-3 transition sm:flex-none ${isActive ? activeTabClasses : inactiveTabClasses}`;
            });

            panels.forEach((panel) => {
                const isActive = panel.dataset.presensiPanel === tabName;
                panel.hidden = !isActive;
                panel.style.display = isActive ? '' : 'none';
            });
            window.dispatchEvent(new CustomEvent('presensi-tab-change', { detail: tabName }));

            if (updateHistory) {
                const url = new URL(selectedTab.href, window.location.href);
                window.history.pushState({ presensiTab: tabName }, '', url);
            }
        };

        document.addEventListener('click', (event) => {
            const link = event.target.closest('[data-presensi-tab]');
            if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;

            const tabName = link.dataset.presensiTab;
            if (!tabs.some((tab) => tab.dataset.presensiTab === tabName)) return;

            event.preventDefault();
            showTab(tabName);
        });

        window.addEventListener('popstate', () => {
            const requestedTab = new URL(window.location.href).searchParams.get('tab');
            const tabName = ['pelaporan', 'mentor'].includes(requestedTab) ? requestedTab : 'presensi';
            showTab(tabName, false);
        });
    })();
</script>

@if($isAdminPresensi && $adminPresensiTab === 'siswa' && $errors->any())
    <script>openSlideOver();</script>
@endif

@endif
@endsection
