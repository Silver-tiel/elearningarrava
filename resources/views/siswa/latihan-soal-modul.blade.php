@extends('layouts.siswa')

@section('header')
    <div class="flex items-center gap-3">
        <a href="{{ route('siswa.modul.materi', $modul->kode_modul) }}"
           class="flex h-8 w-8 items-center justify-center rounded-lg bg-[#f5f8fc] text-[#52617a] hover:bg-[#e9eef5]">
            ←
        </a>
        <h1 class="text-[18px] font-extrabold text-[#172033]">
            Latihan Soal — {{ $modul->judul_modul }}
        </h1>
    </div>
@endsection

@section('content')
<div class="px-8 py-6">
    <div class="mb-6">
        <h1 class="text-[22px] font-extrabold text-[#172033]">Latihan Soal</h1>
        <p class="mt-1 text-[13px] text-[#687892]">
            Pilih quiz di bawah untuk menguji pemahamanmu dari modul
            <span class="font-semibold">{{ $modul->judul_modul }}</span>.
        </p>
    </div>

    <div class="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
        @forelse($quizzes as $quiz)
            @php
                $sudahSelesai = $quiz->hasil && $quiz->hasil->contains(fn($h) => $h->status_lulus && (int) $h->poin_didapat > 0);
            @endphp
            <a href="{{ route('siswa.quiz.detail', $quiz->kode_kuis) }}"
               class="relative overflow-hidden rounded-2xl border border-[#dfe6ef] bg-white p-5 transition hover:-translate-y-0.5 hover:shadow-md">
                @if($sudahSelesai)
                    <div class="absolute top-2 right-2 z-10 pointer-events-none select-none">
                        <img src="{{ asset('assets/widget/quizBerhasilStempel.webp') }}"
                             alt="Stempel Selesai"
                             class="w-16 h-16 object-contain drop-shadow transform -rotate-12">
                    </div>
                @endif
                <div class="flex h-12 w-12 items-center justify-center rounded-xl bg-[#edf5ff] text-xl font-bold text-[#3180f7]">
                    ?
                </div>
                <h2 class="mt-4 text-[16px] font-bold text-[#172033]">{{ $quiz->judul_kuis }}</h2>
                <span class="mt-2 inline-flex rounded-full border border-indigo-100 bg-indigo-50 px-2.5 py-1 text-[10px] font-bold text-indigo-700">
                    {{ $quiz->kode_tingkat_kelas && $quiz->tingkatKelas
                        ? ($quiz->jenjang->nama_referensi ?? 'Jenjang') . ' • ' . $quiz->tingkatKelas->nama_tingkat_kelas
                        : 'Semua kelas / belum diatur' }}
                </span>
                <p class="mt-2 text-[13px] text-[#718098]">
                    {{ $quiz->tingkatQuiz->nama_referensi ?? 'Tingkat umum' }}
                </p>
                <div class="mt-5 flex items-center justify-between border-t border-[#edf0f4] pt-4">
                    <span class="text-[12px] text-[#8a97a9]">{{ $quiz->soal_count ?? 0 }} soal</span>
                    <span class="rounded-lg {{ $sudahSelesai ? 'bg-emerald-600' : 'bg-[#3d82f6]' }} px-3 py-2 text-[12px] font-semibold text-white">
                        {{ $sudahSelesai ? 'Selesai ✓' : 'Mulai' }}
                    </span>
                </div>
            </a>
        @empty
            <div class="col-span-full rounded-2xl border border-dashed border-[#cfd9e5] bg-white p-12 text-center text-sm text-[#7c899c]">
                Belum ada latihan soal untuk modul ini.
            </div>
        @endforelse
    </div>
</div>
@endsection
