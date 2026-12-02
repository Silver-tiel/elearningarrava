<?php

namespace App\Http\Controllers;

use App\Models\Mapel;
use App\Models\MasterReferensi;
use App\Models\Quiz;
use App\Models\Soal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

// Controller khusus untuk mengelola soal quiz & bank soal per jenjang.
class SoalController extends Controller
{
    private function resolveJenisSoalKode(?string $raw): string
    {
        $val = strtoupper(trim((string) $raw));
        if (in_array($val, [MasterReferensi::SOAL_PG, MasterReferensi::SOAL_ESAI, MasterReferensi::SOAL_BS], true)) {
            return $val;
        }

        $lower = strtolower(trim((string) $raw));
        if (in_array($lower, ['2', 'isian', 'isian_singkat', 'essay', 'esai'], true) || str_contains($lower, 'esai') || str_contains($lower, 'isian')) {
            return MasterReferensi::SOAL_ESAI;
        }
        if (in_array($lower, ['3', 'benar_salah', 'true_false', 'tf'], true) || str_contains($lower, 'benar')) {
            return MasterReferensi::SOAL_BS;
        }

        return MasterReferensi::SOAL_PG;
    }

    private function buildFilteredQuery(Request $request)
    {
        $sumber = $request->query('sumber', 'all');
        $kodeMapel = $request->query('kode_mapel') ?? $request->query('mapel_id');
        $kodeJenjang = $request->query('kode_jenjang') ?? $request->query('jenjang_id');
        $jenisSoal = $request->query('kode_jenis_soal') ?? $request->query('jenis_soal', 'all');
        $tingkat = $request->query('tingkat_soal', 'all');
        $kategoriBank = $request->query('kategori_bank', 'all');
        $statusPakai = $request->query('status_pakai', 'all');
        $search = trim((string) $request->query('q', ''));
        $hasKategoriCol = Schema::hasColumn('soal', 'kategori_bank');
        $hasParentCol = Schema::hasColumn('soal', 'kode_soal_induk');

        return Soal::query()
            ->whereNull('kode_modul')
            ->with(['quiz.tipeQuiz', 'jenjang', 'jenisSoal', 'mapel', 'penulis', 'pilihanSoal'])
            ->when($hasParentCol, fn($q) => $q->withCount('clonedSoal'))
            ->when(auth()->user() && auth()->user()->isGuru(), function ($q) {
                $q->where(function ($sub) {
                    $sub->whereNull('kode_kuis')
                        ->orWhere('id_penulis', auth()->id())
                        ->orWhereHas('quiz', fn($k) => $k->where('id_pembuat', auth()->id()));
                });
            })
            ->when($sumber === 'bank', fn($q) => $q->whereNull('kode_kuis'))
            ->when($sumber === 'quiz', fn($q) => $q->whereNotNull('kode_kuis'))
            ->when($hasKategoriCol && in_array($kategoriBank, ['umum', 'ujian', 'dungeon'], true), function ($q) use ($kategoriBank) {
                if ($kategoriBank === 'umum') {
                    $q->where(function ($sub) {
                        $sub->whereNull('kategori_bank')->orWhere('kategori_bank', 'umum');
                    });
                } else {
                    $q->where('kategori_bank', $kategoriBank);
                }
            })
            ->when($hasParentCol && $statusPakai === 'unused', fn($q) => $q->whereNull('kode_kuis')->doesntHave('clonedSoal'))
            ->when($hasParentCol && $statusPakai === 'used', fn($q) => $q->whereNull('kode_kuis')->has('clonedSoal'))
            ->when(!empty($kodeMapel) && $kodeMapel !== 'all', fn($q) => $q->where('kode_mapel', $kodeMapel))
            ->when(!empty($kodeJenjang) && $kodeJenjang !== 'all', fn($q) => $q->where('kode_jenjang', $kodeJenjang))
            ->when(!empty($tingkat) && $tingkat !== 'all', fn($q) => $q->where('tingkat_soal', $tingkat))
            ->when(!empty($jenisSoal) && $jenisSoal !== 'all', function ($q) use ($jenisSoal) {
                $lower = strtolower((string) $jenisSoal);
                if ($lower === 'bergambar') {
                    $q->whereNotNull('foto_soal')->where('foto_soal', '!=', '');
                } else {
                    $q->where('kode_jenis_soal', $this->resolveJenisSoalKode((string) $jenisSoal));
                }
            })
            ->when($search !== '', function ($q) use ($search) {
                $lowerSearch = mb_strtolower($search);
                $q->where(function ($sub) use ($lowerSearch) {
                    $sub->whereRaw('LOWER(teks_pertanyaan) LIKE ?', ["%{$lowerSearch}%"])
                        ->orWhereRaw('LOWER(kode_soal) LIKE ?', ["%{$lowerSearch}%"])
                        ->orWhereRaw('LOWER(jawaban_benar) LIKE ?', ["%{$lowerSearch}%"]);
                });
            })
            ->orderByDesc('created_at')
            ->orderByDesc('kode_soal');
    }

    // Menampilkan daftar soal yang ada di sistem (Bank Soal & Kuis).
    public function index(Request $request)
    {
        if (auth()->check()) {
            Gate::authorize('viewAny', Soal::class);
        }

        $query = $this->buildFilteredQuery($request);

        $totalFiltered = (clone $query)->count();
        $soals = $query->paginate(24)->withQueryString();

        $hasKategoriCol = Schema::hasColumn('soal', 'kategori_bank');
        $hasParentCol = Schema::hasColumn('soal', 'kode_soal_induk');
        $bankBase = Soal::whereNull('kode_kuis')->whereNull('kode_modul');
        $bankStats = [
            'total_bank' => (clone $bankBase)->count(),
            'khusus_ujian' => $hasKategoriCol ? (clone $bankBase)->where('kategori_bank', 'ujian')->count() : 0,
            'belum_dipakai' => $hasParentCol ? (clone $bankBase)->doesntHave('clonedSoal')->count() : 0,
            'mudah' => (clone $bankBase)->where('tingkat_soal', 'mudah')->count(),
            'sedang' => (clone $bankBase)->where(function ($q) {
                $q->where('tingkat_soal', 'sedang')->orWhereNull('tingkat_soal')->orWhere('tingkat_soal', '');
            })->count(),
            'sulit' => (clone $bankBase)->where('tingkat_soal', 'sulit')->count(),
        ];

        $mapelList = Schema::hasTable('mapel') ? Mapel::orderBy('nama_mapel')->get() : collect();
        $jenjangList = MasterReferensi::jenjang()->get();
        $quizList = Quiz::with('tipeQuiz')
            ->when(auth()->user() && auth()->user()->isGuru(), function ($q) {
                $q->where(function ($sub) {
                    $sub->where('id_pembuat', auth()->id())
                        ->orWhere('kode_tipe_kuis', MasterReferensi::KUIS_DUNGEON);
                });
            })
            ->orderBy('judul_kuis')
            ->get();

        return view('admin.soal.index', compact('soals', 'mapelList', 'jenjangList', 'quizList', 'totalFiltered', 'bankStats'));
    }

    // Menampilkan form untuk menambah soal baru (Bank Soal atau ke Kuis).
    public function create(Request $request)
    {
        if (auth()->check()) {
            Gate::authorize('create', Soal::class);
        }

        $jenjangList = MasterReferensi::jenjang()->get();
        $mapelList = Schema::hasTable('mapel') ? Mapel::orderBy('nama_mapel')->get() : collect();
        $jenisSoalList = MasterReferensi::jenisSoal()->get();
        $selectedQuizId = $request->query('kode_kuis') ?? $request->query('id_quiz') ?? old('kode_kuis') ?? old('id_quiz');
        $selectedQuiz = $selectedQuizId ? Quiz::with('tipeQuiz')->find($selectedQuizId) : null;
        $quizList = Quiz::with('tipeQuiz')
            ->when(auth()->user() && auth()->user()->isGuru(), function ($q) {
                $q->where(function ($sub) {
                    $sub->where('id_pembuat', auth()->id())
                        ->orWhere('kode_tipe_kuis', MasterReferensi::KUIS_DUNGEON);
                });
            })
            ->orderBy('judul_kuis')
            ->get();

        return view('admin.soal.create', compact('jenjangList', 'mapelList', 'jenisSoalList', 'selectedQuiz', 'selectedQuizId', 'quizList'));
    }

    // Menyimpan soal baru ke database.
    public function store(Request $request)
    {
        if (auth()->check()) {
            Gate::authorize('create', Soal::class);
        }

        if ($request->has('soal') && is_array($request->soal)) {
            return $this->storeBatchFromBuilder($request);
        }

        $questionData = $this->validateQuestionData($request);

        if (auth()->check() && !empty($questionData['soal']['kode_kuis'])) {
            /** @var Quiz|null $quizTujuan */
            $quizTujuan = Quiz::find($questionData['soal']['kode_kuis']);
            if ($quizTujuan instanceof Quiz) {
                if ($quizTujuan->isDungeon()) {
                    Gate::authorize('addSoal', $quizTujuan);
                } else {
                    Gate::authorize('update', $quizTujuan);
                }
            }
        }

        $request->validate([
            'foto_soal' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
        ], [
            'foto_soal.image' => 'File foto soal harus berupa gambar.',
            'foto_soal.mimes' => 'Format foto soal harus JPEG, PNG, JPG, atau WEBP.',
            'foto_soal.max' => 'Ukuran foto soal maksimal 2MB.',
        ]);

        $pathFoto = null;

        if ($request->hasFile('foto_soal')) {
            $foto = $request->file('foto_soal');
            if (!$foto->isValid()) {
                return back()->withInput()->withErrors([
                    'foto_soal' => 'File foto soal tidak valid atau rusak.',
                ]);
            }

            $pathFoto = $foto->store('soal/foto', 'public');
            if (!$pathFoto) {
                return back()->withInput()->withErrors([
                    'foto_soal' => 'Gagal mengunggah foto soal. Silakan coba lagi.',
                ]);
            }
        }

        DB::transaction(function () use ($questionData, $pathFoto) {
            $extraData = ['foto_soal' => $pathFoto];
            if (auth()->check() && Schema::hasColumn('soal', 'id_penulis')) {
                $extraData['id_penulis'] = auth()->id();
            }
            if (Schema::hasColumn('soal', 'status_aktif')) {
                $extraData['status_aktif'] = true;
            }

            $payload = $questionData['soal'] + $extraData;
            if (!Schema::hasColumn('soal', 'tingkat_soal')) {
                unset($payload['tingkat_soal']);
            }
            if (!Schema::hasColumn('soal', 'kategori_bank')) {
                unset($payload['kategori_bank']);
            }

            $soal = Soal::create($payload);
            $this->syncChoices($soal, $questionData['pilihan']);
        });

        return redirect()->route('admin.soal')->with('success', 'Soal berhasil ditambahkan.');
    }

    // Menampilkan form untuk mengedit soal.
    public function edit($id)
    {
        $soal = Soal::with(['pilihanSoal', 'quiz.tipeQuiz', 'mapel', 'jenjang'])->where('kode_soal', $id)->firstOrFail();
        if (auth()->check()) {
            Gate::authorize('update', $soal);
        }
        $jenjangList = MasterReferensi::jenjang()->get();
        $mapelList = Schema::hasTable('mapel') ? Mapel::orderBy('nama_mapel')->get() : collect();
        $jenisSoalList = MasterReferensi::jenisSoal()->get();
        $quizList = Quiz::with('tipeQuiz')
            ->when(auth()->user() && auth()->user()->isGuru(), function ($q) {
                $q->where(function ($sub) {
                    $sub->where('id_pembuat', auth()->id())
                        ->orWhere('kode_tipe_kuis', MasterReferensi::KUIS_DUNGEON);
                });
            })
            ->orderBy('judul_kuis')
            ->get();

        return view('admin.soal.edit', compact('soal', 'jenjangList', 'mapelList', 'jenisSoalList', 'quizList'));
    }

    // Memperbarui soal di database.
    public function update(Request $request, $id)
    {
        $soal = Soal::where('kode_soal', $id)->firstOrFail();
        if (auth()->check()) {
            Gate::authorize('update', $soal);
        }
        $questionData = $this->validateQuestionData($request, $soal->kode_soal);

        $request->validate([
            'foto_soal' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
        ], [
            'foto_soal.image' => 'File foto soal harus berupa gambar.',
            'foto_soal.mimes' => 'Format foto soal harus JPEG, PNG, JPG, atau WEBP.',
            'foto_soal.max' => 'Ukuran foto soal maksimal 2MB.',
        ]);

        $pathFoto = $soal->foto_soal;
        $fotoLama = $soal->foto_soal;
        $fotoBaruDiunggah = false;

        if ($request->hasFile('foto_soal')) {
            $foto = $request->file('foto_soal');

            if (!$foto->isValid()) {
                return back()->withInput()->withErrors([
                    'foto_soal' => 'File foto soal tidak valid atau rusak.',
                ]);
            }

            if ($fotoLama && Storage::disk('public')->exists($fotoLama)) {
                $fotoLamaPath = Storage::disk('public')->path($fotoLama);
                if (file_exists($fotoLamaPath) && md5_file($foto->getRealPath()) === md5_file($fotoLamaPath)) {
                    return back()->withInput()->withErrors([
                        'foto_soal' => 'Foto yang diunggah sama dengan foto yang sudah terpasang pada soal ini.',
                    ]);
                }
            }

            $pathFoto = $foto->store('soal/foto', 'public');
            if (!$pathFoto) {
                return back()->withInput()->withErrors([
                    'foto_soal' => 'Gagal mengunggah foto soal. Silakan coba lagi.',
                ]);
            }
            $fotoBaruDiunggah = true;
        }

        DB::transaction(function () use ($soal, $questionData, $pathFoto, $request) {
            $updatePayload = $questionData['soal'] + ['foto_soal' => $pathFoto];
            if (!Schema::hasColumn('soal', 'tingkat_soal')) {
                unset($updatePayload['tingkat_soal']);
            }
            if (!Schema::hasColumn('soal', 'kategori_bank')) {
                unset($updatePayload['kategori_bank']);
            }
            $soal->update($updatePayload);
            $this->syncChoices($soal, $questionData['pilihan']);

            if ($request->boolean('sync_clones') && Schema::hasColumn('soal', 'kode_soal_induk')) {
                $clones = Soal::where('kode_soal_induk', $soal->kode_soal)->get();
                foreach ($clones as $clone) {
                    $clone->update([
                        'teks_pertanyaan' => $updatePayload['teks_pertanyaan'],
                        'jawaban_benar' => $updatePayload['jawaban_benar'],
                        'poin_soal' => $updatePayload['poin_soal'],
                        'durasi_detik' => $updatePayload['durasi_detik'],
                        'foto_soal' => $pathFoto,
                    ]);
                    $this->syncChoices($clone, $questionData['pilihan']);
                }
            }
        });

        if (
            $fotoBaruDiunggah && $fotoLama && $fotoLama !== $pathFoto
            && Storage::disk('public')->exists($fotoLama)
        ) {
            Storage::disk('public')->delete($fotoLama);
        }

        return redirect()->route('admin.soal')->with('success', 'Soal berhasil diperbarui.');
    }

    private function storeBatchFromBuilder(Request $request)
    {
        $request->merge([
            'kode_mapel' => $request->input('kode_mapel') ?? $request->input('id_mapel'),
            'kode_jenjang' => $request->input('kode_jenjang') ?? $request->input('id_jenjang'),
        ]);

        $request->validate([
            'kode_mapel' => 'required|string|exists:mapel,kode_mapel',
            'kode_jenjang' => ['required', 'string', Rule::exists('master_referensi', 'kode_referensi')->where('grup_referensi', 'jenjang')],
            'soal' => 'required|array|min:1',
            'soal_foto' => 'nullable|array',
            'soal_foto.*' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
        ], [
            'kode_mapel.required' => 'Mata pelajaran wajib dipilih untuk soal Bank Soal.',
            'soal.required' => 'Minimal ada satu soal yang ditambahkan.',
            'soal_foto.*.image' => 'File foto soal harus berupa gambar.',
            'soal_foto.*.mimes' => 'Format foto harus JPEG, PNG, JPG, atau WEBP.',
            'soal_foto.*.max' => 'Ukuran foto maksimal 2MB.',
        ]);

        $kodeMapel = (string) $request->kode_mapel;
        $kodeJenjang = $request->filled('kode_jenjang') ? (string) $request->kode_jenjang : null;
        $createdCount = 0;

        DB::transaction(function () use ($request, $kodeMapel, $kodeJenjang, &$createdCount) {
            foreach ($request->soal as $idx => $sData) {
                $pertanyaan = trim((string) ($sData['teks_pertanyaan'] ?? $sData['pertanyaan'] ?? ''));
                if ($pertanyaan === '') {
                    throw ValidationException::withMessages([
                        'soal' => 'Teks pertanyaan wajib diisi untuk setiap soal.',
                    ]);
                }

                $pertanyaanLower = mb_strtolower($pertanyaan);
                $exists = Soal::whereNull('kode_kuis')
                    ->whereNull('kode_modul')
                    ->where('kode_mapel', $kodeMapel)
                    ->whereRaw('LOWER(TRIM(teks_pertanyaan)) = ?', [$pertanyaanLower])
                    ->exists();

                if ($exists) {
                    throw ValidationException::withMessages([
                        'soal' => "Pertanyaan: \"{$pertanyaan}\" sudah ada di Bank Soal untuk mata pelajaran ini.",
                    ]);
                }

                $rawJenis = (string) ($sData['kode_jenis_soal'] ?? $sData['jenis_soal'] ?? 'kuis');
                $kodeJenis = $this->resolveJenisSoalKode($rawJenis);
                $tingkat = $sData['tingkat_soal'] ?? 'sedang';
                if (!in_array($tingkat, ['mudah', 'sedang', 'sulit'], true)) {
                    $tingkat = 'sedang';
                }

                $pathFoto = null;
                if ($request->hasFile("soal_foto.{$idx}")) {
                    $foto = $request->file("soal_foto.{$idx}");
                    if ($foto && $foto->isValid()) {
                        $pathFoto = $foto->store('soal/foto', 'public');
                    }
                } elseif ($request->hasFile("soal.{$idx}.foto_soal")) {
                    $foto = $request->file("soal.{$idx}.foto_soal");
                    if ($foto && $foto->isValid()) {
                        $pathFoto = $foto->store('soal/foto', 'public');
                    }
                }

                $jawabanBenar = null;
                $choices = [];
                if ($kodeJenis === MasterReferensi::SOAL_ESAI) {
                    $jawabanBenar = trim((string) ($sData['jawaban_singkat'] ?? $sData['jawaban_benar'] ?? ''));
                    if ($jawabanBenar === '') {
                        throw ValidationException::withMessages([
                            'soal' => 'Soal no. ' . ($idx + 1) . ': Kunci jawaban isian singkat wajib diisi.',
                        ]);
                    }
                } elseif ($kodeJenis === MasterReferensi::SOAL_PG) {
                    $pilData = $sData['pilihan'] ?? [];
                    foreach (['A', 'B', 'C', 'D'] as $pIdx => $lbl) {
                        $pItem = $pilData[$pIdx] ?? null;
                        $teks = trim((string) ($pItem['teks_pilihan'] ?? ($pItem['teks'] ?? '')));
                        $isCorrect = !empty($pItem['status_benar']) || !empty($pItem['is_correct']) ? 1 : 0;
                        $tetapDiBawah = !empty($pItem['tetap_di_bawah']) ? 1 : 0;
                        if ($teks !== '') {
                            $choices[] = [
                                'label_pilihan' => $lbl,
                                'teks_pilihan' => $teks,
                                'status_benar' => $isCorrect,
                                'tetap_di_bawah' => $tetapDiBawah,
                            ];
                            if ($isCorrect) {
                                $jawabanBenar = $lbl;
                            }
                        }
                    }
                    if (count($choices) < 2) {
                        throw ValidationException::withMessages([
                            'soal' => 'Soal no. ' . ($idx + 1) . ': Pilihan ganda wajib memiliki minimal 2 opsi terisi.',
                        ]);
                    }
                    if (empty($jawabanBenar)) {
                        $choices[0]['status_benar'] = 1;
                        $jawabanBenar = $choices[0]['label_pilihan'];
                    }
                } elseif ($kodeJenis === MasterReferensi::SOAL_BS) {
                    $pilData = $sData['pilihan'] ?? [];
                    $correctA = (!empty($pilData[0]['status_benar']) || !empty($pilData[0]['is_correct'])) ? 1 : 0;
                    $correctB = (!empty($pilData[1]['status_benar']) || !empty($pilData[1]['is_correct'])) ? 1 : 0;
                    if (!$correctA && !$correctB) {
                        $correctA = 1;
                    }
                    $jawabanBenar = $correctA ? 'A' : 'B';
                    $choices = [
                        ['label_pilihan' => 'A', 'teks_pilihan' => 'Benar', 'status_benar' => $correctA, 'tetap_di_bawah' => 0],
                        ['label_pilihan' => 'B', 'teks_pilihan' => 'Salah', 'status_benar' => $correctB, 'tetap_di_bawah' => 0],
                    ];
                }

                $kategoriBank = in_array($sData['kategori_bank'] ?? $request->input('kategori_bank'), ['umum', 'ujian', 'dungeon'], true)
                    ? ($sData['kategori_bank'] ?? $request->input('kategori_bank'))
                    : 'umum';

                $payload = [
                    'kode_kuis' => null,
                    'kode_modul' => null,
                    'kode_mapel' => $kodeMapel,
                    'kode_jenjang' => $kodeJenjang,
                    'kode_jenis_soal' => $kodeJenis,
                    'tingkat_soal' => $tingkat,
                    'teks_pertanyaan' => $pertanyaan,
                    'poin_soal' => (int) ($sData['poin_soal'] ?? $sData['poin'] ?? 10),
                    'durasi_detik' => (int) ($sData['durasi_detik'] ?? 20),
                    'jawaban_benar' => $jawabanBenar,
                    'foto_soal' => $pathFoto,
                    'id_penulis' => auth()->id(),
                    'status_aktif' => true,
                ];
                if (Schema::hasColumn('soal', 'kategori_bank')) {
                    $payload['kategori_bank'] = $kategoriBank;
                }

                $soal = Soal::create($payload);
                $this->syncChoices($soal, $choices);
                $createdCount++;
            }
        });

        return redirect()->route('admin.soal')->with('success', "{$createdCount} soal berhasil ditambahkan ke Bank Soal.");
    }

    private function validateQuestionData(Request $request, ?string $ignoreKodeSoal = null): array
    {
        $rawQuiz = $request->input('kode_kuis') ?? $request->input('id_quiz');
        $rawMapel = $request->input('kode_mapel') ?? $request->input('id_mapel');
        $rawJenjang = $request->input('kode_jenjang') ?? $request->input('id_jenjang');
        $rawJenis = $request->input('kode_jenis_soal') ?? $request->input('id_jenis_soal');
        $rawPertanyaan = $request->input('teks_pertanyaan') ?? $request->input('pertanyaan');
        $rawPoin = $request->input('poin_soal') ?? $request->input('poin');

        $request->merge([
            'kode_kuis' => $rawQuiz ?: null,
            'kode_mapel' => $rawMapel ?: null,
            'kode_jenjang' => $rawJenjang ?: null,
            'kode_jenis_soal' => $rawJenis ? $this->resolveJenisSoalKode((string) $rawJenis) : null,
            'teks_pertanyaan' => $rawPertanyaan,
            'poin_soal' => $rawPoin,
        ]);

        /** @var Quiz|null $quiz */
        $quiz = $request->filled('kode_kuis') ? Quiz::find($request->kode_kuis) : null;
        $isDungeon = ($quiz instanceof Quiz) && $quiz->isDungeon();

        $rules = [
            'kode_kuis' => 'nullable|string|exists:kuis,kode_kuis',
            'kode_mapel' => 'nullable|string|exists:mapel,kode_mapel',
            'kode_jenjang' => ['required', 'string', Rule::exists('master_referensi', 'kode_referensi')->where('grup_referensi', 'jenjang')],
            'kode_jenis_soal' => ['required', 'string', Rule::exists('master_referensi', 'kode_referensi')->where('grup_referensi', 'jenis_soal')],
            'kategori_bank' => 'nullable|in:umum,ujian,dungeon',
            'teks_pertanyaan' => 'required|string|max:10000',
            'jawaban_benar' => 'nullable|string|max:2000',
            'poin_soal' => 'nullable|integer|min:0',
            'durasi_detik' => 'nullable|integer|min:1',
            'correct_choice' => 'nullable|in:A,B,C,D',
            'pilihan' => 'nullable|array',
            'pilihan.*.teks_pilihan' => 'nullable|string|max:1000',
            'pilihan.*.tetap_di_bawah' => 'nullable|boolean',
        ];

        $rules['tingkat_soal'] = $isDungeon
            ? 'required|in:mudah,sedang,sulit'
            : 'nullable|in:mudah,sedang,sulit';

        $validated = $request->validate($rules, [
            'tingkat_soal.required' => 'Tingkat soal (Mudah, Sedang, Sulit) wajib dipilih untuk kuis Dungeon.',
            'tingkat_soal.in' => 'Tingkat soal harus berupa: mudah, sedang, atau sulit.',
        ]);

        $kodeKuis = !empty($validated['kode_kuis']) ? (string) $validated['kode_kuis'] : null;
        $kodeMapel = !empty($validated['kode_mapel']) ? (string) $validated['kode_mapel'] : ($quiz ? $quiz->kode_mapel : null);

        if (!$kodeKuis && !$kodeMapel) {
            throw ValidationException::withMessages([
                'kode_mapel' => 'Mata pelajaran wajib dipilih untuk soal Bank Soal.',
            ]);
        }

        $kodeJenis = (string) $validated['kode_jenis_soal'];
        $tingkatSoal = $validated['tingkat_soal'] ?? 'sedang';

        if ($isDungeon && $kodeJenis === MasterReferensi::SOAL_BS && $tingkatSoal !== 'mudah') {
            throw ValidationException::withMessages([
                'kode_jenis_soal' => 'Soal Benar/Salah hanya boleh dibuat pada tingkat Mudah di kuis Dungeon.',
            ]);
        }

        $normalizedInput = Soal::normalizeQuestionText($validated['teks_pertanyaan']);
        $pertanyaanLower = mb_strtolower(trim($validated['teks_pertanyaan']));

        $scopeQuery = $kodeKuis
            ? Soal::where('kode_kuis', $kodeKuis)
            : Soal::whereNull('kode_kuis')->whereNull('kode_modul')->where('kode_mapel', $kodeMapel);

        if ($ignoreKodeSoal) {
            $scopeQuery->where('kode_soal', '!=', $ignoreKodeSoal);
        }

        $isDuplicate = (clone $scopeQuery)
            ->whereRaw('LOWER(TRIM(teks_pertanyaan)) = ?', [$pertanyaanLower])
            ->exists();

        if (!$isDuplicate && $normalizedInput !== '') {
            $candidates = (clone $scopeQuery)->select(['kode_soal', 'teks_pertanyaan'])->get();
            $isDuplicate = $candidates->contains(
                fn($row) => Soal::normalizeQuestionText($row->teks_pertanyaan) === $normalizedInput
            );
        }

        if ($isDuplicate) {
            throw ValidationException::withMessages([
                'teks_pertanyaan' => $kodeKuis
                    ? 'Pertanyaan dengan teks yang sama atau mirip sudah ada di quiz ini.'
                    : 'Pertanyaan dengan teks yang sama atau mirip sudah ada di Bank Soal untuk mata pelajaran ini.',
            ]);
        }

        if ($isDungeon && Schema::hasTable('kuis') && Schema::hasTable('master_referensi')) {
            $crossMatch = DB::table('soal')
                ->join('kuis', 'soal.kode_kuis', '=', 'kuis.kode_kuis')
                ->join('master_referensi', 'kuis.kode_tipe_kuis', '=', 'master_referensi.kode_referensi')
                ->whereRaw('LOWER(TRIM(soal.teks_pertanyaan)) = ?', [$pertanyaanLower])
                ->where('kuis.kode_kuis', '!=', $kodeKuis)
                ->whereIn(DB::raw("LOWER(COALESCE(master_referensi.nama_referensi, ''))"), ['ulangan', 'ujian', 'evaluasi'])
                ->select('kuis.judul_kuis', 'master_referensi.nama_referensi')
                ->first();

            if ($crossMatch) {
                session()->flash('warning_dungeon', "Peringatan: Teks pertanyaan serupa dengan soal pada kuis bertipe {$crossMatch->nama_referensi} ('{$crossMatch->judul_kuis}').");
            } elseif (Schema::hasColumn('soal', 'kategori_bank')) {
                $bankExamMatch = Soal::whereNull('kode_kuis')
                    ->whereNull('kode_modul')
                    ->where('kategori_bank', 'ujian')
                    ->whereRaw('LOWER(TRIM(teks_pertanyaan)) = ?', [$pertanyaanLower])
                    ->exists();
                if ($bankExamMatch) {
                    session()->flash('warning_dungeon', 'Peringatan: Teks pertanyaan ini tercatat sebagai soal khusus Ujian di Bank Soal.');
                }
            }
        }

        $choices = [];

        if ($kodeJenis === MasterReferensi::SOAL_ESAI) {
            $answer = trim((string) ($validated['jawaban_benar'] ?? ''));
            if ($answer === '') {
                throw ValidationException::withMessages([
                    'jawaban_benar' => 'Kunci jawaban wajib diisi untuk soal essay/isian.',
                ]);
            }
        } elseif ($kodeJenis === MasterReferensi::SOAL_BS) {
            $correctLabel = $validated['correct_choice'] ?? '';
            if (!in_array($correctLabel, ['A', 'B'], true)) {
                throw ValidationException::withMessages([
                    'correct_choice' => 'Pilih jawaban Benar atau Salah sebagai kunci.',
                ]);
            }

            $choices = [
                ['label_pilihan' => 'A', 'teks_pilihan' => 'Benar', 'status_benar' => $correctLabel === 'A', 'tetap_di_bawah' => false],
                ['label_pilihan' => 'B', 'teks_pilihan' => 'Salah', 'status_benar' => $correctLabel === 'B', 'tetap_di_bawah' => false],
            ];
            $answer = $correctLabel;
        } else {
            $correctLabel = $validated['correct_choice'] ?? '';
            $seenLabels = [];
            $seenTexts = [];
            $correctText = null;

            foreach ($request->input('pilihan', []) as $choice) {
                $label = strtoupper(trim((string) ($choice['label_pilihan'] ?? $choice['label'] ?? '')));
                $text = trim((string) ($choice['teks_pilihan'] ?? ''));
                if ($text === '' || !in_array($label, ['A', 'B', 'C', 'D'], true)) {
                    continue;
                }

                if (in_array($label, $seenLabels, true)) {
                    throw ValidationException::withMessages([
                        'pilihan' => 'Label pilihan jawaban tidak boleh berulang.',
                    ]);
                }
                $seenLabels[] = $label;

                $textKey = mb_strtolower($text);
                if (in_array($textKey, $seenTexts, true)) {
                    throw ValidationException::withMessages([
                        'pilihan' => 'Teks pilihan jawaban tidak boleh sama dalam satu soal.',
                    ]);
                }
                $seenTexts[] = $textKey;

                $isCorrect = $label === $correctLabel;
                $choices[] = [
                    'label_pilihan' => $label,
                    'teks_pilihan' => $text,
                    'status_benar' => $isCorrect,
                    'tetap_di_bawah' => !empty($choice['tetap_di_bawah']),
                ];
                if ($isCorrect) {
                    $correctText = $text;
                }
            }

            if (count($choices) < 2) {
                throw ValidationException::withMessages([
                    'pilihan' => 'Soal pilihan ganda wajib memiliki minimal dua pilihan terisi.',
                ]);
            }
            if ($correctText === null) {
                throw ValidationException::withMessages([
                    'correct_choice' => 'Pilih jawaban benar yang memiliki teks pilihan.',
                ]);
            }

            $answer = $correctLabel;
        }

        $soalData = [
            'kode_kuis' => $kodeKuis,
            'kode_modul' => null,
            'kode_mapel' => $kodeMapel,
            'kode_jenjang' => $validated['kode_jenjang'] ?? ($quiz ? $quiz->kode_jenjang : null),
            'kode_jenis_soal' => $kodeJenis,
            'tingkat_soal' => $tingkatSoal,
            'teks_pertanyaan' => $validated['teks_pertanyaan'],
            'jawaban_benar' => $answer,
            'poin_soal' => $validated['poin_soal'] ?? 10,
            'durasi_detik' => $validated['durasi_detik'] ?? 20,
        ];

        if (Schema::hasColumn('soal', 'kategori_bank')) {
            $soalData['kategori_bank'] = $validated['kategori_bank'] ?? ($quiz && $quiz->isModeUjian() ? 'ujian' : 'umum');
        }

        return [
            'soal' => $soalData,
            'pilihan' => $choices,
        ];
    }

    private function syncChoices(Soal $soal, array $choices): void
    {
        $soal->pilihanSoal()->delete();

        foreach ($choices as $choice) {
            if (!Schema::hasColumn('pilihan_soal', 'tetap_di_bawah')) {
                unset($choice['tetap_di_bawah']);
            }
            $soal->pilihanSoal()->create($choice);
        }
    }

    // Menghapus soal dari database.
    public function destroy($id)
    {
        $soal = Soal::where('kode_soal', $id)->firstOrFail();
        if (auth()->check()) {
            Gate::authorize('delete', $soal);
        }

        if ($soal->foto_soal && Storage::disk('public')->exists($soal->foto_soal)) {
            Storage::disk('public')->delete($soal->foto_soal);
        }

        $soal->delete();

        if (request()->wantsJson() || request()->is('api/*')) {
            return response()->json([
                'success' => true,
                'message' => 'Soal berhasil dihapus.',
            ]);
        }

        return redirect()->route('admin.soal')->with('success', 'Soal berhasil dihapus.');
    }

    // API JSON untuk modal picker Bank Soal pada pembuatan/edit quiz & mobile app
    public function apiBankSoal(Request $request)
    {
        if (auth()->check()) {
            Gate::authorize('viewAny', Soal::class);
        }

        $sumber = $request->query('sumber', 'all');
        $kategoriBank = $request->query('kategori_bank', 'all');
        $unusedOnly = $request->boolean('unused_only');
        $forDungeon = $request->boolean('for_dungeon');
        $hasKategoriCol = Schema::hasColumn('soal', 'kategori_bank');
        $hasParentCol = Schema::hasColumn('soal', 'kode_soal_induk');

        $bankCount = Soal::whereNull('kode_kuis')->whereNull('kode_modul')->count();
        if ($sumber === 'bank' && $bankCount === 0) {
            $sumber = 'all';
        }

        $kodeMapel = $request->query('kode_mapel') ?? $request->query('mapel_id');
        $kodeJenjang = $request->query('kode_jenjang') ?? $request->query('jenjang_id');
        $jenisFilter = $request->query('kode_jenis_soal') ?? $request->query('jenis_soal');

        $query = Soal::query()
            ->whereNull('kode_modul')
            ->when(auth()->user() && auth()->user()->isGuru(), function ($q) {
                $q->where(function ($sub) {
                    $sub->whereNull('kode_kuis')
                        ->orWhere('id_penulis', auth()->id())
                        ->orWhereHas('quiz', fn($k) => $k->where('id_pembuat', auth()->id()));
                });
            })
            ->when($sumber === 'bank', fn($q) => $q->whereNull('kode_kuis'))
            ->when($sumber === 'quiz', fn($q) => $q->whereNotNull('kode_kuis'))
            ->when($hasKategoriCol && $kategoriBank === 'umum', function ($q) {
                $q->where(function ($sub) {
                    $sub->whereNull('kategori_bank')->orWhere('kategori_bank', 'umum');
                });
            })
            ->when($hasKategoriCol && in_array($kategoriBank, ['ujian', 'dungeon'], true), fn($q) => $q->where('kategori_bank', $kategoriBank))
            ->when($forDungeon, function ($q) use ($hasKategoriCol) {
                if ($hasKategoriCol) {
                    $q->where(function ($sub) {
                        $sub->whereNull('kategori_bank')->orWhere('kategori_bank', '!=', 'ujian');
                    });
                }
                if (Schema::hasTable('kuis') && Schema::hasTable('master_referensi')) {
                    $q->whereDoesntHave('quiz.tipeQuiz', function ($t) {
                        $t->whereIn(DB::raw("LOWER(COALESCE(nama_referensi, ''))"), ['ulangan', 'ujian', 'evaluasi']);
                    });
                }
            })
            ->when($unusedOnly && $hasParentCol, fn($q) => $q->whereDoesntHave('clonedSoal'))
            ->with(['jenisSoal', 'jenjang', 'mapel', 'pilihanSoal', 'penulis', 'quiz'])
            ->when($hasParentCol, fn($q) => $q->withCount('clonedSoal'))
            ->when(!empty($kodeMapel) && $kodeMapel !== 'all', fn($q) => $q->where('kode_mapel', $kodeMapel))
            ->when(!empty($kodeJenjang) && $kodeJenjang !== 'all', function ($q) use ($kodeJenjang) {
                $q->where(function ($sub) use ($kodeJenjang) {
                    $sub->where('kode_jenjang', $kodeJenjang)
                        ->orWhereNull('kode_jenjang');
                });
            })
            ->when($request->filled('tingkat_soal') && $request->tingkat_soal !== 'all', function ($q) use ($request) {
                $tingkat = strtolower(trim((string) $request->tingkat_soal));
                if ($tingkat === 'sedang') {
                    $q->where(function ($sub) {
                        $sub->where('tingkat_soal', 'sedang')
                            ->orWhereNull('tingkat_soal')
                            ->orWhere('tingkat_soal', '');
                    });
                } else {
                    $q->where('tingkat_soal', $tingkat);
                }
            })
            ->when(!empty($jenisFilter) && $jenisFilter !== 'all', function ($q) use ($jenisFilter) {
                if (strtolower((string) $jenisFilter) === 'bergambar') {
                    $q->whereNotNull('foto_soal')->where('foto_soal', '!=', '');
                } else {
                    $q->where('kode_jenis_soal', $this->resolveJenisSoalKode((string) $jenisFilter));
                }
            })
            ->when($request->filled('q'), function ($q) use ($request) {
                $search = mb_strtolower(trim((string) $request->q));
                $q->where(function ($sub) use ($search) {
                    $sub->whereRaw('LOWER(teks_pertanyaan) LIKE ?', ["%{$search}%"])
                        ->orWhereRaw('LOWER(kode_soal) LIKE ?', ["%{$search}%"])
                        ->orWhereRaw('LOWER(jawaban_benar) LIKE ?', ["%{$search}%"]);
                });
            })
            ->orderByDesc('created_at')
            ->orderByDesc('kode_soal');

        $limit = (int) $request->input('per_page', $request->input('limit', 150));
        $soals = $query->take(min($limit, 300))->get()->map(function ($s) use ($hasKategoriCol) {
            /** @var Soal $s */
            $kodeJenis = $s->kode_jenis_soal ?? MasterReferensi::SOAL_PG;
            $jenisSlug = $kodeJenis === MasterReferensi::SOAL_BS
                ? 'true_false'
                : ($kodeJenis === MasterReferensi::SOAL_ESAI ? 'isian_singkat' : 'kuis');

            $choices = collect(['A', 'B', 'C', 'D'])->map(function (string $label) use ($s, $jenisSlug) {
                $choice = $s->pilihanSoal->firstWhere('label_pilihan', $label);
                return [
                    'label' => $label,
                    'label_pilihan' => $label,
                    'teks' => $choice->teks_pilihan ?? ($jenisSlug === 'true_false' && $label === 'A' ? 'Benar' : ($jenisSlug === 'true_false' && $label === 'B' ? 'Salah' : '')),
                    'teks_pilihan' => $choice->teks_pilihan ?? ($jenisSlug === 'true_false' && $label === 'A' ? 'Benar' : ($jenisSlug === 'true_false' && $label === 'B' ? 'Salah' : '')),
                    'is_correct' => (int) ($choice->status_benar ?? false),
                    'status_benar' => (int) ($choice->status_benar ?? false),
                ];
            })->all();

            $isBank = is_null($s->kode_kuis);
            $quizTitle = $s->quiz?->judul_kuis ?? 'Bank Soal';
            $kelayakan = $s->cekKelayakan();

            return [
                'kode_soal' => $s->kode_soal,
                'is_bank' => $isBank,
                'sumber_label' => $isBank ? 'Bank Soal' : 'Kuis: ' . Str::limit($quizTitle, 20),
                'kategori_bank' => $hasKategoriCol ? ($s->kategori_bank ?: 'umum') : 'umum',
                'cloned_count' => (int) ($s->cloned_soal_count ?? 0),
                'is_layak' => $kelayakan['layak'],
                'masalah_kelayakan' => $kelayakan['masalah'],
                'kode_mapel' => $s->kode_mapel,
                'mapel_nama' => $s->mapel?->nama_mapel ?? 'Semua Mapel',
                'kode_jenjang' => $s->kode_jenjang,
                'jenjang_nama' => $s->jenjang?->nama_referensi ?? '-',
                'kode_jenis_soal' => $kodeJenis,
                'jenis_soal' => $jenisSlug,
                'tingkat_soal' => $s->tingkat_soal ?: 'sedang',
                'teks_pertanyaan' => $s->teks_pertanyaan,
                'pertanyaan' => $s->teks_pertanyaan,
                'jawaban_benar' => $s->jawaban_benar,
                'jawaban_singkat' => $jenisSlug === 'isian_singkat' ? $s->jawaban_benar : '',
                'poin_soal' => (int) ($s->poin_soal ?? 10),
                'poin' => (int) ($s->poin_soal ?? 10),
                'durasi_detik' => (int) ($s->durasi_detik ?? 20),
                'timer' => (string) ($s->durasi_detik ?? 20),
                'foto_soal' => $s->foto_soal,
                'foto_url' => $s->foto_soal ? asset('storage/' . $s->foto_soal) : null,
                'penulis_nama' => $s->penulis?->nama_pengguna ?? 'Admin',
                'pilihan' => $choices,
            ];
        });

        return response()->json([
            'success' => true,
            'total' => $soals->count(),
            'sumber_used' => $sumber,
            'data' => $soals,
        ]);
    }

    // Menyalin satu atau lebih soal kuis ke Bank Soal (standalone: kode_kuis = null, kode_modul = null)
    public function copyToBank(Request $request)
    {
        $request->validate([
            'soal_ids' => 'required|array|min:1',
            'soal_ids.*' => 'string|exists:soal,kode_soal',
        ]);

        $soals = Soal::with(['pilihanSoal', 'quiz.tipeQuiz'])->whereIn('kode_soal', $request->soal_ids)->get();
        $insertedCount = 0;
        $skippedCount = 0;
        $hasParentCol = Schema::hasColumn('soal', 'kode_soal_induk');
        $hasKategoriCol = Schema::hasColumn('soal', 'kategori_bank');

        DB::transaction(function () use ($soals, $hasParentCol, $hasKategoriCol, &$insertedCount, &$skippedCount) {
            $normalizedCache = [];

            foreach ($soals as $soal) {
                $kodeMapel = $soal->kode_mapel ?? $soal->quiz?->kode_mapel;
                if (!$kodeMapel) {
                    $skippedCount++;
                    continue;
                }

                $pertanyaanLower = mb_strtolower(trim((string) $soal->teks_pertanyaan));
                $normalizedTarget = Soal::normalizeQuestionText($soal->teks_pertanyaan);

                $exists = Soal::whereNull('kode_kuis')
                    ->whereNull('kode_modul')
                    ->where('kode_mapel', $kodeMapel)
                    ->where(function ($q) use ($soal, $pertanyaanLower, $hasParentCol) {
                        if ($hasParentCol) {
                            $q->where('kode_soal_induk', $soal->kode_soal);
                        }
                        if ($pertanyaanLower !== '') {
                            $q->orWhereRaw('LOWER(TRIM(teks_pertanyaan)) = ?', [$pertanyaanLower]);
                        }
                    })
                    ->exists();

                if (!$exists && $normalizedTarget !== '') {
                    if (!isset($normalizedCache[$kodeMapel])) {
                        $normalizedCache[$kodeMapel] = Soal::whereNull('kode_kuis')
                            ->whereNull('kode_modul')
                            ->where('kode_mapel', $kodeMapel)
                            ->pluck('teks_pertanyaan')
                            ->map(fn($p) => Soal::normalizeQuestionText($p))
                            ->filter()
                            ->flip()
                            ->all();
                    }
                    $exists = isset($normalizedCache[$kodeMapel][$normalizedTarget]);
                }

                if ($exists) {
                    $skippedCount++;
                    continue;
                }

                $payload = [
                    'kode_kuis' => null,
                    'kode_modul' => null,
                    'kode_mapel' => $kodeMapel,
                    'kode_jenjang' => $soal->kode_jenjang ?? $soal->quiz?->kode_jenjang,
                    'kode_jenis_soal' => $soal->kode_jenis_soal,
                    'tingkat_soal' => $soal->tingkat_soal ?: 'sedang',
                    'id_penulis' => auth()->id() ?? $soal->id_penulis,
                    'status_aktif' => true,
                    'teks_pertanyaan' => $soal->teks_pertanyaan,
                    'jawaban_benar' => $soal->jawaban_benar,
                    'foto_soal' => $soal->foto_soal,
                    'poin_soal' => $soal->poin_soal ?? 10,
                    'durasi_detik' => $soal->durasi_detik ?? 20,
                ];
                if ($hasParentCol) {
                    $payload['kode_soal_induk'] = $soal->kode_soal;
                }
                if ($hasKategoriCol) {
                    $payload['kategori_bank'] = ($soal->quiz && $soal->quiz->isModeUjian())
                        ? 'ujian'
                        : ($soal->kategori_bank ?: 'umum');
                }

                $newBankSoal = Soal::create($payload);
                if ($normalizedTarget !== '') {
                    $normalizedCache[$kodeMapel][$normalizedTarget] = true;
                }

                foreach ($soal->pilihanSoal as $pilihan) {
                    $pilihanData = [
                        'kode_soal' => $newBankSoal->kode_soal,
                        'label_pilihan' => $pilihan->label_pilihan,
                        'teks_pilihan' => $pilihan->teks_pilihan,
                        'status_benar' => $pilihan->status_benar,
                    ];
                    if (Schema::hasColumn('pilihan_soal', 'tetap_di_bawah')) {
                        $pilihanData['tetap_di_bawah'] = !empty($pilihan->tetap_di_bawah);
                    }
                    $newBankSoal->pilihanSoal()->create($pilihanData);
                }

                $insertedCount++;
            }
        });

        $message = "Berhasil menyalin {$insertedCount} soal ke Bank Soal.";
        if ($skippedCount > 0) {
            $message .= " ({$skippedCount} soal dilewati karena sudah ada di Bank Soal).";
        }

        if ($request->wantsJson() || $request->ajax() || $request->is('api/*')) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'inserted' => $insertedCount,
                'skipped' => $skippedCount,
            ]);
        }

        return redirect()->back()->with('success', $message);
    }

    // Assign / menyalin satu atau lebih soal dari Bank Soal ke suatu Quiz/Dungeon
    public function assignToQuiz(Request $request)
    {
        $request->merge([
            'kode_kuis' => $request->input('kode_kuis') ?? $request->input('id_quiz'),
        ]);

        $request->validate([
            'kode_kuis' => 'required|string|exists:kuis,kode_kuis',
            'soal_ids' => 'required|array|min:1',
            'soal_ids.*' => 'string|exists:soal,kode_soal',
        ]);

        $quiz = Quiz::with('tipeQuiz')->findOrFail($request->kode_kuis);
        if (auth()->check()) {
            if ($quiz->isDungeon()) {
                Gate::authorize('addSoal', $quiz);
            } else {
                Gate::authorize('update', $quiz);
            }
        }

        $bankSoals = Soal::with('pilihanSoal')
            ->whereIn('kode_soal', $request->soal_ids)
            ->get();

        $insertedCount = 0;
        $skippedCount = 0;
        $hasParentCol = Schema::hasColumn('soal', 'kode_soal_induk');
        $hasKategoriCol = Schema::hasColumn('soal', 'kategori_bank');

        DB::transaction(function () use ($quiz, $bankSoals, $hasParentCol, $hasKategoriCol, &$insertedCount, &$skippedCount) {
            $existingNormalized = Soal::where('kode_kuis', $quiz->kode_kuis)
                ->pluck('teks_pertanyaan')
                ->map(fn($p) => Soal::normalizeQuestionText($p))
                ->filter()
                ->flip()
                ->all();

            foreach ($bankSoals as $bankSoal) {
                /** @var Soal $bankSoal */
                if ($quiz->isDungeon() && $hasKategoriCol && $bankSoal->isKhususUjian()) {
                    $skippedCount++;
                    continue;
                }

                $pertanyaanLower = mb_strtolower(trim((string) $bankSoal->teks_pertanyaan));
                $normalizedTarget = Soal::normalizeQuestionText($bankSoal->teks_pertanyaan);

                $exists = Soal::where('kode_kuis', $quiz->kode_kuis)
                    ->where(function ($q) use ($bankSoal, $pertanyaanLower, $hasParentCol) {
                        if ($hasParentCol) {
                            $q->where('kode_soal_induk', $bankSoal->kode_soal);
                        }
                        if ($pertanyaanLower !== '') {
                            $q->orWhereRaw('LOWER(TRIM(teks_pertanyaan)) = ?', [$pertanyaanLower]);
                        }
                    })
                    ->exists();

                if (!$exists && $normalizedTarget !== '') {
                    $exists = isset($existingNormalized[$normalizedTarget]);
                }

                if ($exists) {
                    $skippedCount++;
                    continue;
                }

                $payload = [
                    'kode_kuis' => $quiz->kode_kuis,
                    'kode_modul' => null,
                    'kode_mapel' => $quiz->kode_mapel,
                    'kode_jenjang' => $bankSoal->kode_jenjang ?? $quiz->kode_jenjang,
                    'kode_jenis_soal' => $bankSoal->kode_jenis_soal,
                    'tingkat_soal' => $bankSoal->tingkat_soal ?? ($quiz->isDungeon() ? 'sedang' : 'sedang'),
                    'id_penulis' => auth()->id() ?? $bankSoal->id_penulis,
                    'status_aktif' => true,
                    'teks_pertanyaan' => $bankSoal->teks_pertanyaan,
                    'jawaban_benar' => $bankSoal->jawaban_benar,
                    'foto_soal' => $bankSoal->foto_soal,
                    'poin_soal' => $bankSoal->poin_soal ?? 10,
                    'durasi_detik' => $bankSoal->durasi_detik ?? 20,
                ];
                if ($hasParentCol) {
                    $payload['kode_soal_induk'] = $bankSoal->kode_soal;
                }
                if ($hasKategoriCol) {
                    $payload['kategori_bank'] = $quiz->isModeUjian() ? 'ujian' : ($bankSoal->kategori_bank ?: 'umum');
                }

                $newSoal = Soal::create($payload);
                if ($normalizedTarget !== '') {
                    $existingNormalized[$normalizedTarget] = true;
                }

                foreach ($bankSoal->pilihanSoal as $pilihan) {
                    $pilihanData = [
                        'kode_soal' => $newSoal->kode_soal,
                        'label_pilihan' => $pilihan->label_pilihan,
                        'teks_pilihan' => $pilihan->teks_pilihan,
                        'status_benar' => $pilihan->status_benar,
                    ];
                    if (Schema::hasColumn('pilihan_soal', 'tetap_di_bawah')) {
                        $pilihanData['tetap_di_bawah'] = !empty($pilihan->tetap_di_bawah);
                    }
                    $newSoal->pilihanSoal()->create($pilihanData);
                }

                $insertedCount++;
            }
        });

        $message = "Berhasil memasukkan {$insertedCount} soal ke kuis '{$quiz->judul_kuis}'.";
        if ($skippedCount > 0) {
            $message .= " ({$skippedCount} soal dilewati karena sudah ada di kuis ini).";
        }

        if ($request->wantsJson() || $request->ajax() || $request->is('api/*')) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'inserted' => $insertedCount,
                'skipped' => $skippedCount,
            ]);
        }

        return redirect()->back()->with('success', $message);
    }

    // Duplikat cepat satu soal (beserta pilihan jawabannya) lalu arahkan ke halaman edit.
    public function duplicate($id)
    {
        if (auth()->check()) {
            Gate::authorize('create', Soal::class);
        }

        $source = Soal::with('pilihanSoal')
            ->where('kode_soal', $id)
            ->firstOrFail();

        $newSoal = DB::transaction(function () use ($source) {
            $payload = [
                'kode_kuis' => $source->kode_kuis,
                'kode_modul' => $source->kode_modul,
                'kode_mapel' => $source->kode_mapel ?? $source->quiz?->kode_mapel,
                'kode_jenjang' => $source->kode_jenjang ?? $source->quiz?->kode_jenjang,
                'kode_jenis_soal' => $source->kode_jenis_soal,
                'tingkat_soal' => $source->tingkat_soal ?: 'sedang',
                'id_penulis' => auth()->id() ?? $source->id_penulis,
                'status_aktif' => true,
                'teks_pertanyaan' => '[Salinan] ' . $source->teks_pertanyaan,
                'jawaban_benar' => $source->jawaban_benar,
                'foto_soal' => $source->foto_soal,
                'poin_soal' => $source->poin_soal ?? 10,
                'durasi_detik' => $source->durasi_detik ?? 20,
            ];
            if (Schema::hasColumn('soal', 'kategori_bank')) {
                $payload['kategori_bank'] = $source->kategori_bank ?: 'umum';
            }

            $cloned = Soal::create($payload);

            foreach ($source->pilihanSoal as $pilihan) {
                $pilihanData = [
                    'kode_soal' => $cloned->kode_soal,
                    'label_pilihan' => $pilihan->label_pilihan,
                    'teks_pilihan' => $pilihan->teks_pilihan,
                    'status_benar' => $pilihan->status_benar,
                ];
                if (Schema::hasColumn('pilihan_soal', 'tetap_di_bawah')) {
                    $pilihanData['tetap_di_bawah'] = !empty($pilihan->tetap_di_bawah);
                }
                $cloned->pilihanSoal()->create($pilihanData);
            }

            return $cloned;
        });

        return redirect()
            ->route('soal.edit', $newSoal->kode_soal)
            ->with('success', 'Soal berhasil diduplikasi! Silakan ubah teks atau opsi sesuai kebutuhan.');
    }

    // Hapus massal soal terpilih dengan pengecekan otorisasi per soal.
    public function batchDelete(Request $request)
    {
        $request->validate([
            'soal_ids' => 'required|array|min:1',
            'soal_ids.*' => 'string|exists:soal,kode_soal',
        ]);

        $soals = Soal::whereIn('kode_soal', $request->soal_ids)->get();
        $deleted = 0;
        $skipped = 0;

        DB::transaction(function () use ($soals, &$deleted, &$skipped) {
            foreach ($soals as $soal) {
                if (auth()->check() && Gate::denies('delete', $soal)) {
                    $skipped++;
                    continue;
                }

                $fotoPath = $soal->foto_soal;
                $soal->pilihanSoal()->delete();
                $soal->delete();

                if ($fotoPath && !Soal::where('foto_soal', $fotoPath)->exists() && Storage::disk('public')->exists($fotoPath)) {
                    Storage::disk('public')->delete($fotoPath);
                }

                $deleted++;
            }
        });

        $msg = "Berhasil menghapus {$deleted} soal terpilih.";
        if ($skipped > 0) {
            $msg .= " ({$skipped} soal dilewati karena tidak memiliki izin hapus).";
        }

        return redirect()->back()->with($deleted > 0 ? 'success' : 'error', $msg);
    }

    // Ubah massal Mapel, Jenjang, Peruntukan Bank, dan/atau Tingkat Kesulitan soal terpilih.
    public function batchUpdate(Request $request)
    {
        $request->merge([
            'kode_mapel' => $request->input('kode_mapel') ?? $request->input('id_mapel'),
            'kode_jenjang' => $request->input('kode_jenjang') ?? $request->input('id_jenjang'),
        ]);

        $validated = $request->validate([
            'soal_ids' => 'required|array|min:1',
            'soal_ids.*' => 'string|exists:soal,kode_soal',
            'kode_mapel' => 'nullable|string|exists:mapel,kode_mapel',
            'kode_jenjang' => ['nullable', 'string', Rule::exists('master_referensi', 'kode_referensi')->where('grup_referensi', 'jenjang')],
            'tingkat_soal' => 'nullable|in:mudah,sedang,sulit',
            'kategori_bank' => 'nullable|in:umum,ujian,dungeon',
        ]);

        if (
            empty($validated['kode_mapel'])
            && empty($validated['kode_jenjang'])
            && empty($validated['tingkat_soal'])
            && empty($validated['kategori_bank'])
        ) {
            return redirect()->back()->with('error', 'Pilih minimal satu atribut (Mapel, Jenjang, Peruntukan, atau Tingkat) yang ingin diubah.');
        }

        $soals = Soal::whereIn('kode_soal', $validated['soal_ids'])->get();
        $updated = 0;
        $skipped = 0;
        $hasKategoriCol = Schema::hasColumn('soal', 'kategori_bank');

        $tingkatMap = [
            'mudah' => ['poin' => 10, 'durasi' => 20],
            'sedang' => ['poin' => 20, 'durasi' => 30],
            'sulit' => ['poin' => 30, 'durasi' => 60],
        ];

        DB::transaction(function () use ($soals, $validated, $tingkatMap, $hasKategoriCol, &$updated, &$skipped) {
            foreach ($soals as $soal) {
                if (auth()->check() && Gate::denies('update', $soal)) {
                    $skipped++;
                    continue;
                }

                $data = [];
                if (!empty($validated['kode_mapel'])) {
                    $data['kode_mapel'] = (string) $validated['kode_mapel'];
                }
                if (!empty($validated['kode_jenjang'])) {
                    $data['kode_jenjang'] = (string) $validated['kode_jenjang'];
                }
                if (!empty($validated['tingkat_soal'])) {
                    $t = $validated['tingkat_soal'];
                    $data['tingkat_soal'] = $t;
                    $data['poin_soal'] = $tingkatMap[$t]['poin'];
                    $data['durasi_detik'] = $tingkatMap[$t]['durasi'];
                }
                if ($hasKategoriCol && !empty($validated['kategori_bank'])) {
                    $data['kategori_bank'] = $validated['kategori_bank'];
                }

                if (empty($data)) {
                    $skipped++;
                    continue;
                }

                $soal->update($data);
                $updated++;
            }
        });

        $msg = "Berhasil memperbarui {$updated} soal terpilih.";
        if ($skipped > 0) {
            $msg .= " ({$skipped} soal dilewati karena bukan milik Anda).";
        }

        return redirect()->back()->with($updated > 0 ? 'success' : 'error', $msg);
    }

    // Mengambil ringkasan pratinjau data ekspor (10 baris pertama + total) sebelum diunduh
    public function exportPreview(Request $request)
    {
        if (auth()->check()) {
            Gate::authorize('viewAny', Soal::class);
        }

        $query = $this->buildFilteredQuery($request);
        $total = (clone $query)->count();
        $sampleSoals = (clone $query)->limit(10)->get();

        $preview = $sampleSoals->map(function ($s, $idx) {
            /** @var Soal $s */
            $jenisLabel = match ($s->kode_jenis_soal) {
                MasterReferensi::SOAL_ESAI => 'Isian Singkat',
                MasterReferensi::SOAL_BS => 'Benar / Salah',
                default => 'Pilihan Ganda',
            };

            return [
                'no' => $idx + 1,
                'kode_soal' => $s->kode_soal ?: '-',
                'mapel' => $s->mapel?->nama_mapel ?? $s->quiz?->mapel?->nama_mapel ?? '-',
                'jenjang' => $s->jenjang?->nama_referensi ?? $s->quiz?->jenjang?->nama_referensi ?? '-',
                'jenis' => $jenisLabel,
                'tingkat' => ucfirst($s->tingkat_soal ?? 'sedang'),
                'pertanyaan' => Str::limit(strip_tags((string) $s->teks_pertanyaan), 80),
                'kunci' => $s->jawaban_benar ?? '-',
                'poin' => (int) ($s->poin_soal ?? 10),
                'durasi' => (int) ($s->durasi_detik ?? 20),
                'peruntukan' => $s->isKhususUjian() ? 'Khusus Ujian' : 'Umum / Latihan',
            ];
        });

        $filters = [];
        $mapelFilter = $request->input('kode_mapel') ?? $request->input('mapel_id') ?? $request->input('mapel');
        $jenjangFilter = $request->input('kode_jenjang') ?? $request->input('jenjang_id') ?? $request->input('jenjang');
        if (!empty($mapelFilter) && $mapelFilter !== 'all') {
            $m = Mapel::find($mapelFilter);
            if ($m) {
                $filters[] = 'Mapel: ' . $m->nama_mapel;
            }
        }
        if (!empty($jenjangFilter) && $jenjangFilter !== 'all') {
            $j = MasterReferensi::find($jenjangFilter);
            if ($j) {
                $filters[] = 'Jenjang: ' . $j->nama_referensi;
            }
        }
        $tingkatFilter = $request->input('tingkat_soal') ?? $request->input('tingkat');
        if (!empty($tingkatFilter) && $tingkatFilter !== 'all') {
            $filters[] = 'Tingkat: ' . ucfirst((string) $tingkatFilter);
        }
        if ($request->filled('kategori_bank') && $request->kategori_bank !== 'all') {
            $filters[] = 'Peruntukan: ' . ($request->kategori_bank === 'ujian' ? 'Khusus Ujian' : 'Umum');
        }

        return response()->json([
            'status' => 'success',
            'total' => $total,
            'preview' => $preview,
            'filter_summary' => count($filters) > 0 ? implode(' • ', $filters) : 'Semua Data Soal (Tanpa Filter Spesifik)',
            'download_url' => route('soal.export.csv', $request->query()),
        ]);
    }

    // Ekspor soal (mengikuti filter aktif) ke format CSV UTF-8 BOM yang siap dibuka di Excel.
    public function exportCsv(Request $request)
    {
        if (auth()->check()) {
            Gate::authorize('viewAny', Soal::class);
        }

        $soals = $this->buildFilteredQuery($request)->get();
        $filename = 'bank-soal-' . now()->format('Ymd-His') . '.csv';

        return response()->streamDownload(function () use ($soals) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, [
                'Kode Soal',
                'Sumber',
                'Peruntukan',
                'Mapel',
                'Jenjang',
                'Jenis',
                'Tingkat',
                'Pertanyaan',
                'Opsi A',
                'Opsi B',
                'Opsi C',
                'Opsi D',
                'Kunci Jawaban',
                'Poin',
                'Durasi (Detik)',
            ]);

            foreach ($soals as $soal) {
                $opts = $soal->pilihanSoal->keyBy(fn($p) => strtoupper((string) $p->label_pilihan));
                $jenisLabel = match ($soal->kode_jenis_soal) {
                    MasterReferensi::SOAL_ESAI => 'isian',
                    MasterReferensi::SOAL_BS => 'benar_salah',
                    default => 'pilihan_ganda',
                };

                fputcsv($out, [
                    $soal->kode_soal ?? '',
                    $soal->kode_kuis ? ($soal->quiz?->judul_kuis ?? 'Kuis') : 'Bank Soal',
                    $soal->isKhususUjian() ? 'Khusus Ujian' : 'Umum',
                    $soal->mapel?->nama_mapel ?? $soal->quiz?->mapel?->nama_mapel ?? '',
                    $soal->jenjang?->nama_referensi ?? $soal->quiz?->jenjang?->nama_referensi ?? '-',
                    $jenisLabel,
                    $soal->tingkat_soal ?? 'sedang',
                    $soal->teks_pertanyaan ?? '',
                    $opts->get('A')?->teks_pilihan ?? '',
                    $opts->get('B')?->teks_pilihan ?? '',
                    $opts->get('C')?->teks_pilihan ?? '',
                    $opts->get('D')?->teks_pilihan ?? '',
                    $soal->jawaban_benar ?? '',
                    $soal->poin_soal ?? 10,
                    $soal->durasi_detik ?? 20,
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    // Unduh template CSV siap isi untuk impor massal soal ke Bank Soal.
    public function templateCsv()
    {
        if (auth()->check()) {
            Gate::authorize('create', Soal::class);
        }

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, [
                'kode_soal',
                'pertanyaan',
                'jenis',
                'tingkat',
                'opsi_a',
                'opsi_b',
                'opsi_c',
                'opsi_d',
                'kunci',
                'poin',
                'durasi',
                'peruntukan',
            ]);

            fputcsv($out, [
                '# OPSIONAL: Kode unik (kosongkan jika otomatis)',
                '# WAJIB: Teks pertanyaan',
                '# WAJIB: pilihan_ganda / benar_salah / isian',
                '# WAJIB: mudah / sedang / sulit',
                '# Teks Opsi A (Wajib untuk pilihan_ganda)',
                '# Teks Opsi B (Wajib untuk pilihan_ganda)',
                '# Teks Opsi C (Kosongkan jika 2 opsi)',
                '# Teks Opsi D (Kosongkan jika 2-3 opsi)',
                '# WAJIB: Kunci (A/B/C/D untuk PG, Benar/Salah untuk benar_salah, teks untuk isian)',
                '# Poin angka (Opsional: 10/20/30)',
                '# Durasi detik (Opsional: 20/30/60)',
                '# umum / ujian (Opsional)',
            ]);

            fputcsv($out, [
                'SOAL-PG-001',
                'Berapakah hasil dari perkalian 12 x 8?',
                'pilihan_ganda',
                'mudah',
                '84',
                '96',
                '104',
                '112',
                'B',
                '10',
                '20',
                'umum',
            ]);

            fputcsv($out, [
                'SOAL-BS-001',
                'Air mendidih pada suhu 100 derajat Celcius pada tekanan udara 1 atm.',
                'benar_salah',
                'mudah',
                'Benar',
                'Salah',
                '',
                '',
                'A',
                '10',
                '20',
                'umum',
            ]);

            fputcsv($out, [
                'SOAL-IS-001',
                'Ibu kota negara Indonesia adalah ...',
                'isian',
                'sedang',
                '',
                '',
                '',
                '',
                'Jakarta',
                '20',
                '30',
                'ujian',
            ]);

            fclose($out);
        }, 'template-impor-bank-soal.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    // Impor soal massal dari file CSV ke Bank Soal (kode_kuis = null, kode_modul = null).
    public function importCsv(Request $request)
    {
        if (auth()->check()) {
            Gate::authorize('create', Soal::class);
        }

        $request->merge([
            'kode_mapel' => $request->input('kode_mapel') ?? $request->input('id_mapel'),
            'kode_jenjang' => $request->input('kode_jenjang') ?? $request->input('id_jenjang'),
        ]);

        $validated = $request->validate([
            'csv_file' => 'required|file|mimes:csv,txt|max:5120',
            'kode_mapel' => 'required|string|exists:mapel,kode_mapel',
            'kode_jenjang' => ['required', 'string', Rule::exists('master_referensi', 'kode_referensi')->where('grup_referensi', 'jenjang')],
            'kategori_bank' => 'nullable|in:umum,ujian,dungeon',
        ], [
            'csv_file.required' => 'File CSV wajib diunggah.',
            'kode_mapel.required' => 'Mata pelajaran wajib dipilih.',
            'kode_jenjang.required' => 'Jenjang pendidikan (SD/SMP/SMA) wajib dipilih.',
        ]);

        $rawContent = file_get_contents($request->file('csv_file')->getRealPath());
        $rawContent = preg_replace('/^\xEF\xBB\xBF/', '', $rawContent);
        $lines = preg_split('/\r\n|\r|\n/', trim((string) $rawContent));

        if (count($lines) < 2) {
            return redirect()->back()->with('error', 'File CSV kosong atau tidak memiliki baris data.');
        }

        $delimiter = substr_count($lines[0], ';') > substr_count($lines[0], ',') ? ';' : ',';
        $headers = array_map(fn($h) => strtolower(trim((string) $h)), str_getcsv($lines[0], $delimiter));

        $inserted = 0;
        $skipped = 0;
        $rowErrors = [];
        $defaultKategori = $validated['kategori_bank'] ?? 'umum';
        $hasKategoriCol = Schema::hasColumn('soal', 'kategori_bank');

        $tingkatDefaults = [
            'mudah' => ['poin' => 10, 'durasi' => 20],
            'sedang' => ['poin' => 20, 'durasi' => 30],
            'sulit' => ['poin' => 30, 'durasi' => 60],
        ];

        $existingNormalized = Soal::whereNull('kode_kuis')
            ->whereNull('kode_modul')
            ->where('kode_mapel', (string) $validated['kode_mapel'])
            ->where('kode_jenjang', (string) $validated['kode_jenjang'])
            ->pluck('teks_pertanyaan')
            ->map(fn($p) => Soal::normalizeQuestionText($p))
            ->filter()
            ->flip()
            ->all();

        DB::transaction(function () use ($lines, $delimiter, $headers, $validated, $tingkatDefaults, $defaultKategori, $hasKategoriCol, &$existingNormalized, &$inserted, &$skipped, &$rowErrors) {
            for ($i = 1; $i < count($lines); $i++) {
                $rawLine = trim($lines[$i]);
                if ($rawLine === '') {
                    continue;
                }

                $cols = str_getcsv($rawLine, $delimiter);
                $row = [];
                foreach ($headers as $idx => $key) {
                    $row[$key] = trim((string) ($cols[$idx] ?? ''));
                }

                $pertanyaan = $row['pertanyaan'] ?? '';
                if (str_starts_with($pertanyaan, '#') || str_starts_with($row['kode_soal'] ?? '', '#')) {
                    continue;
                }

                $kunci = $row['kunci'] ?? ($row['kunci_jawaban'] ?? '');
                $lineDisplay = $i + 1;

                if ($pertanyaan === '' || $kunci === '') {
                    $skipped++;
                    $rowErrors[] = "Baris {$lineDisplay}: Pertanyaan atau kunci jawaban kosong.";
                    continue;
                }

                $normalized = Soal::normalizeQuestionText($pertanyaan);
                if ($normalized !== '' && isset($existingNormalized[$normalized])) {
                    $skipped++;
                    $rowErrors[] = "Baris {$lineDisplay}: Pertanyaan sudah ada di bank soal (duplikat).";
                    continue;
                }

                $rawJenis = strtolower($row['jenis'] ?? 'pilihan_ganda');
                $kodeJenisSoal = $this->resolveJenisSoalKode($rawJenis);

                $tingkat = strtolower($row['tingkat'] ?? 'sedang');
                if (!isset($tingkatDefaults[$tingkat])) {
                    $tingkat = 'sedang';
                }

                $poin = !empty($row['poin']) && is_numeric($row['poin']) ? (int) $row['poin'] : $tingkatDefaults[$tingkat]['poin'];
                $durasi = !empty($row['durasi']) && is_numeric($row['durasi']) ? (int) $row['durasi'] : $tingkatDefaults[$tingkat]['durasi'];

                $jawabanBenarVal = $kunci;
                $choices = [];

                if ($kodeJenisSoal === MasterReferensi::SOAL_PG) {
                    $optMap = [
                        'A' => $row['opsi_a'] ?? '',
                        'B' => $row['opsi_b'] ?? '',
                        'C' => $row['opsi_c'] ?? '',
                        'D' => $row['opsi_d'] ?? '',
                    ];
                    $kunciUpper = strtoupper($kunci);
                    $hasCorrectChoice = false;

                    foreach ($optMap as $label => $teks) {
                        if ($teks === '') {
                            continue;
                        }
                        $isCorrect = ($kunciUpper === $label) || (mb_strtolower($kunci) === mb_strtolower($teks));
                        if ($isCorrect) {
                            $jawabanBenarVal = $label;
                            $hasCorrectChoice = true;
                        }
                        $choices[] = [
                            'label_pilihan' => $label,
                            'teks_pilihan' => $teks,
                            'status_benar' => $isCorrect,
                        ];
                    }
                    if (count($choices) < 2 || !$hasCorrectChoice) {
                        $skipped++;
                        $rowErrors[] = "Baris {$lineDisplay}: Pilihan ganda butuh minimal 2 opsi dan kunci (A/B/C/D) yang valid.";
                        continue;
                    }
                } elseif ($kodeJenisSoal === MasterReferensi::SOAL_BS) {
                    $isBenar = in_array(strtolower($kunci), ['benar', 'a', 'true', '1'], true);
                    $jawabanBenarVal = $isBenar ? 'A' : 'B';
                    $choices = [
                        ['label_pilihan' => 'A', 'teks_pilihan' => 'Benar', 'status_benar' => $isBenar],
                        ['label_pilihan' => 'B', 'teks_pilihan' => 'Salah', 'status_benar' => !$isBenar],
                    ];
                }

                $rowKategoriRaw = strtolower(trim($row['peruntukan'] ?? ($row['kategori'] ?? ($row['kategori_bank'] ?? ''))));
                $rowKategori = in_array($rowKategoriRaw, ['ujian', 'khusus ujian', 'ulangan', 'exam'], true)
                    ? 'ujian'
                    : ($rowKategoriRaw === 'umum' ? 'umum' : $defaultKategori);

                $payload = [
                    'kode_kuis' => null,
                    'kode_modul' => null,
                    'kode_mapel' => (string) $validated['kode_mapel'],
                    'kode_jenjang' => (string) $validated['kode_jenjang'],
                    'kode_jenis_soal' => $kodeJenisSoal,
                    'tingkat_soal' => $tingkat,
                    'id_penulis' => auth()->id(),
                    'status_aktif' => true,
                    'teks_pertanyaan' => $pertanyaan,
                    'jawaban_benar' => $jawabanBenarVal,
                    'poin_soal' => $poin,
                    'durasi_detik' => $durasi,
                ];

                if (!empty($row['kode_soal']) && !str_starts_with($row['kode_soal'], '#')) {
                    $checkCode = trim($row['kode_soal']);
                    if (!Soal::where('kode_soal', $checkCode)->exists()) {
                        $payload['kode_soal'] = $checkCode;
                    }
                }

                if ($hasKategoriCol) {
                    $payload['kategori_bank'] = $rowKategori;
                }

                $soal = Soal::create($payload);

                foreach ($choices as $c) {
                    $soal->pilihanSoal()->create($c);
                }

                if ($normalized !== '') {
                    $existingNormalized[$normalized] = true;
                }

                $inserted++;
            }
        });

        $msg = "Impor selesai: {$inserted} soal berhasil ditambahkan ke Bank Soal.";
        if ($skipped > 0) {
            $msg .= " ({$skipped} baris dilewati).";
            if (!empty($rowErrors)) {
                $detailSample = array_slice($rowErrors, 0, 3);
                $msg .= ' Rincian: ' . implode(' | ', $detailSample);
                if (count($rowErrors) > 3) {
                    $msg .= ' (+ ' . (count($rowErrors) - 3) . ' baris lainnya)';
                }
            }
        }

        return redirect()->route('admin.soal')->with($inserted > 0 ? 'success' : 'error', $msg);
    }
}
