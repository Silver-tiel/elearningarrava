@extends('layouts.app')

@section('header')
<h1 class="text-lg font-bold text-gray-900">Log Aktivitas</h1>
@endsection

@section('content')
<div class="mx-auto max-w-7xl space-y-6 p-4 sm:p-6 lg:p-8">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-xs font-bold uppercase tracking-wider text-blue-600">Pemantauan Pengguna</p>
            <h1 class="mt-1 text-2xl font-extrabold text-slate-900">Log Aktivitas Siswa & Guru</h1>
            <p class="mt-1 text-sm text-slate-500">Telusuri aktivitas berdasarkan jenis pengguna dan jenjang.</p>
        </div>
        <a href="{{ route('admin') }}" class="inline-flex items-center gap-2 self-start rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-bold text-slate-600 shadow-sm transition hover:bg-slate-50 sm:self-auto">
            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
            </svg>
            Kembali ke Dashboard
        </a>
    </div>

    @if(!$logTersedia)
        <div class="rounded-2xl border border-amber-200 bg-amber-50 p-5">
            <h2 class="text-sm font-bold text-amber-900">Penyimpanan log aktivitas belum tersedia</h2>
            <p class="mt-1 text-sm text-amber-800">Jalankan migrasi database agar catatan aktivitas dapat ditampilkan.</p>
        </div>
    @else
        @php
            $jenjangChips = [
                ['value' => 'all', 'label' => 'Semua Jenjang', 'active' => $jenjang === 'all'],
            ];
            foreach ($jenjangs as $level) {
                if (strcasecmp($level->nama_referensi, 'Umum') !== 0) {
                    $jenjangChips[] = [
                        'value' => (string) $level->kode_referensi,
                        'label' => $level->nama_referensi,
                        'active' => $jenjang === (string) $level->kode_referensi,
                    ];
                }
            }
            $jenjangChips[] = ['value' => 'umum', 'label' => 'Umum', 'active' => $jenjang === 'umum'];
            $dashboardTabs = [
                ['key' => 'overview', 'label' => 'Overview', 'description' => 'Semua aktivitas'],
                ['key' => 'siswa', 'label' => 'Siswa', 'description' => 'Aktivitas siswa'],
                ['key' => 'guru', 'label' => 'Guru', 'description' => 'Aktivitas guru'],
            ];
            $hasActivityFilters = $jenjang !== 'all' || $search !== '';
        @endphp

        <nav aria-label="Jenis aktivitas" class="flex flex-wrap gap-2 rounded-2xl border-2 border-[#DCEFFF] bg-white p-2 shadow-[0_4px_0_#B2E7FC]">
            @foreach($dashboardTabs as $tab)
                <a href="{{ route('admin.log-aktivitas', ['tipe' => $tab['key'], 'jenjang' => $jenjang, 'q' => $search]) }}"
                    aria-current="{{ $tipe === $tab['key'] ? 'page' : 'false' }}"
                    class="flex-1 rounded-xl border px-4 py-3 transition sm:flex-none {{ $tipe === $tab['key'] ? 'border-[#007FBE] bg-[#DDF3FF] text-[#007FBE] shadow-[0_2px_0_#B2E7FC]' : 'border-transparent text-[#465673] hover:border-[#DCEFFF] hover:bg-[#F0F6FF]' }}">
                    <span class="block text-sm font-black">{{ $tab['label'] }}</span>
                    <span class="mt-0.5 hidden text-[10px] font-semibold opacity-75 sm:block">{{ $tab['description'] }}</span>
                </a>
            @endforeach
        </nav>

        <form method="GET" action="{{ route('admin.log-aktivitas') }}" class="space-y-4">
            <input type="hidden" name="tipe" value="{{ $tipe }}">
            <input type="hidden" name="jenjang" value="{{ $jenjang }}">
            <x-student-style-filter-bar
                title="Log Aktivitas"
                icon="🕘"
                :countText="$filteredCount . ' aktivitas'"
                searchId="activitySearchInput"
                searchName="q"
                searchValue="{{ $search }}"
                searchPlaceholder="Cari nama pengguna, aktivitas, atau jenjang..."
                :resetUrl="route('admin.log-aktivitas', ['tipe' => $tipe])"
                :showReset="$hasActivityFilters"
                :showSearchClear="false">
                <x-slot:headerActions>
                    <button type="submit" class="inline-flex items-center gap-1.5 rounded-full border border-[#007FBE] bg-[#007FBE] px-3 py-1 text-[11px] font-extrabold text-white shadow-xs transition hover:bg-[#00689E]">
                        Cari
                    </button>
                </x-slot:headerActions>

                <x-student-style-filter-chip-bar
                    id="activity-jenjang-chips"
                    label="Jenjang Akun"
                    chipClass="activity-jenjang-chip"
                    dataAttr="data-jenjang"
                    :chips="array_map(function ($chip) use ($tipe, $search) {
                        $chip['href'] = route('admin.log-aktivitas', [
                            'tipe' => $tipe,
                            'jenjang' => $chip['value'],
                            'q' => $search,
                        ]);
                        return $chip;
                    }, $jenjangChips)" />
            </x-student-style-filter-bar>
        </form>

        <section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
                <div>
                    <h2 class="font-bold text-slate-900">Riwayat Aktivitas</h2>
                    <p class="mt-0.5 text-xs text-slate-500">Diurutkan dari aktivitas yang paling baru.</p>
                </div>
                @if($logs->total() > 0)
                    <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-600">
                        {{ $logs->firstItem() }}–{{ $logs->lastItem() }} dari {{ $logs->total() }}
                    </span>
                @endif
            </div>

            @forelse($logs as $log)
                @php
                    $logUser = $log->user;
                    $isSiswa = $logUser && $logUser->isSiswa();
                    $isGuru = $logUser && $logUser->isGuru();
                    $isOrtu = $logUser && $logUser->isOrangtua();
                    $nama = $logUser?->nama_pengguna ?? 'Pengguna tidak tersedia';
                    $waktuAktivitas = $log->waktu_kegiatan;
                    $jenisPengguna = $isSiswa ? 'Siswa' : ($isGuru ? 'Guru' : ($logUser?->isAdmin() ? 'Admin' : ($isOrtu ? 'Orang Tua' : 'Pengguna')));
                    $warnaPengguna = $isSiswa ? 'blue' : ($isGuru ? 'violet' : ($isOrtu ? 'emerald' : 'amber'));
                @endphp
                <article class="flex gap-3 border-b border-slate-100 px-5 py-4 last:border-b-0 sm:gap-4">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl {{ $warnaPengguna === 'blue' ? 'bg-blue-50 text-blue-700' : ($warnaPengguna === 'violet' ? 'bg-violet-50 text-violet-700' : ($warnaPengguna === 'emerald' ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700')) }} text-sm font-black">
                        {{ strtoupper(substr($nama, 0, 1)) }}
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="font-bold text-slate-900">{{ $nama }}</h3>
                            <span class="rounded-full px-2 py-0.5 text-[10px] font-extrabold uppercase tracking-wide {{ $warnaPengguna === 'blue' ? 'bg-blue-50 text-blue-700' : ($warnaPengguna === 'violet' ? 'bg-violet-50 text-violet-700' : ($warnaPengguna === 'emerald' ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700')) }}">
                                {{ $jenisPengguna }}
                            </span>
                            <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-bold text-slate-600">
                                {{ $logUser?->jenjang?->nama_referensi ?? 'Umum' }}
                            </span>
                        </div>
                        <p class="mt-1 break-words text-sm leading-relaxed text-slate-700">{{ $log->deskripsi_kegiatan }}</p>
                        <p class="mt-2 text-[11px] font-semibold text-slate-400">
                            {{ $waktuAktivitas ? $waktuAktivitas->translatedFormat('d M Y, H:i') : '-' }}
                            @if($waktuAktivitas)
                                <span class="mx-1">·</span>{{ $waktuAktivitas->diffForHumans() }}
                            @endif
                        </p>
                    </div>
                </article>
            @empty
                <div class="px-5 py-14 text-center">
                    <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-slate-100 text-2xl">📝</div>
                    <h3 class="mt-4 font-bold text-slate-800">Belum ada aktivitas yang cocok</h3>
                    <p class="mt-1 text-sm text-slate-500">Coba ubah jenis pengguna, jenjang, atau kata pencarian.</p>
                </div>
            @endforelse
        </section>

        @if($logs->hasPages())
            <div>{{ $logs->links() }}</div>
        @endif
    @endif
</div>
@endsection
