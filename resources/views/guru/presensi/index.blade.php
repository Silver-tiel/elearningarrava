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

            <section class="overflow-hidden rounded-2xl border-2 border-[#DCEFFF] bg-white shadow-[0_4px_0_#B2E7FC] sm:rounded-3xl">
                <div class="bg-gradient-to-r from-[#007FBE] via-[#0095DE] to-[#38BDF8] px-5 py-5 text-white sm:px-7">
                    <span class="inline-flex items-center gap-2 rounded-full border border-white/30 bg-white/15 px-3 py-1 text-xs font-black">
                        <span aria-hidden="true">📋</span> Presensi kelas
                    </span>
                    <h2 class="mt-3 font-heading text-2xl font-black">Mulai Presensi</h2>
                    <p class="mt-1 max-w-3xl text-sm font-semibold text-white/90">Pilih jenjang, tingkat kelas, dan mata pelajaran. Siswa aktif pada tingkat tersebut akan otomatis masuk ke daftar presensi.</p>
                </div>
                <div class="p-5 sm:p-7">
                    <form method="POST" action="{{ route('guru.presensi.mulai') }}" class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                        @csrf
                        <div>
                            <label for="id_jenjang" class="mb-1.5 block text-sm font-black text-[#465673]">Jenjang</label>
                            <select id="id_jenjang" name="id_jenjang" required class="h-12 w-full rounded-xl border-2 border-[#DCEFFF] bg-[#F0F6FF] px-3 font-semibold text-[#12233F] shadow-[0_2px_0_#DCEFFF] focus:border-[#007FBE] focus:ring-4 focus:ring-[#DDF3FF]">
                                <option value="">Pilih jenjang</option>
                                @foreach($jenjangs as $jenjang)
                                    <option value="{{ $jenjang->kode_referensi }}" @selected(old('id_jenjang') == $jenjang->kode_referensi)>{{ $jenjang->nama_referensi }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="id_tingkat_kelas" class="mb-1.5 block text-sm font-black text-[#465673]">Tingkat kelas</label>
                            <select id="id_tingkat_kelas" name="id_tingkat_kelas" required class="h-12 w-full rounded-xl border-2 border-[#DCEFFF] bg-[#F0F6FF] px-3 font-semibold text-[#12233F] shadow-[0_2px_0_#DCEFFF] focus:border-[#007FBE] focus:ring-4 focus:ring-[#DDF3FF]">
                                <option value="">Pilih tingkat kelas</option>
                                @foreach($tingkatKelasList as $tingkat)
                                    <option value="{{ $tingkat->kode_tingkat_kelas }}" data-jenjang="{{ $tingkat->kode_jenjang }}" @selected(old('id_tingkat_kelas') == $tingkat->kode_tingkat_kelas)>
                                        {{ $tingkat->nama_tingkat_kelas }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="id_mapel" class="mb-1.5 block text-sm font-black text-[#465673]">Mata pelajaran</label>
                            <select id="id_mapel" name="id_mapel" required class="h-12 w-full rounded-xl border-2 border-[#DCEFFF] bg-[#F0F6FF] px-3 font-semibold text-[#12233F] shadow-[0_2px_0_#DCEFFF] focus:border-[#007FBE] focus:ring-4 focus:ring-[#DDF3FF]">
                                <option value="">Pilih mata pelajaran</option>
                                @foreach($mapelList as $mapel)
                                    <option value="{{ $mapel->kode_mapel }}" data-jenjang="{{ $mapel->kode_jenjang }}" @selected(old('id_mapel') == $mapel->kode_mapel)>
                                        {{ $mapel->nama_mapel }}{{ $mapel->kode_jenjang ? ' · '.$mapel->jenjang?->nama_referensi : '' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="flex items-end">
                            <button type="submit" class="h-12 w-full rounded-xl border-2 border-[#005580] bg-[#007FBE] px-5 font-heading font-black text-white shadow-[0_4px_0_#005580] transition hover:-translate-y-0.5 hover:bg-[#00679A] hover:shadow-[0_5px_0_#005580] active:translate-y-1 active:shadow-[0_1px_0_#005580]">
                                Mulai Presensi
                            </button>
                        </div>
                    </form>

                    @if($errors->any())
                        <ul class="mt-4 list-inside list-disc rounded-xl border-2 border-rose-200 bg-rose-50 p-3 text-sm font-semibold text-rose-800">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </section>

            <section>
                <div class="mb-4 flex flex-wrap items-end justify-between gap-2">
                    <div>
                        <h2 class="font-heading text-xl font-black text-[#082765]">Sesi hari ini</h2>
                        <p class="text-sm font-semibold text-[#72839E]">{{ now()->locale('id')->translatedFormat('l, d F Y') }}</p>
                    </div>
                    <span class="rounded-full border border-[#DCEFFF] bg-white px-3 py-1 text-sm font-black text-[#465673] shadow-[0_2px_0_#DCEFFF]">{{ $sesiHariIni->count() }} sesi</span>
                </div>

                <div class="grid gap-3 md:grid-cols-2">
                    @forelse($sesiHariIni as $sesi)
                        <article class="rounded-2xl border-2 border-[#DCEFFF] bg-white p-5 shadow-[0_4px_0_#B2E7FC] transition hover:-translate-y-0.5 hover:shadow-[0_6px_0_#B2E7FC]">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <p class="text-xs font-black uppercase tracking-wide text-[#007FBE]">
                                        {{ $sesi->jenjang?->nama_referensi }} • Kelas {{ $sesi->tingkatKelas?->nama_tingkat_kelas }}
                                    </p>
                                    <h3 class="mt-1 font-heading text-lg font-black text-[#082765]">{{ $sesi->mapel?->nama_mapel }}</h3>
                                    <p class="mt-1 text-sm font-semibold text-[#465673]">
                                        {{ $sesi->hadir_count }} hadir dari {{ $sesi->total_siswa }} siswa
                                    </p>
                                </div>
                                <span class="rounded-full border px-3 py-1 text-xs font-black {{ $sesi->isBuka() ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-slate-200 bg-slate-100 text-slate-700' }}">
                                    {{ $sesi->isBuka() ? 'Dibuka' : 'Ditutup' }}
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
                            <p class="mt-1 text-xs font-semibold text-[#72839E]">Pilih jenjang, tingkat kelas, dan mata pelajaran untuk memulai.</p>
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
