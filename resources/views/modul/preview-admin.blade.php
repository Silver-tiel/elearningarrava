@extends('layouts.app')

@section('header')
    <div class="min-w-0">
        <h1 class="truncate text-[18px] font-extrabold text-[#172033]">{{ $modul->judul_modul }}</h1>
        <p class="text-xs font-semibold text-[#72839E]">Pratinjau materi modul</p>
    </div>
@endsection

@section('content')
    <div class="px-4 py-6 sm:px-6 lg:px-8">
        <div class="mx-auto grid max-w-7xl grid-cols-1 items-start gap-6 lg:grid-cols-[340px_minmax(0,1fr)]">
            <aside class="h-fit rounded-2xl border-2 border-[#DCEFFF] bg-white p-4 shadow-[0_4px_0_#B2E7FC] sm:rounded-3xl">
                <div class="flex items-center justify-between border-b border-[#DCEFFF] px-2 pb-3">
                    <h2 class="text-[15px] font-heading font-black text-[#082765]">Ringkasan Modul</h2>
                    <span class="rounded-full border border-[#B2E7FC] bg-[#DDF3FF] px-2.5 py-0.5 text-[11px] font-bold text-[#007FBE]">
                        {{ $modul->isDraft() ? 'Draf' : 'Terbit' }}
                    </span>
                </div>

                <div class="mt-4 rounded-xl border border-[#DCEFFF] bg-[#F0F6FF] p-3">
                    <div class="flex items-start gap-3">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-white text-lg shadow-sm">
                            {{ $modul->is_video ? '▶' : ($modul->is_link ? '🔗' : '📖') }}
                        </span>
                        <div class="min-w-0">
                            <p class="break-words text-[13px] font-black text-[#082765]">{{ $modul->judul_modul }}</p>
                            <p class="mt-1 text-[11px] font-semibold text-[#465673]">
                                {{ optional($modul->tipeModul)->nama_referensi ?? ($modul->is_video ? 'Video' : ($modul->is_link ? 'Tautan' : 'PDF')) }}
                            </p>
                        </div>
                    </div>
                </div>

                <dl class="mt-4 space-y-3 px-2 text-xs">
                    <div class="flex items-start justify-between gap-3">
                        <dt class="font-semibold text-[#72839E]">Jenjang</dt>
                        <dd class="text-right font-bold text-[#12233F]">{{ optional($modul->jenjang)->nama_referensi ?? 'Semua Jenjang' }}</dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="font-semibold text-[#72839E]">Jenis materi</dt>
                        <dd class="text-right font-bold text-[#12233F]">
                            {{ $modul->is_video ? 'Video Pembelajaran' : ($modul->is_link ? 'Tautan Eksternal' : 'Bahan Bacaan PDF') }}
                        </dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="font-semibold text-[#72839E]">Status</dt>
                        <dd class="text-right font-bold {{ $modul->isDraft() ? 'text-amber-700' : 'text-emerald-700' }}">
                            {{ $modul->isDraft() ? 'Belum dipublikasikan' : 'Tersedia untuk siswa' }}
                        </dd>
                    </div>
                </dl>

                <div class="mt-5 rounded-xl border border-[#B2E7FC] bg-[#DDF3FF]/70 p-3 text-xs leading-5 text-[#465673]">
                    Anda sedang melihat tampilan materi sebagai pratinjau. Halaman ini tidak mengubah progres belajar siswa.
                </div>
            </aside>

            <section class="min-w-0 space-y-5">
                <div class="overflow-hidden rounded-2xl border-2 border-[#DCEFFF] bg-white shadow-[0_4px_0_#B2E7FC] sm:rounded-3xl">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[#DCEFFF] bg-white px-5 py-4 sm:px-6">
                        <div>
                            <h2 class="text-lg font-heading font-black text-[#082765]">{{ $modul->judul_modul }}</h2>
                            <p class="mt-1 text-xs font-semibold text-[#465673]">
                                {{ optional($modul->jenjang)->nama_referensi ?? 'Semua Jenjang' }}
                                &bull;
                                {{ $modul->is_video ? 'Video Pembelajaran' : ($modul->is_link ? 'Materi Tautan' : 'Bahan Bacaan PDF') }}
                            </p>
                        </div>
                        <span class="rounded-full border border-[#B2E7FC] bg-[#DDF3FF] px-3 py-1 text-[11px] font-bold text-[#007FBE]">
                            Mode Pratinjau
                        </span>
                    </div>

                    <div class="bg-[#F0F6FF] p-3 sm:p-5">
                        @if($modul->youtube_embed_url)
                            <div class="relative mx-auto aspect-video w-full max-w-5xl overflow-hidden rounded-2xl border border-[#DCEFFF] bg-black shadow-lg">
                                <iframe
                                    src="{{ $modul->youtube_embed_url }}?rel=0&enablejsapi=1"
                                    title="Video pembelajaran: {{ $modul->judul_modul }}"
                                    class="h-full w-full"
                                    frameborder="0"
                                    allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                                    referrerpolicy="strict-origin-when-cross-origin"
                                    allowfullscreen></iframe>
                            </div>
                        @elseif($modul->is_video && $modul->berkas_materi && Storage::disk('public')->exists($modul->berkas_materi))
                            <video src="{{ Storage::url($modul->berkas_materi) }}" controls class="mx-auto aspect-video max-h-[600px] w-full rounded-2xl bg-black object-contain shadow-lg"></video>
                        @elseif($modul->is_pdf && $modul->berkas_materi && Storage::disk('public')->exists($modul->berkas_materi))
                            <x-custom-pdf-viewer
                                :url="Storage::url($modul->berkas_materi)"
                                :title="$modul->judul_modul"
                                height="h-[600px]" />
                        @elseif($modul->is_link && $modul->berkas_materi)
                            <div class="rounded-2xl border border-[#DCEFFF] bg-white px-5 py-12 text-center shadow-sm sm:px-10">
                                <div class="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-2xl bg-[#DDF3FF] text-2xl text-[#007FBE]">🔗</div>
                                <h3 class="text-lg font-heading font-black text-[#082765]">Materi Melalui Tautan Eksternal</h3>
                                <p class="mx-auto mt-2 max-w-md text-xs leading-5 text-[#52617a]">
                                    Materi pembelajaran ini tersedia melalui tautan berikut.
                                </p>
                                <a href="{{ $modul->berkas_materi }}" target="_blank" rel="noopener noreferrer"
                                    class="mt-5 inline-flex items-center gap-2 rounded-xl bg-[#007FBE] px-5 py-2.5 text-xs font-black text-white shadow-[0_3px_0_#00628E] transition hover:bg-[#00628E]">
                                    Buka Tautan Materi <span aria-hidden="true">&rarr;</span>
                                </a>
                            </div>
                        @else
                            <div class="rounded-2xl border border-dashed border-[#B2E7FC] bg-white p-12 text-center text-[#72839E]">
                                <span class="mb-3 block text-4xl">📚</span>
                                <p class="text-sm font-bold">Materi belum tersedia.</p>
                                <p class="mt-1 text-xs">File atau tautan untuk modul ini belum dapat ditampilkan.</p>
                            </div>
                        @endif
                    </div>
                </div>

                <div class="flex flex-col gap-3 rounded-2xl border-2 border-[#DCEFFF] bg-white p-4 shadow-[0_4px_0_#B2E7FC] sm:flex-row sm:items-center sm:justify-between sm:rounded-3xl sm:px-5">
                    <p class="text-xs font-semibold text-[#465673]">
                        Pratinjau baca saja — progres siswa tidak akan berubah.
                    </p>
                    <a href="{{ route('admin.modul') }}"
                        class="inline-flex items-center justify-center gap-2 rounded-xl border-2 border-[#B2E7FC] bg-white px-4 py-2 text-xs font-black text-[#007FBE] shadow-[0_2px_0_#B2E7FC] transition hover:bg-[#F0F6FF]">
                        <span aria-hidden="true">&larr;</span> Kembali ke Daftar Modul
                    </a>
                </div>
            </section>
        </div>
    </div>
@endsection
