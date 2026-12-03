<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Form Edit Modul Pembelajaran dengan Live Preview">
    <title>Edit Modul Pembelajaran</title>
    <!-- Menggunakan CDN Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-50 text-slate-800 min-h-screen flex flex-col justify-between">
    <!-- Header / Bagian Atas -->
    <header class="py-6 px-4 bg-orange-100 border-b border-orange-200 shadow-sm">
        <div class="max-w-7xl mx-auto flex flex-col sm:flex-row justify-between items-center gap-4">
            <div>
                <div class="flex flex-wrap items-center gap-2.5">
                    <h1 class="text-2xl font-bold tracking-tight text-orange-950">Mengedit Modul</h1>
                @if($module->isDraft())
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-amber-100 text-amber-800 border border-amber-300">
                        📝 Draf
                    </span>
                @else
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800 border border-emerald-300">
                        ✓ Terbit
                    </span>
                @endif
                </div>
                <p class="text-xs sm:text-sm text-orange-900 mt-0.5">
                    Perbarui informasi dan materi modul: <strong class="text-orange-950">{{ $module->judul_modul }}</strong>
                </p>
            </div>
            <a href="{{ route('admin.modul') }}"
                class="px-4 py-2 rounded-lg border border-white bg-white text-orange-800 hover:bg-orange-50 text-sm font-semibold transition flex items-center gap-2 shadow-sm">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path></svg>
                Kembali ke Daftar
            </a>
        </div>
    </header>
    <!-- Konten Utama: Form dan Live Preview -->
    <main class="flex-grow max-w-7xl w-full mx-auto px-4 sm:px-6 py-8">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
        <div class="lg:col-span-7 bg-white rounded-xl shadow-md border border-slate-200 p-6 sm:p-8">
            @if ($errors->any())
                <div class="mb-6 p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-sm">
                    <div class="flex items-center gap-2 font-bold mb-1 text-rose-900">
                        <svg class="w-5 h-5 text-rose-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path>
                        </svg>
                        <span>Terjadi kesalahan input:</span>
                    </div>
                    <ul class="list-disc list-inside space-y-0.5 text-xs text-rose-700">
                        @foreach ($errors->all() as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form id="formModulEdit" action="{{ route('admin.modul.update', $module->kode_modul) }}" method="POST" enctype="multipart/form-data" class="space-y-6">
                @csrf
                @method('PUT')
                <input type="hidden" name="action_type" id="input-action-type" value="{{ $module->isDraft() ? 'draft' : 'publish' }}">

                <!-- 1. Judul Modul -->
                <div>
                    <label for="judul_modul" class="block text-sm font-medium text-slate-700 mb-1">
                        Judul Modul Pembelajaran <span class="text-red-500">*</span>
                    </label>
                    <input type="text" id="judul_modul" name="judul_modul" value="{{ old('judul_modul', $module->judul_modul) }}" required pattern="[\p{L}\p{N} .-]+" title="Gunakan hanya huruf, angka, spasi, titik, dan tanda hubung." oninput="updatePreview()"
                        class="w-full px-4 py-2.5 rounded-lg border @error('judul_modul') border-rose-500 ring-1 ring-rose-500 @else border-slate-300 @enderror focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent text-sm transition">
                    <p class="mt-1 text-xs text-slate-500">Gunakan huruf, angka, spasi, titik, dan tanda hubung saja.</p>
                    @error('judul_modul')
                        <p class="mt-1 text-xs text-rose-600 font-semibold flex items-center gap-1">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                            {{ $message }}
                        </p>
                    @enderror
                </div>
                <!-- 2. Pilihan Jenis Modul -->
                <div>
                    <label for="id_tipemodul" class="block text-sm font-medium text-slate-700 mb-1">
                        Jenis Modul <span class="text-red-500">*</span>
                    </label>
                    <select id="id_tipemodul" name="id_tipemodul" onchange="toggleInputType(); updatePreview();" required
                        class="w-full px-4 py-2.5 rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent text-sm transition">
                        @foreach ($tipeModul as $tipe)
                            <option value="{{ $tipe->kode_referensi }}" data-name="{{ $tipe->nama_referensi }}" {{ old('id_tipemodul', $module->kode_tipe_modul) == $tipe->kode_referensi ? 'selected' : '' }}>{{ $tipe->nama_referensi }}</option>
                        @endforeach
                    </select>
                </div>
                <!-- 3. Pilihan Jenjang Pendidikan -->
                <div>
                    <label for="id_jenjang" class="block text-sm font-medium text-slate-700 mb-1">
                        Jenjang <span class="text-red-500">*</span>
                    </label>
                    <select id="id_jenjang" name="id_jenjang" onchange="updatePreview(); filterAndSortQuizzes()" required
                        class="w-full px-4 py-2.5 rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent text-sm transition">
                        @foreach ($jenjang as $j)
                            <option value="{{ $j->kode_referensi }}" data-name="{{ $j->nama_referensi }}" {{ old('id_jenjang', $module->kode_jenjang) == $j->kode_referensi ? 'selected' : '' }}>{{ $j->nama_referensi }}</option>
                        @endforeach
                    </select>
                </div>

                <!-- 3.1 Pilihan Tingkat Kelas -->
                <div>
                    <label for="id_tingkat_kelas" class="block text-sm font-medium text-slate-700 mb-1 flex items-center justify-between">
                        <span>Tingkat Kelas <span class="text-red-500">*</span></span>
                    </label>
                    <select id="id_tingkat_kelas" name="id_tingkat_kelas" required
                        class="w-full px-4 py-2.5 rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent text-sm transition">
                        <option value="" disabled {{ old('id_tingkat_kelas', $module->kode_tingkat_kelas) ? '' : 'selected' }}>-- Pilih Tingkat Kelas --</option>
                        @if(isset($tingkatKelasList))
                            @foreach ($tingkatKelasList as $tk)
                                <option value="{{ $tk->kode_tingkat_kelas }}" data-jenjang="{{ $tk->kode_jenjang }}" {{ old('id_tingkat_kelas', $module->kode_tingkat_kelas) == $tk->kode_tingkat_kelas ? 'selected' : '' }}>
                                    {{ $tk->nama_tingkat_kelas }}
                                </option>
                            @endforeach
                        @endif
                    </select>
                    @if(!$module->kode_tingkat_kelas)
                        <p class="mt-1 text-xs font-medium text-amber-700">Modul lama ini belum memiliki tingkat kelas. Pilih kelas yang sesuai sebelum menyimpan.</p>
                    @endif
                </div>
                <!-- 3.5 Pilihan Mata Pelajaran (Mapel) -->
                <div>
                    <label for="id_mapel" class="block text-sm font-medium text-slate-700 mb-1 flex items-center justify-between">
                        <span>Mata Pelajaran (Mapel)</span>
                        <span class="text-xs text-slate-400 font-normal">Opsional</span>
                    </label>
                    <select id="id_mapel" name="id_mapel" onchange="updatePreview()"
                        class="w-full px-4 py-2.5 rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent text-sm transition">
                        <option value="">-- Pilih Mata Pelajaran --</option>
                        @if(isset($mapelList))
                            @foreach ($mapelList as $m)
                                <option value="{{ $m->kode_mapel }}" data-label="{{ $m->nama_mapel }}" data-jenjang="{{ $m->kode_jenjang ?? '' }}" data-name="{{ $m->nama_mapel }}" {{ old('id_mapel', $module->kode_mapel) == $m->kode_mapel ? 'selected' : '' }}>
                                    {{ $m->nama_mapel }}{{ $m->jenjang ? ' (' . $m->jenjang->nama_referensi . ')' : '' }}
                                </option>
                            @endforeach
                        @endif
                    </select>
                </div>
                @if(isset($guruUsers) && $guruUsers->isNotEmpty())
                    <div>
                        <label for="id_pembuat" class="block text-sm font-medium text-slate-700 mb-1 flex items-center justify-between">
                            <span>Guru Pembuat / Pengajar</span>
                            <span class="text-xs text-slate-400 font-normal">Opsional</span>
                        </label>
                        <select id="id_pembuat" name="id_pembuat"
                            class="w-full px-4 py-2.5 rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent text-sm transition">
                            <option value="">-- Umum / Tanpa Pemilik Guru --</option>
                            @foreach ($guruUsers as $gUser)
                                <option value="{{ $gUser->id_pengguna }}" {{ old('id_pembuat', $module->id_pembuat) == $gUser->id_pengguna ? 'selected' : '' }}>
                                    {{ $gUser->nama_pengguna }} ({{ $gUser->email }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <!-- 4. Kuis Evaluasi Modul & Poin Kelulusan (In-Module Quiz) -->
                <div class="p-5 rounded-xl border-2 border-indigo-100 bg-gradient-to-br from-indigo-50/50 via-white to-blue-50/40 space-y-5 shadow-sm">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 border-b border-indigo-100/80 pb-3">
                        <div class="flex items-center gap-2">
                            <span class="p-2 rounded-lg bg-indigo-600 text-white shadow-sm">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                            </span>
                            <div>
                                <h3 class="text-sm font-bold text-slate-800">Kuis Evaluasi Modul & Poin Kelulusan</h3>
                                <p class="text-xs text-slate-500">Kuis in-modul ini dikerjakan siswa langsung di halaman modul untuk menyelesaikan modul.</p>
                            </div>
                        </div>
                        <span id="soal_badge_count" class="px-2.5 py-1 rounded-full text-xs font-bold bg-indigo-100 text-indigo-700 w-fit">
                            0 Soal
                        </span>
                    </div>

                    <!-- Pengaturan Bobot EXP & Standar KKM Kuis -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="poin_modul" class="block text-xs font-bold text-slate-700 mb-1">
                                Poin / EXP Kelulusan Modul <span class="text-indigo-600 font-normal">(Default: 50)</span>
                            </label>
                            <div class="relative">
                                <input type="number" id="poin_modul" name="poin_modul" min="0" max="1000" value="{{ old('poin_modul', $module->poin_modul ?? 50) }}"
                                    class="w-full pl-9 pr-3 py-2 rounded-lg border border-slate-300 bg-white text-sm font-semibold text-slate-800 focus:ring-2 focus:ring-indigo-500 focus:outline-none transition">
                                <span class="absolute left-3 top-2 text-indigo-600 text-sm">⭐</span>
                            </div>
                            <p class="text-[11px] text-slate-500 mt-1">EXP yang diterima siswa saat menuntaskan materi & kuis modul.</p>
                        </div>

                        <div>
                            <label for="kkm_quiz" class="block text-xs font-bold text-slate-700 mb-1">
                                Nilai KKM Kuis Evaluasi (0 - 100) <span class="text-indigo-600 font-normal">(Default: 70)</span>
                            </label>
                            <div class="relative">
                                <input type="number" id="kkm_quiz" name="kkm_quiz" min="0" max="100" value="{{ old('kkm_quiz', $module->kkm_kuis ?? 70) }}"
                                    class="w-full pl-9 pr-3 py-2 rounded-lg border border-slate-300 bg-white text-sm font-semibold text-slate-800 focus:ring-2 focus:ring-indigo-500 focus:outline-none transition">
                                <span class="absolute left-3 top-2 text-indigo-600 text-sm">🎯</span>
                            </div>
                            <p class="text-[11px] text-slate-500 mt-1">Standar nilai kelulusan kuis agar modul dianggap tuntas.</p>
                        </div>
                    </div>

                    <!-- Daftar Butir Soal Builder -->
                    <div class="space-y-3 pt-2 border-t border-indigo-100/60">
                        <div class="flex items-center justify-between">
                            <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
                                Daftar Soal Kuis Modul
                            </label>
                            <button type="button" onclick="tambahSoal()"
                                class="px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold shadow-sm transition flex items-center gap-1.5">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                                Tambah Soal
                            </button>
                        </div>

                        <!-- Empty state notice jika belum ada soal -->
                        <div id="soal_empty_state" role="status" class="p-4 rounded-xl border border-blue-200 bg-blue-50 text-blue-800 space-y-1.5">
                            <p class="text-xs font-bold flex items-center gap-1.5"><span aria-hidden="true">ℹ️</span> Kuis singkat bersifat opsional.</p>
                            <p class="text-[11px] text-blue-700">Modul tetap dapat disimpan tanpa kuis. Jika menambahkan soal, isi pertanyaan dan minimal 2 pilihan jawaban. Simbol dapat digunakan dalam pertanyaan.</p>
                        </div>
                        <div id="soal_validation_warning" role="alert" aria-live="assertive" class="hidden rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-xs font-semibold text-amber-800"></div>

                        <!-- Container Kartu Soal Dinamis -->
                        <div id="soal_container" class="space-y-4"></div>
                    </div>
                </div>

                <!-- Opsi Tambahan: Hubungkan Quiz Eksternal (Kompatibilitas Legacy) -->
                <details class="p-3.5 rounded-xl border border-slate-200 bg-slate-50/70 text-xs">
                    <summary class="font-semibold text-slate-700 cursor-pointer flex items-center justify-between select-none">
                        <span>🔗 Opsi Lanjutan: Kaitkan Kuis Eksternal (Opsional / Kompatibilitas)</span>
                        <span class="text-[11px] text-slate-400 font-normal">Klik untuk buka/tutup</span>
                    </summary>

                    <div class="mt-3 pt-3 border-t border-slate-200 space-y-3">
                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-1.5">
                            <label for="id_quiz" class="block text-xs font-semibold text-slate-600">
                                Pilih Kuis Eksternal
                            </label>
                            <span id="quiz_jenjang_info" class="text-[11px] font-semibold text-blue-700 bg-blue-100/70 border border-blue-200 px-2 py-0.5 rounded-full inline-flex items-center gap-1 w-fit">
                                <span>🎯</span> <span id="quiz_jenjang_text">Kuis Jenjang: -</span>
                            </span>
                        </div>

                        <p class="text-[11px] text-slate-500">
                            Kuis eksternal disaring otomatis agar memiliki jenjang yang sama dengan modul ini.
                        </p>

                        <!-- Bar Pencarian & Sortir Kuis -->
                        <div class="grid grid-cols-1 sm:grid-cols-12 gap-2 pt-1">
                            <div class="sm:col-span-7 relative">
                                <input type="text" id="search_quiz_input" placeholder="Cari nama kuis..." oninput="filterAndSortQuizzes()"
                                    class="w-full pl-8 pr-3 py-1.5 rounded-lg border border-slate-300 bg-white text-xs focus:ring-2 focus:ring-blue-500 focus:outline-none transition">
                                <svg class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                                </svg>
                            </div>
                            <div class="sm:col-span-5">
                                <select id="sort_quiz_select" onchange="filterAndSortQuizzes()"
                                    class="w-full px-2 py-1.5 rounded-lg border border-slate-300 bg-white text-xs focus:ring-2 focus:ring-blue-500 focus:outline-none transition">
                                    <option value="name_asc">Urutkan: A - Z</option>
                                    <option value="name_desc">Urutkan: Z - A</option>
                                    <option value="latest">Urutkan: Terbaru</option>
                                </select>
                            </div>
                        </div>

                        <!-- Dropdown Utama Kuis -->
                        <select id="id_quiz" name="id_quiz"
                            class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent text-xs transition font-medium">
                            <option value="" data-jenjang="" data-judul="" data-nama="">-- Tanpa Kuis Eksternal --</option>
                            @foreach ($quizzes as $quiz)
                                <option value="{{ $quiz->kode_kuis }}"
                                    data-jenjang="{{ $quiz->kode_jenjang }}"
                                    data-judul="{{ strtolower($quiz->judul_kuis) }}"
                                    data-nama="{{ $quiz->judul_kuis }}"
                                    data-draft="{{ $quiz->isDraft() ? '1' : '0' }}"
                                    data-created="{{ $quiz->created_at ? $quiz->created_at->timestamp : 0 }}"
                                    data-jenjang-nama="{{ $quiz->jenjang->nama_referensi ?? '-' }}"
                                    {{ old('id_quiz', $module->kode_kuis) == $quiz->kode_kuis ? 'selected' : '' }}>
                                    [{{ $quiz->jenjang->nama_referensi ?? 'Umum' }}] {{ $quiz->judul_kuis }}{{ $quiz->isDraft() ? ' (Draf)' : '' }}
                                </option>
                            @endforeach
                        </select>
                        <p id="quiz_empty_notice" class="hidden text-xs text-amber-700 bg-amber-50 border border-amber-200 px-3 py-1.5 rounded-lg">
                            ⚠️ Belum ada kuis untuk jenjang ini. Anda tetap bisa menyimpan modul tanpa mengaitkan kuis.
                        </p>
                    </div>
                </details>
                <!-- 4. Unggah File Materi -->
                <div id="container_file">
                    <label for="file_upload" class="block text-sm font-medium text-slate-700 mb-1">
                        Unggah PDF Baru <span class="text-red-500">*</span>
                    </label>
                    <input type="file" id="file_upload" name="file_upload" accept=".pdf,application/pdf" onchange="validatePdfUpload(this); updatePreview()"
                        data-existing-pdf="{{ $module->kode_tipe_modul === \App\Models\MasterReferensi::MODUL_PDF && strtolower((string) $module->tipe_berkas) === 'pdf' && $module->berkas_materi && !filter_var($module->berkas_materi, FILTER_VALIDATE_URL) ? '1' : '0' }}"
                        class="w-full">
                    <p class="mt-1 text-xs text-slate-500">PDF baru maksimal 10MB.</p>
                    <div id="pdf_size_warning" role="alert" aria-live="assertive" class="hidden mt-2 rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-800"></div>
                    @error('file_upload')
                        <p class="mt-1 text-xs text-rose-600 font-semibold flex items-center gap-1">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                            {{ $message }}
                        </p>
                    @enderror
                    @if($module->berkas_materi && $module->tipe_berkas != 'tautan')
                        <p class="text-xs mt-1 text-slate-500">File saat ini: <a href="{{ Storage::url($module->berkas_materi) }}" target="_blank" class="text-blue-500 underline">Lihat File</a></p>
                    @endif
                </div>
                <!-- 5. Input Link Eksternal -->
                <div id="container_link" class="hidden">
                    <label for="file_link" class="block text-sm font-medium text-slate-700 mb-1">
                        Tautan Video <span class="text-red-500">*</span>
                    </label>
                    <input type="url" id="file_link" name="file_link" value="{{ old('file_link', $module->tipe_berkas == 'tautan' ? $module->berkas_materi : '') }}"
                        placeholder="https://www.youtube.com/watch?v=..."
                        oninput="previewYoutubeEdit(this.value); updatePreview()"
                        class="w-full px-4 py-2.5 rounded-lg border @error('file_link') border-rose-500 ring-1 ring-rose-500 @else border-slate-300 @enderror focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent text-sm transition">
                    <p class="mt-1 text-xs text-slate-500">Masukkan tautan video YouTube, seperti youtube.com/watch atau youtu.be.</p>
                    @error('file_link')
                        <p class="mt-1 text-xs text-rose-600 font-semibold flex items-center gap-1">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                            {{ $message }}
                        </p>
                    @enderror
                    <p class="text-xs text-slate-400 mt-1">Masukkan tautan video YouTube.</p>

                    <!-- Pratinjau Video Player Langsung di Halaman Edit -->
                    <div id="edit_yt_container" class="mt-3 aspect-video w-full max-w-lg rounded-xl overflow-hidden bg-black shadow hidden border border-slate-300">
                        <iframe id="edit_yt_iframe" src="" class="w-full h-full" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
                    </div>
                </div>
                <!-- 6. Upload Cover Modul / Thumbnail -->
                <div>
                    <label for="foto_modul" class="block text-sm font-medium text-slate-700 mb-1">
                        Gambar Sampul / Thumbnail Modul (Biarkan kosong jika tidak ingin mengubah)
                    </label>
                    <input type="file" id="foto_modul" name="foto_modul" accept="image/*" onchange="previewCover(this)" class="w-full">
                    @if($module->foto_modul && Storage::disk('public')->exists($module->foto_modul))
                        <div class="mt-2">
                            <img src="{{ Storage::url($module->foto_modul) }}" class="w-32 h-32 object-cover rounded-lg border shadow-sm">
                            <span class="text-xs text-slate-500 font-medium block mt-1">Sampul foto khusus</span>
                        </div>
                    @elseif($module->youtube_id)
                        <div class="mt-2 flex items-center gap-3">
                            <img src="https://img.youtube.com/vi/{{ $module->youtube_id }}/hqdefault.jpg" class="w-36 h-24 object-cover rounded-lg border shadow-sm">
                            <span class="text-xs text-slate-500 font-medium">Sampul otomatis dari video YouTube</span>
                        </div>
                    @endif
                </div>
                <!-- Tombol Aksi / Simpan -->
                <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-3 pt-4 border-t border-slate-200">
                    <a href="{{ route('admin.modul') }}" 
                        class="px-5 py-2.5 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-100 text-sm font-medium transition text-center">
                        Batal
                    </a>
                    <button type="button" onclick="submitModul('draft')"
                        class="px-5 py-2.5 rounded-lg border border-amber-300 bg-amber-50 hover:bg-amber-100 text-amber-800 text-sm font-semibold transition flex items-center justify-center gap-1.5 shadow-sm">
                        <span>📝</span>
                        <span>Simpan Draf</span>
                    </button>
                    <button type="button" onclick="submitModul('publish')"
                        class="px-6 py-2.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold shadow-sm transition flex items-center justify-center gap-1.5">
                        <span>🚀</span>
                        <span>Perbarui & Terbitkan Modul</span>
                    </button>
                </div>
            </form>
        </div>
        <aside class="lg:col-span-5 sticky top-6 space-y-6">
            <div class="bg-white rounded-xl shadow-md border border-slate-200 overflow-hidden">
                <div class="bg-slate-900 text-white px-4 py-3 flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wider flex items-center gap-1.5">
                        <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                        Live Preview Kartu Modul
                    </span>
                    <span id="preview_badge_tipe" class="text-[10px] bg-blue-600 px-2 py-0.5 rounded font-medium">Modul</span>
                </div>
                <div class="p-5 space-y-4">
                    <div class="relative w-full h-44 bg-slate-100 rounded-lg overflow-hidden border border-slate-200 flex items-center justify-center">
                        @if($module->foto_modul && Storage::disk('public')->exists($module->foto_modul))
                            <img id="preview_cover_img" src="{{ Storage::url($module->foto_modul) }}" data-custom-cover="1" alt="Cover Preview" class="w-full h-full object-cover">
                            <div id="preview_cover_placeholder" class="hidden text-center p-4">
                        @elseif($module->youtube_id)
                            <img id="preview_cover_img" src="https://img.youtube.com/vi/{{ $module->youtube_id }}/hqdefault.jpg" data-custom-cover="0" alt="Cover Preview" class="w-full h-full object-cover">
                            <div id="preview_cover_placeholder" class="hidden text-center p-4">
                        @else
                            <img id="preview_cover_img" src="#" data-custom-cover="0" alt="Cover Preview" class="w-full h-full object-cover hidden">
                            <div id="preview_cover_placeholder" class="text-center p-4">
                        @endif
                                <svg class="mx-auto h-10 w-10 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                                <span class="text-xs text-slate-400 mt-1 block">Belum ada thumbnail</span>
                            </div>
                    </div>
                    <div class="space-y-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <span id="preview_jenjang_badge" class="text-[11px] font-semibold text-blue-700 bg-blue-50 px-2.5 py-0.5 rounded-full border border-blue-100">Jenjang</span>
                            <span id="preview_mapel_badge" class="hidden text-[11px] font-semibold text-indigo-700 bg-indigo-50 px-2.5 py-0.5 rounded-full border border-indigo-100">Mapel</span>
                            <span class="text-xs text-slate-400">• Tersedia</span>
                        </div>
                        <h3 id="preview_judul" class="text-base font-bold text-slate-900 leading-snug line-clamp-2"></h3>
                    </div>
                    <div class="pt-3 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500">
                        <span id="preview_file_status" class="flex items-center gap-1.5 text-slate-400">
                            @if($module->berkas_materi)
                                {{ $module->tipe_berkas === 'tautan' ? 'Tautan video tersimpan' : 'PDF tersimpan' }}
                            @else
                                Belum ada berkas/link
                            @endif
                        </span>
                        <span class="font-medium text-blue-600">Preview Aktif</span>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-xl shadow-md border border-slate-200 overflow-hidden">
                <div class="bg-slate-900 text-white px-4 py-3 flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wider">Live Preview Materi</span>
                </div>
                <div id="inline_preview_container" class="p-4 bg-slate-50 min-h-[300px] flex items-center justify-center">
                    <div id="inline_preview_placeholder" class="text-center p-6 text-slate-400 @if($module->kode_tipe_modul === \App\Models\MasterReferensi::MODUL_PDF && $module->berkas_materi && $module->tipe_berkas !== 'tautan') hidden @endif">
                        <svg class="mx-auto h-12 w-12 text-slate-300 mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a2 2 0 01.707.293l5.414 5.414a2 2 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                        <p class="text-xs font-medium text-slate-500">Pratinjau PDF atau video akan tampil di sini.</p>
                    </div>
                    @if($module->kode_tipe_modul === \App\Models\MasterReferensi::MODUL_PDF && $module->berkas_materi && $module->tipe_berkas !== 'tautan')
                        <iframe id="inline_pdf_iframe" src="{{ Storage::url($module->berkas_materi) }}" class="w-full h-[450px] rounded-lg border border-slate-200 bg-white" frameborder="0"></iframe>
                    @else
                        <iframe id="inline_pdf_iframe" src="" class="w-full h-[450px] rounded-lg border border-slate-200 hidden bg-white" frameborder="0"></iframe>
                    @endif
                    <div id="inline_video_container" class="w-full aspect-video rounded-xl overflow-hidden bg-black shadow hidden border border-slate-300">
                        <iframe id="inline_youtube_iframe" src="" class="w-full h-full" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
                    </div>
                </div>
            </div>
        </aside>
        </div>
    </main>
    <script>
        function extractYoutubeId(url) {
            if (!url) return null;
            url = url.trim();
            const iframeMatch = url.match(/src=["']([^"']+)["']/);
            if (iframeMatch) url = iframeMatch[1];
            const regExp = /(?:youtube(?:-nocookie)?\.com\/(?:[^\/]+\/.+\/|(?:v|e(?:mbed)?|live|shorts)\/|.*[?&]v=)|youtu\.be\/)([^"&?\/\s]{11})/i;
            const match = url.match(regExp);
            if (match && match[1]) return match[1];
            if (/^[a-zA-Z0-9_-]{11}$/.test(url)) return url;
            return null;
        }

        function previewYoutubeEdit(url) {
            const container = document.getElementById('edit_yt_container');
            const iframe = document.getElementById('edit_yt_iframe');
            const previewContainer = document.getElementById('inline_video_container');
            const previewIframe = document.getElementById('inline_youtube_iframe');
            const previewPdf = document.getElementById('inline_pdf_iframe');
            const placeholder = document.getElementById('inline_preview_placeholder');
            const cover = document.getElementById('preview_cover_img');
            const ytId = extractYoutubeId(url);
            if (ytId) {
                iframe.src = `https://www.youtube.com/embed/${ytId}?rel=0&enablejsapi=1`;
                container.classList.remove('hidden');
                previewIframe.src = `https://www.youtube.com/embed/${ytId}?rel=0&enablejsapi=1`;
                previewContainer.classList.remove('hidden');
                previewPdf.classList.add('hidden');
                placeholder.classList.add('hidden');
                if (cover.dataset.customCover !== '1' && !document.getElementById('foto_modul').files.length) {
                    cover.src = `https://img.youtube.com/vi/${ytId}/hqdefault.jpg`;
                    cover.classList.remove('hidden');
                    document.getElementById('preview_cover_placeholder').classList.add('hidden');
                }
            } else {
                iframe.src = "";
                container.classList.add('hidden');
                previewIframe.src = "";
                previewContainer.classList.add('hidden');
                previewPdf.classList.add('hidden');
                placeholder.classList.remove('hidden');
            }
        }

        function updatePreview() {
            const judul = document.getElementById('judul_modul').value.trim();
            const tipeSelect = document.getElementById('id_tipemodul');
            const jenjangSelect = document.getElementById('id_jenjang');
            const mapelSelect = document.getElementById('id_mapel');
            const selectedTipe = tipeSelect.options[tipeSelect.selectedIndex];
            const selectedJenjang = jenjangSelect.options[jenjangSelect.selectedIndex];
            const selectedMapel = mapelSelect.options[mapelSelect.selectedIndex];
            const fileInput = document.getElementById('file_upload');
            const fileStatus = document.getElementById('preview_file_status');
            const pdfPreview = document.getElementById('inline_pdf_iframe');
            const placeholder = document.getElementById('inline_preview_placeholder');
            const videoPreview = document.getElementById('inline_video_container');
            const videoUrl = document.getElementById('file_link').value;
            const isPdfUploadValid = validatePdfUpload(fileInput);

            document.getElementById('preview_judul').textContent = judul || 'Judul modul akan muncul di sini...';
            document.getElementById('preview_badge_tipe').textContent = selectedTipe ? selectedTipe.text : 'Modul';
            document.getElementById('preview_jenjang_badge').textContent = selectedJenjang ? selectedJenjang.text : 'Jenjang';

            const mapelLabel = selectedMapel ? (selectedMapel.getAttribute('data-label') || selectedMapel.text) : '';
            const mapelBadge = document.getElementById('preview_mapel_badge');
            mapelBadge.textContent = mapelLabel;
            mapelBadge.classList.toggle('hidden', !mapelSelect.value || !mapelLabel);

            const tipeName = selectedTipe ? (selectedTipe.getAttribute('data-name') || selectedTipe.text || '').toLowerCase() : '';
            if (tipeSelect.value === 'MDL-VIDEO' || tipeName.includes('video') || tipeName.includes('link')) {
                fileStatus.textContent = videoUrl ? 'Tautan video tersedia' : 'Belum ada tautan video';
                previewYoutubeEdit(videoUrl);
            } else {
                const file = fileInput.files && fileInput.files[0];
                if (file) {
                    if (isPdfUploadValid) {
                        fileStatus.textContent = `PDF baru: ${file.name}`;
                        if (fileInput.dataset.previewName !== file.name) {
                            if (fileInput.dataset.previewUrl) URL.revokeObjectURL(fileInput.dataset.previewUrl);
                            fileInput.dataset.previewUrl = URL.createObjectURL(file);
                            fileInput.dataset.previewName = file.name;
                        }
                        pdfPreview.src = fileInput.dataset.previewUrl;
                        pdfPreview.classList.remove('hidden');
                        placeholder.classList.add('hidden');
                    } else {
                        fileStatus.textContent = 'Ukuran PDF melebihi 10MB';
                        pdfPreview.src = '';
                        pdfPreview.classList.add('hidden');
                        placeholder.classList.remove('hidden');
                    }
                } else if (fileInput.dataset.existingPdf === '1') {
                    fileStatus.textContent = 'PDF tersimpan';
                    pdfPreview.classList.remove('hidden');
                    placeholder.classList.add('hidden');
                } else {
                    fileStatus.textContent = 'Belum ada PDF';
                    pdfPreview.src = '';
                    pdfPreview.classList.add('hidden');
                    placeholder.classList.remove('hidden');
                }
                videoPreview.classList.add('hidden');
                document.getElementById('inline_youtube_iframe').src = '';
            }
        }

        function previewCover(input) {
            const cover = document.getElementById('preview_cover_img');
            const placeholder = document.getElementById('preview_cover_placeholder');
            if (!input.files || !input.files[0]) return;

            const reader = new FileReader();
            reader.onload = function(event) {
                cover.src = event.target.result;
                cover.dataset.customCover = '1';
                cover.classList.remove('hidden');
                placeholder.classList.add('hidden');
            };
            reader.readAsDataURL(input.files[0]);
        }

        function validatePdfUpload(input) {
            const warning = document.getElementById('pdf_size_warning');
            const file = input.files && input.files[0];
            const maxSize = 10 * 1024 * 1024;
            if (file && file.size > maxSize) {
                warning.textContent = `Ukuran PDF "${file.name}" melebihi batas 10MB. Pilih berkas yang lebih kecil.`;
                warning.classList.remove('hidden');
                return false;
            }

            warning.textContent = '';
            warning.classList.add('hidden');
            return true;
        }

        function toggleInputType() {
            const tipeSelect = document.getElementById('id_tipemodul');
            const selectedTipe = tipeSelect.options[tipeSelect.selectedIndex];
            const tipeName = selectedTipe ? (selectedTipe.getAttribute('data-name') || selectedTipe.text || '').toLowerCase() : '';
            const tipe = tipeSelect.value;
            const containerLink = document.getElementById('container_link');
            const containerFile = document.getElementById('container_file');
            const fileUpload = document.getElementById('file_upload');
            const fileLink = document.getElementById('file_link');
            if (tipe === 'MDL-VIDEO' || tipeName.includes('video') || tipeName.includes('link')) { 
                containerLink.classList.remove('hidden');
                if (containerFile) containerFile.classList.add('hidden');
                fileLink.required = true;
                fileLink.disabled = false;
                fileUpload.required = false;
                fileUpload.disabled = true;
                const linkVal = document.getElementById('file_link').value;
                if (linkVal) previewYoutubeEdit(linkVal);
            } else {
                containerLink.classList.add('hidden');
                if (containerFile) containerFile.classList.remove('hidden');
                fileLink.required = false;
                fileLink.disabled = true;
                fileUpload.required = fileUpload.dataset.existingPdf !== '1';
                fileUpload.disabled = false;
                const container = document.getElementById('edit_yt_container');
                const iframe = document.getElementById('edit_yt_iframe');
                if (container) container.classList.add('hidden');
                if (iframe) iframe.src = "";
            }
        }

        // ---- SINKRONISASI JENJANG & SORTIR KUIS ----
        let allQuizOptions = [];

        function initQuizOptions() {
            const quizSelect = document.getElementById('id_quiz');
            if (!quizSelect) return;
            const options = Array.from(quizSelect.options);
            allQuizOptions = options.map(opt => ({
                value: opt.value,
                text: opt.text,
                jenjang: opt.getAttribute('data-jenjang') || '',
                judul: opt.getAttribute('data-judul') || '',
                nama: opt.getAttribute('data-nama') || opt.text,
                draft: opt.getAttribute('data-draft') || '0',
                created: parseInt(opt.getAttribute('data-created') || '0', 10),
                selected: opt.selected
            }));
        }

        function applyJenjangMapelFilter(jenjangSelect, mapelSelect) {
            if (!jenjangSelect || !mapelSelect) return;
            const jenjangCode = (jenjangSelect.value || '').trim().toUpperCase();
            const currentVal = mapelSelect.value;
            let currentValid = false;
            const smaOnlyCodes = ['FIS', 'KIM', 'BIO'];
            const ipaIpsCodes = ['IPA', 'IPS'];

            Array.from(mapelSelect.options).forEach(opt => {
                if (!opt.value) {
                    opt.hidden = false;
                    return;
                }
                const mapelCode = opt.value.trim().toUpperCase();
                const mapelJenjang = (opt.getAttribute('data-jenjang') || '').trim().toUpperCase();
                const mapelName = (opt.getAttribute('data-name') || opt.text || '').toLowerCase();
                let visible = true;

                const isSmaOnly = mapelJenjang === 'JNJ-SMA' || smaOnlyCodes.includes(mapelCode) ||
                    mapelName.includes('fisika') || mapelName.includes('kimia') || mapelName.includes('biologi');
                const isIpaIpsUmum = ipaIpsCodes.includes(mapelCode) ||
                    mapelName.includes('ilmu pengetahuan alam') || mapelName.includes('ilmu pengetahuan sosial');

                if (jenjangCode === 'JNJ-SD' || jenjangCode === 'JNJ-SMP') {
                    if (isSmaOnly) visible = false;
                } else if (jenjangCode === 'JNJ-SMA') {
                    if (isIpaIpsUmum) visible = false;
                }

                opt.hidden = !visible;
                opt.disabled = !visible;

                if (opt.value === currentVal && visible) {
                    currentValid = true;
                }
            });

            if (!currentValid && currentVal) {
                mapelSelect.value = '';
            }
        }

        // Filter Tingkat Kelas berdasarkan Jenjang
        function applyJenjangTingkatKelasFilter(jenjangSelect, tingkatSelect) {
            if (!jenjangSelect || !tingkatSelect) return;
            const jenjangCode = (jenjangSelect.value || '').trim().toUpperCase();
            const currentVal = tingkatSelect.value;
            let currentValid = false;

            Array.from(tingkatSelect.options).forEach(opt => {
                if (!opt.value) {
                    opt.hidden = false;
                    return;
                }
                const optJenjang = (opt.getAttribute('data-jenjang') || '').trim().toUpperCase();
                const visible = (!jenjangCode) || (optJenjang === jenjangCode);
                opt.hidden = !visible;
                opt.disabled = !visible;
                if (opt.value === currentVal && visible) {
                    currentValid = true;
                }
            });

            if (!currentValid && currentVal) {
                tingkatSelect.value = '';
            }
        }

        function filterAndSortQuizzes() {
            const jenjangSelect = document.getElementById('id_jenjang');
            const tingkatSelect = document.getElementById('id_tingkat_kelas');
            const mapelSelect = document.getElementById('id_mapel');
            applyJenjangTingkatKelasFilter(jenjangSelect, tingkatSelect);
            applyJenjangMapelFilter(jenjangSelect, mapelSelect);

            const quizSelect = document.getElementById('id_quiz');
            const searchInput = document.getElementById('search_quiz_input');
            const sortSelect = document.getElementById('sort_quiz_select');
            const infoText = document.getElementById('quiz_jenjang_text');
            const emptyNotice = document.getElementById('quiz_empty_notice');

            if (!jenjangSelect || !quizSelect) return;

            const selectedJenjangId = jenjangSelect.value;
            const selectedJenjangName = jenjangSelect.options[jenjangSelect.selectedIndex]?.getAttribute('data-name') || jenjangSelect.options[jenjangSelect.selectedIndex]?.text || '';
            if (infoText) {
                infoText.textContent = `Kuis Jenjang: ${selectedJenjangName}`;
            }

            const keyword = searchInput ? searchInput.value.toLowerCase().trim() : '';
            const sortBy = sortSelect ? sortSelect.value : 'name_asc';

            const currentVal = quizSelect.value;

            // Filter options: hanya jenjang yang cocok
            let filtered = allQuizOptions.filter(opt => {
                if (!opt.value) return true; // Option '-- Tanpa Kuis Terikat --'
                if (opt.jenjang && opt.jenjang !== selectedJenjangId) return false;
                if (keyword && !opt.judul.includes(keyword)) return false;
                return true;
            });

            const emptyOpt = filtered.find(opt => !opt.value);
            let quizOpts = filtered.filter(opt => opt.value);

            if (sortBy === 'name_asc') {
                quizOpts.sort((a, b) => a.nama.localeCompare(b.nama));
            } else if (sortBy === 'name_desc') {
                quizOpts.sort((a, b) => b.nama.localeCompare(a.nama));
            } else if (sortBy === 'latest') {
                quizOpts.sort((a, b) => b.created - a.created);
            }

            const finalOptions = emptyOpt ? [emptyOpt, ...quizOpts] : quizOpts;

            quizSelect.innerHTML = '';
            let hasSelected = false;

            finalOptions.forEach(opt => {
                const optionEl = document.createElement('option');
                optionEl.value = opt.value;
                optionEl.textContent = opt.text;
                optionEl.setAttribute('data-jenjang', opt.jenjang);
                optionEl.setAttribute('data-judul', opt.judul);
                optionEl.setAttribute('data-nama', opt.nama);
                optionEl.setAttribute('data-draft', opt.draft);
                optionEl.setAttribute('data-created', opt.created);

                if (opt.value && opt.value === currentVal) {
                    optionEl.selected = true;
                    hasSelected = true;
                }
                quizSelect.appendChild(optionEl);
            });

            if (!hasSelected && currentVal !== '') {
                quizSelect.value = '';
            }

            if (emptyNotice) {
                emptyNotice.classList.toggle('hidden', quizOpts.length > 0);
            }
        }

        @php
        $existingSoal = old('soal') ?? $module->soalModul->map(function ($s) {
            $kunciIdx = 0;
            $pilihanArray = [];
            foreach ($s->pilihan as $idx => $p) {
                $pilihanArray[] = ['teks' => $p->teks_pilihan];
                if ($p->status_benar) {
                    $kunciIdx = $idx;
                }
            }
            return [
                'pertanyaan' => $s->teks_pertanyaan,
                'kunci' => $kunciIdx,
                'pilihan' => $pilihanArray,
            ];
        })->toArray();
        @endphp

        // ---- QUESTION BUILDER (KUIS EVALUASI IN-MODUL) ----
        let soalCounter = 0;
        const initialSoalData = @json($existingSoal);

        function tambahSoal(data = null) {
            const container = document.getElementById('soal_container');
            const emptyState = document.getElementById('soal_empty_state');
            if (emptyState) emptyState.classList.add('hidden');

            const idx = soalCounter++;
            const pertanyaan = data?.pertanyaan || '';
            const kunci = parseInt(data?.kunci ?? 0, 10);
            const pilihanList = data?.pilihan || ['', '', '', ''];

            const letters = ['A', 'B', 'C', 'D'];
            let pilihanHtml = '';

            letters.forEach((letter, pIdx) => {
                const teksPilihan = typeof pilihanList[pIdx] === 'object' && pilihanList[pIdx] !== null 
                    ? (pilihanList[pIdx].teks || '') 
                    : (pilihanList[pIdx] || '');
                const isChecked = pIdx === kunci ? 'checked' : '';

                pilihanHtml += `
                    <div class="pilihan-item flex items-center gap-2 p-2.5 rounded-lg border border-slate-200 bg-white hover:border-indigo-300 transition">
                        <label class="flex items-center gap-2 cursor-pointer shrink-0" title="Tandai sebagai kunci jawaban yang benar">
                            <input type="radio" name="soal[${idx}][kunci]" value="${pIdx}" ${isChecked} required
                                class="w-4 h-4 text-emerald-600 focus:ring-emerald-500 border-slate-300 transition">
                            <span class="w-6 h-6 rounded bg-slate-100 text-slate-700 font-bold text-xs flex items-center justify-center border border-slate-200">${letter}</span>
                        </label>
                        <input type="text" name="soal[${idx}][pilihan][${pIdx}][teks]" value="${escapeHtml(teksPilihan)}"
                            placeholder="Jawaban opsi ${letter}..."
                            class="w-full px-2 py-1 text-xs border border-transparent hover:border-slate-300 focus:border-indigo-500 rounded bg-transparent focus:bg-white focus:outline-none transition">
                    </div>
                `;
            });

            const card = document.createElement('div');
            card.className = 'soal-card p-4 rounded-xl border border-indigo-200/80 bg-white shadow-sm space-y-3 transition';
            card.id = `soal_card_${idx}`;
            card.innerHTML = `
                <div class="flex items-center justify-between border-b border-slate-100 pb-2.5">
                    <div class="flex items-center gap-2">
                        <span class="w-6 h-6 rounded-full bg-indigo-600 text-white font-bold text-xs flex items-center justify-center soal-badge-number">1</span>
                        <span class="text-xs font-bold text-slate-800 soal-title">Pertanyaan Kuis</span>
                    </div>
                    <button type="button" onclick="hapusSoal(this)" class="px-2 py-1 text-xs font-semibold text-rose-600 hover:text-rose-700 hover:bg-rose-50 rounded-lg transition flex items-center gap-1">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                        Hapus Soal
                    </button>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">
                        Teks Pertanyaan <span class="text-rose-500">*</span>
                    </label>
                    <textarea name="soal[${idx}][pertanyaan]" rows="2" required placeholder="Tuliskan soal pertanyaan di sini..."
                        class="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white text-xs focus:ring-2 focus:ring-indigo-500 focus:outline-none transition">${escapeHtml(pertanyaan)}</textarea>
                </div>

                <div>
                    <div class="flex items-center justify-between mb-1.5 gap-2">
                        <label class="block text-xs font-semibold text-slate-700">Pilihan Jawaban <span class="text-rose-600">(minimal 2)</span></label>
                        <span class="text-[11px] text-emerald-700 font-medium bg-emerald-50 px-2 py-0.5 rounded border border-emerald-200">
                            Pilih radio hijau untuk menentukan kunci jawaban yang benar
                        </span>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                        ${pilihanHtml}
                    </div>
                    <p class="pilihan-count mt-2 text-[11px] font-medium text-slate-500" aria-live="polite"></p>
                    <p class="soal-card-warning hidden mt-2 rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-[11px] font-semibold text-amber-800" role="alert"></p>
                </div>
            `;

            container.appendChild(card);
            card.querySelectorAll('input[type="text"][name*="[pilihan]"]').forEach(input => {
                input.addEventListener('input', () => {
                    updatePilihanCount(card);
                    clearQuestionWarning(card);
                });
            });
            card.querySelector('textarea[name^="soal["]').addEventListener('input', () => clearQuestionWarning(card));
            updatePilihanCount(card);
            renumberSoal();
        }

        function updatePilihanCount(card) {
            const pilihanInputs = card.querySelectorAll('input[type="text"][name*="[pilihan]"]');
            const filledCount = Array.from(pilihanInputs).filter(input => input.value.trim() !== '').length;
            const countLabel = card.querySelector('.pilihan-count');
            const ready = filledCount >= 2;

            countLabel.textContent = `${filledCount} pilihan terisi${ready ? ' — jumlah minimum terpenuhi.' : '.'}`;
            countLabel.classList.toggle('text-emerald-700', ready);
            countLabel.classList.toggle('text-slate-500', !ready);
        }

        function hapusSoal(btn) {
            const card = btn.closest('.soal-card');
            if (card) {
                card.remove();
                renumberSoal();
            }
        }

        function renumberSoal() {
            const container = document.getElementById('soal_container');
            const emptyState = document.getElementById('soal_empty_state');
            const badgeCount = document.getElementById('soal_badge_count');
            const cards = container.querySelectorAll('.soal-card');

            cards.forEach((card, i) => {
                const num = i + 1;
                const badge = card.querySelector('.soal-badge-number');
                const title = card.querySelector('.soal-title');
                if (badge) badge.textContent = num;
                if (title) title.textContent = `Pertanyaan #${num}`;
            });

            if (badgeCount) {
                badgeCount.textContent = `${cards.length} Soal`;
            }

            if (emptyState) {
                emptyState.classList.toggle('hidden', cards.length > 0);
            }
        }

        function escapeHtml(str) {
            if (!str) return '';
            return String(str)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        function showSoalWarning(message, focusTarget = null) {
            const warning = document.getElementById('soal_validation_warning');
            warning.textContent = message;
            warning.classList.remove('hidden');
            warning.scrollIntoView({ behavior: 'smooth', block: 'center' });
            if (focusTarget) focusTarget.focus();
        }

        function clearSoalWarning() {
            const warning = document.getElementById('soal_validation_warning');
            warning.textContent = '';
            warning.classList.add('hidden');
        }

        function clearQuestionWarning(card) {
            const warning = card.querySelector('.soal-card-warning');
            warning.textContent = '';
            warning.classList.add('hidden');
        }

        function showQuestionWarning(card, message, focusTarget = null) {
            const warning = card.querySelector('.soal-card-warning');
            warning.textContent = message;
            warning.classList.remove('hidden');
            if (focusTarget) focusTarget.focus();
        }

        // ---- SUBMIT DRAF VS PUBLIKASI ----
        function submitModul(actionType) {
            const inputAction = document.getElementById('input-action-type');
            const form = document.getElementById('formModulEdit');
            inputAction.value = actionType;
            clearSoalWarning();

            const cards = document.querySelectorAll('#soal_container .soal-card');
            cards.forEach(clearQuestionWarning);
            let firstInvalidField = null;
            for (let i = 0; i < cards.length; i++) {
                const card = cards[i];
                const noSoal = i + 1;
                const textarea = card.querySelector('textarea[name^="soal["]');
                const pertanyaan = textarea ? textarea.value.trim() : '';
                const errors = [];
                if (!pertanyaan) {
                    errors.push('teks pertanyaan wajib diisi.');
                    firstInvalidField = firstInvalidField || textarea;
                }

                const pilihanInputs = card.querySelectorAll('input[type="text"][name*="[pilihan]"]');
                const filledPilihan = Array.from(pilihanInputs).filter(p => p.value.trim() !== '');
                if (filledPilihan.length < 2) {
                    errors.push('isi minimal 2 pilihan jawaban sebelum menyimpan modul.');
                    firstInvalidField = firstInvalidField || pilihanInputs[0];
                }
                if (errors.length) {
                    showQuestionWarning(card, `Soal Modul #${noSoal}: ${errors.join(' ')}`);
                }
            }

            if (firstInvalidField) {
                firstInvalidField.closest('.soal-card').scrollIntoView({ behavior: 'smooth', block: 'center' });
                firstInvalidField.focus();
                return;
            }

            const fileUpload = document.getElementById('file_upload');
            if (!fileUpload.disabled && !validatePdfUpload(fileUpload)) {
                document.getElementById('pdf_size_warning').scrollIntoView({ behavior: 'smooth', block: 'center' });
                fileUpload.focus();
                return;
            }

            if (actionType === 'draft') {
                const judul = document.getElementById('judul_modul');
                if (!judul.value.trim()) {
                    showSoalWarning('Judul modul wajib diisi sebelum menyimpan draf.', judul);
                    return;
                }
                const requiredInputs = form.querySelectorAll('[required]');
                requiredInputs.forEach(el => {
                    if (el.id !== 'judul_modul' && el.id !== 'id_jenjang') {
                        el.removeAttribute('required');
                    }
                });
                form.submit();
            } else {
                if (form.reportValidity()) {
                    form.submit();
                }
            }
        }

        document.addEventListener('DOMContentLoaded', function() {
            toggleInputType();
            updatePreview();
            initQuizOptions();
            filterAndSortQuizzes();
            document.getElementById('soal_container').addEventListener('input', clearSoalWarning);

            if (Array.isArray(initialSoalData) && initialSoalData.length > 0) {
                initialSoalData.forEach(s => tambahSoal(s));
            }
        });
    </script>
</body>
</html>
