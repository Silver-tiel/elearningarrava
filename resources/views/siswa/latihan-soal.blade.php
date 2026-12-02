@extends('layouts.siswa')
@php($active = 'latihan')
@section('header-left')
    <div class="relative w-[420px] max-w-full">
        <svg class="absolute left-4 top-1/2 h-[17px] w-[17px] -translate-y-1/2 text-[#8a98ad]" viewBox="0 0 24 24"
            fill="none" stroke="currentColor" stroke-width="2">
            <circle cx="11" cy="11" r="7" />
            <path d="m20 20-4-4" />
        </svg><input class="h-10 w-full rounded-lg bg-[#f5f8fc] pl-11 pr-4 text-sm outline-none"
            placeholder="Cari latihan soal...">
    </div>
@endsection
@section('content')
    <div class="px-8 py-8">
        @if($errors->has('quiz'))
            <div class="mb-5 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-700">{{ $errors->first('quiz') }}</div>
        @endif
        <div class="mb-6">
            <h1 class="text-[24px] font-bold">Latihan Soal</h1>
            <p class="mt-1 text-[14px] text-[#687892]">Ayo Semangat mengerjakan.</p>
        </div>
        <div class="grid grid-cols-2 gap-4 xl:grid-cols-4">
            @forelse ($quizzes as $quiz)
                @php
                    $expired = $quiz->sudahKadaluarsa();
                @endphp
                <div class="hover-frame group rounded-xl border border-[#dfe6ef] bg-white transition {{ ($expired && !$quiz->perluToken()) ? 'cursor-not-allowed opacity-60 grayscale' : 'hover:-translate-y-0.5 hover:shadow-md' }}">
                    <div class="relative h-[120px] overflow-hidden rounded-t-xl bg-slate-900">
                        <img src="{{ $quiz->cover_url }}" alt="{{ $quiz->judul_kuis }}" class="h-full w-full object-cover">
                        @if($expired && !$quiz->perluToken())
                            <div class="absolute inset-0 z-10 pointer-events-none select-none flex items-center justify-center bg-black/40 backdrop-blur-[0.5px]">
                                <img src="{{ asset('assets/widget/expiredQuiz.webp') }}"
                                     alt="Kuis Kedaluwarsa"
                                     class="w-full h-full object-cover [image-rendering:pixelated] opacity-90 drop-shadow-md">
                            </div>
                        @endif
                    </div>
                    <div class="p-4">
                        <span class="inline-flex rounded-md {{ $expired ? 'bg-slate-200 text-slate-500' : 'bg-[#edf5ff] text-[#3180f7]' }} px-2 py-1 text-[11px] font-medium">
                            {{ $expired ? 'Kedaluwarsa' : ($quiz->tipeQuiz->nama_referensi ?? 'Latihan') }}
                        </span>
                        <h2 class="mt-3 text-[16px] font-bold">{{ $quiz->judul_kuis }}</h2>
                        <span class="mt-2 inline-flex rounded-full border border-indigo-100 bg-indigo-50 px-2.5 py-1 text-[10px] font-bold text-indigo-700">
                            {{ $quiz->kode_tingkat_kelas && $quiz->tingkatKelas
                                ? ($quiz->jenjang->nama_referensi ?? 'Jenjang') . ' • ' . $quiz->tingkatKelas->nama_tingkat_kelas
                                : 'Semua kelas / belum diatur' }}
                        </span>
                        <div class="mt-4 flex items-center justify-between text-[11px] text-[#75839a]">
                            <span>{{ $quiz->tingkatQuiz->nama_referensi ?? 'Semua Tingkat' }}</span>
                            <span>{{ $quiz->soal()->count() }} soal</span>
                        </div>
                        @if($expired)
                            <div class="mt-3 text-[11px] font-semibold text-rose-600">Waktu habis, tidak bisa dikerjakan.</div>
                        @else
                            <a href="{{ route('siswa.latihan-soal.kerjakan', $quiz->kode_kuis) }}" data-quiz-start class="mt-3 inline-flex rounded-lg bg-[#3d82f6] px-3 py-2 text-[11px] font-semibold text-white transition hover:bg-[#3172e2]">Mulai</a>
                        @endif
                    </div>
                </div>
            @empty
                <div class="col-span-full rounded-2xl border border-dashed border-[#cfd9e5] bg-white p-12 text-center text-sm text-[#7c899c]">
                    Belum ada latihan soal tersedia.
                </div>
            @endforelse
        </div>
    </div>
@endsection
