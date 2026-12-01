@extends('layouts.app')

@section('header')
    <h1 class="text-lg font-bold text-slate-800">Presensi</h1>
@endsection

@section('content')
    @php
        $isAdminPresensi = auth()->user()->isAdmin();
    @endphp

    @if($isAdminPresensi)
        @include('admin.attendance._tabs', [
            'activeTab' => $adminPresensiTab,
            'tabTitles' => ['siswa' => 'Presensi', 'guru' => 'Pelaporan Harian'],
        ])

        @if($adminPresensiTab === 'guru')
            <div class="mx-auto w-full max-w-7xl px-4 pb-24 sm:px-8">
                @include('admin.attendance._sessions', ['sessions' => $attendanceSessions])
            </div>
        @endif
    @endif

    @if(!$isAdminPresensi)
        <div class="mx-auto max-w-7xl px-4 pt-5 sm:px-8">
            <nav aria-label="Tampilan presensi" class="mb-6 flex flex-wrap gap-2">
                @foreach([
                    'presensi' => 'Presensi',
                    'pelaporan' => 'Pelaporan Harian',
                    'mentor' => 'Absen Mentor',
                ] as $key => $label)
                    <a href="{{ route('guru.presensi.index', ['tab' => $key]) }}"
                       aria-current="{{ $activeTab === $key ? 'page' : 'false' }}"
                       class="rounded-xl border px-4 py-2.5 text-sm font-bold {{ $activeTab === $key ? 'border-sky-700 bg-sky-50 text-sky-800' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50' }}">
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
        <main class="mx-auto max-w-7xl space-y-8 px-4 pb-24 sm:px-8">
            @include('guru.presensi._flash')

            <section class="rounded-2xl border border-sky-100 bg-white p-5 shadow-sm sm:p-7">
                <div class="mb-5">
                    <h2 class="text-2xl font-black text-slate-900">Mulai Presensi</h2>
                    <p class="mt-1 text-sm text-slate-600">Pilih jenjang, tingkat kelas, dan mata pelajaran. Siswa aktif pada tingkat tersebut akan otomatis masuk ke daftar presensi.</p>
                </div>

                <form method="POST" action="{{ route('guru.presensi.mulai') }}" class="grid gap-4 md:grid-cols-4">
                    @csrf
                    <div>
                        <label for="id_jenjang" class="mb-1 block text-sm font-semibold text-slate-700">Jenjang</label>
                        <select id="id_jenjang" name="id_jenjang" required class="w-full rounded-lg border-slate-300">
                            <option value="">Pilih jenjang</option>
                            @foreach($jenjangs as $jenjang)
                                <option value="{{ $jenjang->id_jenjang }}" @selected(old('id_jenjang') == $jenjang->id_jenjang)>{{ $jenjang->nama_tipe }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="id_tingkat_kelas" class="mb-1 block text-sm font-semibold text-slate-700">Tingkat kelas</label>
                        <select id="id_tingkat_kelas" name="id_tingkat_kelas" required class="w-full rounded-lg border-slate-300">
                            <option value="">Pilih tingkat kelas</option>
                            @foreach($tingkatKelasList as $tingkat)
                                <option value="{{ $tingkat->id_tingkat }}" data-jenjang="{{ $tingkat->id_jenjang }}" @selected(old('id_tingkat_kelas') == $tingkat->id_tingkat)>
                                    {{ $tingkat->nama }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="id_mapel" class="mb-1 block text-sm font-semibold text-slate-700">Mata pelajaran</label>
                        <select id="id_mapel" name="id_mapel" required class="w-full rounded-lg border-slate-300">
                            <option value="">Pilih mata pelajaran</option>
                            @foreach($mapelList as $mapel)
                                <option value="{{ $mapel->id_mapel }}" data-jenjang="{{ $mapel->id_jenjang }}" @selected(old('id_mapel') == $mapel->id_mapel)>
                                    {{ $mapel->nama_mapel }}{{ $mapel->id_jenjang ? ' · '.$mapel->jenjang?->nama_tipe : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="flex items-end">
                        <button type="submit" class="w-full rounded-lg bg-sky-700 px-5 py-2.5 font-bold text-white transition hover:bg-sky-800">
                            Mulai Presensi
                        </button>
                    </div>
                </form>

                @if($errors->any())
                    <ul class="mt-4 list-inside list-disc rounded-lg bg-red-50 p-3 text-sm text-red-700">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section>
                <div class="mb-4 flex flex-wrap items-end justify-between gap-2">
                    <div>
                        <h2 class="text-xl font-black text-slate-900">Sesi hari ini</h2>
                        <p class="text-sm text-slate-500">{{ now()->locale('id')->translatedFormat('l, d F Y') }}</p>
                    </div>
                    <span class="text-sm font-semibold text-slate-500">{{ $sesiHariIni->count() }} sesi</span>
                </div>

                <div class="grid gap-3 md:grid-cols-2">
                    @forelse($sesiHariIni as $sesi)
                        <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <p class="text-xs font-bold uppercase tracking-wide text-sky-700">
                                        {{ $sesi->jenjang?->nama_tipe }} • Kelas {{ $sesi->tingkatKelas?->nama }}
                                    </p>
                                    <h3 class="mt-1 text-lg font-black text-slate-900">{{ $sesi->mapel?->nama_mapel }}</h3>
                                    <p class="mt-1 text-sm text-slate-600">
                                        {{ $sesi->hadir_count }} hadir dari {{ $sesi->total_siswa }} siswa
                                    </p>
                                </div>
                                <span class="rounded-full px-3 py-1 text-xs font-bold {{ $sesi->isBuka() ? 'bg-green-100 text-green-800' : 'bg-slate-100 text-slate-700' }}">
                                    {{ $sesi->isBuka() ? 'Dibuka' : 'Ditutup' }}
                                </span>
                            </div>
                            <div class="mt-4 flex flex-wrap gap-2">
                                <a href="{{ route('guru.presensi.scan', $sesi->id_sesi) }}" class="rounded-lg bg-sky-700 px-4 py-2 text-sm font-bold text-white hover:bg-sky-800">Buka sesi</a>
                                <a href="{{ route('guru.presensi.rekap', $sesi->id_sesi) }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-bold text-slate-700 hover:bg-slate-50">Lihat rekap</a>
                            </div>
                        </article>
                    @empty
                        <div class="rounded-2xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-600 md:col-span-2">
                            Belum ada sesi presensi hari ini. Pilih jenjang, tingkat kelas, dan mata pelajaran untuk memulai.
                        </div>
                    @endforelse
                </div>
            </section>

            @if($riwayatPerTanggal->isNotEmpty())
                <details class="rounded-2xl border border-slate-200 bg-white p-5">
                    <summary class="cursor-pointer font-bold text-slate-800">Riwayat sesi sebelumnya</summary>
                    <div class="mt-4 space-y-4">
                        @foreach($riwayatPerTanggal as $tanggal => $daftarSesi)
                            <div>
                                <h3 class="mb-2 text-sm font-bold text-slate-600">{{ \Illuminate\Support\Carbon::parse($tanggal)->locale('id')->translatedFormat('l, d F Y') }}</h3>
                                <ul class="space-y-2">
                                    @foreach($daftarSesi as $sesi)
                                        <li class="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-slate-50 px-4 py-3 text-sm">
                                            <span class="font-semibold text-slate-800">{{ $sesi->jenjang?->nama_tipe }} • Kelas {{ $sesi->tingkatKelas?->nama }} · {{ $sesi->mapel?->nama_mapel }}</span>
                                            <a href="{{ route('guru.presensi.rekap', $sesi->id_sesi) }}" class="font-bold text-sky-700 hover:underline">Rekap</a>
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

    <script>
        (() => {
            const jenjang = document.getElementById('id_jenjang');
            const tingkat = document.getElementById('id_tingkat_kelas');
            const mapel = document.getElementById('id_mapel');
            if (!jenjang || !tingkat || !mapel) return;

            const tingkatOptions = Array.from(tingkat.options).slice(1);
            const mapelOptions = Array.from(mapel.options).slice(1);
            const storedTingkat = tingkat.value;
            const storedMapel = mapel.value;

            const filterPilihan = (reset) => {
                const idJenjang = jenjang.value;
                tingkatOptions.forEach((option) => {
                    option.hidden = !idJenjang || option.dataset.jenjang !== idJenjang;
                });
                mapelOptions.forEach((option) => {
                    option.hidden = Boolean(idJenjang && option.dataset.jenjang && option.dataset.jenjang !== idJenjang);
                });
                if (reset) {
                    tingkat.value = '';
                    mapel.value = '';
                }
            };

            jenjang.addEventListener('change', () => filterPilihan(true));
            filterPilihan(false);
            if (storedTingkat) tingkat.value = storedTingkat;
            if (storedMapel) mapel.value = storedMapel;
        })();
    </script>
@endsection
