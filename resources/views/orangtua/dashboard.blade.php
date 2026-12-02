@extends('layouts.orangtua')
@include('components.page-loader')

@section('title', 'Dashboard - Portal Orang Tua')
@section('breadcrumb', 'Ringkasan Belajar')

@section('header-right')
    <button type="button" id="btnStartDashboardTour" onclick="window.startDashboardTour && window.startDashboardTour()"
        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-2xl border border-[#DCEFFF] bg-[#F0F6FF] text-[#007FBE] hover:bg-white hover:border-[#007FBE] text-xs font-bold shadow-[0_2px_0_#B2E7FC] active:translate-y-0.5 transition cursor-pointer"
        title="Buka panduan interaktif dashboard">
        <span>🧭</span>
        <span class="hidden sm:inline">Panduan</span>
    </button>
    {{-- Notifikasi Presensi khusus Dashboard Orang Tua --}}
    <x-notifikasi-presensi :notifikasi="$notifikasiPresensi ?? []" :user-id="auth()->id() ?? 0" role="orangtua" />
@endsection

@section('content')
@php
    /**
     * @var \App\Models\User|null $siswa
     * @var \Illuminate\Support\Collection<int, \App\Models\User> $siswaList
     * @var array{total_quiz_dikerjakan: int, total_quiz_tersedia: int, modul_selesai: int, total_modul: int, avg_nilai: float} $stats
     * @var \Illuminate\Support\Collection<int, array<string, mixed>> $aktivitas
     * @var array $notifikasiPresensi
     * @var \Illuminate\Support\Collection<int, array<string, mixed>> $aktivitasCollection
     */
    /** @var \Illuminate\Support\Collection<int, array<string, mixed>> $aktivitasCollection */
    $aktivitasCollection = ($aktivitas instanceof \Illuminate\Support\Collection) ? $aktivitas : collect($aktivitas ?? []);
@endphp
<div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6">

    @if(!$siswa)
    <div class="rounded-2xl sm:rounded-3xl border-2 border-[#DCEFFF] bg-white px-6 py-14 text-center shadow-[0_4px_0_#B2E7FC]">
        <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-[#DDF3FF] text-[#007FBE] border border-[#B2E7FC]">
            <svg class="h-7 w-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
            </svg>
        </div>
        <h2 class="mt-4 font-heading font-black text-lg text-[#082765]">Belum Ada Siswa Terhubung</h2>
        <p class="mx-auto mt-1.5 max-w-md text-xs sm:text-sm font-medium text-[#72839E]">
            Silakan hubungi administrator untuk menghubungkan akun orang tua dengan akun siswa Anda.
        </p>
    </div>
    @else

    {{-- Header dan informasi siswa --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-xl sm:text-2xl font-heading font-black text-[#082765]">Ringkasan Belajar</h1>
            <p class="mt-1 text-xs sm:text-sm font-medium text-[#72839E]">
                Pantau perkembangan nilai, hasil kuis, dan aktivitas belajar anak dari satu dashboard terpadu.
            </p>
        </div>

        <div id="tourOtStudentCard" class="flex items-center gap-3 rounded-2xl sm:rounded-3xl border-2 border-[#DCEFFF] bg-white p-3.5 shadow-[0_3px_0_#B2E7FC]">
            <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-[#DDF3FF] font-black text-[#007FBE] border border-[#B2E7FC]">
                {{ strtoupper(substr($siswa->nama_pengguna, 0, 1)) }}
            </div>

            <div class="min-w-0 flex-1">
                <p class="truncate text-xs sm:text-sm font-black text-[#082765]">
                    {{ $siswa->nama_pengguna }}
                </p>
                <p class="text-[11px] font-bold text-[#72839E]">
                    {{ $siswa->jenjang->nama_referensi ?? 'Jenjang belum tersedia' }}
                </p>
            </div>

            @if($siswaList->count() > 1)
            <form method="GET" action="{{ route('orangtua.dashboard') }}">
                <select
                    name="siswa_id"
                    onchange="this.form.submit()"
                    aria-label="Pilih siswa"
                    class="rounded-xl border-2 border-[#DCEFFF] bg-white px-3 py-1.5 text-xs font-bold text-[#082765] focus:border-[#007FBE] focus:outline-none">
                    @foreach($siswaList as $s)
                    <option value="{{ $s->id_pengguna }}"
                        {{ (string) $s->id_pengguna === (string) $siswa->id_pengguna ? 'selected' : '' }}>
                        {{ $s->nama_pengguna }}
                    </option>
                    @endforeach
                </select>
            </form>
            @endif
        </div>
    </div>

    {{-- Ringkasan akademik (3D Samudra Style) --}}
    <section id="tourOtStats">
        <h2 class="mb-3.5 text-base font-heading font-black text-[#082765] flex items-center gap-2">
            <span>📊</span> Ringkasan Akademik
        </h2>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">

            <div class="rounded-2xl sm:rounded-3xl border-2 border-[#DCEFFF] bg-white p-5 shadow-[0_4px_0_#B2E7FC] hover:shadow-[0_6px_0_#007FBE] hover:border-[#007FBE] hover:-translate-y-1 transition-all duration-200">
                <div class="flex items-center gap-3">
                    <div class="flex h-11 w-11 items-center justify-center rounded-2xl bg-[#FEF3C7] text-[#D97706] border border-[#FDE68A]">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M9 5h-2a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                        </svg>
                    </div>
                    <div>
                        <p class="text-xs font-bold text-[#72839E]">Kuis Dikerjakan</p>
                    </div>
                </div>

                <p class="mt-4 text-2xl sm:text-3xl font-heading font-black text-[#082765]">
                    {{ $stats['total_quiz_dikerjakan'] }}
                    <span class="text-sm sm:text-base font-bold text-[#72839E]">
                        / {{ $stats['total_quiz_tersedia'] }}
                    </span>
                </p>
                <p class="mt-1 text-xs font-bold text-[#72839E]">Dari seluruh kuis yang tersedia</p>
            </div>

            <div class="rounded-2xl sm:rounded-3xl border-2 border-[#DCEFFF] bg-white p-5 shadow-[0_4px_0_#B2E7FC] hover:shadow-[0_6px_0_#007FBE] hover:border-[#007FBE] hover:-translate-y-1 transition-all duration-200">
                <div class="flex items-center gap-3">
                    <div class="flex h-11 w-11 items-center justify-center rounded-2xl bg-[#DCFCE7] text-[#059669] border border-[#BBF7D0]">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M5 13l4 4L19 7" />
                        </svg>
                    </div>
                    <div>
                        <p class="text-xs font-bold text-[#72839E]">Materi Selesai</p>
                    </div>
                </div>

                <p class="mt-4 text-2xl sm:text-3xl font-heading font-black text-[#082765]">
                    {{ $stats['modul_selesai'] }}
                    <span class="text-sm sm:text-base font-bold text-[#72839E]">
                        / {{ $stats['total_modul'] }}
                    </span>
                </p>
                <p class="mt-1 text-xs font-bold text-[#72839E]">Modul pembelajaran selesai dipelajari</p>
            </div>

            <div class="rounded-2xl sm:rounded-3xl border-2 border-[#DCEFFF] bg-white p-5 shadow-[0_4px_0_#B2E7FC] hover:shadow-[0_6px_0_#007FBE] hover:border-[#007FBE] hover:-translate-y-1 transition-all duration-200">
                <div class="flex items-center gap-3">
                    <div class="flex h-11 w-11 items-center justify-center rounded-2xl bg-[#DDF3FF] text-[#007FBE] border border-[#B2E7FC]">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                    <div>
                        <p class="text-xs font-bold text-[#72839E]">Rata-rata Nilai</p>
                    </div>
                </div>

                <p class="mt-4 text-2xl sm:text-3xl font-heading font-black text-[#082765]">
                    {{ number_format($stats['avg_nilai'], 1, ',', '.') }}
                    <span class="text-sm sm:text-base font-bold text-[#72839E]">/ 100</span>
                </p>
                <p class="mt-1 text-xs font-bold text-[#72839E]">
                    {{ $stats['total_quiz_dikerjakan'] > 0 ? 'Berdasarkan rekap nilai kuis' : 'Belum ada hasil kuis' }}
                </p>
            </div>

        </div>
    </section>

    {{-- Aktivitas belajar terbaru --}}
    <section id="tourOtAktivitas" class="overflow-hidden rounded-2xl sm:rounded-3xl border-2 border-[#DCEFFF] bg-white shadow-[0_4px_0_#B2E7FC]">
        <div class="flex flex-col gap-3 border-b border-[#DCEFFF] px-6 py-5 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="font-heading font-black text-base text-[#082765] flex items-center gap-2">
                    <span>⏱️</span> Aktivitas Belajar Terbaru
                </h2>
                <p class="mt-0.5 text-xs font-bold text-[#72839E]">
                    Riwayat pengerjaan kuis siswa secara real-time.
                </p>
            </div>

            <a href="{{ route('orangtua.riwayat-quiz') }}"
                class="h-9 px-4 inline-flex items-center justify-center gap-1.5 self-start rounded-xl border-2 border-[#B2E7FC] bg-white hover:bg-[#F0F6FF] text-xs font-bold text-[#007FBE] shadow-[0_2px_0_#B2E7FC] active:translate-y-0.5 transition sm:self-center">
                <span>Lihat Semua Riwayat</span>
                <span>→</span>
            </a>
        </div>

        @if($aktivitasCollection->isEmpty())
        <div class="px-5 py-12 text-center">
            <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-[#DDF3FF] text-[#007FBE] border border-[#B2E7FC]">
                <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M9 5h-2a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                </svg>
            </div>
            <p class="mt-3 text-sm font-black text-[#082765]">Belum Ada Aktivitas</p>
            <p class="mt-1 text-xs font-bold text-[#72839E]">
                Aktivitas belajar akan otomatis muncul setelah anak mengerjakan kuis.
            </p>
        </div>
        @else
        <div class="divide-y divide-[#DCEFFF]">
            @foreach($aktivitasCollection->take(5) as $item)
            @php
            $waktu = $item['waktu'] instanceof \Carbon\Carbon
            ? $item['waktu']
            : \Carbon\Carbon::parse($item['waktu']);

            $lulus = $item['status'] === 'Tuntas';
            $remedial = $item['status'] === 'Remedial';
            @endphp

            <div class="flex flex-col gap-3 px-6 py-4.5 sm:flex-row sm:items-center sm:justify-between hover:bg-[#F0F6FF]/40 transition">
                <div class="flex min-w-0 items-start gap-3.5">
                    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl border
                                    {{ $lulus ? 'bg-[#DCFCE7] text-[#059669] border-[#BBF7D0]' : ($remedial ? 'bg-rose-50 text-rose-600 border-rose-200' : 'bg-[#DDF3FF] text-[#007FBE] border-[#B2E7FC]') }}">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M9 5h-2a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                        </svg>
                    </div>

                    <div class="min-w-0">
                        <p class="truncate text-xs sm:text-sm font-black text-[#082765]">
                            {{ $item['judul_quiz'] }}
                        </p>
                        <p class="mt-1 text-[11px] font-bold text-[#72839E]">
                            {{ $item['tipe'] }} · {{ $waktu->translatedFormat('d M Y, H:i') }}
                        </p>
                    </div>
                </div>

                <div class="flex items-center justify-between gap-4 sm:justify-end">
                    <div class="text-left sm:text-right">
                        <p class="text-sm font-heading font-black text-[#082765]">
                            {{ number_format($item['nilai'], 1, ',', '.') }}
                        </p>
                        <p class="text-[11px] font-bold text-[#72839E]">
                            {{ $item['poin_didapat'] }} / {{ $item['total_poin'] }} poin
                        </p>
                    </div>

                    <span class="inline-flex shrink-0 rounded-full px-3 py-1 text-xs font-black border
                                    {{ $lulus ? 'bg-[#DCFCE7] text-[#059669] border-[#BBF7D0]' : ($remedial ? 'bg-rose-50 text-rose-700 border-rose-200' : 'bg-[#DDF3FF] text-[#007FBE] border-[#B2E7FC]') }}">
                        {{ $item['status'] }}
                    </span>
                </div>
            </div>
            @endforeach
        </div>
        @endif
    </section>

    {{-- Informasi tambahan --}}
    @php
    $perluPerhatian = $aktivitasCollection->contains(function ($item) {
        return ($item['status'] ?? null) === 'Remedial';
    });
    @endphp

    <section id="tourOtPerhatian" class="rounded-2xl sm:rounded-3xl border-2 p-5 shadow-[0_3px_0_#B2E7FC]
            {{ $perluPerhatian ? 'border-amber-300 bg-amber-50/70' : 'border-[#DCEFFF] bg-white' }}">
        <div class="flex items-start gap-3.5">
            <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl border
                    {{ $perluPerhatian ? 'bg-amber-100 text-amber-700 border-amber-300' : 'bg-[#DDF3FF] text-[#007FBE] border-[#B2E7FC]' }}">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M12 9v4m0 4h.01M10.3 3.9L2.5 17.4A1.8 1.8 0 004.1 20h15.8a1.8 1.8 0 001.6-2.6L13.7 3.9a1.9 1.9 0 00-3.4 0z" />
                </svg>
            </div>

            <div>
                <h2 class="font-heading font-black text-base text-[#082765]">
                    {{ $perluPerhatian ? 'Perlu Perhatian Khusus' : 'Pendampingan Belajar' }}
                </h2>

                <p class="mt-1 text-xs sm:text-sm font-medium leading-relaxed text-[#465673]">
                    @if($perluPerhatian)
                    Terdapat hasil kuis dengan status remedial pada riwayat aktivitas terbaru.
                    Disarankan untuk mendampingi anak dalam mempelajari kembali materi yang terkait sebelum mencoba kuis berikutnya.
                    @else
                    Dampingi anak belajar secara rutin dan tinjau hasil evaluasi kuisnya secara berkala untuk mendukung perkembangan akademiknya secara optimal.
                    @endif
                </p>

                <a href="{{ route('orangtua.riwayat-quiz') }}"
                    class="mt-3 inline-flex items-center gap-1.5 text-xs font-black text-[#007FBE] hover:text-[#00679A]">
                    <span>Buka Riwayat Kuis Lengkap</span>
                    <span aria-hidden="true">→</span>
                </a>
            </div>
        </div>
    </section>

    @endif
</div>
@endsection
