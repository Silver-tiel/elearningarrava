<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Buat Kuis Baru — Arrava Editor</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700;800;900&display=swap"
        rel="stylesheet">
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Montserrat', 'sans-serif'] },
                    colors: {
                        kahoot: {
                            blue: '#1368CE',
                            darkblue: '#0B4FB3',
                            deepnavy: '#0A3875',
                            red: '#E21B3C',
                            yellow: '#D89E00',
                            green: '#26890C',
                            purple: '#46178F',
                        }
                    }
                }
            }
        }
    </script>
    <style>
        body {
            font-family: 'Montserrat', sans-serif;
            background-color: #F2F4F7;
        }

        .answer-card {
            transition: all 0.15s ease-in-out;
        }

        .answer-card:focus-within {
            ring: 2px;
            ring-color: #1368CE;
        }

        .answer-card.is-correct-card {
            ring: 4px;
            ring-color: #26890C;
            border-color: #26890C;
        }

        .thumb-card.active {
            border-color: #1368CE;
            box-shadow: 0 0 0 2px #1368CE;
        }

        input:focus,
        select:focus,
        textarea:focus {
            outline: none !important;
        }

        /* Custom scrollbar */
        ::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }

        ::-webkit-scrollbar-track {
            background: transparent;
        }

        ::-webkit-scrollbar-thumb {
            background: #CBD5E1;
            border-radius: 99px;
        }
    </style>
</head>

<body class="h-screen flex flex-col overflow-hidden text-gray-800">

    <form id="form-quiz" action="{{ isset($quiz) ? route('admin.quiz.update', $quiz->kode_kuis) : route('admin.quiz.store') }}" method="POST" enctype="multipart/form-data" class="h-full flex flex-col">
        @csrf
        @if(isset($quiz))
            @method('PUT')
        @endif

        @if(isset($errors) && $errors->any())
            <div role="alert" aria-live="assertive" class="mx-4 mt-2 max-h-28 shrink-0 overflow-y-auto rounded-xl border border-rose-300 bg-rose-50 px-4 py-3 text-sm text-rose-800 shadow-sm">
                <div class="font-bold" data-test="Input quiz belum valid. Periksa kembali:">Input kuis belum valid. Periksa kembali:</div>
                <ul class="mt-1 list-inside list-disc space-y-0.5">
                    @foreach($errors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Hidden fields for form submissions --}}
        <input type="hidden" name="id_tipequiz" value="{{ old('id_tipequiz', $quiz->kode_tipe_kuis ?? 'KUIS-HARIAN') }}">
        <input type="hidden" name="action_type" id="input-action-type" value="publish">

        {{-- ==================== TOP BAR ==================== --}}
        <header
            class="h-16 bg-white border-b border-gray-200 px-4 flex items-center justify-between shrink-0 z-30 shadow-sm">
            {{-- Kiri: Logo + Judul --}}
            <div class="flex items-center gap-3">
                <div
                    class="flex items-center bg-[#46178F] text-white px-3 py-1.5 rounded-lg font-black tracking-tight text-lg shadow-sm">
                    <span>Arrava</span>
                    <span
                        class="text-xs bg-yellow-400 text-black px-1.5 py-0.5 rounded ml-1.5 font-bold uppercase">360</span>
                </div>

                <div class="flex items-center bg-gray-100 rounded-lg p-1 border border-gray-200">
                    <input type="text" id="judul-quiz" name="judul" value="{{ old('judul', $quiz->judul_kuis ?? '') }}" required placeholder="Masukkan judul kuis..."
                        class="bg-transparent px-3 py-1 text-sm font-semibold text-gray-800 placeholder-gray-400 w-48 sm:w-64">
                </div>

                <div class="hidden md:flex items-center gap-1.5 text-xs text-gray-500 ml-2">
                    @if(isset($quiz) && $quiz->isDraft())
                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-bold bg-amber-100 text-amber-800 border border-amber-200">
                            📝 Draf
                        </span>
                    @elseif(isset($quiz))
                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">
                            ✓ Tersedia
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1 text-slate-400 text-xs">
                            Kuis Baru
                        </span>
                    @endif
                </div>
            </div>

            {{-- Kanan: Aksi --}}
            <div class="flex items-center gap-2">
                <a href="{{ route('admin.quiz') }}"
                    class="px-3.5 py-2 text-sm font-bold text-slate-600 hover:text-slate-800 bg-slate-100 hover:bg-slate-200 rounded-lg transition">
                    Keluar
                </a>
                <button type="button" id="btn-save-draft"
                    class="px-4 py-2 text-sm font-bold text-amber-900 bg-amber-50 hover:bg-amber-100 border border-amber-300 rounded-lg transition flex items-center gap-1.5 shadow-xs">
                    <svg class="w-4 h-4 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4"/></svg>
                    <span>Simpan Draf</span>
                </button>
                <button type="submit" id="btn-submit-form"
                    class="px-5 py-2 text-sm font-bold text-white bg-[#1368CE] hover:bg-[#0B4FB3] rounded-lg shadow-md transition flex items-center gap-2">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                    </svg>
                    <span>{{ (isset($quiz) && !$quiz->isDraft()) ? 'Perbarui Kuis' : 'Publikasikan' }}</span>
                </button>
            </div>
        </header>

        {{-- ==================== WORKSPACE 3-COLUMN ==================== --}}
        <div class="flex-1 flex overflow-hidden">

            {{-- ===== LEFT SIDEBAR: QUESTION LIST ===== --}}
            <aside class="w-48 bg-white border-r border-gray-200 flex flex-col shrink-0">
                <div
                    class="p-3 text-xs font-bold text-gray-500 border-b border-gray-100 flex justify-between items-center">
                    <span id="total-soal-count">1 Kuis</span>
                </div>

                {{-- Scrollable List Thumbnail --}}
                <div id="thumb-container" class="flex-1 overflow-y-auto p-3 space-y-3">
                    {{-- Generated via JavaScript --}}
                </div>

                {{-- Bottom Buttons --}}
                <div class="p-3 border-t border-gray-200 space-y-2 bg-gray-50">
                    <button type="button" id="btn-add-soal"
                        class="w-full py-2.5 bg-[#1368CE] hover:bg-[#0B4FB3] text-white font-bold text-xs rounded-lg shadow transition flex items-center justify-center gap-1.5 cursor-pointer">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"
                                d="M12 4v16m8-8H4" />
                        </svg>
                        Tambahkan Soal
                    </button>
                    <button type="button" id="btn-open-bank-soal"
                        class="w-full py-2.5 bg-sky-50 hover:bg-sky-100 text-[#007FBE] border border-[#B2E7FC] font-extrabold text-xs rounded-lg shadow-xs transition flex items-center justify-center gap-1.5 cursor-pointer">
                        <span>📚 Ambil dari Bank Soal</span>
                    </button>
                </div>
            </aside>

            {{-- ===== CENTER CANVAS: QUESTION EDITOR ===== --}}
            <main
                class="flex-1 bg-gradient-to-br from-[#0B4FB3] to-[#1368CE] p-6 flex flex-col justify-between overflow-y-auto relative">

                {{-- Top Question Input Card --}}
                <div class="max-w-4xl w-full mx-auto mb-4">
                    <div class="bg-white rounded-xl shadow-xl p-3 border border-white/20">
                        <input type="text" id="input-pertanyaan" placeholder="Ketikkan pertanyaan Anda di sini..."
                            class="w-full text-center text-lg sm:text-xl font-bold text-gray-800 placeholder-gray-400 py-3 px-4 bg-gray-50 rounded-lg focus:bg-white transition border border-transparent focus:border-blue-400">
                    </div>
                </div>

                {{-- Center Media Upload Card --}}
                <div class="max-w-md w-full mx-auto my-auto py-4" id="media-upload-wrapper">
                    {{-- Hidden file inputs container — satu input per soal, dibuat via JS --}}
                    <div id="file-inputs-container" class="hidden"></div>

                    {{-- Drop Zone --}}
                    <div id="upload-dropzone"
                        class="bg-white/80 backdrop-blur rounded-2xl border-2 border-dashed border-white/60 flex flex-col items-center justify-center shadow-2xl hover:bg-white transition group cursor-pointer relative overflow-hidden"
                        style="min-height: 140px; padding: 1.25rem;"
                        ondragover="handleDragOver(event)"
                        ondragleave="handleDragLeave(event)"
                        ondrop="handleDrop(event)"
                        onclick="triggerFileInput()">

                        {{-- State: No Image --}}
                        <div id="upload-placeholder" class="flex flex-col items-center">
                            <div class="w-14 h-14 bg-white rounded-xl shadow-md flex items-center justify-center mb-2.5 group-hover:scale-110 transition">
                                <svg class="w-7 h-7 text-[#1368CE]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                </svg>
                            </div>
                            <span class="text-sm font-bold text-[#0A3875] underline">Unggah gambar soal</span>
                            <span class="text-xs text-gray-400 mt-1">JPG, PNG, WEBP — Maks 2MB</span>
                            <span class="text-xs text-gray-400">atau seret & lepas di sini</span>
                        </div>

                        {{-- State: Image Preview --}}
                        <div id="upload-preview" class="hidden w-full flex flex-col items-center gap-2">
                            <img id="preview-img" src="" alt="Preview gambar soal"
                                class="max-h-28 max-w-full rounded-xl object-contain shadow-lg border border-white">
                            <div class="flex items-center gap-2 mt-1">
                                <span id="preview-filename" class="text-xs font-semibold text-[#0A3875] max-w-[160px] truncate"></span>
                                <button type="button" onclick="removeCurrentImage(event)"
                                    class="w-6 h-6 bg-red-500 hover:bg-red-600 text-white rounded-full flex items-center justify-center transition flex-shrink-0"
                                    title="Hapus gambar">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </button>
                            </div>
                            <span class="text-xs text-gray-400">Klik untuk ganti gambar</span>
                        </div>
                    </div>

                    {{-- Error message --}}
                    <p id="upload-error" class="hidden text-xs text-red-200 font-semibold text-center mt-2"></p>
                </div>

                {{-- Bottom Area: Pilihan Ganda OR Isian Singkat Container --}}
                <div class="max-w-5xl w-full mx-auto">
                    
                    {{-- 1. Container Pilihan Ganda (Kahoot 4 Choices) --}}
                    <div id="choices-grid-container">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mb-3">

                            {{-- Choice 1: Red Triangle --}}
                            <div
                                class="answer-card bg-white rounded-xl shadow-lg overflow-hidden flex items-center border-2 border-transparent p-1.5 relative group">
                                <div
                                    class="w-12 h-12 bg-[#E21B3C] rounded-lg flex items-center justify-center shrink-0 shadow-sm">
                                    <svg class="w-6 h-6 text-white" viewBox="0 0 24 24" fill="currentColor">
                                        <path d="M12 2L2 19h20L12 2z" />
                                    </svg>
                                </div>
                                <input type="text" id="ans-text-0" placeholder="Tambahkan jawaban 1"
                                    class="flex-1 px-3 py-2 text-sm font-bold text-gray-800 placeholder-gray-400 bg-transparent">

                                {{-- Correct Radio Toggle --}}
                                <button type="button" data-index="0"
                                    class="btn-toggle-correct w-8 h-8 rounded-full border-2 border-gray-300 hover:border-[#26890C] flex items-center justify-center transition mr-1 shrink-0">
                                    <svg class="w-5 h-5 text-white opacity-0 check-icon" fill="currentColor"
                                        viewBox="0 0 20 20">
                                        <path fill-rule="evenodd"
                                            d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z"
                                            clip-rule="evenodd" />
                                    </svg>
                                </button>
                            </div>

                            {{-- Choice 2: Blue Diamond --}}
                            <div
                                class="answer-card bg-white rounded-xl shadow-lg overflow-hidden flex items-center border-2 border-transparent p-1.5 relative group">
                                <div
                                    class="w-12 h-12 bg-[#1368CE] rounded-lg flex items-center justify-center shrink-0 shadow-sm">
                                    <svg class="w-6 h-6 text-white" viewBox="0 0 24 24" fill="currentColor">
                                        <rect x="4" y="4" width="16" height="16" transform="rotate(45 12 12)" />
                                    </svg>
                                </div>
                                <input type="text" id="ans-text-1" placeholder="Tambahkan jawaban 2"
                                    class="flex-1 px-3 py-2 text-sm font-bold text-gray-800 placeholder-gray-400 bg-transparent">

                                <button type="button" data-index="1"
                                    class="btn-toggle-correct w-8 h-8 rounded-full border-2 border-gray-300 hover:border-[#26890C] flex items-center justify-center transition mr-1 shrink-0">
                                    <svg class="w-5 h-5 text-white opacity-0 check-icon" fill="currentColor"
                                        viewBox="0 0 20 20">
                                        <path fill-rule="evenodd"
                                            d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z"
                                            clip-rule="evenodd" />
                                    </svg>
                                </button>
                            </div>

                            {{-- Choice 3: Yellow Circle --}}
                            <div id="choice-wrapper-2"
                                class="answer-card bg-white rounded-xl shadow-lg overflow-hidden flex items-center border-2 border-transparent p-1.5 relative group">
                                <div
                                    class="w-12 h-12 bg-[#D89E00] rounded-lg flex items-center justify-center shrink-0 shadow-sm">
                                    <svg class="w-6 h-6 text-white" viewBox="0 0 24 24" fill="currentColor">
                                        <circle cx="12" cy="12" r="9" />
                                    </svg>
                                </div>
                                <input type="text" id="ans-text-2" placeholder="Tambahkan jawaban 3 (opsional)"
                                    class="flex-1 px-3 py-2 text-sm font-bold text-gray-800 placeholder-gray-400 bg-transparent">

                                <button type="button" data-index="2"
                                    class="btn-toggle-correct w-8 h-8 rounded-full border-2 border-gray-300 hover:border-[#26890C] flex items-center justify-center transition mr-1 shrink-0">
                                    <svg class="w-5 h-5 text-white opacity-0 check-icon" fill="currentColor"
                                        viewBox="0 0 20 20">
                                        <path fill-rule="evenodd"
                                            d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z"
                                            clip-rule="evenodd" />
                                    </svg>
                                </button>
                            </div>

                            {{-- Choice 4: Green Square --}}
                            <div id="choice-wrapper-3"
                                class="answer-card bg-white rounded-xl shadow-lg overflow-hidden flex items-center border-2 border-transparent p-1.5 relative group">
                                <div
                                    class="w-12 h-12 bg-[#26890C] rounded-lg flex items-center justify-center shrink-0 shadow-sm">
                                    <svg class="w-6 h-6 text-white" viewBox="0 0 24 24" fill="currentColor">
                                        <rect x="4" y="4" width="16" height="16" />
                                    </svg>
                                </div>
                                <input type="text" id="ans-text-3" placeholder="Tambahkan jawaban 4 (opsional)"
                                    class="flex-1 px-3 py-2 text-sm font-bold text-gray-800 placeholder-gray-400 bg-transparent">

                                <button type="button" data-index="3"
                                    class="btn-toggle-correct w-8 h-8 rounded-full border-2 border-gray-300 hover:border-[#26890C] flex items-center justify-center transition mr-1 shrink-0">
                                    <svg class="w-5 h-5 text-white opacity-0 check-icon" fill="currentColor"
                                        viewBox="0 0 20 20">
                                        <path fill-rule="evenodd"
                                            d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z"
                                            clip-rule="evenodd" />
                                    </svg>
                                </button>
                            </div>

                        </div>
                    </div>

                    {{-- 2. Container Isian Singkat (Short Answer Input) --}}
                    <div id="isian-singkat-container" class="hidden bg-white rounded-2xl p-5 shadow-2xl border-2 border-emerald-400">
                        <label class="block text-xs font-extrabold text-emerald-800 mb-2 flex items-center gap-1.5 uppercase tracking-wider">
                            <span>✏️</span> Kunci Jawaban Isian Singkat:
                        </label>
                        <input type="text" id="input-jawaban-singkat" placeholder="Ketikkan kunci jawaban yang benar di sini..."
                            class="w-full bg-emerald-50 text-emerald-950 font-bold text-base px-4 py-3 rounded-xl border border-emerald-300 focus:bg-white focus:border-emerald-500 transition">
                        <p class="text-xs text-slate-500 mt-2 font-medium">Siswa akan menjawab dengan mengetikkan teks. Jawaban akan dinilai berdasarkan kecocokan teks ini.</p>
                    </div>

                </div>

            </main>

            {{-- ===== RIGHT SIDEBAR: PROPERTIES PANEL ===== --}}
            <aside class="w-80 bg-white border-l border-gray-200 flex flex-col justify-between shrink-0">
                <div class="overflow-y-auto flex-1">
                    {{-- Header panel --}}
                    <div class="p-4 border-b border-gray-200 flex items-center justify-between">
                        <h3 class="font-bold text-sm text-gray-800 flex items-center gap-2">
                            <svg class="w-4 h-4 text-[#1368CE]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4" />
                            </svg>
                            Properti Quiz & Soal
                        </h3>
                    </div>

                    {{-- Form Controls --}}
                    <div class="p-4 space-y-5">

                        {{-- ==================== PROPERTI SOAL AKTIF (PALING ATAS) ==================== --}}
                        <div class="bg-slate-50 p-3.5 rounded-xl border border-slate-200/90 shadow-sm space-y-3">
                            <div class="flex items-center justify-between pb-2 border-b border-slate-200/60">
                                <span class="text-xs font-bold text-slate-800 flex items-center gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-[#1368CE]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                    </svg>
                                    Pengaturan Soal
                                </span>
                                <span class="text-[10px] font-bold text-blue-700 bg-blue-100/70 px-2 py-0.5 rounded">
                                    Soal Aktif
                                </span>
                            </div>

                            {{-- 1. JENIS SOAL --}}
                            <div>
                                <label for="select-jenis-soal" class="block text-xs font-bold text-gray-700 mb-1.5">
                                    Jenis soal
                                </label>
                                <select id="select-jenis-soal"
                                    class="w-full bg-white border border-gray-300 rounded-lg px-3 py-2 text-xs font-bold text-gray-800 focus:ring-2 focus:ring-blue-500 transition">
                                    <option value="kuis">Kuis (Pilihan Ganda)</option>
                                    <option value="true_false">Benar atau Salah</option>
                                    <option value="isian_singkat">Isian Singkat</option>
                                </select>
                            </div>

                            {{-- TINGKAT KESULITAN SOAL (Wajib untuk Dungeon) --}}
                            <div id="question-tingkat-wrapper">
                                <label for="select-tingkat-soal" class="block text-xs font-bold text-gray-700 mb-1.5 flex items-center justify-between">
                                    <span>Tingkat Kesulitan</span>
                                    @if(isset($quiz) && $quiz->isDungeon())
                                        <span class="text-[10px] text-purple-600 bg-purple-100 px-1.5 py-0.5 rounded font-extrabold">Wajib Dungeon</span>
                                    @endif
                                </label>
                                <select id="select-tingkat-soal"
                                    class="w-full bg-white border border-gray-300 rounded-lg px-3 py-2 text-xs font-bold text-gray-800 focus:ring-2 focus:ring-purple-500 transition">
                                    <option value="mudah">Mudah</option>
                                    <option value="sedang" selected>Sedang</option>
                                    <option value="sulit">Sulit</option>
                                </select>
                            </div>

                            {{-- 2. BATAS WAKTU --}}
                            <div id="question-timer-wrapper">
                                <label for="select-timer" class="block text-xs font-bold text-gray-700 mb-1.5">
                                    Batas waktu
                                </label>
                                <select id="select-timer"
                                    class="w-full bg-white border border-gray-300 rounded-lg px-3 py-2 text-xs font-semibold text-gray-800 focus:ring-2 focus:ring-blue-500 transition">
                                    <option value="5">5 Detik</option>
                                    <option value="10">10 Detik</option>
                                    <option value="20" selected>20 Detik</option>
                                    <option value="30">30 Detik</option>
                                    <option value="60">1 Menit</option>
                                    <option value="90">1.5 Menit</option>
                                    <option value="120">2 Menit</option>
                                    <option value="240">4 Menit</option>
                                </select>
                            </div>

                            {{-- 3. POIN --}}
                            <div>
                                <label for="input-poin" class="block text-xs font-bold text-gray-700 mb-1.5">
                                    Poin
                                </label>
                                <input type="number" id="input-poin" value="10" min="0" required
                                    class="w-full bg-white border border-gray-300 rounded-lg px-3 py-2 text-xs font-semibold text-gray-800 focus:ring-2 focus:ring-blue-500 transition">
                            </div>
                        </div>

                        <div class="relative flex py-1 items-center">
                            <div class="flex-grow border-t border-slate-200"></div>
                            <span class="flex-shrink mx-2 text-[10px] font-bold text-slate-400 uppercase tracking-wider">Pengaturan Kuis</span>
                            <div class="flex-grow border-t border-slate-200"></div>
                        </div>

                        {{-- 1. JENJANG QUIZ (WAJIB) --}}
                        <div class="bg-blue-50/70 p-3 rounded-xl border border-blue-100">
                            <label class="block text-xs font-bold text-blue-900 mb-1.5 flex items-center gap-1.5">
                                Jenjang Quiz <span class="text-red-500 font-extrabold">*</span>
                            </label>
                            <select name="id_jenjang" id="select-jenjang" required
                                class="w-full bg-white border border-blue-200 rounded-lg px-3 py-2 text-xs font-bold text-blue-950 focus:ring-2 focus:ring-blue-500">
                                <option value="" disabled @selected(!old('id_jenjang', $quiz->kode_jenjang ?? null))>-- Pilih Jenjang (Wajib) --</option>
                                @if(isset($jenjangList) && count($jenjangList) > 0)
                                    @foreach($jenjangList as $j)
                                        <option value="{{ $j->kode_referensi }}" @selected(old('id_jenjang', $quiz->kode_jenjang ?? null) == $j->kode_referensi)>{{ $j->nama_referensi }}</option>
                                    @endforeach
                                @else
                                    <option value="JNJ-SD" @selected(old('id_jenjang', $quiz->kode_jenjang ?? null) === 'JNJ-SD')>SD / Sederajat</option>
                                    <option value="JNJ-SMP" @selected(old('id_jenjang', $quiz->kode_jenjang ?? null) === 'JNJ-SMP')>SMP / Sederajat</option>
                                    <option value="JNJ-SMA" @selected(old('id_jenjang', $quiz->kode_jenjang ?? null) === 'JNJ-SMA')>SMA / SMK / Sederajat</option>
                                @endif
                            </select>
                        </div>

                        {{-- 1.1 TINGKAT KELAS --}}
                        <div class="bg-blue-50/70 p-3 rounded-xl border border-blue-100" id="wrapper-tingkat-kelas">
                            <label class="block text-xs font-bold text-blue-900 mb-1.5 flex items-center justify-between">
                                <span class="flex items-center gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                                    </svg>
                                    Tingkat Kelas <span class="text-red-500 font-extrabold">*</span>
                                </span>
                            </label>
                            <select name="id_tingkat_kelas" id="select-tingkat-kelas" required
                                class="w-full bg-white border border-blue-200 rounded-lg px-3 py-2 text-xs font-bold text-blue-950 focus:ring-2 focus:ring-blue-500">
                                <option value="" disabled @selected(!old('id_tingkat_kelas', $quiz->kode_tingkat_kelas ?? null))>-- Pilih Tingkat Kelas --</option>
                                @if(isset($tingkatKelasList) && count($tingkatKelasList) > 0)
                                    @foreach($tingkatKelasList as $tk)
                                        <option value="{{ $tk->kode_tingkat_kelas }}"
                                            data-jenjang="{{ $tk->kode_jenjang }}"
                                            @selected(old('id_tingkat_kelas', $quiz->kode_tingkat_kelas ?? null) == $tk->kode_tingkat_kelas)>
                                            {{ $tk->nama_tingkat_kelas }}
                                        </option>
                                    @endforeach
                                @endif
                            </select>
                            @if(isset($quiz) && !$quiz->kode_tingkat_kelas)
                                <p class="mt-1 text-[10px] font-semibold text-amber-700">Kuis lama ini belum memiliki tingkat kelas. Pilih kelas yang sesuai sebelum menyimpan.</p>
                            @endif
                        </div>

                        {{-- 1.2 MATA PELAJARAN (MAPEL) --}}
                        <div class="bg-blue-50/70 p-3 rounded-xl border border-blue-100">
                            <label class="block text-xs font-bold text-blue-900 mb-1.5 flex items-center justify-between">
                                <span class="flex items-center gap-1.5">
                                    <svg class="w-3.5 h-3.5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/>
                                    </svg>
                                    Mata Pelajaran (Mapel)
                                </span>
                                <span class="text-[10px] text-blue-500 font-normal">Opsional</span>
                            </label>
                            <select name="id_mapel" id="select-mapel"
                                class="w-full bg-white border border-blue-200 rounded-lg px-3 py-2 text-xs font-bold text-blue-950 focus:ring-2 focus:ring-blue-500">
                                <option value="">-- Pilih Mata Pelajaran --</option>
                                @if(isset($mapelList) && count($mapelList) > 0)
                                    @foreach($mapelList as $m)
                                        <option value="{{ $m->kode_mapel }}"
                                            data-jenjang="{{ $m->kode_jenjang ?? '' }}"
                                            data-name="{{ $m->nama_mapel }}"
                                            @selected(old('id_mapel', $quiz->kode_mapel ?? null) == $m->kode_mapel)>
                                            {{ $m->nama_mapel }}{{ $m->jenjang ? ' (' . $m->jenjang->nama_referensi . ')' : '' }}
                                        </option>
                                    @endforeach
                                @endif
                            </select>
                        </div>

                        @if(isset($guruUsers) && $guruUsers->isNotEmpty())
                            {{-- 1.3 GURU PEMBUAT / PENGAJAR --}}
                            <div class="bg-blue-50/70 p-3 rounded-xl border border-blue-100">
                                <label for="select-pembuat" class="block text-xs font-bold text-blue-900 mb-1.5 flex items-center justify-between">
                                    <span>Guru Pembuat / Pengajar</span>
                                    <span class="text-[10px] text-blue-500 font-normal">Opsional</span>
                                </label>
                                <select name="id_pembuat" id="select-pembuat"
                                    class="w-full bg-white border border-blue-200 rounded-lg px-3 py-2 text-xs font-bold text-blue-950 focus:ring-2 focus:ring-blue-500">
                                    <option value="">{{ isset($quiz) ? '-- Umum / Tanpa Pemilik Guru --' : '-- Otomatis Akun Saat Ini --' }}</option>
                                    @foreach($guruUsers as $gUser)
                                        <option value="{{ $gUser->id_pengguna }}" @selected(old('id_pembuat', $quiz->id_pembuat ?? null) == $gUser->id_pengguna)>
                                            {{ $gUser->nama_pengguna }} ({{ $gUser->email }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        @endif

                        {{-- 1.5 TINGKAT QUIZ --}}
                        <div class="bg-blue-50/70 p-3 rounded-xl border border-blue-100">
                            <label class="block text-xs font-bold text-blue-900 mb-1.5 flex items-center gap-1.5">
Tingkat Quiz
                            </label>
                            <select name="id_tingkatquiz" id="select-tingkat" required
                                class="w-full bg-white border border-blue-200 rounded-lg px-3 py-2 text-xs font-bold text-blue-950 focus:ring-2 focus:ring-blue-500">
                                @if(isset($tingkatQuizList) && count($tingkatQuizList) > 0)
                                    @foreach($tingkatQuizList as $t)
                                        <option value="{{ $t->kode_referensi }}" @selected(old('id_tingkatquiz', $quiz->kode_tingkat_kuis ?? null) == $t->kode_referensi)>{{ $t->nama_referensi }}</option>
                                    @endforeach
                                @else
                                    <option value="TKT-MUDAH" @selected(old('id_tingkatquiz', $quiz->kode_tingkat_kuis ?? 'TKT-MUDAH') === 'TKT-MUDAH')>Mudah</option>
                                    <option value="TKT-SEDANG" @selected(old('id_tingkatquiz', $quiz->kode_tingkat_kuis ?? 'TKT-MUDAH') === 'TKT-SEDANG')>Sedang</option>
                                    <option value="TKT-SULIT" @selected(old('id_tingkatquiz', $quiz->kode_tingkat_kuis ?? 'TKT-MUDAH') === 'TKT-SULIT')>Sulit</option>
                                @endif
                            </select>
                        </div>

                        <div class="bg-blue-50/70 p-3 rounded-xl border border-blue-100">
                            <label for="select-mode-quiz" class="block text-xs font-bold text-blue-950 mb-1.5">Mode pengerjaan</label>
                            <select name="mode_pengerjaan" id="select-mode-quiz" required
                                class="w-full bg-white border border-blue-200 rounded-lg px-3 py-2 text-xs font-bold text-blue-950">
                                <option value="wayground" @selected(old('mode_pengerjaan', $quiz->mode_pengerjaan ?? 'wayground') === 'wayground')>Wayground</option>
                                <option value="biasa" @selected(old('mode_pengerjaan', $quiz->mode_pengerjaan ?? 'wayground') === 'biasa')>Kuis biasa</option>
                            </select>
                            <div id="total-duration-wrapper" class="hidden mt-3">
                                <label for="input-total-duration" class="block text-xs font-semibold text-cyan-950 mb-1">Waktu seluruh kuis (menit)</label>
                                <input type="number" name="durasi_total_menit" id="input-total-duration" min="1" max="360" value="{{ old('durasi_total_menit', $quiz->durasi_total_menit ?? 30) }}" disabled
                                    class="w-full bg-white border border-cyan-200 rounded-lg px-3 py-2 text-xs font-semibold text-cyan-950">
                            </div>
                        </div>

                        {{-- OPSI PREVIEW KUIS UNTUK SISWA --}}
                        <div class="bg-blue-50/70 p-3 rounded-xl border border-blue-200">
                            <label class="block text-xs font-bold text-blue-950 mb-1 flex items-center gap-1.5">
                             Tampilan Info Kuis Siswa
                            </label>
                            <p class="text-[10px] text-blue-800/80 mb-2 leading-relaxed">
                                Pilih rincian yang dapat dilihat siswa pada modal/halaman info sebelum kuis dimulai:
                            </p>
                            <div class="space-y-1.5">
                                <label class="flex items-start gap-2.5 p-2 rounded-lg bg-white border border-indigo-200/70 hover:border-indigo-400 cursor-pointer transition select-none">
                                    <input type="radio" name="opsi_preview" value="lengkap"
                                        @checked(old('opsi_preview', $quiz->opsi_pratinjau ?? 'lengkap') === 'lengkap')
                                        class="mt-0.5 text-indigo-600 focus:ring-indigo-500">
                                    <div class="text-xs">
                                        <span class="font-bold text-slate-800 block">Preview Soal Lengkap</span>
                                        <span class="text-[10px] text-slate-500 block leading-tight mt-0.5">Siswa dapat melihat cuplikan pertanyaan, nomor urut, jenis soal, dan poin.</span>
                                    </div>
                                </label>
                                <label class="flex items-start gap-2.5 p-2 rounded-lg bg-white border border-indigo-200/70 hover:border-indigo-400 cursor-pointer transition select-none">
                                    <input type="radio" name="opsi_preview" value="tipe_saja"
                                        @checked(in_array(old('opsi_preview', $quiz->opsi_pratinjau ?? 'lengkap'), ['tipe_saja', 'ringkas'], true))
                                        class="mt-0.5 text-indigo-600 focus:ring-indigo-500">
                                    <div class="text-xs">
                                        <span class="font-bold text-slate-800 block">Hanya Tipe Soal Saja</span>
                                        <span class="text-[10px] text-slate-500 block leading-tight mt-0.5">Hanya menampilkan ringkasan jenis soal. Soal dirahasiakan sebelum mulai kuis.</span>
                                    </div>
                                </label>
                            </div>
                        </div>

                        {{-- 2. JADWAL MULAI & BATAS WAKTU KADALUARSA --}}
                        <div class="bg-slate-50 p-3 rounded-xl border border-slate-200 space-y-2.5">
                            <label class="block text-xs font-bold text-slate-700 flex items-center gap-1.5">
                                Jadwal &amp; Batas Waktu Kuis / Ujian
                            </label>

                            <div>
                                <label for="input-waktu-mulai" class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">
                                    Jadwal Mulai (Opsional)
                                </label>
                                <input type="datetime-local" id="input-waktu-mulai" name="waktu_mulai"
                                    value="{{ old('waktu_mulai', isset($quiz) && $quiz->waktu_mulai ? $quiz->waktu_mulai->format('Y-m-d\\TH:i') : '') }}"
                                    class="w-full bg-white border border-slate-300 rounded-lg px-2.5 py-1.5 text-xs font-semibold text-slate-800">
                            </div>

                            <div class="pt-1 border-t border-slate-200/80">
                                <div class="flex items-center gap-2 mb-1.5">
                                    <input type="checkbox" id="check-no-expiry" @checked(!isset($quiz) || !$quiz->waktu_kadaluarsa) class="w-4 h-4 text-blue-600 rounded">
                                    <label for="check-no-expiry" class="text-xs font-semibold text-slate-700 cursor-pointer">
                                        Tidak Pernah Kedaluwarsa
                                    </label>
                                </div>

                                <div id="expiry-input-wrapper" class="{{ isset($quiz) && $quiz->waktu_kadaluarsa ? '' : 'hidden' }}">
                                    <label for="input-expiry" class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">
                                        Batas Akhir Pengerjaan
                                    </label>
                                    <input type="datetime-local" id="input-expiry" name="waktu_kadaluarsa" value="{{ old('waktu_kadaluarsa', isset($quiz) && $quiz->waktu_kadaluarsa ? $quiz->waktu_kadaluarsa->format('Y-m-d\\TH:i') : '') }}"
                                        class="w-full bg-white border border-slate-300 rounded-lg px-2.5 py-1.5 text-xs font-semibold text-slate-800">
                                </div>
                            </div>
                        </div>

                        {{-- DESKRIPSI QUIZ --}}
                        <div class="bg-blue-50/70 p-3 rounded-xl border border-blue-200">
                            <label class="block text-xs font-bold text-blue-950 mb-1.5 flex items-center justify-between">
                                <span class="flex items-center gap-1.5">
                                 Deskripsi / Petunjuk
                                </span>
                                <span class="text-[10px] text-blue-700 font-semibold bg-blue-100 px-1.5 py-0.5 rounded">Opsional</span>
                            </label>
                            <textarea name="deskripsi" id="input-deskripsi" rows="3" placeholder="Tuliskan gambaran materi, aturan pengerjaan, atau petunjuk untuk siswa..."
                                class="w-full bg-white border border-blue-300 rounded-lg p-2.5 text-xs font-medium text-blue-950 placeholder-blue-400 focus:ring-2 focus:ring-blue-500 transition resize-none">{{ old('deskripsi', $quiz->deskripsi ?? '') }}</textarea>
                            <p class="text-[10px] text-blue-800/80 mt-1">Ditampilkan di halaman preview sebelum siswa mulai mengerjakan kuis.</p>
                        </div>

                        {{-- COVER / FOTO QUIZ --}}
                        <div class="bg-blue-50/70 p-3 rounded-xl border border-blue-200">
                            <label class="block text-xs font-bold text-blue-950 mb-1.5 flex items-center justify-between">
                                <span class="flex items-center gap-1.5">
                                 Foto Cover Quiz
                                </span>
                                <span class="text-[10px] text-blue-700 font-semibold bg-blue-100 px-1.5 py-0.5 rounded">Opsional</span>
                            </label>

                            <input type="hidden" name="hapus_foto_quiz" id="input-hapus-foto-quiz" value="0">

                            {{-- Preview Container --}}
                            <div id="quiz-cover-preview-wrapper" class="relative rounded-xl overflow-hidden border border-blue-200 bg-white mb-2 aspect-video flex items-center justify-center {{ (isset($quiz) && $quiz->foto_quiz) ? '' : 'hidden' }}">
                                <img id="quiz-cover-preview-img"
                                     src="{{ (isset($quiz) && $quiz->foto_quiz) ? asset('storage/' . $quiz->foto_quiz) : '' }}"
                                     alt="Cover Quiz"
                                     class="w-full h-full object-cover">
                                
                                <button type="button" id="btn-hapus-cover"
                                        class="absolute top-2 right-2 bg-rose-600/90 hover:bg-rose-700 text-white rounded-lg px-2 py-1 text-[11px] font-bold shadow transition flex items-center gap-1"
                                        title="Hapus foto cover">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                    <span>Hapus</span>
                                </button>
                            </div>

                            {{-- File Input / Trigger --}}
                            <label for="input-foto-quiz" class="flex flex-col items-center justify-center border-2 border-dashed border-blue-300 hover:border-blue-500 rounded-xl p-3 bg-white/70 hover:bg-white cursor-pointer transition text-center group">
                                <div class="flex items-center gap-2 text-xs font-bold text-blue-700 group-hover:text-blue-900">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                    <span id="label-foto-quiz-text">{{ (isset($quiz) && $quiz->foto_quiz) ? 'Ganti Foto Cover' : 'Unggah Foto Cover' }}</span>
                                </div>
                                <p class="text-[10px] text-slate-400 mt-1">Rekomendasi rasio 16:9 (PNG, JPG, WebP maks 2MB). Jika kosong, cover default otomatis digunakan.</p>
                                <input type="file" name="foto_quiz" id="input-foto-quiz" accept="image/jpeg,image/png,image/jpg,image/webp" class="hidden">
                            </label>
                        </div>

                        {{-- MODE UJIAN (TOKEN & PENGAMANAN UJIAN) --}}
                        @php
                            $examChecked = old('use_token', isset($quiz) && ($quiz->token_kuis || $quiz->isModeUjian()));
                        @endphp
                        <div class="bg-purple-50/70 p-3 rounded-xl border border-purple-200">
                            <label class="block text-xs font-bold text-purple-950 mb-1.5 flex items-center justify-between">
                                <span class="flex items-center gap-1.5">
                                    Mode Ujian (Token)
                                </span>
                                <span class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-purple-100 text-purple-800">Ketat</span>
                            </label>
                            
                            <div class="flex items-center gap-2 mb-2">
                                <input type="checkbox" name="use_token" value="1" id="check-use-token" @checked($examChecked)
                                    class="w-4 h-4 text-purple-600 rounded focus:ring-purple-500 cursor-pointer">
                                <label for="check-use-token" class="text-xs font-semibold text-purple-900 cursor-pointer select-none">
                                    Aktifkan Mode Ujian (Wajib Token)
                                </label>
                            </div>

                            <div id="token-input-wrapper" class="{{ $examChecked ? '' : 'hidden' }} space-y-2.5 pt-2 border-t border-purple-200/80">
                                <div class="flex items-center gap-2">
                                    <div class="relative flex-1">
                                        <input type="text" name="token" id="input-token"
                                            value="{{ old('token', $quiz->token_kuis ?? '') }}"
                                            placeholder="Contoh: UJIAN26"
                                            maxlength="50"
                                            class="w-full uppercase font-mono tracking-wider bg-white border border-purple-300 rounded-lg px-3 py-1.5 text-xs font-bold text-purple-950 focus:ring-2 focus:ring-purple-500">
                                    </div>
                                    <button type="button" id="btn-generate-token"
                                        class="px-2.5 py-1.5 bg-purple-600 hover:bg-purple-700 text-white rounded-lg text-xs font-bold transition flex items-center gap-1 shrink-0 shadow-sm cursor-pointer"
                                        title="Buat token acak otomatis">
                                        Acak
                                    </button>
                                </div>

                                <div class="p-2 rounded-lg bg-white/80 border border-purple-100 text-[10px] text-purple-900 space-y-1">
                                    <p class="font-bold">Aturan otomatis Mode Ujian:</p>
                                    <ul class="list-disc list-inside space-y-0.5 text-purple-800">
                                        <li>Preview soal dirahasiakan sebelum mulai</li>
                                        <li>Dibatasi maksimal 1x pengerjaan per siswa</li>
                                        <li>Soal terlindungi dari kebocoran ke Dungeon</li>
                                    </ul>
                                </div>

                                <div class="space-y-1.5 pt-1">
                                    <label class="flex items-center gap-2 text-xs font-semibold text-purple-900 cursor-pointer select-none">
                                        <input type="hidden" name="acak_soal" value="0">
                                        <input type="checkbox" name="acak_soal" value="1"
                                            @checked(old('acak_soal', isset($quiz) ? ($quiz->acak_soal ?? $quiz->isModeUjian()) : true))
                                            class="w-3.5 h-3.5 text-purple-600 rounded">
                                        <span>Acak urutan soal per siswa</span>
                                    </label>
                                    <label class="flex items-center gap-2 text-xs font-semibold text-purple-900 cursor-pointer select-none">
                                        <input type="hidden" name="tampilkan_hasil_ujian" value="0">
                                        <input type="checkbox" name="tampilkan_hasil_ujian" value="1"
                                            @checked(old('tampilkan_hasil_ujian', isset($quiz) ? ($quiz->tampilkan_hasil_ujian ?? true) : true))
                                            class="w-3.5 h-3.5 text-purple-600 rounded">
                                        <span>Tampilkan evaluasi jawaban setelah selesai</span>
                                    </label>
                                </div>
                            </div>
                        </div>

                    </div>
                </div>

                {{-- Action Footer Buttons --}}
                <div class="p-4 border-t border-gray-200 grid grid-cols-2 gap-2 bg-gray-50">
                    <button type="button" id="btn-delete-soal"
                        class="py-2 px-3 bg-gray-200 hover:bg-red-100 hover:text-red-700 text-gray-700 font-bold text-xs rounded-lg transition text-center">
                        Hapus Soal
                    </button>
                    <button type="button" id="btn-duplicate-soal"
                        class="py-2 px-3 bg-white hover:bg-gray-100 border border-gray-300 text-gray-700 font-bold text-xs rounded-lg transition text-center shadow-sm">
                        Gandakan
                    </button>
                </div>
            </aside>

        </div>

        {{-- Container tersembunyi untuk input soal yang akan dikirim saat submit form --}}
        <div id="hidden-inputs-container"></div>
    </form>

    {{-- MODAL PICKER BANK SOAL --}}
    <div id="modalBankSoal" class="fixed inset-0 z-50 hidden flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
        <div class="bg-white rounded-3xl border-2 border-[#DCEFFF] max-w-3xl w-full max-h-[90vh] flex flex-col shadow-2xl overflow-hidden">
            {{-- Modal Header --}}
            <div class="p-5 border-b border-slate-100 flex items-center justify-between bg-gradient-to-r from-sky-50 via-white to-sky-50">
                <div class="flex items-center gap-3">
                    <span class="w-10 h-10 rounded-2xl bg-[#007FBE] text-white flex items-center justify-center text-lg font-bold shadow-xs">
                        📚
                    </span>
                    <div>
                        <h3 class="text-base font-extrabold text-slate-900">Ambil Soal dari Bank Soal</h3>
                        <p class="text-xs text-slate-500">Pilih pertanyaan untuk disalin ke kuis ini. Soal yang sudah ada di kuis otomatis dilewati.</p>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <a href="{{ route('soal.create') }}" target="_blank"
                        class="hidden sm:inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-sky-200 bg-sky-50 hover:bg-sky-100 text-[#007FBE] text-xs font-bold transition">
                        <span>+ Buat Soal di Bank</span>
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                    </a>
                    <button type="button" id="closeModalBankSoalBtn" class="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 font-bold flex items-center justify-center cursor-pointer transition">
                        ✕
                    </button>
                </div>
            </div>

            {{-- Modal Filter Bar --}}
            <div class="p-4 bg-slate-50 border-b border-slate-200/80 space-y-3">
                <div class="flex flex-col sm:flex-row sm:items-center gap-2.5">
                    <div class="relative flex-1">
                        <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-slate-400">🔍</span>
                        <input type="text" id="bankModalSearch" placeholder="Cari pertanyaan, kode soal, atau kunci jawaban..."
                            class="w-full pl-9 pr-3 py-2 rounded-xl border border-slate-200 bg-white text-xs font-bold text-slate-800 focus:outline-none focus:border-[#007FBE]">
                    </div>

                    <div class="flex items-center gap-2">
                        <select id="bankModalMapel"
                            class="px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs font-bold text-slate-700 focus:outline-none focus:border-[#007FBE]">
                            <option value="">Semua Mapel</option>
                            @if(isset($mapelList))
                                @foreach($mapelList as $mpl)
                                    <option value="{{ $mpl->kode_mapel }}"
                                        data-jenjang="{{ $mpl->kode_jenjang ?? '' }}"
                                        data-name="{{ $mpl->nama_mapel }}"
                                        @selected(isset($quiz) && $quiz->kode_mapel == $mpl->kode_mapel)>{{ $mpl->nama_mapel }}</option>
                                @endforeach
                            @endif
                        </select>

                        <select id="bankModalJenjang"
                            class="px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs font-bold text-slate-700 focus:outline-none focus:border-[#007FBE]">
                            <option value="">Semua Jenjang</option>
                            @if(isset($jenjangList))
                                @foreach($jenjangList as $jj)
                                    <option value="{{ $jj->kode_referensi }}" @selected(isset($quiz) && $quiz->kode_jenjang == $jj->kode_referensi)>{{ $jj->nama_referensi }}</option>
                                @endforeach
                            @endif
                        </select>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2.5 pt-1 border-t border-slate-200/60">
                    <div class="flex flex-wrap items-center gap-2">
                        <div class="flex items-center gap-1.5">
                            <span class="text-[11px] font-black uppercase tracking-wider text-slate-500">Sumber:</span>
                            <select id="bankModalSumber"
                                class="px-2.5 py-1 rounded-xl border border-slate-200 bg-white text-xs font-bold text-slate-700 focus:outline-none focus:border-[#007FBE] cursor-pointer">
                                <option value="bank">Bank Soal Saja</option>
                                <option value="all">Semua Soal (Bank &amp; Kuis)</option>
                                <option value="quiz">Kuis Lain Saja</option>
                            </select>
                        </div>

                        <select id="bankModalKategori"
                            class="px-2.5 py-1 rounded-xl border border-slate-200 bg-white text-xs font-bold text-slate-700 focus:outline-none focus:border-[#007FBE] cursor-pointer">
                            <option value="all">Semua Peruntukan</option>
                            <option value="umum">Bank Umum / Latihan</option>
                            <option value="ujian">Khusus Ujian (Rahasia)</option>
                        </select>

                        <label class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl border border-slate-200 bg-white text-[11px] font-bold text-slate-700 cursor-pointer select-none">
                            <input type="checkbox" id="bankModalUnusedOnly" class="rounded text-[#007FBE] focus:ring-0 w-3.5 h-3.5">
                            <span>Belum Pernah Dipakai</span>
                        </label>
                    </div>

                    <div class="flex items-center gap-1.5">
                        <span class="text-[11px] font-black uppercase tracking-wider text-slate-500">Tingkat:</span>
                        <button type="button" class="bank-tingkat-chip px-2.5 py-0.5 rounded-full text-[11px] font-extrabold border bg-[#007FBE] text-white border-[#007FBE] cursor-pointer" data-value="">Semua</button>
                        <button type="button" class="bank-tingkat-chip px-2.5 py-0.5 rounded-full text-[11px] font-extrabold border bg-white text-slate-600 border-slate-200 hover:bg-slate-50 cursor-pointer" data-value="mudah">Mudah</button>
                        <button type="button" class="bank-tingkat-chip px-2.5 py-0.5 rounded-full text-[11px] font-extrabold border bg-white text-slate-600 border-slate-200 hover:bg-slate-50 cursor-pointer" data-value="sedang">Sedang</button>
                        <button type="button" class="bank-tingkat-chip px-2.5 py-0.5 rounded-full text-[11px] font-extrabold border bg-white text-slate-600 border-slate-200 hover:bg-slate-50 cursor-pointer" data-value="sulit">Sulit</button>
                    </div>
                </div>
            </div>

            {{-- Modal Body: Scrollable List of Bank Soal --}}
            <div class="flex-1 overflow-y-auto p-4 space-y-3" id="bankModalListContainer">
                <div class="py-12 text-center text-slate-400">
                    <div class="animate-spin w-8 h-8 border-4 border-[#007FBE] border-t-transparent rounded-full mx-auto mb-2"></div>
                    <p class="text-xs font-bold">Memuat bank soal...</p>
                </div>
            </div>

            {{-- Modal Footer --}}
            <div class="p-4 border-t border-slate-200 bg-slate-50 flex items-center justify-between">
                <div class="text-xs font-extrabold text-slate-700" id="bankModalSelectedCount">
                    0 soal dipilih
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" id="cancelModalBankSoalBtn"
                        class="px-4 py-2 rounded-xl border border-slate-200 bg-white text-slate-600 font-bold text-xs hover:bg-slate-100 transition cursor-pointer">
                        Batal
                    </button>
                    <button type="button" id="importBankSoalSubmitBtn"
                        class="px-5 py-2 rounded-xl bg-[#007FBE] hover:bg-[#00689E] text-white font-extrabold text-xs shadow-[0_3px_0_#005580] transition disabled:opacity-50 disabled:pointer-events-none cursor-pointer"
                        disabled>
                        Masukkan Soal Terpilih
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- ==================== JAVASCRIPT STATE & EVENT LOGIC ==================== --}}
    <script>
        // Data State Soal
        let soalList = @json($questions ?? []);
        if (soalList.length === 0) {
            soalList = [{
                jenis_soal: "kuis",
                pertanyaan: "",
                timer: "20",
                poin: 10,
                jawaban_singkat: "",
                pilihan: [
                    { label: "A", teks: "", is_correct: 0 },
                    { label: "B", teks: "", is_correct: 0 },
                    { label: "C", teks: "", is_correct: 0 },
                    { label: "D", teks: "", is_correct: 0 },
                ]
            }];
        }
        // Inisialisasi foto_soal jika belum ada
        soalList.forEach(s => { if (s.foto_soal === undefined) s.foto_soal = null; });
        let currentIndex = 0;
        // Map: index soal => File object (untuk gambar yang dipilih tapi belum diupload)
        const fotoFiles = {};
        // Map: index soal => URL preview (objectURL atau URL dari server)
        const fotoPreviews = {};

        // Element references
        const thumbContainer = document.getElementById('thumb-container');
        const inputPertanyaan = document.getElementById('input-pertanyaan');
        const selectJenisSoal = document.getElementById('select-jenis-soal');
        const selectTingkatSoal = document.getElementById('select-tingkat-soal');
        const selectTimer = document.getElementById('select-timer');
        const selectModeQuiz = document.getElementById('select-mode-quiz');
        const totalDurationWrapper = document.getElementById('total-duration-wrapper');
        const inputTotalDuration = document.getElementById('input-total-duration');
        const questionTimerWrapper = document.getElementById('question-timer-wrapper');
        const inputPoin = document.getElementById('input-poin');
        const countBadge = document.getElementById('total-soal-count');
        const hiddenInputs = document.getElementById('hidden-inputs-container');

        const choicesGridContainer = document.getElementById('choices-grid-container');
        const isianSingkatContainer = document.getElementById('isian-singkat-container');
        const inputJawabanSingkat = document.getElementById('input-jawaban-singkat');
        
        const checkNoExpiry = document.getElementById('check-no-expiry');
        const expiryInputWrapper = document.getElementById('expiry-input-wrapper');
        const inputExpiry = document.getElementById('input-expiry');

        // Upload elements
        const fileInputsContainer = document.getElementById('file-inputs-container');
        const uploadDropzone    = document.getElementById('upload-dropzone');
        const uploadPlaceholder = document.getElementById('upload-placeholder');
        const uploadPreview     = document.getElementById('upload-preview');
        const previewImg        = document.getElementById('preview-img');
        const previewFilename   = document.getElementById('preview-filename');
        const uploadError       = document.getElementById('upload-error');

        const ALLOWED_TYPES = ['image/jpeg','image/png','image/jpg','image/webp'];
        const MAX_SIZE_MB   = 2;

        /** Kembalikan atau buat <input type=file> untuk soal index idx */
        function getOrCreateFileInput(idx) {
            let el = document.getElementById(`file-input-soal-${idx}`);
            if (!el) {
                el = document.createElement('input');
                el.type = 'file';
                el.id   = `file-input-soal-${idx}`;
                el.name = `soal_foto[${idx}]`;
                el.accept = 'image/jpeg,image/png,image/jpg,image/webp';
                el.className = 'sr-only';
                el.addEventListener('change', () => onFileSelected(el, idx));
                fileInputsContainer.appendChild(el);
            }
            return el;
        }

        /** Dipanggil saat dropzone diklik */
        function triggerFileInput() {
            getOrCreateFileInput(currentIndex).click();
        }

        /** Validasi & proses file yang dipilih */
        function onFileSelected(input, idx) {
            const file = input.files[0];
            if (!file) return;

            if (!ALLOWED_TYPES.includes(file.type)) {
                showUploadError('Format tidak didukung. Gunakan JPG, PNG, atau WEBP.');
                input.value = '';
                return;
            }
            if (file.size > MAX_SIZE_MB * 1024 * 1024) {
                showUploadError(`Ukuran file terlalu besar. Maksimal ${MAX_SIZE_MB}MB.`);
                input.value = '';
                return;
            }

            hideUploadError();
            const objectUrl = URL.createObjectURL(file);
            fotoFiles[idx]    = file;
            fotoPreviews[idx] = objectUrl;
            soalList[idx].foto_soal = file.name;
            if (idx === currentIndex) showImagePreview(objectUrl, file.name);
            renderThumbnails();
        }

        function showImagePreview(src, name) {
            previewImg.src       = src;
            previewFilename.textContent = name;
            uploadPlaceholder.classList.add('hidden');
            uploadPreview.classList.remove('hidden');
            uploadDropzone.classList.add('bg-white');
        }

        function clearImagePreview() {
            previewImg.src = '';
            previewFilename.textContent = '';
            uploadPlaceholder.classList.remove('hidden');
            uploadPreview.classList.add('hidden');
            uploadDropzone.classList.remove('bg-white');
        }

        /** Hapus gambar soal aktif */
        function removeCurrentImage(e) {
            e.stopPropagation();
            const idx = currentIndex;
            // Revoke objectURL agar tidak memory leak
            if (fotoPreviews[idx] && fotoPreviews[idx].startsWith('blob:')) {
                URL.revokeObjectURL(fotoPreviews[idx]);
            }
            delete fotoFiles[idx];
            delete fotoPreviews[idx];
            soalList[idx].foto_soal = null;
            // Reset file input
            const el = document.getElementById(`file-input-soal-${idx}`);
            if (el) el.value = '';
            clearImagePreview();
            renderThumbnails();
        }

        function showUploadError(msg) {
            uploadError.textContent = msg;
            uploadError.classList.remove('hidden');
        }
        function hideUploadError() {
            uploadError.classList.add('hidden');
        }

        // Drag & Drop
        function handleDragOver(e) {
            e.preventDefault();
            uploadDropzone.classList.add('border-white', 'bg-white/95');
        }
        function handleDragLeave(e) {
            uploadDropzone.classList.remove('border-white', 'bg-white/95');
        }
        function handleDrop(e) {
            e.preventDefault();
            uploadDropzone.classList.remove('border-white', 'bg-white/95');
            const file = e.dataTransfer.files[0];
            if (!file) return;
            const input = getOrCreateFileInput(currentIndex);
            // Inject file via DataTransfer
            try {
                const dt = new DataTransfer();
                dt.items.add(file);
                input.files = dt.files;
                onFileSelected(input, currentIndex);
            } catch(err) {
                // Fallback: langsung proses file object
                onFileSelected({ files: [file], value: '' }, currentIndex);
            }
        }

        function updateModeSettings() {
            const isClassicMode = selectModeQuiz.value === 'biasa';
            totalDurationWrapper.classList.toggle('hidden', !isClassicMode);
            inputTotalDuration.disabled = !isClassicMode;
            inputTotalDuration.required = isClassicMode;
            questionTimerWrapper.classList.toggle('hidden', isClassicMode);
        }

        selectModeQuiz.addEventListener('change', updateModeSettings);
        updateModeSettings();

        // Toggle Expiry Input
        checkNoExpiry.addEventListener('change', () => {
            if (checkNoExpiry.checked) {
                expiryInputWrapper.classList.add('hidden');
                inputExpiry.value = '';
            } else {
                expiryInputWrapper.classList.remove('hidden');
            }
        });

        // Toggle Token Input
        const checkUseToken = document.getElementById('check-use-token');
        const tokenInputWrapper = document.getElementById('token-input-wrapper');
        const inputToken = document.getElementById('input-token');
        const btnGenerateToken = document.getElementById('btn-generate-token');

        function generateRandomToken() {
            const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
            let res = '';
            for (let i = 0; i < 6; i++) {
                res += chars.charAt(Math.floor(Math.random() * chars.length));
            }
            if (inputToken) {
                inputToken.value = res;
            }
        }

        if (checkUseToken) {
            const previewTipeSajaRadio = document.querySelector('input[name="opsi_preview"][value="tipe_saja"]');
            const syncExamPreviewState = () => {
                if (checkUseToken.checked) {
                    tokenInputWrapper.classList.remove('hidden');
                    if (inputToken && !inputToken.value.trim()) {
                        generateRandomToken();
                    }
                    if (previewTipeSajaRadio) {
                        previewTipeSajaRadio.checked = true;
                    }
                } else {
                    tokenInputWrapper.classList.add('hidden');
                }
            };
            checkUseToken.addEventListener('change', syncExamPreviewState);
            syncExamPreviewState();
        }

        if (btnGenerateToken) {
            btnGenerateToken.addEventListener('click', generateRandomToken);
        }

        // Cover Quiz Image Preview & Removal
        const inputFotoQuiz = document.getElementById('input-foto-quiz');
        const previewCoverWrapper = document.getElementById('quiz-cover-preview-wrapper');
        const previewCoverImg = document.getElementById('quiz-cover-preview-img');
        const btnHapusCover = document.getElementById('btn-hapus-cover');
        const inputHapusFotoQuiz = document.getElementById('input-hapus-foto-quiz');
        const labelFotoQuizText = document.getElementById('label-foto-quiz-text');

        if (inputFotoQuiz) {
            inputFotoQuiz.addEventListener('change', function(e) {
                const file = this.files[0];
                if (file) {
                    const reader = new FileReader();
                    reader.onload = function(evt) {
                        previewCoverImg.src = evt.target.result;
                        previewCoverWrapper.classList.remove('hidden');
                        if (inputHapusFotoQuiz) inputHapusFotoQuiz.value = '0';
                        if (labelFotoQuizText) labelFotoQuizText.textContent = 'Ganti Foto Cover';
                    };
                    reader.readAsDataURL(file);
                }
            });
        }

        if (btnHapusCover) {
            btnHapusCover.addEventListener('click', function(e) {
                e.preventDefault();
                if (inputFotoQuiz) inputFotoQuiz.value = '';
                previewCoverImg.src = '';
                previewCoverWrapper.classList.add('hidden');
                if (inputHapusFotoQuiz) inputHapusFotoQuiz.value = '1';
                if (labelFotoQuizText) labelFotoQuizText.textContent = 'Unggah Foto Cover';
            });
        }

        // Render Thumbnails pada sidebar
        function renderThumbnails() {
            thumbContainer.innerHTML = '';
            countBadge.innerText = `${soalList.length} Kuis`;

            soalList.forEach((soal, idx) => {
                const isActive = idx === currentIndex;
                const card = document.createElement('div');
                card.className = `thumb-card p-2 rounded-lg bg-gray-50 border border-gray-200 cursor-pointer relative group transition ${isActive ? 'active' : 'hover:bg-gray-100'}`;

                let badgeJenis = 'Kuis';
                if (soal.jenis_soal === 'true_false') badgeJenis = 'B/S';
                if (soal.jenis_soal === 'isian_singkat') badgeJenis = 'Isian';

                card.innerHTML = `
                    <div class="flex items-center justify-between text-[10px] font-bold text-gray-500 mb-1">
                        <span>${idx + 1}. ${badgeJenis}</span>
                        <span>⏱️ ${soal.timer}s</span>
                    </div>
                    <div class="h-16 bg-gradient-to-br from-blue-600 to-blue-700 rounded p-1.5 flex flex-col justify-between shadow-inner">
                        <div class="bg-white/90 rounded text-[9px] font-bold text-gray-700 px-1 truncate">
                            ${soal.pertanyaan || ((soal.foto_soal || (typeof fotoPreviews !== 'undefined' && fotoPreviews[idx])) ? '🖼️ [Gambar Soal]' : 'Pertanyaan...')}
                        </div>
                        <div class="grid grid-cols-4 gap-0.5">
                            <div class="h-1 rounded-sm ${soal.pilihan[0] && soal.pilihan[0].is_correct ? 'bg-emerald-400' : 'bg-red-400'}"></div>
                            <div class="h-1 rounded-sm ${soal.pilihan[1] && soal.pilihan[1].is_correct ? 'bg-emerald-400' : 'bg-blue-400'}"></div>
                            <div class="h-1 rounded-sm ${soal.pilihan[2] && soal.pilihan[2].is_correct ? 'bg-emerald-400' : 'bg-yellow-400'}"></div>
                            <div class="h-1 rounded-sm ${soal.pilihan[3] && soal.pilihan[3].is_correct ? 'bg-emerald-400' : 'bg-green-400'}"></div>
                        </div>
                    </div>
                `;

                card.addEventListener('click', () => {
                    saveCurrentState();
                    currentIndex = idx;
                    loadCurrentState();
                    renderThumbnails();
                });

                thumbContainer.appendChild(card);
            });
        }

        // Simpan state aktif dari form ke array JS
        function saveCurrentState() {
            if (!soalList[currentIndex]) return;

            soalList[currentIndex].pertanyaan = inputPertanyaan.value;
            soalList[currentIndex].timer = selectTimer.value;
            soalList[currentIndex].poin = parseInt(inputPoin.value) || 0;
            soalList[currentIndex].jenis_soal = selectJenisSoal.value;
            if (selectTingkatSoal) {
                soalList[currentIndex].tingkat_soal = selectTingkatSoal.value;
            }
            soalList[currentIndex].jawaban_singkat = inputJawabanSingkat.value;
            // foto_soal sudah di-sync langsung di onFileSelected/removeCurrentImage

            for (let i = 0; i < 4; i++) {
                const ansInput = document.getElementById(`ans-text-${i}`);
                if (ansInput && soalList[currentIndex].pilihan[i]) {
                    soalList[currentIndex].pilihan[i].teks = ansInput.value;
                }
            }
        }

        // Load data state aktif ke UI form
        function loadCurrentState() {
            const currentSoal = soalList[currentIndex];
            if (!currentSoal) return;

            const labelSoalAktif = document.getElementById('label-soal-aktif');
            if (labelSoalAktif) labelSoalAktif.textContent = `Soal #${currentIndex + 1}`;

            inputPertanyaan.value = currentSoal.pertanyaan || '';
            selectTimer.value = currentSoal.timer || '20';
            inputPoin.value = currentSoal.poin !== undefined ? currentSoal.poin : 10;
            selectJenisSoal.value = currentSoal.jenis_soal || 'kuis';
            if (selectTingkatSoal) {
                selectTingkatSoal.value = currentSoal.tingkat_soal || 'sedang';
            }
            inputJawabanSingkat.value = currentSoal.jawaban_singkat || '';

            // Restore foto state untuk soal aktif
            getOrCreateFileInput(currentIndex); // pastikan input sudah ada
            hideUploadError();
            if (fotoPreviews[currentIndex]) {
                showImagePreview(fotoPreviews[currentIndex], soalList[currentIndex].foto_soal || '');
            } else {
                clearImagePreview();
            }
            // Handle UI per Jenis Soal
            if (currentSoal.jenis_soal === 'isian_singkat') {
                choicesGridContainer.classList.add('hidden');
                isianSingkatContainer.classList.remove('hidden');
            } else if (currentSoal.jenis_soal === 'true_false') {
                choicesGridContainer.classList.remove('hidden');
                isianSingkatContainer.classList.add('hidden');
                document.getElementById('choice-wrapper-2').classList.add('hidden');
                document.getElementById('choice-wrapper-3').classList.add('hidden');
                document.getElementById('ans-text-0').value = 'Benar';
                document.getElementById('ans-text-1').value = 'Salah';
            } else {
                choicesGridContainer.classList.remove('hidden');
                isianSingkatContainer.classList.add('hidden');
                document.getElementById('choice-wrapper-2').classList.remove('hidden');
                document.getElementById('choice-wrapper-3').classList.remove('hidden');
            }

            if (currentSoal.jenis_soal !== 'isian_singkat') {
                currentSoal.pilihan.forEach((pil, i) => {
                    const ansInput = document.getElementById(`ans-text-${i}`);
                    const btnToggle = document.querySelector(`.btn-toggle-correct[data-index="${i}"]`);
                    if (!btnToggle) return;
                    const card = btnToggle.closest('.answer-card');
                    const checkIcon = btnToggle.querySelector('.check-icon');

                    if (ansInput) ansInput.value = pil.teks || '';

                    if (pil.is_correct === 1) {
                        card.classList.add('is-correct-card');
                        btnToggle.classList.add('bg-[#26890C]', 'border-[#26890C]');
                        checkIcon.classList.remove('opacity-0');
                    } else {
                        card.classList.remove('is-correct-card');
                        btnToggle.classList.remove('bg-[#26890C]', 'border-[#26890C]');
                        checkIcon.classList.add('opacity-0');
                    }
                });
            }
        }

        // Toggle Jenis Soal
        selectJenisSoal.addEventListener('change', () => {
            const val = selectJenisSoal.value;
            soalList[currentIndex].jenis_soal = val;
            if (val === 'true_false') {
                soalList[currentIndex].pilihan[0].teks = 'Benar';
                soalList[currentIndex].pilihan[1].teks = 'Salah';
                soalList[currentIndex].pilihan[2].teks = '';
                soalList[currentIndex].pilihan[2].is_correct = 0;
                soalList[currentIndex].pilihan[3].teks = '';
                soalList[currentIndex].pilihan[3].is_correct = 0;
            }
            loadCurrentState();
            renderThumbnails();
        });

        // Toggle Tingkat Soal
        if (selectTingkatSoal) {
            selectTingkatSoal.addEventListener('change', () => {
                if (soalList[currentIndex]) {
                    soalList[currentIndex].tingkat_soal = selectTingkatSoal.value;
                }
            });
        }

        // Toggle Jawaban Benar
        document.querySelectorAll('.btn-toggle-correct').forEach(btn => {
            btn.addEventListener('click', (e) => {
                const idx = parseInt(btn.dataset.index);

                // Set only this answer as correct
                soalList[currentIndex].pilihan.forEach((p, i) => {
                    p.is_correct = (i === idx) ? (p.is_correct === 1 ? 0 : 1) : 0;
                });

                loadCurrentState();
                renderThumbnails();
            });
        });

        // Event listeners input real-time sync to thumbnail
        inputPertanyaan.addEventListener('input', () => {
            soalList[currentIndex].pertanyaan = inputPertanyaan.value;
            renderThumbnails();
        });

        selectTimer.addEventListener('change', () => {
            soalList[currentIndex].timer = selectTimer.value;
            renderThumbnails();
        });

        inputPoin.addEventListener('input', () => {
            soalList[currentIndex].poin = parseInt(inputPoin.value) || 0;
        });

        inputJawabanSingkat.addEventListener('input', () => {
            soalList[currentIndex].jawaban_singkat = inputJawabanSingkat.value;
        });

        for (let i = 0; i < 4; i++) {
            const el = document.getElementById(`ans-text-${i}`);
            if (el) {
                el.addEventListener('input', (e) => {
                    soalList[currentIndex].pilihan[i].teks = e.target.value;
                });
            }
        }

        // Tombol Tambah Soal
        document.getElementById('btn-add-soal').addEventListener('click', () => {
            saveCurrentState();
            soalList.push({
                jenis_soal: "kuis",
                pertanyaan: "",
                timer: "20",
                poin: 10,
                jawaban_singkat: "",
                pilihan: [
                    { label: "A", teks: "", is_correct: 0 },
                    { label: "B", teks: "", is_correct: 0 },
                    { label: "C", teks: "", is_correct: 0 },
                    { label: "D", teks: "", is_correct: 0 },
                ]
            });
            currentIndex = soalList.length - 1;
            loadCurrentState();
            renderThumbnails();
        });

        // Tombol Hapus Soal
        document.getElementById('btn-delete-soal').addEventListener('click', () => {
            if (soalList.length <= 1) {
                alert('Quiz minimal harus memiliki 1 soal!');
                return;
            }
            soalList.splice(currentIndex, 1);
            if (currentIndex >= soalList.length) {
                currentIndex = soalList.length - 1;
            }
            loadCurrentState();
            renderThumbnails();
        });

        // Tombol Gandakan Soal
        document.getElementById('btn-duplicate-soal').addEventListener('click', () => {
            saveCurrentState();
            const copy = JSON.parse(JSON.stringify(soalList[currentIndex]));
            soalList.splice(currentIndex + 1, 0, copy);
            currentIndex++;
            loadCurrentState();
            renderThumbnails();
        });

        // Prepare Submit Form (Populate hidden inputs)
        const formQuiz = document.getElementById('form-quiz');
        const inputActionType = document.getElementById('input-action-type');
        const btnSaveDraft = document.getElementById('btn-save-draft');
        const btnSubmitForm = document.getElementById('btn-submit-form');

        if (btnSaveDraft) {
            btnSaveDraft.addEventListener('click', () => {
                inputActionType.value = 'draft';
                if (typeof formQuiz.requestSubmit === 'function') {
                    formQuiz.requestSubmit();
                } else {
                    formQuiz.submit();
                }
            });
        }

        if (btnSubmitForm) {
            btnSubmitForm.addEventListener('click', () => {
                inputActionType.value = 'publish';
            });
        }

        formQuiz.addEventListener('submit', (e) => {
            saveCurrentState();
            const isDraft = inputActionType.value === 'draft';

            // Check Judul
            const judul = document.getElementById('judul-quiz').value.trim();
            if (!judul) {
                alert('Harap isi judul kuis!');
                document.getElementById('judul-quiz').focus();
                e.preventDefault();
                return;
            }

            // Check Jenjang
            const selectJenjang = document.getElementById('select-jenjang');
            if (!selectJenjang.value) {
                alert('Harap pilih Jenjang Quiz terlebih dahulu!');
                selectJenjang.focus();
                e.preventDefault();
                return;
            }

            if (!isDraft) {
                // Check Token
                if (checkUseToken && checkUseToken.checked) {
                    if (!inputToken || !inputToken.value.trim()) {
                        alert('Harap masukkan token kuis atau matikan opsi token!');
                        if (inputToken) inputToken.focus();
                        e.preventDefault();
                        return;
                    }
                }

                // Check mode biasa durasi
                if (selectModeQuiz && selectModeQuiz.value === 'biasa') {
                    if (!inputTotalDuration || !inputTotalDuration.value || parseInt(inputTotalDuration.value) < 1) {
                        alert('Harap tentukan total durasi pengerjaan kuis!');
                        if (inputTotalDuration) inputTotalDuration.focus();
                        e.preventDefault();
                        return;
                    }
                }

                let valid = true;
                let firstErrorIdx = -1;
                let firstErrorMsg = '';

                for (let i = 0; i < soalList.length; i++) {
                    const s = soalList[i];
                    const noSoal = i + 1;

                    const hasFoto = Boolean(s.foto_soal || (typeof fotoFiles !== 'undefined' && fotoFiles[i]) || (typeof fotoPreviews !== 'undefined' && fotoPreviews[i]));
                    const hasText = Boolean(s.pertanyaan && s.pertanyaan.trim());

                    if (!hasText && !hasFoto) {
                        firstErrorMsg = `⚠️ Kesalahan pada Soal #${noSoal}:\nTeks pertanyaan atau gambar soal wajib diisi sebelum kuis dipublikasikan!`;
                        firstErrorIdx = i;
                        valid = false;
                        break;
                    }

                    if (s.jenis_soal === 'isian_singkat') {
                        if (!s.jawaban_singkat || !s.jawaban_singkat.trim()) {
                            firstErrorMsg = `⚠️ Kesalahan pada Soal #${noSoal} (Isian Singkat):\nKunci jawaban isian singkat wajib diisi!`;
                            firstErrorIdx = i;
                            valid = false;
                            break;
                        }
                    } else {
                        const availableChoices = s.jenis_soal === 'true_false' ? s.pilihan.slice(0, 2) : s.pilihan;
                        const filledChoices = availableChoices.filter(p => p.teks && p.teks.trim());
                        const correctChoices = filledChoices.filter(p => p.is_correct === 1);

                        if (s.jenis_soal === 'kuis' && filledChoices.length < 2) {
                            firstErrorMsg = `⚠️ Kesalahan pada Soal #${noSoal} (Pilihan Ganda):\nHarus mengisi minimal 2 pilihan jawaban yang valid!`;
                            firstErrorIdx = i;
                            valid = false;
                            break;
                        }

                        if (correctChoices.length !== 1) {
                            firstErrorMsg = `⚠️ Kesalahan pada Soal #${noSoal}:\nHarap tentukan tepat 1 jawaban yang benar (ceklis hijau) pada pilihan yang terisi!`;
                            firstErrorIdx = i;
                            valid = false;
                            break;
                        }
                    }
                }

                if (!valid) {
                    alert(firstErrorMsg);
                    if (firstErrorIdx !== -1) {
                        saveCurrentState();
                        currentIndex = firstErrorIdx;
                        loadCurrentState();
                        renderThumbnails();
                        setTimeout(() => {
                            if (inputPertanyaan) inputPertanyaan.focus();
                        }, 100);
                    }
                    e.preventDefault();
                    return;
                }
            }

            // Generate hidden input fields
            hiddenInputs.innerHTML = '';
            soalList.forEach((soal, sIdx) => {
                // Input Jenis Soal
                const inputJenis = document.createElement('input');
                inputJenis.type = 'hidden';
                inputJenis.name = `soal[${sIdx}][jenis_soal]`;
                inputJenis.value = soal.jenis_soal;
                hiddenInputs.appendChild(inputJenis);

                // Input Tingkat Soal
                const inputTingkat = document.createElement('input');
                inputTingkat.type = 'hidden';
                inputTingkat.name = `soal[${sIdx}][tingkat_soal]`;
                inputTingkat.value = soal.tingkat_soal || 'sedang';
                hiddenInputs.appendChild(inputTingkat);

                // Input Parent Soal ID (jika disalin dari Bank Soal)
                if (soal.parent_soal_id) {
                    const inputParent = document.createElement('input');
                    inputParent.type = 'hidden';
                    inputParent.name = `soal[${sIdx}][parent_soal_id]`;
                    inputParent.value = soal.parent_soal_id;
                    hiddenInputs.appendChild(inputParent);
                }

                // Input Foto Soal (jika sudah ada foto yang tersimpan sebelumnya di server)
                if (soal.foto_soal) {
                    const inputFoto = document.createElement('input');
                    inputFoto.type = 'hidden';
                    inputFoto.name = `soal[${sIdx}][foto_soal]`;
                    inputFoto.value = soal.foto_soal;
                    hiddenInputs.appendChild(inputFoto);
                }

                // Input Pertanyaan
                const inputP = document.createElement('input');
                inputP.type = 'hidden';
                inputP.name = `soal[${sIdx}][pertanyaan]`;
                inputP.value = soal.pertanyaan;
                hiddenInputs.appendChild(inputP);

                // Input Poin
                const inputPoinHidden = document.createElement('input');
                inputPoinHidden.type = 'hidden';
                inputPoinHidden.name = `soal[${sIdx}][poin]`;
                inputPoinHidden.value = soal.poin;
                hiddenInputs.appendChild(inputPoinHidden);

                const inputDurasi = document.createElement('input');
                inputDurasi.type = 'hidden';
                inputDurasi.name = `soal[${sIdx}][durasi_detik]`;
                inputDurasi.value = soal.timer;
                hiddenInputs.appendChild(inputDurasi);

                if (soal.jenis_soal === 'isian_singkat') {
                    const inputSingkat = document.createElement('input');
                    inputSingkat.type = 'hidden';
                    inputSingkat.name = `soal[${sIdx}][jawaban_singkat]`;
                    inputSingkat.value = soal.jawaban_singkat;
                    hiddenInputs.appendChild(inputSingkat);
                } else {
                    // Input Pilihan
                    soal.pilihan.forEach((pil, pIdx) => {
                        const inputLabel = document.createElement('input');
                        inputLabel.type = 'hidden';
                        inputLabel.name = `soal[${sIdx}][pilihan][${pIdx}][label]`;
                        inputLabel.value = pil.label;
                        hiddenInputs.appendChild(inputLabel);

                        const inputTeks = document.createElement('input');
                        inputTeks.type = 'hidden';
                        inputTeks.name = `soal[${sIdx}][pilihan][${pIdx}][teks_pilihan]`;
                        inputTeks.value = pil.teks;
                        hiddenInputs.appendChild(inputTeks);

                        const inputCorrect = document.createElement('input');
                        inputCorrect.type = 'hidden';
                        inputCorrect.name = `soal[${sIdx}][pilihan][${pIdx}][is_correct]`;
                        inputCorrect.value = pil.is_correct;
                        hiddenInputs.appendChild(inputCorrect);
                    });
                }
            });
        });

        // ==================== LOGIKA MODAL BANK SOAL ====================
        const modalBankSoal = document.getElementById('modalBankSoal');
        const btnOpenBankSoal = document.getElementById('btn-open-bank-soal');
        const btnCloseModalBank = document.getElementById('closeModalBankSoalBtn');
        const btnCancelModalBank = document.getElementById('cancelModalBankSoalBtn');
        const bankModalListContainer = document.getElementById('bankModalListContainer');
        const bankModalSearch = document.getElementById('bankModalSearch');
        const bankModalMapel = document.getElementById('bankModalMapel');
        const bankModalJenjang = document.getElementById('bankModalJenjang');
        const bankModalSelectedCount = document.getElementById('bankModalSelectedCount');
        const btnImportBankSubmit = document.getElementById('importBankSoalSubmitBtn');
        const bankTingkatChips = Array.from(document.querySelectorAll('.bank-tingkat-chip'));

        let bankSoalData = [];
        let selectedBankSoal = new Set();
        let activeBankTingkat = '';
        let bankSearchDebounceTimer = null;

        function openBankSoalModal() {
            saveCurrentState();

            // Set default mapel/jenjang dari form quiz jika belum diset
            const quizMapelSelect = document.getElementById('select-mapel');
            const quizJenjangSelect = document.getElementById('select-jenjang');
            if (quizMapelSelect && quizMapelSelect.value && !bankModalMapel.value) {
                bankModalMapel.value = quizMapelSelect.value;
            }
            if (quizJenjangSelect && quizJenjangSelect.value && !bankModalJenjang.value) {
                bankModalJenjang.value = quizJenjangSelect.value;
            }

            selectedBankSoal.clear();
            updateBankSelectedCountUI();
            modalBankSoal.classList.remove('hidden');
            fetchBankSoal();
        }

        function closeBankSoalModal() {
            modalBankSoal.classList.add('hidden');
        }

        async function fetchBankSoal() {
            bankModalListContainer.innerHTML = `
                <div class="py-12 text-center text-slate-400">
                    <div class="animate-spin w-8 h-8 border-4 border-[#007FBE] border-t-transparent rounded-full mx-auto mb-2"></div>
                    <p class="text-xs font-bold">Memuat pertanyaan dari Bank Soal...</p>
                </div>
            `;

            const bankModalSumber = document.getElementById('bankModalSumber');
            const bankModalKategori = document.getElementById('bankModalKategori');
            const bankModalUnusedOnly = document.getElementById('bankModalUnusedOnly');
            const isCurrentDungeon = {{ (isset($quiz) && $quiz->isDungeon()) ? 'true' : 'false' }};
            const params = new URLSearchParams();
            if (bankModalSumber && bankModalSumber.value) params.append('sumber', bankModalSumber.value);
            if (bankModalKategori && bankModalKategori.value && bankModalKategori.value !== 'all') params.append('kategori_bank', bankModalKategori.value);
            if (bankModalUnusedOnly && bankModalUnusedOnly.checked) params.append('unused_only', '1');
            if (isCurrentDungeon) params.append('for_dungeon', '1');
            if (bankModalMapel.value) params.append('mapel_id', bankModalMapel.value);
            if (bankModalJenjang.value) params.append('jenjang_id', bankModalJenjang.value);
            if (activeBankTingkat) params.append('tingkat_soal', activeBankTingkat);
            if (bankModalSearch.value.trim()) params.append('q', bankModalSearch.value.trim());

            try {
                const response = await fetch(`{{ route('soal.bank.data') }}?${params.toString()}`, {
                    headers: { 'Accept': 'application/json' }
                });
                const result = await response.json();
                if (result.success) {
                    bankSoalData = result.data || [];
                    renderBankSoalList();
                } else {
                    bankModalListContainer.innerHTML = `
                        <div class="py-10 text-center text-rose-500 font-bold text-xs">
                            Gagal mengambil data dari Bank Soal.
                        </div>
                    `;
                }
            } catch (err) {
                bankModalListContainer.innerHTML = `
                    <div class="py-10 text-center text-rose-500 font-bold text-xs">
                        Terjadi kesalahan koneksi saat memuat Bank Soal.
                    </div>
                `;
            }
        }

        function renderBankSoalList() {
            if (bankSoalData.length === 0) {
                bankModalListContainer.innerHTML = `
                    <div class="py-12 text-center text-slate-400">
                        <span class="text-3xl block mb-2">📭</span>
                        <p class="text-sm font-bold text-slate-700">Tidak ada soal ditemukan</p>
                        <p class="text-xs text-slate-500 mt-1">Sesuaikan filter mapel atau kata kunci pencarian Anda.</p>
                        <div class="mt-4">
                            <a href="{{ route('soal.create') }}" target="_blank" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#007FBE] hover:bg-[#00689E] text-white text-xs font-bold shadow-xs transition">
                                <span>+ Buat Soal Baru di Bank Soal</span>
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                            </a>
                        </div>
                    </div>
                `;
                return;
            }

            // Normalisasi pertanyaan yang sudah ada di kuis saat ini
            const existingQuestionTexts = new Set(
                soalList.map(s => (s.pertanyaan || '').trim().toLowerCase()).filter(t => t.length > 0)
            );
            const existingParentIds = new Set(
                soalList.map(s => s.parent_soal_id).filter(id => id != null)
            );

            let html = '';
            bankSoalData.forEach(item => {
                const itemId = String(item.kode_soal ?? item.id_soal ?? '');
                const itemTextLower = (item.pertanyaan || '').trim().toLowerCase();
                const isAlreadyInQuiz = (itemTextLower && existingQuestionTexts.has(itemTextLower))
                    || existingParentIds.has(itemId);
                const isChecked = selectedBankSoal.has(itemId);

                const jenisBadge = item.jenis_soal === 'true_false'
                    ? '<span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-50 text-amber-700 border border-amber-200">Benar/Salah</span>'
                    : (item.jenis_soal === 'isian_singkat'
                        ? '<span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-purple-50 text-purple-700 border border-purple-200">Isian</span>'
                        : '<span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-sky-50 text-[#007FBE] border border-[#B2E7FC]">Pilihan Ganda</span>');

                const tingkatBadge = `<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-200">${item.tingkat_soal}</span>`;

                html += `
                    <div class="p-3.5 rounded-2xl border-2 transition ${isAlreadyInQuiz ? 'bg-slate-50 border-slate-200 opacity-60' : (isChecked ? 'bg-[#F0F6FF] border-[#007FBE]' : 'bg-white border-slate-200 hover:border-[#B2E7FC]')} flex items-start gap-3">
                        <div class="pt-0.5 shrink-0">
                            <input type="checkbox"
                                class="bank-item-checkbox rounded text-[#007FBE] focus:ring-0 w-4 h-4 cursor-pointer"
                                data-id="${itemId}"
                                ${isAlreadyInQuiz ? 'disabled' : ''}
                                ${isChecked ? 'checked' : ''}>
                        </div>
                        <div class="flex-1 min-w-0">
                            <div class="flex flex-wrap items-center gap-1.5 mb-1.5">
                                ${jenisBadge}
                                ${tingkatBadge}
                                <span class="text-[10px] font-bold text-slate-500">📖 ${item.mapel_nama}</span>
                                <span class="text-[10px] font-bold text-slate-400">• ${item.poin} Poin</span>
                                <span class="text-[10px] font-bold text-slate-400">• ${item.timer}d</span>
                                ${isAlreadyInQuiz ? '<span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-100 text-amber-800 border border-amber-300">✓ Sudah Ada di Kuis Ini</span>' : ''}
                            </div>
                            <p class="text-xs font-bold text-slate-800 leading-relaxed break-words">
                                ${item.pertanyaan}
                            </p>
                            <div class="mt-2 text-[11px] text-slate-500 flex items-center justify-between">
                                <span>Kunci: <strong class="text-emerald-700">${item.jawaban_benar || '-'}</strong></span>
                                <span class="text-slate-400 text-[10px]">Oleh: ${item.penulis_nama}</span>
                            </div>
                        </div>
                        ${item.foto_url ? `
                            <img src="${item.foto_url}" class="w-14 h-12 rounded-xl object-cover border border-slate-200 shrink-0 bg-slate-50">
                        ` : ''}
                    </div>
                `;
            });

            bankModalListContainer.innerHTML = html;

            // Bind checkbox events
            bankModalListContainer.querySelectorAll('.bank-item-checkbox:not(:disabled)').forEach(cb => {
                cb.addEventListener('change', function () {
                    const id = String(this.dataset.id);
                    if (this.checked) {
                        selectedBankSoal.add(id);
                    } else {
                        selectedBankSoal.delete(id);
                    }
                    updateBankSelectedCountUI();
                    renderBankSoalList();
                });
            });
        }

        function updateBankSelectedCountUI() {
            const count = selectedBankSoal.size;
            bankModalSelectedCount.textContent = `${count} soal dipilih`;
            btnImportBankSubmit.disabled = count === 0;
            btnImportBankSubmit.textContent = count > 0 ? `Masukkan ${count} Soal Terpilih` : 'Masukkan Soal Terpilih';
        }

        // Event listeners untuk filter modal
        if (btnOpenBankSoal) btnOpenBankSoal.addEventListener('click', openBankSoalModal);
        if (btnCloseModalBank) btnCloseModalBank.addEventListener('click', closeBankSoalModal);
        if (btnCancelModalBank) btnCancelModalBank.addEventListener('click', closeBankSoalModal);
        if (modalBankSoal) {
            modalBankSoal.addEventListener('click', e => {
                if (e.target === modalBankSoal) closeBankSoalModal();
            });
        }

        if (bankModalSearch) {
            bankModalSearch.addEventListener('input', () => {
                clearTimeout(bankSearchDebounceTimer);
                bankSearchDebounceTimer = setTimeout(fetchBankSoal, 300);
            });
        }
        const bankModalSumber = document.getElementById('bankModalSumber');
        const bankModalKategori = document.getElementById('bankModalKategori');
        const bankModalUnusedOnly = document.getElementById('bankModalUnusedOnly');
        if (bankModalSumber) bankModalSumber.addEventListener('change', fetchBankSoal);
        if (bankModalKategori) bankModalKategori.addEventListener('change', fetchBankSoal);
        if (bankModalUnusedOnly) bankModalUnusedOnly.addEventListener('change', fetchBankSoal);
        if (bankModalMapel) bankModalMapel.addEventListener('change', fetchBankSoal);
        if (bankModalJenjang) bankModalJenjang.addEventListener('change', fetchBankSoal);

        bankTingkatChips.forEach(chip => {
            chip.addEventListener('click', function () {
                activeBankTingkat = this.dataset.value;
                bankTingkatChips.forEach(c => {
                    const isActive = c.dataset.value === activeBankTingkat;
                    c.className = isActive
                        ? 'bank-tingkat-chip px-3 py-1 rounded-full text-[11px] font-extrabold border bg-[#007FBE] text-white border-[#007FBE] cursor-pointer'
                        : 'bank-tingkat-chip px-3 py-1 rounded-full text-[11px] font-extrabold border bg-white text-slate-600 border-slate-200 hover:bg-slate-50 cursor-pointer';
                });
                fetchBankSoal();
            });
        });

        // Submit import button handler
        if (btnImportBankSubmit) {
            btnImportBankSubmit.addEventListener('click', function () {
                if (selectedBankSoal.size === 0) return;

                const selectedItems = bankSoalData.filter(item => selectedBankSoal.has(String(item.kode_soal ?? item.id_soal ?? '')));

                // Jika soalList saat ini hanya berisi 1 soal default yang kosong total, gantikan item pertama
                const isSingleBlank = soalList.length === 1
                    && (!soalList[0].pertanyaan || soalList[0].pertanyaan.trim() === '')
                    && !soalList[0].foto_soal;

                let startIndex = 0;
                if (isSingleBlank && selectedItems.length > 0) {
                    const first = selectedItems[0];
                    soalList[0] = {
                        parent_soal_id: String(first.kode_soal ?? first.id_soal ?? ''),
                        jenis_soal: first.jenis_soal,
                        tingkat_soal: first.tingkat_soal || 'sedang',
                        pertanyaan: first.pertanyaan,
                        timer: String(first.durasi_detik || 20),
                        poin: parseInt(first.poin) || 10,
                        jawaban_singkat: first.jawaban_singkat || '',
                        foto_soal: first.foto_soal || null,
                        foto_url: first.foto_url || null,
                        pilihan: first.pilihan && first.pilihan.length ? first.pilihan : [
                            { label: "A", teks: "", is_correct: 0 },
                            { label: "B", teks: "", is_correct: 0 },
                            { label: "C", teks: "", is_correct: 0 },
                            { label: "D", teks: "", is_correct: 0 },
                        ]
                    };
                    if (first.foto_url) {
                        fotoPreviews[0] = first.foto_url;
                    }
                    startIndex = 1;
                }

                for (let i = startIndex; i < selectedItems.length; i++) {
                    const item = selectedItems[i];
                    const newIdx = soalList.length;
                    const newEntry = {
                        parent_soal_id: String(item.kode_soal ?? item.id_soal ?? ''),
                        jenis_soal: item.jenis_soal,
                        tingkat_soal: item.tingkat_soal || 'sedang',
                        pertanyaan: item.pertanyaan,
                        timer: String(item.durasi_detik || 20),
                        poin: parseInt(item.poin) || 10,
                        jawaban_singkat: item.jawaban_singkat || '',
                        foto_soal: item.foto_soal || null,
                        foto_url: item.foto_url || null,
                        pilihan: item.pilihan && item.pilihan.length ? item.pilihan : [
                            { label: "A", teks: "", is_correct: 0 },
                            { label: "B", teks: "", is_correct: 0 },
                            { label: "C", teks: "", is_correct: 0 },
                            { label: "D", teks: "", is_correct: 0 },
                        ]
                    };
                    soalList.push(newEntry);
                    if (item.foto_url) {
                        fotoPreviews[newIdx] = item.foto_url;
                    }
                }

                closeBankSoalModal();
                loadCurrentState();
                renderThumbnails();
            });
        }

        // Filter Mapel berdasarkan Jenjang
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
                    // SD & SMP: Sembunyikan mapel SMA (Fisika, Kimia, Biologi)
                    if (isSmaOnly) visible = false;
                } else if (jenjangCode === 'JNJ-SMA') {
                    // SMA: Sembunyikan IPA umum & IPS umum (karena IPA dipecah Fisika/Kimia/Biologi, IPS untuk SD/SMP)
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

        const quizJenjangSelectEl = document.getElementById('select-jenjang');
        const quizTingkatSelectEl = document.getElementById('select-tingkat-kelas');
        const quizMapelSelectEl = document.getElementById('select-mapel');
        if (quizJenjangSelectEl && quizTingkatSelectEl) {
            quizJenjangSelectEl.addEventListener('change', () => applyJenjangTingkatKelasFilter(quizJenjangSelectEl, quizTingkatSelectEl));
            applyJenjangTingkatKelasFilter(quizJenjangSelectEl, quizTingkatSelectEl);
        }
        if (quizJenjangSelectEl && quizMapelSelectEl) {
            quizJenjangSelectEl.addEventListener('change', () => applyJenjangMapelFilter(quizJenjangSelectEl, quizMapelSelectEl));
            applyJenjangMapelFilter(quizJenjangSelectEl, quizMapelSelectEl);
        }

        if (bankModalJenjang && bankModalMapel) {
            bankModalJenjang.addEventListener('change', () => applyJenjangMapelFilter(bankModalJenjang, bankModalMapel));
            applyJenjangMapelFilter(bankModalJenjang, bankModalMapel);
        }

        // Init
        loadCurrentState();
        renderThumbnails();
    </script>
</body>

</html>