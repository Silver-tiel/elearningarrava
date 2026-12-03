<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Form Tambah Modul Pembelajaran dengan Live Preview">
    <title>Tambah Modul Pembelajaran</title>
    <!-- Menggunakan CDN Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
</head>

<body class="bg-slate-50 text-slate-800 min-h-screen flex flex-col justify-between">

    <!-- Header / Bagian Atas -->
    <header class="py-6 px-4 bg-blue-600 border-b border-blue-700 shadow-sm">
        <div class="max-w-7xl mx-auto flex flex-col sm:flex-row justify-between items-center gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-white">Menambahkan Modul Baru</h1>
                <p class="text-xs sm:text-sm text-blue-100 mt-0.5">
                    Formulir admin dengan fitur live preview untuk pengelolaan e-learning.
                </p>
            </div>
            <a href="{{ route('admin.modul') }}" 
                class="px-4 py-2 rounded-lg border border-white bg-white text-blue-700 hover:bg-blue-50 text-sm font-semibold transition flex items-center gap-2 shadow-sm">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path></svg>
                Kembali ke Daftar
            </a>
        </div>
    </header>

    <!-- Konten Utama: 2 Kolom (Kiri: Form, Kanan: Live Preview) -->
    <main class="flex-grow max-w-7xl w-full mx-auto px-4 sm:px-6 py-8">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
            
            <!-- KOLOM KIRI: FORMULIR (Span 7) -->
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

                <form id="formModul" action="{{ route('admin.modul.store') }}" method="POST" enctype="multipart/form-data" class="space-y-6">
                    @csrf
                    <input type="hidden" name="action_type" id="input-action-type" value="publish">

                    <!-- 1. Judul Modul -->
                    <div>
                        <label for="judul_modul" class="block text-sm font-medium text-slate-700 mb-1">
                            Judul Modul Pembelajaran <span class="text-red-500">*</span>
                        </label>
                        <input type="text" id="judul_modul" name="judul_modul" value="{{ old('judul_modul') }}" required pattern="[\p{L}\p{N} .-]+" title="Gunakan hanya huruf, angka, spasi, titik, dan tanda hubung." oninput="updatePreview()"
                            class="w-full px-4 py-2.5 rounded-lg border @error('judul_modul') border-rose-500 ring-1 ring-rose-500 @else border-slate-300 @enderror focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent text-sm transition"
                            placeholder="Masukkan judul modul...">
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
                                <option value="{{ $tipe->kode_referensi }}" data-name="{{ $tipe->nama_referensi }}" {{ old('id_tipemodul', strtolower($tipe->nama_referensi) === 'pdf' ? $tipe->kode_referensi : '') == $tipe->kode_referensi ? 'selected' : '' }}>{{ $tipe->nama_referensi }}</option>
                            @endforeach
                        </select>
                    </div>

                    <!-- 3. Pilihan Jenjang Pendidikan -->
                    <div>
                        <label for="id_jenjang" class="block text-sm font-medium text-slate-700 mb-1">
                            Jenjang <span class="text-red-500">*</span>
                        </label>
                        <select id="id_jenjang" name="id_jenjang" onchange="updatePreview(); filterAndSortQuizzes();" required
                            class="w-full px-4 py-2.5 rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent text-sm transition">
                            @foreach ($jenjang as $j)
                                <option value="{{ $j->kode_referensi }}" data-name="{{ $j->nama_referensi }}" {{ old('id_jenjang') == $j->kode_referensi ? 'selected' : '' }}>{{ $j->nama_referensi }}</option>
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
                            <option value="" disabled {{ old('id_tingkat_kelas') ? '' : 'selected' }}>-- Pilih Tingkat Kelas --</option>
                            @if(isset($tingkatKelasList))
                                @foreach ($tingkatKelasList as $tk)
                                    <option value="{{ $tk->kode_tingkat_kelas }}" data-jenjang="{{ $tk->kode_jenjang }}" {{ old('id_tingkat_kelas') == $tk->kode_tingkat_kelas ? 'selected' : '' }}>
                                        {{ $tk->nama_tingkat_kelas }}
                                    </option>
                                @endforeach
                            @endif
                        </select>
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
                                    <option value="{{ $m->kode_mapel }}" data-label="{{ $m->nama_mapel }}" data-jenjang="{{ $m->kode_jenjang ?? '' }}" data-name="{{ $m->nama_mapel }}" {{ old('id_mapel') == $m->kode_mapel ? 'selected' : '' }}>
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
                                <option value="">-- Otomatis Akun Saat Ini --</option>
                                @foreach ($guruUsers as $gUser)
                                    <option value="{{ $gUser->id_pengguna }}" {{ old('id_pembuat') == $gUser->id_pengguna ? 'selected' : '' }}>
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
                                    <input type="number" id="poin_modul" name="poin_modul" min="0" max="1000" value="{{ old('poin_modul', 50) }}"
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
                                    <input type="number" id="kkm_quiz" name="kkm_quiz" min="0" max="100" value="{{ old('kkm_quiz', 70) }}"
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
                                        {{ old('id_quiz') == $quiz->kode_kuis ? 'selected' : '' }}>
                                        [{{ $quiz->jenjang->nama_referensi ?? 'Umum' }}] {{ $quiz->judul_kuis }}{{ $quiz->isDraft() ? ' (Draf)' : '' }}
                                    </option>
                                @endforeach
                            </select>
                            <p id="quiz_empty_notice" class="hidden text-xs text-amber-700 bg-amber-50 border border-amber-200 px-3 py-1.5 rounded-lg">
                                ⚠️ Belum ada kuis untuk jenjang ini. Anda tetap bisa menyimpan modul tanpa mengaitkan kuis.
                            </p>
                        </div>
                    </details>

                    <!-- 4. Unggah File Materi PDF -->
                    <div id="container_file">
                        <label for="file_upload" class="block text-sm font-medium text-slate-700 mb-1">
                            Unggah Berkas Materi PDF <span class="text-red-500">*</span>
                        </label>
                        <div class="mt-1 flex justify-center px-6 pt-5 pb-6 border-2 border-slate-300 border-dashed rounded-lg hover:border-blue-400 transition bg-slate-50">
                            <div class="space-y-1 text-center">
                                <svg class="mx-auto h-10 w-10 text-slate-400" stroke="currentColor" fill="none" viewBox="0 0 48 48" aria-hidden="true">
                                    <path d="M28 8H12a4 4 0 00-4 4v20m32-12v8m0 0v8a4 4 0 01-4 4H12a4 4 0 01-4-4v-4m32-4l-3.172-3.172a4 4 0 00-5.656 0L28 28M8 32l9.172-9.172a4 4 0 015.656 0L28 28m0 0l4 4m4-24h8m-4-4v8m-12 4h.02" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                </svg>
                                <div class="flex text-sm text-slate-600 justify-center">
                                    <label for="file_upload" class="relative cursor-pointer bg-white rounded-md font-medium text-blue-600 hover:text-blue-500 focus-within:outline-none">
                                        <span>Pilih berkas</span>
                                        <input id="file_upload" name="file_upload" type="file" accept=".pdf,application/pdf" data-existing-pdf="0" class="sr-only" onchange="previewFile(this)">
                                    </label>
                                    <p class="pl-1">atau seret ke sini</p>
                                </div>
                                <p class="text-xs text-slate-500">PDF wajib diunggah untuk jenis modul PDF (maks. 10MB).</p>
                            </div>
                        </div>
                        
                        @error('file_upload')
                            <p class="mt-2 text-xs text-rose-600 font-semibold flex items-center gap-1">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                                {{ $message }}
                            </p>
                        @enderror
                        <div id="pdf_size_warning" role="alert" aria-live="assertive" class="hidden mt-2 rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-800"></div>
                        <div id="file_preview_container" class="hidden mt-3 p-3 bg-blue-50 rounded-lg border border-blue-200 flex items-center justify-between">
                            <div class="flex items-center gap-3 overflow-hidden">
                                <svg class="w-7 h-7 text-blue-600 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M4 4a2 2 0 012-2h4.586A2 2 0 0112 2.586L15.414 6A2 2 0 0116 7.414V16a2 2 0 01-2 2H6a2 2 0 01-2-2V4zm2 6a1 1 0 011-1h6a1 1 0 110 2H7a1 1 0 01-1-1zm1 3a1 1 0 100 2h6a1 1 0 100-2H7z" clip-rule="evenodd"></path></svg>
                                <div class="truncate">
                                    <p id="file_preview_name" class="text-xs font-bold text-blue-900 truncate"></p>
                                    <p id="file_preview_size" class="text-[11px] text-blue-700"></p>
                                </div>
                            </div>
                            <button type="button" onclick="openFileModal()" id="btn_preview_file" class="text-xs font-semibold text-white bg-blue-600 px-2.5 py-1 rounded hover:bg-blue-700 hidden flex-shrink-0">
                                Lihat PDF
                            </button>
                        </div>
                    </div>

                    <!-- 5. Input tautan video -->
                    <div id="container_link" class="hidden">
                        <label for="file_link" class="block text-sm font-medium text-slate-700 mb-1">
                            Tautan Video <span class="text-red-500">*</span>
                        </label>
                        <input type="url" id="file_link" name="file_link" value="{{ old('file_link') }}" placeholder="https://www.youtube.com/watch?v=..." oninput="updatePreview(); previewYoutubeLive(this.value);"
                            class="w-full px-4 py-2.5 rounded-lg border @error('file_link') border-rose-500 ring-1 ring-rose-500 @else border-slate-300 @enderror focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent text-sm transition">
                        <p class="mt-1 text-xs text-slate-500">Masukkan tautan video YouTube, seperti youtube.com/watch atau youtu.be.</p>
                        @error('file_link')
                            <p class="mt-1 text-xs text-rose-600 font-semibold flex items-center gap-1">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                                {{ $message }}
                            </p>
                        @enderror
                        <p class="text-xs text-slate-400 mt-1">Masukkan tautan video YouTube. Pratinjau video akan langsung muncul di panel kanan.</p>
                    </div>

                    <!-- 6. Upload Cover Modul / Thumbnail -->
                    <div>
                        <label for="foto_modul" class="block text-sm font-medium text-slate-700 mb-1">
                            Gambar Sampul / Thumbnail Modul <span class="text-slate-400 font-normal">(Opsional)</span>
                        </label>
                        <input type="file" id="foto_modul" name="foto_modul" accept="image/*" onchange="previewCover(this)"
                            class="w-full text-sm text-slate-500 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100 transition cursor-pointer">
                    </div>

                    <!-- Tombol Simpan -->
                    <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-3 pt-4 border-t border-slate-200">
                        <a href="{{ route('admin.modul') }}" class="px-5 py-2.5 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-100 text-sm font-medium transition text-center">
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
                            <span>Simpan & Terbitkan Modul</span>
                        </button>
                    </div>
                </form>
            </div>

            <!-- KOLOM KANAN: LIVE PREVIEW KARTU & KONTEN (Span 5) -->
            <div class="lg:col-span-5 sticky top-6 space-y-6">
                <div class="bg-white rounded-xl shadow-md border border-slate-200 overflow-hidden">
                    <div class="bg-slate-900 text-white px-4 py-3 flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider flex items-center gap-1.5">
                            <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                            Live Preview Kartu Modul
                        </span>
                        <span id="preview_badge_tipe" class="text-[10px] bg-blue-600 px-2 py-0.5 rounded font-medium">Modul</span>
                    </div>

                    <!-- Tampilan Kartu Modul -->
                    <div class="p-5 space-y-4">
                        <!-- Thumbnail Preview -->
                        <div class="relative w-full h-44 bg-slate-100 rounded-lg overflow-hidden border border-slate-200 flex items-center justify-center">
                            <img id="preview_cover_img" src="#" alt="Cover Preview" class="w-full h-full object-cover hidden">
                            <div id="preview_cover_placeholder" class="text-center p-4">
                                <svg class="mx-auto h-10 w-10 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                                <span class="text-xs text-slate-400 mt-1 block">Belum ada thumbnail</span>
                            </div>
                        </div>

                        <!-- Informasi Judul & Jenjang -->
                        <div class="space-y-2">
                            <div class="flex flex-wrap items-center gap-2">
                                <span id="preview_jenjang_badge" class="text-[11px] font-semibold text-blue-700 bg-blue-50 px-2.5 py-0.5 rounded-full border border-blue-100">Jenjang</span>
                                <span id="preview_mapel_badge" class="hidden text-[11px] font-semibold text-indigo-700 bg-indigo-50 px-2.5 py-0.5 rounded-full border border-indigo-100">Mapel</span>
                                <span class="text-xs text-slate-400">• Tersedia</span>
                            </div>
                            <h3 id="preview_judul" class="text-base font-bold text-slate-900 leading-snug line-clamp-2">
                                Judul modul akan muncul di sini...
                            </h3>
                        </div>

                        <!-- Indikator Jenis Konten di Dalam Kartu -->
                        <div class="pt-3 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500">
                            <span id="preview_file_status" class="flex items-center gap-1.5 text-slate-400">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                                Belum ada berkas/link
                            </span>
                            <span class="font-medium text-blue-600">Preview Aktif</span>
                        </div>
                    </div>
                </div>

                <!-- Live Preview Dokumen PDF / Materi Video -->
                <div class="bg-white rounded-xl shadow-md border border-slate-200 overflow-hidden">
                    <div class="bg-slate-900 text-white px-4 py-3 flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider flex items-center gap-1.5">
                            <span class="w-2 h-2 rounded-full bg-blue-400"></span>
                            <span id="preview_doc_title">Live Preview Materi</span>
                        </span>
                        <button type="button" onclick="openFileModal()" id="btn_fullscreen_pdf" class="hidden text-xs text-blue-300 hover:text-white flex items-center gap-1 transition">
                            <span>Perbesar Layar</span> ↗
                        </button>
                    </div>

                    <div id="inline_preview_container" class="p-4 bg-slate-50 min-h-[300px] flex items-center justify-center">
                        <div id="inline_preview_placeholder" class="text-center p-6 text-slate-400">
                            <svg class="mx-auto h-12 w-12 text-slate-300 mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                            </svg>
                            <p class="text-xs font-medium text-slate-500">Pratinjau berkas PDF atau video YouTube akan tampil di sini saat dipilih/diisi</p>
                        </div>
                        <iframe id="inline_pdf_iframe" src="" class="w-full h-[450px] rounded-lg border border-slate-200 hidden bg-white" frameborder="0"></iframe>
                        
                        <!-- Video Player Preview Container -->
                        <div id="inline_video_container" class="w-full aspect-video rounded-xl overflow-hidden bg-black shadow hidden border border-slate-300">
                            <iframe id="inline_youtube_iframe" src="" class="w-full h-full" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </main>

    <!-- Modal Preview PDF -->
    <div id="pdfModal" class="fixed inset-0 z-50 hidden bg-black/60 flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-2xl w-full max-w-4xl h-[85vh] flex flex-col overflow-hidden">
            <div class="px-4 py-3 border-b flex justify-between items-center bg-slate-50">
                <h3 class="font-bold text-slate-800 text-sm">Preview Berkas PDF</h3>
                <button type="button" onclick="closeFileModal()" class="text-slate-500 hover:text-red-500">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                </button>
            </div>
            <div class="flex-grow bg-slate-200">
                <iframe id="pdf_iframe" src="" class="w-full h-full" frameborder="0"></iframe>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <footer class="py-6 text-center text-xs text-slate-500 border-t border-slate-200 bg-white mt-12">
        &copy; {{ date('Y') }} Sistem Pembelajaran. All rights reserved.
    </footer>

    <!-- Script JavaScript untuk Sinkronisasi Live Preview & Interaksi Form -->
    <script>
        function extractYoutubeId(url) {
            if (!url) return null;
            url = url.trim();
            // Cek iframe tag
            const iframeMatch = url.match(/src=["']([^"']+)["']/);
            if (iframeMatch) url = iframeMatch[1];
            // Ekstraksi ID
            const regExp = /(?:youtube(?:-nocookie)?\.com\/(?:[^\/]+\/.+\/|(?:v|e(?:mbed)?|live|shorts)\/|.*[?&]v=)|youtu\.be\/)([^"&?\/\s]{11})/i;
            const match = url.match(regExp);
            if (match && match[1]) return match[1];
            if (/^[a-zA-Z0-9_-]{11}$/.test(url)) return url;
            return null;
        }

        function previewYoutubeLive(url) {
            const ytContainer = document.getElementById('inline_video_container');
            const ytIframe = document.getElementById('inline_youtube_iframe');
            const pdfIframe = document.getElementById('inline_pdf_iframe');
            const placeholder = document.getElementById('inline_preview_placeholder');
            const fileStatus = document.getElementById('preview_file_status');
            const previewCoverImg = document.getElementById('preview_cover_img');
            const previewCoverPlaceholder = document.getElementById('preview_cover_placeholder');
            const fotoModulInput = document.getElementById('foto_modul');

            const ytId = extractYoutubeId(url);

            if (ytId) {
                // Tampilkan video player langsung di pratinjau panel kanan
                ytIframe.src = `https://www.youtube.com/embed/${ytId}?rel=0&enablejsapi=1`;
                ytContainer.classList.remove('hidden');
                pdfIframe.classList.add('hidden');
                placeholder.classList.add('hidden');

                if (fileStatus) {
                    fileStatus.innerHTML = `<span class="flex items-center gap-1.5 text-red-600 font-semibold"><svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M19.615 3.184c-3.604-.246-11.631-.245-15.23 0-3.897.266-4.356 2.62-4.385 8.816.029 6.185.484 8.549 4.385 8.816 3.6.245 11.626.246 15.23 0 3.897-.266 4.356-2.62 4.385-8.816-.029-6.185-.484-8.549-4.385-8.816zm-10.615 12.816v-8l8 3.993-8 4.007z"/></svg> YouTube: ${ytId}</span>`;
                }

                // Otomatis sinkronkan thumbnail YouTube ke kartu pratinjau jika user belum mengunggah gambar khusus
                if (!fotoModulInput.files || fotoModulInput.files.length === 0) {
                    previewCoverImg.src = `https://img.youtube.com/vi/${ytId}/hqdefault.jpg`;
                    previewCoverImg.classList.remove('hidden');
                    previewCoverPlaceholder.classList.add('hidden');
                }
            } else {
                ytIframe.src = "";
                ytContainer.classList.add('hidden');
                if (pdfIframe.src && !pdfIframe.classList.contains('hidden')) {
                    // Masih ada PDF
                } else {
                    placeholder.classList.remove('hidden');
                }
            }
        }

        function toggleInputType() {
            const selectEl = document.getElementById('id_tipemodul');
            const selectedOption = selectEl.options[selectEl.selectedIndex];
            const tipeName = selectedOption ? selectedOption.getAttribute('data-name').toLowerCase() : '';
            const containerLink = document.getElementById('container_link');
            const containerFile = document.getElementById('container_file');
            const ytContainer = document.getElementById('inline_video_container');
            const ytIframe = document.getElementById('inline_youtube_iframe');
            const fileUpload = document.getElementById('file_upload');
            const fileLink = document.getElementById('file_link');
            
            // Tampilkan dan aktifkan hanya input media yang sesuai jenis modul.
            if (tipeName.includes('video') || tipeName.includes('link')) {
                containerLink.classList.remove('hidden');
                containerFile.classList.add('hidden');
                fileLink.required = true;
                fileLink.disabled = false;
                fileUpload.required = false;
                fileUpload.disabled = true;
                const linkVal = document.getElementById('file_link').value;
                if (linkVal) {
                    previewYoutubeLive(linkVal);
                }
            } else {
                containerLink.classList.add('hidden');
                containerFile.classList.remove('hidden');
                fileLink.required = false;
                fileLink.disabled = true;
                fileUpload.required = fileUpload.dataset.existingPdf !== '1';
                fileUpload.disabled = false;
                if (ytContainer) ytContainer.classList.add('hidden');
                if (ytIframe) ytIframe.src = "";
            }
        }
        // Jalankan saat load
        toggleInputType();

        // ---- FUNGSI UPDATE LIVE PREVIEW KANAN ----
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

        function updatePreview() {
            // Filter Tingkat Kelas & Mapel berdasarkan Jenjang
            applyJenjangTingkatKelasFilter(document.getElementById('id_jenjang'), document.getElementById('id_tingkat_kelas'));
            applyJenjangMapelFilter(document.getElementById('id_jenjang'), document.getElementById('id_mapel'));

            // 1. Update Judul
            const judulInput = document.getElementById('judul_modul').value;
            const previewJudul = document.getElementById('preview_judul');
            previewJudul.textContent = judulInput.trim() !== '' ? judulInput : 'Judul modul akan muncul di sini...';

            // 2. Update Badge Jenis Modul
            const tipeSelect = document.getElementById('id_tipemodul');
            const selectedTipe = tipeSelect.options[tipeSelect.selectedIndex];
            document.getElementById('preview_badge_tipe').textContent = selectedTipe ? selectedTipe.text : 'Modul';

            // 3. Update Badge Jenjang
            const jenjangSelect = document.getElementById('id_jenjang');
            const selectedJenjang = jenjangSelect.options[jenjangSelect.selectedIndex];
            document.getElementById('preview_jenjang_badge').textContent = selectedJenjang ? selectedJenjang.text : 'Jenjang';

            // 4. Update Badge Mapel
            const mapelSelect = document.getElementById('id_mapel');
            const previewMapel = document.getElementById('preview_mapel_badge');
            if (mapelSelect && previewMapel) {
                const selectedMapel = mapelSelect.options[mapelSelect.selectedIndex];
                const mapelLabel = selectedMapel ? (selectedMapel.getAttribute('data-label') || '') : '';
                if (mapelSelect.value && mapelLabel) {
                    previewMapel.textContent = mapelLabel;
                    previewMapel.classList.remove('hidden');
                } else {
                    previewMapel.classList.add('hidden');
                }
            }
        }
        // Inisialisasi awal preview
        updatePreview();

        // ---- LOGIKA PREVIEW FILE PDF/PPT & STATUSNYA ----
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

        function previewFile(input) {
            if (!validatePdfUpload(input)) {
                document.getElementById('file_preview_container').classList.add('hidden');
                document.getElementById('btn_preview_file').classList.add('hidden');
                document.getElementById('btn_fullscreen_pdf')?.classList.add('hidden');
                document.getElementById('pdf_iframe').src = '';
                const inlineIframe = document.getElementById('inline_pdf_iframe');
                if (inlineIframe) {
                    inlineIframe.src = '';
                    inlineIframe.classList.add('hidden');
                }
                const placeholder = document.getElementById('inline_preview_placeholder');
                if (placeholder) placeholder.classList.remove('hidden');
                document.getElementById('preview_file_status').textContent = 'Ukuran PDF melebihi 10MB';
                return;
            }

            const container = document.getElementById('file_preview_container');
            const nameEl = document.getElementById('file_preview_name');
            const sizeEl = document.getElementById('file_preview_size');
            const btnPreview = document.getElementById('btn_preview_file');
            const btnFullscreen = document.getElementById('btn_fullscreen_pdf');
            const iframe = document.getElementById('pdf_iframe');
            const inlineIframe = document.getElementById('inline_pdf_iframe');
            const inlinePlaceholder = document.getElementById('inline_preview_placeholder');
            const fileStatus = document.getElementById('preview_file_status');
            const ytContainer = document.getElementById('inline_video_container');
            const ytIframe = document.getElementById('inline_youtube_iframe');
            
            // Sembunyikan player video jika upload file
            if (ytContainer) ytContainer.classList.add('hidden');
            if (ytIframe) ytIframe.src = "";

            if (input.files && input.files[0]) {
                const file = input.files[0];
                container.classList.remove('hidden');
                nameEl.textContent = file.name;
                
                const sizeKB = file.size / 1024;
                sizeEl.textContent = sizeKB > 1024 ? (sizeKB / 1024).toFixed(2) + ' MB' : sizeKB.toFixed(2) + ' KB';

                // Update teks di kartu preview
                fileStatus.innerHTML = `<svg class="w-4 h-4 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg> Berkas: ${file.name.substring(0, 15)}...`;

                const isPdf = (file.type && file.type.includes('pdf')) || file.name.toLowerCase().endsWith('.pdf');

                if (isPdf) {
                    const blobUrl = URL.createObjectURL(file);
                    btnPreview.classList.remove('hidden');
                    if (btnFullscreen) btnFullscreen.classList.remove('hidden');
                    iframe.src = blobUrl;
                    if (inlineIframe) {
                        inlineIframe.src = blobUrl;
                        inlineIframe.classList.remove('hidden');
                    }
                    if (inlinePlaceholder) inlinePlaceholder.classList.add('hidden');
                } else {
                    btnPreview.classList.add('hidden');
                    if (btnFullscreen) btnFullscreen.classList.add('hidden');
                    iframe.src = "";
                    if (inlineIframe) {
                        inlineIframe.src = "";
                        inlineIframe.classList.add('hidden');
                    }
                    if (inlinePlaceholder) {
                        inlinePlaceholder.classList.remove('hidden');
                        inlinePlaceholder.innerHTML = `<p class="text-xs text-slate-500 font-medium">Berkas <b>${file.name}</b> siap diunggah. Pratinjau langsung hanya tersedia untuk format PDF.</p>`;
                    }
                }
            } else {
                container.classList.add('hidden');
                iframe.src = "";
                if (btnFullscreen) btnFullscreen.classList.add('hidden');
                if (inlineIframe) {
                    inlineIframe.src = "";
                    inlineIframe.classList.add('hidden');
                }
                if (inlinePlaceholder) {
                    inlinePlaceholder.classList.remove('hidden');
                    inlinePlaceholder.innerHTML = `<svg class="mx-auto h-12 w-12 text-slate-300 mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg><p class="text-xs font-medium text-slate-500">Pratinjau berkas PDF atau video YouTube akan tampil di sini saat dipilih/diisi</p>`;
                }
                fileStatus.innerHTML = `<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg> Belum ada berkas/link`;
            }
        }

        function openFileModal() {
            document.getElementById('pdfModal').classList.remove('hidden');
        }
        function closeFileModal() {
            document.getElementById('pdfModal').classList.add('hidden');
        }

        // ---- LOGIKA PREVIEW THUMBNAIL/COVER GAMBAR ----
        function previewCover(input) {
            const imgEl = document.getElementById('preview_cover_img');
            const placeholderEl = document.getElementById('preview_cover_placeholder');

            if (input.files && input.files[0]) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    imgEl.src = e.target.result;
                    imgEl.classList.remove('hidden');
                    placeholderEl.classList.add('hidden');
                }
                reader.readAsDataURL(input.files[0]);
            } else {
                // Jika input cover dibersihkan, cek apakah ada link youtube yang bisa digunakan thumbnail-nya
                const ytId = extractYoutubeId(document.getElementById('file_link').value);
                if (ytId) {
                    imgEl.src = `https://img.youtube.com/vi/${ytId}/hqdefault.jpg`;
                    imgEl.classList.remove('hidden');
                    placeholderEl.classList.add('hidden');
                } else {
                    imgEl.src = "#";
                    imgEl.classList.add('hidden');
                    placeholderEl.classList.remove('hidden');
                }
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

        function filterAndSortQuizzes() {
            const jenjangSelect = document.getElementById('id_jenjang');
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

        // ---- QUESTION BUILDER (KUIS EVALUASI IN-MODUL) ----
        let soalCounter = 0;
        const initialSoalData = @json(old('soal', []));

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
            const form = document.getElementById('formModul');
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
                // Hapus required attribute browser untuk simpan draf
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
            initQuizOptions();
            filterAndSortQuizzes();
            document.getElementById('soal_container').addEventListener('input', clearSoalWarning);

            // Inisialisasi data soal lama jika ada
            if (Array.isArray(initialSoalData) && initialSoalData.length > 0) {
                initialSoalData.forEach(s => tambahSoal(s));
            }
        });
    </script>
</body>

</html> 