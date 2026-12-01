<?php

namespace App\Http\Controllers;

use App\Models\Quiz;
use App\Models\LogAktivitas;
use App\Models\Soal;
use App\Models\PilihanSoal;
use App\Models\Jenjang;
use App\Models\User;
use App\Models\HasilQuizModul;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;

// Controller khusus untuk mengelola data kuis pembelajaran.
class QuizController extends Controller
{
    private function studentCanAccessQuiz(User $student, Quiz $quiz): bool
    {
        return ($quiz->id_jenjang === null || (int) $quiz->id_jenjang === (int) $student->id_jenjang)
            && ($quiz->id_tingkat_kelas === null || (int) $quiz->id_tingkat_kelas === (int) $student->id_tingkat_kelas);
    }

    private function guruUsersForAssignment(?User $user)
    {
        if (!$user || !$user->isAdmin() || !Schema::hasTable('user')) {
            return collect();
        }

        return User::where('id_tipeuser', 2)->orderBy('nama')->get();
    }

    private function resolvePembuatIdForStore(Request $request): ?int
    {
        $user = $request->user() ?? auth()->user();
        if (!$user) {
            return null;
        }
        if ($user->isGuru()) {
            return (int) $user->id_user;
        }
        if ($user->isAdmin() && $request->filled('id_pembuat')) {
            return (int) $request->input('id_pembuat');
        }

        return (int) $user->id_user;
    }

    // Mengubah pengaturan Mode Ujian (token) secara konsisten di web & API.
    private function resolveExamModePayload(Request $request, ?Quiz $existingQuiz = null, bool $isDungeon = false): array
    {
        if ($isDungeon) {
            return [
                'token' => null,
                'id_tipequiz' => $request->input('id_tipequiz', $existingQuiz?->id_tipequiz ?? 3),
                'opsi_preview' => 'tipe_saja',
                'acak_soal' => false,
                'batas_percobaan' => null,
                'tampilkan_hasil_ujian' => true,
            ];
        }

        $isExamMode = $request->boolean('use_token') || $request->input('quiz_mode_type') === 'ujian';

        $tipeUjianId = null;
        if ($isExamMode && Schema::hasTable('tipequiz')) {
            $tipeUjianId = DB::table('tipequiz')
                ->whereIn(DB::raw("LOWER(COALESCE(nama_tipe, ''))"), ['ujian', 'ulangan', 'evaluasi'])
                ->orderByRaw("CASE LOWER(COALESCE(nama_tipe, '')) WHEN 'ujian' THEN 0 WHEN 'ulangan' THEN 1 ELSE 2 END")
                ->value('id_tipequiz');
        }

        $token = null;
        if ($isExamMode) {
            $rawToken = trim((string) $request->input('token', ''));
            $token = $rawToken !== '' ? $rawToken : ($existingQuiz?->token ?: strtoupper(Str::random(6)));
        }

        $tipeDefault = $request->input('id_tipequiz') ?: ($existingQuiz?->id_tipequiz ?? 1);
        if (!$isExamMode && Schema::hasTable('tipequiz') && $existingQuiz && $existingQuiz->isModeUjian()) {
            $harianId = DB::table('tipequiz')->whereRaw("LOWER(COALESCE(nama_tipe, '')) = 'harian'")->value('id_tipequiz');
            if ($harianId) {
                $tipeDefault = $harianId;
            }
        }

        return [
            'token' => $token,
            'id_tipequiz' => $isExamMode && $tipeUjianId ? (int) $tipeUjianId : (int) $tipeDefault,
            'opsi_preview' => $isExamMode ? 'tipe_saja' : $request->input('opsi_preview', $existingQuiz?->opsi_preview ?? 'lengkap'),
            'acak_soal' => $isExamMode
                ? ($request->has('acak_soal') ? $request->boolean('acak_soal') : true)
                : $request->boolean('acak_soal', $existingQuiz?->acak_soal ?? false),
            'batas_percobaan' => $isExamMode
                ? ($request->filled('batas_percobaan') ? (int) $request->input('batas_percobaan') : 1)
                : ($request->filled('batas_percobaan') ? (int) $request->input('batas_percobaan') : null),
            'tampilkan_hasil_ujian' => $isExamMode
                ? ($request->has('tampilkan_hasil_ujian') ? $request->boolean('tampilkan_hasil_ujian') : true)
                : true,
        ];
    }

    // Menampilkan daftar kuis untuk halaman admin atau guru.
    public function index(Request $request)
    {
        $filters = $request->validate([
            'jenjang' => ['nullable', 'string', 'max:32'],
            'tingkat_kelas' => ['nullable', 'integer', 'exists:tingkat_kelas,id_tingkat'],
            'tingkat' => ['nullable', 'integer', 'exists:tingkatquiz,id_tingkatquiz'],
            'status' => ['nullable', 'in:all,published,draft,kadaluarsa'],
            'mode' => ['nullable', 'in:all,wayground,biasa,klasik,ujian'],
            'sort' => ['nullable', 'in:terbaru,terlama'],
        ]);

        if (auth()->check()) {
            Gate::authorize('viewAny', Quiz::class);
        }

        $hasPembuat = Schema::hasColumn('quiz', 'id_pembuat');
        $relations = ['tipeQuiz', 'tingkatQuiz', 'jenjang'];
        if (Schema::hasTable('tingkat_kelas')) {
            $relations[] = 'tingkatKelas';
        }
        if (Schema::hasTable('mapel')) {
            $relations[] = 'mapel';
        }
        if ($hasPembuat && Schema::hasTable('user')) {
            $relations[] = 'pembuat';
        }
        $query = Quiz::with($relations)->withCount('soal');

        // Guru hanya melihat quiz miliknya sendiri; admin melihat semua.
        if ($hasPembuat && $request->user() && $request->user()->isGuru()) {
            $query->where('id_pembuat', $request->user()->id_user);
        }

        if (!empty($filters['jenjang'])) {
            $jenjangVal = trim($filters['jenjang']);
            if (strtolower($jenjangVal) === 'umum') {
                $query->where(function ($sub) {
                    $sub->whereNull('id_jenjang')
                        ->orWhereHas('jenjang', fn($j) => $j->whereRaw('LOWER(nama_tipe) = ?', ['umum']));
                });
            } elseif (is_numeric($jenjangVal)) {
                $query->where('id_jenjang', (int) $jenjangVal);
            }

        }

        if (!empty($filters['tingkat_kelas'])) {
            $query->where('id_tingkat_kelas', $filters['tingkat_kelas']);
        }

        if (Schema::hasColumn('quiz', 'id_mapel') && $request->filled('mapel')) {
            $query->where('id_mapel', $request->input('mapel'));
        }

        if (!empty($filters['tingkat'])) {
            $query->where('id_tingkatquiz', $filters['tingkat']);
        }

        if (!empty($filters['mode']) && $filters['mode'] !== 'all') {
            $mode = strtolower($filters['mode']);
            if ($mode === 'wayground') {
                $query->where(function ($sub) {
                    $sub->where('mode_pengerjaan', 'wayground')
                        ->orWhereNull('mode_pengerjaan');
                });
            } elseif (in_array($mode, ['biasa', 'klasik'], true)) {
                $query->where('mode_pengerjaan', 'biasa');
            } elseif ($mode === 'ujian') {
                $query->whereNotNull('token')->where('token', '!=', '');
            }
        }

        if (!empty($filters['status']) && $filters['status'] !== 'all') {
            if ($filters['status'] === 'draft') {
                $query->draft();
            } elseif ($filters['status'] === 'published') {
                $query->published()->where(function ($sub) {
                    $sub->whereNull('waktu_kadaluarsa')
                        ->orWhere('waktu_kadaluarsa', '>', now());
                });
            } elseif ($filters['status'] === 'kadaluarsa') {
                $query->whereNotNull('waktu_kadaluarsa')
                    ->where('waktu_kadaluarsa', '<=', now());
            }
        }

        if (isset($filters['sort']) && $filters['sort'] === 'terlama') {
            $query->oldest();
        } else {
            $query->latest();
        }

        $quizzes = $query->get();
        $jenjangList = Jenjang::orderBy('id_jenjang')->get();
        $tingkatQuizList = \App\Models\TingkatQuiz::orderBy('id_tingkatquiz')->get();
        $tingkatKelasList = Schema::hasTable('tingkat_kelas')
            ? \App\Models\TingkatKelas::with('jenjang')->where('aktif', true)->orderBy('urutan')->get()
            : collect();
        $mapelList = Schema::hasTable('mapel') ? \App\Models\Mapel::orderBy('nama_mapel')->get() : collect();

        return view('admin.quiz.index', compact('quizzes', 'jenjangList', 'tingkatQuizList', 'tingkatKelasList', 'mapelList'));
    }

    // Menampilkan form untuk menambah kuis baru (bergaya Kahoot).
    public function create()
    {
        if (auth()->check()) {
            Gate::authorize('create', Quiz::class);
        }

        $jenjangList = Jenjang::whereIn(
            'id_jenjang',
            \App\Models\TingkatKelas::where('aktif', true)->select('id_jenjang')->distinct()
        )->get();
        $tingkatQuizList = \App\Models\TingkatQuiz::all();
        $mapelList = Schema::hasTable('mapel') ? \App\Models\Mapel::orderBy('nama_mapel')->get() : collect();
        $tingkatKelasList = Schema::hasTable('tingkat_kelas') ? \App\Models\TingkatKelas::where('aktif', true)->orderBy('urutan')->get() : collect();
        $guruUsers = $this->guruUsersForAssignment(auth()->user());
        $questions = $this->questionEditorState(old('soal', []));
        return view('admin.quiz.create', compact('jenjangList', 'tingkatQuizList', 'mapelList', 'tingkatKelasList', 'guruUsers', 'questions'));
    }

    public function edit($id)
    {
        $quiz = Quiz::with('soal.pilihanSoal')->where('id_quiz', $id)->orWhere('kode_quiz', $id)->firstOrFail();
        if (auth()->check()) {
            Gate::authorize('update', $quiz);
        }
        $jenjangList = Jenjang::whereIn(
            'id_jenjang',
            \App\Models\TingkatKelas::where('aktif', true)->select('id_jenjang')->distinct()
        )->get();
        $tingkatQuizList = \App\Models\TingkatQuiz::all();
        $mapelList = Schema::hasTable('mapel') ? \App\Models\Mapel::orderBy('nama_mapel')->get() : collect();
        $tingkatKelasList = Schema::hasTable('tingkat_kelas') ? \App\Models\TingkatKelas::where('aktif', true)->orderBy('urutan')->get() : collect();
        $guruUsers = $this->guruUsersForAssignment(auth()->user());
        $savedQuestions = $quiz->soal->map(function (Soal $soal) {
            $type = match ((int) $soal->id_jenis_soal) {
                2 => 'isian_singkat',
                3 => 'true_false',
                default => 'kuis',
            };

            $choices = collect(['A', 'B', 'C', 'D'])->map(function (string $label) use ($soal, $type) {
                $choice = $soal->pilihanSoal->firstWhere('label', $label);
                return [
                    'label' => $label,
                    'teks' => $choice->teks_pilihan ?? ($type === 'true_false' && $label === 'A' ? 'Benar' : ($type === 'true_false' && $label === 'B' ? 'Salah' : '')),
                    'is_correct' => (int) ($choice->is_correct ?? false),
                ];
            })->all();

            return [
                'id_soal' => $soal->id_soal,
                'kode_soal' => $soal->kode_soal,
                'jenis_soal' => $type,
                'tingkat_soal' => $soal->tingkat_soal ?? 'sedang',
                'pertanyaan' => $soal->pertanyaan,
                'timer' => (string) ($soal->durasi_detik ?? 20),
                'poin' => (int) ($soal->poin ?? 10),
                'jawaban_singkat' => $type === 'isian_singkat' ? $soal->jawaban_benar : '',
                'foto_soal' => $soal->foto_soal,
                'foto_url' => $soal->foto_soal ? asset('storage/' . $soal->foto_soal) : null,
                'pilihan' => $choices,
            ];
        })->values()->all();
        $oldQuestions = old('soal');
        $questions = is_array($oldQuestions) ? $this->questionEditorState($oldQuestions) : $savedQuestions;

        return view('admin.quiz.create', compact('quiz', 'jenjangList', 'tingkatQuizList', 'mapelList', 'tingkatKelasList', 'guruUsers', 'questions'));
    }

    /**
     * Mengambil MD5 hash gambar soal baik dari file upload, string base64, path storage, maupun foto lama.
     */
    private function resolveQuestionImageHash(Request $request, int $index, ?string $existingPath = null, ?string $rawString = null): ?string
    {
        // 1. Cek file yang diunggah via request
        foreach (["soal_foto.$index", "soal.$index.foto_soal"] as $fileKey) {
            if ($request->hasFile($fileKey) && $request->file($fileKey)->isValid()) {
                $path = $request->file($fileKey)->getRealPath();
                if ($path && file_exists($path)) {
                    return md5_file($path) ?: null;
                }
            }
        }

        // 2. Cek base64 data string (dari API mobile)
        if (!empty($rawString) && str_starts_with($rawString, 'data:image/')) {
            $data = substr($rawString, strpos($rawString, ',') + 1);
            $decoded = base64_decode($data);
            if ($decoded !== false) {
                return md5($decoded);
            }
        }

        // 3. Cek path storage jika berupa string nama file yang tersimpan
        $targetPath = $existingPath ?: (!empty($rawString) && !str_starts_with($rawString, 'http') ? $rawString : null);
        if ($targetPath && Storage::disk('public')->exists($targetPath)) {
            $fullPath = Storage::disk('public')->path($targetPath);
            if (file_exists($fullPath)) {
                return md5_file($fullPath) ?: null;
            }
        }

        return null;
    }

    /**
     * Mencegah soal duplikat (teks, gambar, atau identik penuh) dalam satu submission kuis,
     * serta mencegah duplikat dengan kuis lain pada mapel dan jenjang yang sama (Opsi C).
     */
    private function validateNoDuplicateQuestions(
        Request $request,
        array $soalInput,
        int $idJenjang,
        ?int $idMapel = null,
        ?int $currentQuizId = null,
        array $existingPhotos = []
    ): void {
        $items = [];
        foreach (array_values($soalInput) as $idx => $s) {
            $teksRaw = trim((string) ($s['pertanyaan'] ?? ''));
            $teks = mb_strtolower($teksRaw);
            $rawStr = is_string($s['foto_soal'] ?? null) ? $s['foto_soal'] : null;
            $exist = $existingPhotos[$idx] ?? null;
            $hash = $this->resolveQuestionImageHash($request, $idx, $exist, $rawStr);

            $items[] = [
                'nomor' => $idx + 1,
                'idx' => $idx,
                'teks' => $teks,
                'teks_raw' => $teksRaw,
                'hash' => $hash,
            ];
        }

        $count = count($items);
        $identikReportedPairs = [];
        $dupMessages = [];

        // 1. Cek Pasangan Identik Penuh (Teks SAMA + Gambar SAMA)
        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                $itemI = $items[$i];
                $itemJ = $items[$j];

                $sameText = ($itemI['teks'] !== '' && $itemI['teks'] === $itemJ['teks']);
                $sameImage = ($itemI['hash'] !== null && $itemI['hash'] === $itemJ['hash']);

                if ($sameText && $sameImage) {
                    $pairKey = "{$i}_{$j}";
                    $identikReportedPairs[$pairKey] = true;
                    $dupMessages[] = "Soal no. {$itemI['nomor']} dan {$itemJ['nomor']} benar-benar IDENTIK (teks & gambar sama persis)!";
                }
            }
        }

        // 2. Cek Kesamaan Teks Saja (hanya jika belum dilaporkan sebagai identik penuh)
        $textGroups = [];
        foreach ($items as $item) {
            if ($item['teks'] !== '') {
                $textGroups[$item['teks']][] = $item;
            }
        }
        foreach ($textGroups as $teksKey => $groupItems) {
            if (count($groupItems) > 1) {
                $unreportedNomor = [];
                for ($a = 0; $a < count($groupItems); $a++) {
                    for ($b = $a + 1; $b < count($groupItems); $b++) {
                        $idxA = $groupItems[$a]['idx'];
                        $idxB = $groupItems[$b]['idx'];
                        $pairKey = min($idxA, $idxB) . '_' . max($idxA, $idxB);
                        if (empty($identikReportedPairs[$pairKey])) {
                            $unreportedNomor[$groupItems[$a]['nomor']] = true;
                            $unreportedNomor[$groupItems[$b]['nomor']] = true;
                        }
                    }
                }
                if (!empty($unreportedNomor)) {
                    $nomorList = array_keys($unreportedNomor);
                    sort($nomorList);
                    $preview = mb_strlen($groupItems[0]['teks_raw']) > 60
                        ? mb_substr($groupItems[0]['teks_raw'], 0, 60) . '…'
                        : $groupItems[0]['teks_raw'];
                    $dupMessages[] = 'Soal no. ' . implode(', ', $nomorList)
                        . ' memiliki teks pertanyaan yang sama persis: "' . $preview . '"';
                }
            }
        }

        // 3. Cek Kesamaan Gambar Saja (hanya jika belum dilaporkan sebagai identik penuh)
        $hashGroups = [];
        foreach ($items as $item) {
            if ($item['hash'] !== null) {
                $hashGroups[$item['hash']][] = $item;
            }
        }
        foreach ($hashGroups as $hashKey => $groupItems) {
            if (count($groupItems) > 1) {
                $unreportedNomor = [];
                for ($a = 0; $a < count($groupItems); $a++) {
                    for ($b = $a + 1; $b < count($groupItems); $b++) {
                        $idxA = $groupItems[$a]['idx'];
                        $idxB = $groupItems[$b]['idx'];
                        $pairKey = min($idxA, $idxB) . '_' . max($idxA, $idxB);
                        if (empty($identikReportedPairs[$pairKey])) {
                            $unreportedNomor[$groupItems[$a]['nomor']] = true;
                            $unreportedNomor[$groupItems[$b]['nomor']] = true;
                        }
                    }
                }
                if (!empty($unreportedNomor)) {
                    $nomorList = array_keys($unreportedNomor);
                    sort($nomorList);
                    $dupMessages[] = 'Soal no. ' . implode(', ', $nomorList) . ' memiliki gambar yang sama persis!';
                }
            }
        }

        // 4. Cek Duplikat Antar-Kuis (Opsi C: Jenjang & Mapel yang sama)
        if (Schema::hasTable('quiz') && Schema::hasTable('soal')) {
            $currentQuiz = $currentQuizId ? Quiz::find($currentQuizId) : null;
            $tipeDungeonId = Schema::hasTable('tipequiz') ? DB::table('tipequiz')->whereRaw("LOWER(COALESCE(nama_tipe, '')) = 'dungeon'")->value('id_tipequiz') : null;
            $isCurrentDungeon = ($currentQuiz && $currentQuiz->isDungeon())
                || ($tipeDungeonId !== null && (int) $request->input('id_tipequiz') === (int) $tipeDungeonId);

            $crossErrors = [];
            $crossWarnings = [];

            foreach ($items as $item) {
                if ($item['teks'] === '') {
                    continue;
                }

                $query = DB::table('soal')
                    ->join('quiz', 'soal.id_quiz', '=', 'quiz.id_quiz')
                    ->where('quiz.id_jenjang', $idJenjang)
                    ->whereRaw('LOWER(TRIM(soal.pertanyaan)) = ?', [$item['teks']]);

                if ($idMapel !== null && Schema::hasColumn('quiz', 'id_mapel')) {
                    $query->where('quiz.id_mapel', $idMapel);
                }
                if ($currentQuizId !== null) {
                    $query->where('quiz.id_quiz', '!=', $currentQuizId);
                }

                if ($isCurrentDungeon) {
                    // Untuk Dungeon: hanya cocokkan dengan Ujian / Evaluasi / Ulangan, beri PERINGATAN (bukan penolakan)
                    if (Schema::hasTable('tipequiz')) {
                        $query->join('tipequiz', 'quiz.id_tipequiz', '=', 'tipequiz.id_tipequiz')
                            ->whereIn(DB::raw("LOWER(COALESCE(tipequiz.nama_tipe, ''))"), ['ulangan', 'ujian', 'evaluasi']);
                    }
                    $found = $query->select('quiz.judul')->first();
                    if ($found) {
                        $preview = mb_strlen($item['teks_raw']) > 50
                            ? mb_substr($item['teks_raw'], 0, 50) . '…'
                            : $item['teks_raw'];
                        $crossWarnings[] = "Soal no. {$item['nomor']} cocok dengan kuis bertipe Ujian/Evaluasi '{$found->judul}' (\"{$preview}\").";
                    }
                } else {
                    // Untuk kuis biasa: kecualikan kuis bertipe Dungeon
                    if (Schema::hasTable('tipequiz')) {
                        $query->leftJoin('tipequiz', 'quiz.id_tipequiz', '=', 'tipequiz.id_tipequiz')
                            ->where(function ($sub) {
                                $sub->whereNull('quiz.id_tipequiz')
                                    ->orWhere(DB::raw("LOWER(COALESCE(tipequiz.nama_tipe, ''))"), '!=', 'dungeon');
                            });
                    }
                    $found = $query->select('quiz.judul')->first();
                    if ($found) {
                        $preview = mb_strlen($item['teks_raw']) > 50
                            ? mb_substr($item['teks_raw'], 0, 50) . '…'
                            : $item['teks_raw'];
                        $crossErrors[] = "Soal no. {$item['nomor']} sudah pernah digunakan pada Kuis '{$found->judul}' untuk jenjang dan mapel yang sama (\"{$preview}\").";
                    }
                }
            }

            if (!empty($crossWarnings)) {
                session()->flash('warning_dungeon', implode(' | ', $crossWarnings));
            }
            if (!empty($crossErrors)) {
                $dupMessages = array_merge($dupMessages, $crossErrors);
            }
        }

        if (!empty($dupMessages)) {
            throw ValidationException::withMessages([
                'soal' => implode(' | ', array_values(array_unique($dupMessages))),
            ]);
        }
    }

    // Menyimpan kuis baru beserta soal dan pilihan jawaban ke database.
    public function store(Request $request)
    {
        if (auth()->check()) {
            Gate::authorize('create', Quiz::class);
        }

        $isDraft = $request->input('action_type') === 'draft';

        $tipeDungeonId = Schema::hasTable('tipequiz') ? DB::table('tipequiz')->whereRaw("LOWER(COALESCE(nama_tipe, '')) = 'dungeon'")->value('id_tipequiz') : null;
        $isDungeon = ($tipeDungeonId !== null && (int) $request->input('id_tipequiz') === (int) $tipeDungeonId);

        if ($isDraft) {
            $validated = $request->validate([
                'judul' => 'required|string|max:255|unique:quiz,judul|regex:/^[a-zA-Z0-9\s]+$/',
                'deskripsi' => 'nullable|string|max:3000',
                'id_jenjang' => 'required|integer',
                'id_tingkat_kelas' => ['required', 'integer', Rule::exists('tingkat_kelas', 'id_tingkat')->where('id_jenjang', $request->input('id_jenjang'))],
                'id_mapel' => 'nullable|integer',
                'id_pembuat' => Schema::hasTable('user') ? 'nullable|integer|exists:user,id_user' : 'nullable|integer',
                'id_tipequiz' => 'nullable|integer',
                'id_tingkatquiz' => 'nullable|integer',
                'waktu_kadaluarsa' => ['nullable', 'date'],
                'waktu_mulai' => ['nullable', 'date'],
                'mode_pengerjaan' => 'nullable|in:wayground,biasa',
                'durasi_total_menit' => 'nullable|integer|min:1|max:360',
                'opsi_preview' => 'nullable|in:lengkap,tipe_saja',
                'use_token' => 'nullable|boolean',
                'quiz_mode_type' => 'nullable|in:harian,ujian',
                'acak_soal' => 'nullable|boolean',
                'batas_percobaan' => 'nullable|integer|min:0|max:99',
                'tampilkan_hasil_ujian' => 'nullable|boolean',
                'token' => 'nullable|string|max:50',
                'foto_quiz' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
                'soal' => 'nullable|array',
                'soal.*.pertanyaan' => 'nullable|string',
                'soal.*.jenis_soal' => 'nullable|in:kuis,true_false,isian_singkat',
                'soal.*.tingkat_soal' => 'nullable|in:mudah,sedang,sulit',
                'soal.*.jawaban_singkat' => 'nullable|string|max:1000',
                'soal.*.poin' => 'nullable|integer|min:0',
                'soal.*.durasi_detik' => 'nullable|integer',
                'soal.*.pilihan' => 'nullable|array',
                'soal.*.pilihan.*.label' => 'nullable|in:A,B,C,D',
                'soal.*.pilihan.*.teks_pilihan' => 'nullable|string|max:1000',
                'soal.*.pilihan.*.is_correct' => 'nullable|boolean',
                'soal.*.pilihan.*.tetap_di_bawah' => 'nullable|boolean',
                'soal_foto' => 'nullable|array',
                'soal_foto.*' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
                'soal.*.foto_soal' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            ], $this->quizValidationMessages());
            $questions = $this->normalizeQuestionAnswers($validated['soal'] ?? [], true, $request);
        } else {
            $validated = $request->validate([
                'judul' => 'required|string|max:255|unique:quiz,judul|regex:/^[a-zA-Z0-9\s]+$/',
                'deskripsi' => 'nullable|string|max:3000',
                'id_jenjang' => 'required|integer',
                'id_tingkat_kelas' => ['required', 'integer', Rule::exists('tingkat_kelas', 'id_tingkat')->where('id_jenjang', $request->input('id_jenjang'))],
                'id_mapel' => 'nullable|integer',
                'id_pembuat' => Schema::hasTable('user') ? 'nullable|integer|exists:user,id_user' : 'nullable|integer',
                'id_tipequiz' => 'nullable|integer',
                'id_tingkatquiz' => 'nullable|integer',
                'waktu_kadaluarsa' => ['nullable', 'date', 'after_or_equal:now'],
                'waktu_mulai' => ['nullable', 'date'],
                'mode_pengerjaan' => 'required|in:wayground,biasa',
                'durasi_total_menit' => 'nullable|required_if:mode_pengerjaan,biasa|integer|min:1|max:360',
                'opsi_preview' => 'nullable|in:lengkap,tipe_saja',
                'use_token' => 'nullable|boolean',
                'quiz_mode_type' => 'nullable|in:harian,ujian',
                'acak_soal' => 'nullable|boolean',
                'batas_percobaan' => 'nullable|integer|min:0|max:99',
                'tampilkan_hasil_ujian' => 'nullable|boolean',
                'token' => 'nullable|required_if:use_token,1|string|max:50',
                'foto_quiz' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
                'soal' => $isDungeon ? 'nullable|array' : 'required|array|min:1',
                'soal.*.pertanyaan' => 'nullable|string',
                'soal.*.jenis_soal' => 'required|in:kuis,true_false,isian_singkat',
                'soal.*.tingkat_soal' => $isDungeon ? 'required_with:soal|in:mudah,sedang,sulit' : 'nullable|in:mudah,sedang,sulit',
                'soal.*.jawaban_singkat' => 'nullable|string|max:1000',
                'soal.*.poin' => 'nullable|integer|min:0',
                'soal.*.durasi_detik' => 'nullable|required_if:mode_pengerjaan,wayground|integer|in:10,20,30,60',
                'soal.*.pilihan' => 'nullable|array',
                'soal.*.pilihan.*.label' => 'required|in:A,B,C,D',
                'soal.*.pilihan.*.teks_pilihan' => 'nullable|string|max:1000',
                'soal.*.pilihan.*.is_correct' => 'nullable|boolean',
                'soal.*.pilihan.*.tetap_di_bawah' => 'nullable|boolean',
                'soal_foto' => 'nullable|array',
                'soal_foto.*' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
                'soal.*.foto_soal' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            ], $this->quizValidationMessages());

            if ($isDungeon && !empty($validated['soal'])) {
                foreach ($validated['soal'] as $sIdx => $sData) {
                    if (($sData['jenis_soal'] ?? '') === 'true_false' && ($sData['tingkat_soal'] ?? '') !== 'mudah') {
                        throw ValidationException::withMessages([
                            "soal.{$sIdx}.tingkat_soal" => "Soal no. " . ($sIdx + 1) . ": Soal Benar/Salah hanya boleh dibuat pada tingkat Mudah di kuis Dungeon.",
                        ]);
                    }
                }
            }

            $questions = !empty($validated['soal']) ? $this->normalizeQuestionAnswers($validated['soal'], false, $request) : [];
        }

        // Cegah soal duplikat dalam satu kuis & antar-kuis pada jenjang/mapel yang sama
        $this->validateNoDuplicateQuestions(
            $request,
            $validated['soal'] ?? [],
            (int) $request->id_jenjang,
            $request->filled('id_mapel') ? (int) $request->id_mapel : null
        );

        if (!$isDraft && $request->filled('waktu_kadaluarsa')) {
            $waktuKadaluarsa = \Carbon\Carbon::parse($request->waktu_kadaluarsa);
            if ($waktuKadaluarsa->lt(now())) {
                return redirect()->back()->withErrors([
                    'waktu_kadaluarsa' => 'Waktu kadaluarsa tidak boleh lebih kecil dari waktu sekarang.',
                ])->withInput();
            }
        }

        $examPayload = $this->resolveExamModePayload($request, null, $isDungeon);

        $fotoQuizPath = null;
        if ($request->hasFile('foto_quiz') && $request->file('foto_quiz')->isValid()) {
            $fotoQuizPath = $request->file('foto_quiz')->store('quiz/cover', 'public');
        }

        DB::transaction(function () use ($request, $questions, $examPayload, $fotoQuizPath, $isDraft) {
            // 1. Simpan quiz
            $quizData = [
                'judul' => $request->judul,
                'deskripsi' => $request->deskripsi ?: null,
                'id_jenjang' => $request->id_jenjang,
                'id_tipequiz' => $examPayload['id_tipequiz'],
                'id_tingkatquiz' => $request->id_tingkatquiz ?? 1,
                'waktu_kadaluarsa' => $request->waktu_kadaluarsa ?: null,
                'mode_pengerjaan' => $request->mode_pengerjaan ?: 'wayground',
                'durasi_total_menit' => $request->mode_pengerjaan === 'biasa' ? $request->durasi_total_menit : null,
                'opsi_preview' => $examPayload['opsi_preview'],
                'token' => $examPayload['token'],
                'foto_quiz' => $fotoQuizPath,
                'proggressQuiz' => $isDraft ? 'Draft' : 'Tersedia',
            ];
            if (Schema::hasColumn('quiz', 'waktu_mulai')) {
                $quizData['waktu_mulai'] = $request->waktu_mulai ?: null;
            }
            if (Schema::hasColumn('quiz', 'acak_soal')) {
                $quizData['acak_soal'] = $examPayload['acak_soal'];
            }
            if (Schema::hasColumn('quiz', 'batas_percobaan')) {
                $quizData['batas_percobaan'] = $examPayload['batas_percobaan'];
            }
            if (Schema::hasColumn('quiz', 'tampilkan_hasil_ujian')) {
                $quizData['tampilkan_hasil_ujian'] = $examPayload['tampilkan_hasil_ujian'];
            }
            if (Schema::hasColumn('quiz', 'id_mapel')) {
                $quizData['id_mapel'] = $request->id_mapel ?: null;
            }
            if (Schema::hasColumn('quiz', 'id_tingkat_kelas')) {
                $quizData['id_tingkat_kelas'] = $request->id_tingkat_kelas ?: null;
            }
            if (Schema::hasColumn('quiz', 'id_pembuat')) {
                $pembuatId = $this->resolvePembuatIdForStore($request);
                if ($pembuatId !== null) {
                    $quizData['id_pembuat'] = $pembuatId;
                }
            }
            $quiz = Quiz::create($quizData);

            // 2. Simpan setiap soal
            foreach ($questions as $index => $soalData) {
                $fotoPath = null;
                $foto = null;
                if ($request->hasFile("soal_foto.$index")) {
                    $foto = $request->file("soal_foto.$index");
                } elseif ($request->hasFile("soal.$index.foto_soal")) {
                    $foto = $request->file("soal.$index.foto_soal");
                }
                if ($foto && $foto->isValid()) {
                    $fotoPath = $foto->store('soal/foto', 'public');
                }

                $soalInsertData = [
                    'id_quiz' => $quiz->id_quiz,
                    'id_mapel' => $quiz->id_mapel,
                    'parent_soal_id' => $soalData['parent_soal_id'] ?? null,
                    'id_jenjang' => $request->id_jenjang,
                    'pertanyaan' => $soalData['pertanyaan'],
                    'id_jenis_soal' => $soalData['id_jenis_soal'],
                    'jawaban_benar' => $soalData['jawaban_benar'],
                    'poin' => $soalData['poin'],
                    'durasi_detik' => $soalData['durasi_detik'] ?? 20,
                    'foto_soal' => $fotoPath,
                ];
                if (Schema::hasColumn('soal', 'tingkat_soal')) {
                    $soalInsertData['tingkat_soal'] = $soalData['tingkat_soal'] ?? null;
                }
                if (Schema::hasColumn('soal', 'id_penulis')) {
                    $soalInsertData['id_penulis'] = auth()->id();
                }
                if (Schema::hasColumn('soal', 'aktif')) {
                    $soalInsertData['aktif'] = true;
                }

                $soal = Soal::create($soalInsertData);

                foreach ($soalData['pilihan'] as $pilihanData) {
                    $pilihanInsertData = [
                        'id_soal' => $soal->id_soal,
                        'label' => $pilihanData['label'],
                        'teks_pilihan' => $pilihanData['teks_pilihan'],
                        'is_correct' => $pilihanData['is_correct'],
                    ];
                    if (Schema::hasColumn('pilihan_soal', 'tetap_di_bawah')) {
                        $pilihanInsertData['tetap_di_bawah'] = !empty($pilihanData['tetap_di_bawah']);
                    }
                    PilihanSoal::create($pilihanInsertData);
                }
            }
        });

        LogAktivitas::catat(
            $request->user() ?? auth()->user(),
            ($isDraft ? 'Menyimpan draf' : 'Menerbitkan') . " kuis {$validated['judul']}."
        );

        return redirect()->route('admin.quiz')->with('success', $isDraft ? 'Draf quiz berhasil disimpan! 📝' : 'Quiz berhasil dipublikasikan! 🎉');
    }

    public function update(Request $request, $id)
    {
        $quiz = Quiz::query()->where('id_quiz', $id)->orWhere('kode_quiz', $id)->firstOrFail();
        if (auth()->check()) {
            Gate::authorize('update', $quiz);
        }
        $isDraft = $request->input('action_type') === 'draft';

        $oldSoalList = $quiz->soal()->orderBy('id_soal')->get();
        $existingPhotos = $oldSoalList->mapWithKeys(fn($item, $idx) => [$idx => $item->foto_soal])->all();

        if ($isDraft) {
            $validated = $request->validate([
                'judul' => 'required|string|max:255|unique:quiz,judul,' . $quiz->id_quiz . ',id_quiz|regex:/^[a-zA-Z0-9\s]+$/',
                'deskripsi' => 'nullable|string|max:3000',
                'id_jenjang' => 'required|integer',
                'id_tingkat_kelas' => ['required', 'integer', Rule::exists('tingkat_kelas', 'id_tingkat')->where('id_jenjang', $request->input('id_jenjang'))],
                'id_mapel' => 'nullable|integer',
                'id_pembuat' => Schema::hasTable('user') ? 'nullable|integer|exists:user,id_user' : 'nullable|integer',
                'id_tipequiz' => 'nullable|integer',
                'id_tingkatquiz' => 'nullable|integer',
                'waktu_kadaluarsa' => ['nullable', 'date'],
                'waktu_mulai' => ['nullable', 'date'],
                'mode_pengerjaan' => 'nullable|in:wayground,biasa',
                'durasi_total_menit' => 'nullable|integer|min:1|max:360',
                'opsi_preview' => 'nullable|in:lengkap,tipe_saja',
                'use_token' => 'nullable|boolean',
                'quiz_mode_type' => 'nullable|in:harian,ujian',
                'acak_soal' => 'nullable|boolean',
                'batas_percobaan' => 'nullable|integer|min:0|max:99',
                'tampilkan_hasil_ujian' => 'nullable|boolean',
                'token' => 'nullable|string|max:50',
                'foto_quiz' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
                'hapus_foto_quiz' => 'nullable|boolean',
                'soal' => 'nullable|array',
                'soal.*.pertanyaan' => 'nullable|string',
                'soal.*.jenis_soal' => 'nullable|in:kuis,true_false,isian_singkat',
                'soal.*.jawaban_singkat' => 'nullable|string|max:1000',
                'soal.*.poin' => 'nullable|integer|min:0',
                'soal.*.durasi_detik' => 'nullable|integer',
                'soal.*.pilihan' => 'nullable|array',
                'soal.*.pilihan.*.label' => 'nullable|in:A,B,C,D',
                'soal.*.pilihan.*.teks_pilihan' => 'nullable|string|max:1000',
                'soal.*.pilihan.*.is_correct' => 'nullable|boolean',
                'soal_foto' => 'nullable|array',
                'soal_foto.*' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
                'soal.*.foto_soal' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            ], $this->quizValidationMessages());

            $questions = $this->normalizeQuestionAnswers($validated['soal'] ?? [], true, $request, $existingPhotos);
        } else {
            $isDungeon = $quiz->isDungeon();
            $validated = $request->validate([
                'judul' => 'required|string|max:255|unique:quiz,judul,' . $quiz->id_quiz . ',id_quiz|regex:/^[a-zA-Z0-9\s]+$/',
                'deskripsi' => 'nullable|string|max:3000',
                'id_jenjang' => 'required|integer',
                'id_tingkat_kelas' => ['required', 'integer', Rule::exists('tingkat_kelas', 'id_tingkat')->where('id_jenjang', $request->input('id_jenjang'))],
                'id_mapel' => 'nullable|integer',
                'id_pembuat' => Schema::hasTable('user') ? 'nullable|integer|exists:user,id_user' : 'nullable|integer',
                'id_tipequiz' => 'nullable|integer',
                'id_tingkatquiz' => 'nullable|integer',
                'waktu_kadaluarsa' => ['nullable', 'date'],
                'waktu_mulai' => ['nullable', 'date'],
                'mode_pengerjaan' => 'required|in:wayground,biasa',
                'durasi_total_menit' => 'nullable|required_if:mode_pengerjaan,biasa|integer|min:1|max:360',
                'opsi_preview' => 'nullable|in:lengkap,tipe_saja',
                'use_token' => 'nullable|boolean',
                'quiz_mode_type' => 'nullable|in:harian,ujian',
                'acak_soal' => 'nullable|boolean',
                'batas_percobaan' => 'nullable|integer|min:0|max:99',
                'tampilkan_hasil_ujian' => 'nullable|boolean',
                'token' => 'nullable|required_if:use_token,1|string|max:50',
                'foto_quiz' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
                'hapus_foto_quiz' => 'nullable|boolean',
                'soal' => $isDungeon ? 'nullable|array' : 'required|array|min:1',
                'soal.*.pertanyaan' => 'nullable|string',
                'soal.*.jenis_soal' => 'required|in:kuis,true_false,isian_singkat',
                'soal.*.tingkat_soal' => $isDungeon ? 'required_with:soal|in:mudah,sedang,sulit' : 'nullable|in:mudah,sedang,sulit',
                'soal.*.jawaban_singkat' => 'nullable|string|max:1000',
                'soal.*.poin' => 'nullable|integer|min:0',
                'soal.*.durasi_detik' => 'nullable|required_if:mode_pengerjaan,wayground|integer|in:10,20,30,60',
                'soal.*.pilihan' => 'nullable|array',
                'soal.*.pilihan.*.label' => 'required|in:A,B,C,D',
                'soal.*.pilihan.*.teks_pilihan' => 'nullable|string|max:1000',
                'soal.*.pilihan.*.is_correct' => 'nullable|boolean',
                'soal.*.pilihan.*.tetap_di_bawah' => 'nullable|boolean',
                'soal_foto' => 'nullable|array',
                'soal_foto.*' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
                'soal.*.foto_soal' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            ], $this->quizValidationMessages());

            if ($isDungeon && !empty($validated['soal'])) {
                foreach ($validated['soal'] as $sIdx => $sData) {
                    if (($sData['jenis_soal'] ?? '') === 'true_false' && ($sData['tingkat_soal'] ?? '') !== 'mudah') {
                        throw ValidationException::withMessages([
                            "soal.{$sIdx}.tingkat_soal" => "Soal no. " . ($sIdx + 1) . ": Soal Benar/Salah hanya boleh dibuat pada tingkat Mudah di kuis Dungeon.",
                        ]);
                    }
                }
            }

            $questions = !empty($validated['soal']) ? $this->normalizeQuestionAnswers($validated['soal'], false, $request, $existingPhotos) : [];
        }

        // Cegah soal duplikat dalam satu kuis & antar-kuis pada jenjang/mapel yang sama
        $this->validateNoDuplicateQuestions(
            $request,
            $validated['soal'] ?? [],
            (int) $validated['id_jenjang'],
            !empty($validated['id_mapel']) ? (int) $validated['id_mapel'] : null,
            (int) $quiz->id_quiz,
            $existingPhotos
        );

        // Cegah unggah gambar yang sama persis pada soal yang sama saat edit kuis
        $oldSoalList = $quiz->soal()->orderBy('id_soal')->get();
        $fotoErrors = [];
        foreach ($oldSoalList as $idx => $oldSoal) {
            if ($oldSoal->foto_soal && Storage::disk('public')->exists($oldSoal->foto_soal)) {
                $uploadedFoto = null;
                $inputKey = null;
                if ($request->hasFile("soal_foto.$idx")) {
                    $uploadedFoto = $request->file("soal_foto.$idx");
                    $inputKey = "soal_foto.$idx";
                } elseif ($request->hasFile("soal.$idx.foto_soal")) {
                    $uploadedFoto = $request->file("soal.$idx.foto_soal");
                    $inputKey = "soal.$idx.foto_soal";
                }

                if ($uploadedFoto && $uploadedFoto->isValid()) {
                    $oldPath = Storage::disk('public')->path($oldSoal->foto_soal);
                    if (file_exists($oldPath) && md5_file($uploadedFoto->getRealPath()) === md5_file($oldPath)) {
                        $fotoErrors[$inputKey] = 'Foto yang diunggah sama dengan foto yang sudah terpasang pada soal ini.';
                    }
                }
            }
        }

        if ($fotoErrors) {
            throw ValidationException::withMessages($fotoErrors);
        }

        $examPayload = $this->resolveExamModePayload($request, $quiz, $quiz->isDungeon());

        $fotoQuizPath = $quiz->foto_quiz;
        if ($request->boolean('hapus_foto_quiz')) {
            if ($quiz->foto_quiz && Storage::disk('public')->exists($quiz->foto_quiz)) {
                Storage::disk('public')->delete($quiz->foto_quiz);
            }
            $fotoQuizPath = null;
        }

        if ($request->hasFile('foto_quiz') && $request->file('foto_quiz')->isValid()) {
            if ($quiz->foto_quiz && Storage::disk('public')->exists($quiz->foto_quiz)) {
                Storage::disk('public')->delete($quiz->foto_quiz);
            }
            $fotoQuizPath = $request->file('foto_quiz')->store('quiz/cover', 'public');
        }

        DB::transaction(function () use ($quiz, $validated, $questions, $request, $examPayload, $fotoQuizPath, $isDraft) {
            $updateData = [
                'judul' => $validated['judul'],
                'deskripsi' => $request->deskripsi ?: null,
                'id_jenjang' => $validated['id_jenjang'],
                'id_tipequiz' => $examPayload['id_tipequiz'],
                'id_tingkatquiz' => $validated['id_tingkatquiz'] ?? $quiz->id_tingkatquiz,
                'waktu_kadaluarsa' => $validated['waktu_kadaluarsa'] ?? null,
                'mode_pengerjaan' => $validated['mode_pengerjaan'] ?? $quiz->mode_pengerjaan,
                'durasi_total_menit' => ($validated['mode_pengerjaan'] ?? $quiz->mode_pengerjaan) === 'biasa' ? ($validated['durasi_total_menit'] ?? $quiz->durasi_total_menit) : null,
                'opsi_preview' => $examPayload['opsi_preview'],
                'token' => $examPayload['token'],
                'foto_quiz' => $fotoQuizPath,
                'proggressQuiz' => $isDraft ? 'Draft' : 'Tersedia',
            ];
            if (Schema::hasColumn('quiz', 'waktu_mulai')) {
                $updateData['waktu_mulai'] = $request->waktu_mulai ?: null;
            }
            if (Schema::hasColumn('quiz', 'acak_soal')) {
                $updateData['acak_soal'] = $examPayload['acak_soal'];
            }
            if (Schema::hasColumn('quiz', 'batas_percobaan')) {
                $updateData['batas_percobaan'] = $examPayload['batas_percobaan'];
            }
            if (Schema::hasColumn('quiz', 'tampilkan_hasil_ujian')) {
                $updateData['tampilkan_hasil_ujian'] = $examPayload['tampilkan_hasil_ujian'];
            }
            if (Schema::hasColumn('quiz', 'id_mapel')) {
                $updateData['id_mapel'] = $request->id_mapel ?: null;
            }
            if (Schema::hasColumn('quiz', 'id_tingkat_kelas')) {
                $updateData['id_tingkat_kelas'] = $request->id_tingkat_kelas ?: null;
            }
            if (Schema::hasColumn('quiz', 'id_pembuat') && auth()->user()?->isAdmin() && $request->has('id_pembuat')) {
                $updateData['id_pembuat'] = $request->filled('id_pembuat') ? (int) $request->input('id_pembuat') : null;
            }
            $quiz->update($updateData);

            $this->replaceQuestions($quiz, $questions, (int) $validated['id_jenjang'], $request);
        });

        LogAktivitas::catat(
            $request->user() ?? auth()->user(),
            ($isDraft ? 'Memperbarui draf' : 'Memperbarui') . " kuis {$quiz->judul}."
        );

        if ($quiz->isDungeon()) {
            return redirect()->route('dungeon.index', ['jenjang' => $quiz->id_jenjang])->with('success', 'Bank soal Dungeon berhasil diperbarui! 🎉');
        }

        return redirect()->route('admin.quiz')->with('success', $isDraft ? 'Draf quiz berhasil diperbarui! 📝' : 'Quiz berhasil dipublikasikan! 🎉');
    }

    public function destroy($id)
    {
        $quiz = Quiz::query()->where('id_quiz', $id)->orWhere('kode_quiz', $id)->firstOrFail();
        $judulQuiz = $quiz->judul;
        if (auth()->check()) {
            Gate::authorize('delete', $quiz);
        }

        DB::transaction(function () use ($quiz) {
            $oldSoalList = $quiz->soal()->get();
            $questionIds = $oldSoalList->pluck('id_soal');

            // Hapus cover quiz jika ada
            if ($quiz->foto_quiz && Storage::disk('public')->exists($quiz->foto_quiz)) {
                Storage::disk('public')->delete($quiz->foto_quiz);
            }

            // Hapus semua foto soal terkait dari storage
            foreach ($oldSoalList as $oldSoal) {
                if ($oldSoal->foto_soal && Storage::disk('public')->exists($oldSoal->foto_soal)) {
                    Storage::disk('public')->delete($oldSoal->foto_soal);
                }
            }

            PilihanSoal::whereIn('id_soal', $questionIds)->delete();
            $quiz->soal()->delete();
            $quiz->delete();
        });

        LogAktivitas::catat(auth()->user(), "Menghapus kuis {$judulQuiz}.");

        return redirect()->route('admin.quiz')->with('success', 'Quiz dan seluruh soalnya berhasil dihapus.');
    }

    private function replaceQuestions(Quiz $quiz, array $questions, int $idJenjang, ?Request $request = null): void
    {
        $oldSoalList = $quiz->soal()->orderBy('id_soal')->get();
        $oldPhotosByIndex = $oldSoalList->mapWithKeys(fn($item, $idx) => [$idx => $item->foto_soal]);

        $questionIds = $oldSoalList->pluck('id_soal');
        PilihanSoal::whereIn('id_soal', $questionIds)->delete();
        $quiz->soal()->delete();

        foreach ($questions as $index => $questionData) {
            $fotoPath = $oldPhotosByIndex[$index] ?? null;
            if ($request) {
                $foto = null;
                if ($request->hasFile("soal_foto.$index")) {
                    $foto = $request->file("soal_foto.$index");
                } elseif ($request->hasFile("soal.$index.foto_soal")) {
                    $foto = $request->file("soal.$index.foto_soal");
                }
                if ($foto && $foto->isValid()) {
                    $newPath = $foto->store('soal/foto', 'public');
                    if ($fotoPath && $fotoPath !== $newPath && Storage::disk('public')->exists($fotoPath)) {
                        Storage::disk('public')->delete($fotoPath);
                    }
                    $fotoPath = $newPath;
                }
            }

            $soalInsertData = [
                'id_quiz' => $quiz->id_quiz,
                'id_mapel' => $quiz->id_mapel,
                'parent_soal_id' => $questionData['parent_soal_id'] ?? null,
                'id_jenjang' => $idJenjang,
                'id_jenis_soal' => $questionData['id_jenis_soal'],
                'pertanyaan' => $questionData['pertanyaan'],
                'jawaban_benar' => $questionData['jawaban_benar'],
                'poin' => $questionData['poin'],
                'durasi_detik' => $questionData['durasi_detik'] ?? 20,
                'foto_soal' => $fotoPath,
            ];
            if (Schema::hasColumn('soal', 'tingkat_soal')) {
                $tingkat = $questionData['tingkat_soal'] ?? ($quiz->isDungeon() ? 'sedang' : null);
                if ($quiz->isDungeon() && (int) $questionData['id_jenis_soal'] === 3) {
                    $tingkat = 'mudah';
                }
                $soalInsertData['tingkat_soal'] = $tingkat;
            }
            if (Schema::hasColumn('soal', 'id_penulis')) {
                $soalInsertData['id_penulis'] = auth()->id();
            }
            if (Schema::hasColumn('soal', 'aktif')) {
                $soalInsertData['aktif'] = true;
            }

            $soal = Soal::create($soalInsertData);

            foreach ($questionData['pilihan'] as $choice) {
                $pilihanInsertData = [
                    'id_soal' => $soal->id_soal,
                    'label' => $choice['label'],
                    'teks_pilihan' => $choice['teks_pilihan'],
                    'is_correct' => $choice['is_correct'],
                ];
                if (Schema::hasColumn('pilihan_soal', 'tetap_di_bawah')) {
                    $pilihanInsertData['tetap_di_bawah'] = !empty($choice['tetap_di_bawah']);
                }
                PilihanSoal::create($pilihanInsertData);
            }
        }
    }

    private function normalizeQuestionAnswers(array $questions, bool $isDraft = false, ?Request $request = null, array $existingPhotos = []): array
    {
        $normalized = [];
        $errors = [];
        $seenQuestions = [];

        foreach ($questions as $index => $question) {
            $nomorSoal = $index + 1;
            $pertanyaanRaw = trim((string) ($question['pertanyaan'] ?? ''));
            $pertanyaanKey = mb_strtolower($pertanyaanRaw);

            $hasPhoto = false;
            if ($request) {
                $hasPhoto = $request->hasFile("soal_foto.$index")
                    || $request->hasFile("soal.$index.foto_soal")
                    || !empty($existingPhotos[$index])
                    || !empty($question['foto_soal']);
            }

            if ($pertanyaanKey !== '') {
                // Teks pertanyaan terisi
            } elseif ($hasPhoto) {
                // Teks kosong tetapi ada foto -> valid untuk soal hanya gambar
                $pertanyaanRaw = '';
            } elseif ($isDraft) {
                $pertanyaanRaw = '(Draf Soal #' . $nomorSoal . ')';
            } else {
                $errors["soal.$index.pertanyaan"] = "Soal #{$nomorSoal}: Teks pertanyaan atau foto soal wajib diisi (tidak boleh kosong keduanya).";
            }

            $type = $question['jenis_soal'] ?? 'kuis';
            $choices = [];
            $correctChoice = null;
            $answer = '';

            if ($type === 'isian_singkat') {
                $answer = trim($question['jawaban_singkat'] ?? '');
                if ($answer === '' && !$isDraft) {
                    $errors["soal.$index.jawaban_singkat"] = "Soal #{$nomorSoal}: Kunci jawaban isian singkat wajib diisi.";
                }
                $idJenisSoal = 2;
            } elseif ($type === 'true_false') {
                $submittedChoices = array_values($question['pilihan'] ?? []);
                $correctIndexes = [];
                foreach ([0, 1] as $choiceIndex) {
                    if (in_array($submittedChoices[$choiceIndex]['is_correct'] ?? null, [1, '1', true], true)) {
                        $correctIndexes[] = $choiceIndex;
                    }
                }

                if (count($correctIndexes) !== 1 && !$isDraft) {
                    $errors["soal.$index.pilihan"] = "Soal #{$nomorSoal}: Pilih tepat satu jawaban benar untuk soal Benar/Salah.";
                }

                $choices = [
                    ['label' => 'A', 'teks_pilihan' => 'Benar', 'is_correct' => in_array(0, $correctIndexes, true)],
                    ['label' => 'B', 'teks_pilihan' => 'Salah', 'is_correct' => in_array(1, $correctIndexes, true)],
                ];
                $correctChoice = $choices[$correctIndexes[0] ?? 0] ?? null;
                $answer = in_array(1, $correctIndexes, true) ? 'B' : 'A';
                $idJenisSoal = 3;
            } else {
                $submittedChoices = array_values($question['pilihan'] ?? []);
                $seenLabels = [];
                $seenTexts = [];
                foreach ($submittedChoices as $choice) {
                    $label = strtoupper(trim($choice['label'] ?? ''));
                    $text = trim($choice['teks_pilihan'] ?? '');
                    $isCorrect = in_array($choice['is_correct'] ?? null, [1, '1', true], true);

                    if ($text === '') {
                        if ($isCorrect && !$isDraft) {
                            $errors["soal.$index.pilihan"] = "Soal #{$nomorSoal}: Jawaban benar tidak boleh menunjuk pilihan kosong.";
                        }
                        if (!$isDraft) {
                            continue;
                        }
                    }

                    if (in_array($label, $seenLabels, true) && !$isDraft) {
                        $errors["soal.$index.pilihan"] = "Soal #{$nomorSoal}: Label pilihan jawaban tidak boleh berulang.";
                    }
                    $seenLabels[] = $label;

                    $textKey = mb_strtolower($text);
                    if ($textKey !== '' && in_array($textKey, $seenTexts, true) && !$isDraft) {
                        $errors["soal.$index.pilihan"] = "Soal #{$nomorSoal}: Teks pilihan jawaban tidak boleh sama dalam satu soal.";
                    }
                    if ($textKey !== '') {
                        $seenTexts[] = $textKey;
                    }

                    $choices[] = [
                        'label' => $label ?: 'A',
                        'teks_pilihan' => $text,
                        'is_correct' => $isCorrect,
                        'tetap_di_bawah' => !empty($choice['tetap_di_bawah']),
                    ];
                    if ($isCorrect && !$correctChoice) {
                        $correctChoice = $choices[array_key_last($choices)];
                    }
                }

                if (!$isDraft) {
                    $correctCount = count(array_filter($choices, fn(array $choice): bool => $choice['is_correct']));
                    if (count($choices) < 2) {
                        $errors["soal.$index.pilihan"] = "Soal #{$nomorSoal}: Soal pilihan ganda wajib memiliki minimal dua pilihan terisi.";
                    }
                    if ($correctCount !== 1) {
                        $errors["soal.$index.pilihan"] = "Soal #{$nomorSoal}: Pilih tepat satu jawaban benar dari pilihan yang terisi.";
                    }
                } else {
                    if (empty($choices)) {
                        $choices = [
                            ['label' => 'A', 'teks_pilihan' => '', 'is_correct' => true],
                            ['label' => 'B', 'teks_pilihan' => '', 'is_correct' => false],
                            ['label' => 'C', 'teks_pilihan' => '', 'is_correct' => false],
                            ['label' => 'D', 'teks_pilihan' => '', 'is_correct' => false],
                        ];
                        $correctChoice = $choices[0];
                    }
                }

                $answer = $correctChoice['label'] ?? ($choices[0]['label'] ?? 'A');
                $idJenisSoal = 1;
            }

            $normalized[] = [
                'pertanyaan' => ($pertanyaanRaw !== '' && $pertanyaanRaw !== null) ? $pertanyaanRaw : ($isDraft && !$hasPhoto ? '(Draf Soal #' . ($index + 1) . ')' : null),
                'id_jenis_soal' => $idJenisSoal,
                'tingkat_soal' => $question['tingkat_soal'] ?? null,
                'jawaban_benar' => $answer ?: 'A',
                'poin' => (int) ($question['poin'] ?? 10),
                'durasi_detik' => (int) ($question['durasi_detik'] ?? 20),
                'pilihan' => $choices,
                'parent_soal_id' => !empty($question['parent_soal_id']) ? (int) $question['parent_soal_id'] : null,
            ];
        }

        if ($errors && !$isDraft) {
            throw ValidationException::withMessages($errors);
        }

        return $normalized;
    }

    private function questionEditorState($questions): array
    {
        if (!is_array($questions)) {
            return [];
        }

        return array_values(array_map(function ($question) {
            if (!is_array($question)) {
                return [
                    'jenis_soal' => 'kuis',
                    'pertanyaan' => '',
                    'timer' => '20',
                    'poin' => 10,
                    'jawaban_singkat' => '',
                    'pilihan' => $this->emptyEditorChoices(),
                ];
            }

            $type = in_array($question['jenis_soal'] ?? null, ['kuis', 'true_false', 'isian_singkat'], true)
                ? $question['jenis_soal']
                : 'kuis';
            $submittedChoices = is_array($question['pilihan'] ?? null) ? array_values($question['pilihan']) : [];
            $timer = $question['durasi_detik'] ?? 20;
            $points = $question['poin'] ?? 10;
            $choices = collect(['A', 'B', 'C', 'D'])->map(function (string $label, int $index) use ($submittedChoices, $type) {
                $choice = is_array($submittedChoices[$index] ?? null) ? $submittedChoices[$index] : [];
                $text = $choice['teks_pilihan'] ?? '';
                $correct = in_array($choice['is_correct'] ?? null, [1, '1', true], true) ? 1 : 0;

                if ($type === 'true_false') {
                    $text = $index === 0 ? 'Benar' : ($index === 1 ? 'Salah' : '');
                    if ($index > 1)
                        $correct = 0;
                } elseif ($type === 'isian_singkat') {
                    $text = '';
                    $correct = 0;
                }

                return [
                    'label' => $label,
                    'teks' => is_scalar($text) ? (string) $text : '',
                    'is_correct' => $correct,
                    'tetap_di_bawah' => !empty($choice['tetap_di_bawah']),
                ];
            })->all();

            return [
                'jenis_soal' => $type,
                'tingkat_soal' => $question['tingkat_soal'] ?? null,
                'pertanyaan' => is_scalar($question['pertanyaan'] ?? null) ? (string) $question['pertanyaan'] : '',
                'timer' => is_scalar($timer) ? (string) $timer : '20',
                'poin' => is_scalar($points) ? $points : 10,
                'jawaban_singkat' => is_scalar($question['jawaban_singkat'] ?? null) ? (string) $question['jawaban_singkat'] : '',
                'pilihan' => $choices,
            ];
        }, $questions));
    }

    private function emptyEditorChoices(): array
    {
        return collect(['A', 'B', 'C', 'D'])->map(fn(string $label) => [
            'label' => $label,
            'teks' => '',
            'is_correct' => 0,
        ])->all();
    }

    private function quizValidationMessages(): array
    {
        return [
            'judul.required' => 'Judul quiz wajib diisi.',
            'judul.max' => 'Judul quiz maksimal 255 karakter.',
            'judul.unique' => 'Judul quiz sudah digunakan, gunakan judul lain.',
            'judul.regex' => 'Judul quiz hanya boleh berisi huruf, angka, dan spasi.',
            'id_jenjang.required' => 'Jenjang quiz wajib dipilih.',
            'id_jenjang.integer' => 'Jenjang quiz tidak valid.',
            'waktu_kadaluarsa.date' => 'Format waktu kadaluarsa tidak valid.',
            'waktu_kadaluarsa.after_or_equal' => 'Waktu kadaluarsa tidak boleh lebih awal dari sekarang.',
            'mode_pengerjaan.required' => 'Mode pengerjaan wajib dipilih.',
            'mode_pengerjaan.in' => 'Mode pengerjaan tidak valid.',
            'durasi_total_menit.required_if' => 'Durasi seluruh quiz wajib diisi untuk mode kuis biasa.',
            'durasi_total_menit.integer' => 'Durasi quiz harus berupa angka bulat.',
            'durasi_total_menit.min' => 'Durasi quiz minimal 1 menit.',
            'durasi_total_menit.max' => 'Durasi quiz maksimal 360 menit.',
            'deskripsi.max' => 'Deskripsi quiz maksimal 3000 karakter.',
            'token.required_if' => 'Token quiz wajib diisi jika opsi token diaktifkan.',
            'token.max' => 'Token quiz maksimal 50 karakter.',
            'foto_quiz.image' => 'File cover quiz harus berupa gambar.',
            'foto_quiz.mimes' => 'Format cover quiz harus JPG, PNG, atau WebP.',
            'foto_quiz.max' => 'Ukuran file cover quiz maksimal 2MB.',
            'soal.required' => 'Tambahkan minimal satu soal ke quiz.',
            'soal.array' => 'Data soal tidak valid.',
            'soal.min' => 'Quiz wajib memiliki minimal satu soal.',
            'soal.*.pertanyaan.required' => 'Teks pertanyaan wajib diisi.',
            'soal.*.jenis_soal.required' => 'Jenis soal wajib dipilih.',
            'soal.*.jenis_soal.in' => 'Jenis soal tidak dikenali.',
            'soal.*.jawaban_singkat.max' => 'Kunci jawaban maksimal 1000 karakter.',
            'soal.*.poin.integer' => 'Poin soal harus berupa angka bulat.',
            'soal.*.poin.min' => 'Poin soal tidak boleh kurang dari 0.',
            'soal.*.durasi_detik.required_if' => 'Durasi setiap soal wajib dipilih untuk mode Wayground.',
            'soal.*.durasi_detik.integer' => 'Durasi soal harus berupa angka bulat.',
            'soal.*.durasi_detik.in' => 'Durasi soal harus 10, 20, 30, atau 60 detik.',
            'soal.*.pilihan.array' => 'Format pilihan jawaban tidak valid.',
            'soal.*.pilihan.*.label.required' => 'Label pilihan jawaban wajib diisi.',
            'soal.*.pilihan.*.label.in' => 'Label pilihan harus A, B, C, atau D.',
            'soal.*.pilihan.*.teks_pilihan.max' => 'Teks pilihan maksimal 1000 karakter.',
            'soal.*.pilihan.*.is_correct.boolean' => 'Penanda jawaban benar tidak valid.',
        ];
    }

    // =========================================================================
    // API ENDPOINTS FOR MOBILE APP (ARRAVA MOBILE)
    // =========================================================================

    private function saveBase64Image(?string $base64Data, string $folder = 'soal/foto'): ?string
    {
        if (empty($base64Data))
            return null;
        if (preg_match('/^data:image\/(\w+);base64,/', $base64Data, $type)) {
            $data = substr($base64Data, strpos($base64Data, ',') + 1);
            $type = strtolower($type[1]);
            if (!in_array($type, ['jpg', 'jpeg', 'gif', 'png', 'webp'])) {
                $type = 'png';
            }
            $decoded = base64_decode($data);
            if ($decoded === false)
                return null;
            $filename = $folder . '/' . Str::random(40) . '.' . $type;
            Storage::disk('public')->put($filename, $decoded);
            return $filename;
        }
        return null;
    }

    public function apiIndex(Request $request)
    {
        $supportsPembuat = Schema::hasColumn('quiz', 'id_pembuat')
            && Schema::hasTable('user');
        $relations = ['tipeQuiz', 'tingkatQuiz', 'jenjang', 'soal.pilihanSoal'];
        if (Schema::hasTable('tingkat_kelas')) {
            $relations[] = 'tingkatKelas';
        }
        if (Schema::hasTable('mapel')) {
            $relations[] = 'mapel';
        }
        if ($supportsPembuat) {
            $relations[] = 'pembuat';
        }
        $query = Quiz::bukanDungeon()->with($relations)
            ->withCount(['soal', 'hasil as participants_count']);

        $user = $request->user();

        // Guru hanya mengelola kuis miliknya sendiri
        if ($supportsPembuat && $user && $user->isGuru()) {
            $query->where('id_pembuat', $user->id_user);
        }

        // Filter jenjang: utamakan request jika ada, jika siswa default ke jenjangnya sendiri
        if ($request->filled('jenjang') && $request->jenjang !== 'all' && $request->jenjang !== '0') {
            $query->where('id_jenjang', $request->jenjang);
        }

        // The requested grade is only a list filter; student scope is applied below as an additional restriction.
        if ($request->filled('tingkat_kelas') && $request->tingkat_kelas !== 'all' && $request->tingkat_kelas !== '0') {
            $query->where('id_tingkat_kelas', $request->tingkat_kelas);
        }

        if ($user && $user->isSiswa()) {
            $query->published()->where(function ($scope) use ($user) {
                if ($user->id_jenjang) {
                    $scope->whereNull('id_jenjang')->orWhere('id_jenjang', $user->id_jenjang);
                } else {
                    $scope->whereNull('id_jenjang');
                }
            });
            $query->where(function ($sub) use ($user) {
                $sub->whereNull('id_tingkat_kelas')
                    ->when($user->id_tingkat_kelas, fn ($grade) => $grade->orWhere('id_tingkat_kelas', $user->id_tingkat_kelas));
            });
        }

        if (Schema::hasColumn('quiz', 'id_mapel') && $request->filled('mapel')) {
            $query->where('id_mapel', $request->mapel);
        }

        if ($request->filled('tingkat')) {
            $query->where('id_tingkatquiz', $request->tingkat);
        }

        if ($request->filled('status')) {
            $status = strtolower($request->status);
            if ($status === 'draft') {
                $query->draft();
            } elseif ($status === 'tersedia' || $status === 'published') {
                $query->published();
            } elseif ($status === 'kadaluarsa') {
                $query->where('waktu_kadaluarsa', '<=', now());
            }
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('judul', 'like', "%{$search}%")
                    ->orWhere('deskripsi', 'like', "%{$search}%")
                    ->orWhere('kode_quiz', 'like', "%{$search}%");
            });
        }

        $sort = $request->input('sort', 'terbaru');
        $query->orderBy('id_quiz', $sort === 'terlama' ? 'asc' : 'desc');

        $quizzes = collect();
        foreach ($query->get() as $quiz) {
            /** @var Quiz $quiz */
            $quizzes->push($this->formatQuizResource($quiz));
        }

        return response()->json([
            'status' => 'success',
            'data' => $quizzes,
        ]);
    }

    public function apiShow($id)
    {
        $relations = ['tipeQuiz', 'tingkatQuiz', 'jenjang', 'soal.pilihanSoal'];
        if (Schema::hasTable('tingkat_kelas')) {
            $relations[] = 'tingkatKelas';
        }
        if (Schema::hasTable('mapel')) {
            $relations[] = 'mapel';
        }
        if (
            Schema::hasColumn('quiz', 'id_pembuat')
            && Schema::hasTable('user')
        ) {
            $relations[] = 'pembuat';
        }
        $query = Quiz::with($relations)
            ->withCount(['soal', 'hasil as participants_count']);

        $user = request()->user();
        if ($user && $user->isSiswa()) {
            $query->bukanDungeon()->published();
        }

        $quiz = $query->find($id);

        if (!$quiz) {
            return response()->json([
                'status' => 'error',
                'message' => 'Quiz tidak ditemukan.',
            ], 404);
        }

        $user = request()->user();
        if ($user && $user->isSiswa() && (!$this->studentCanAccessQuiz($user, $quiz) || $quiz->isDraft())) {
            return response()->json([
                'status' => 'error',
                'message' => 'Kuis ini tidak tersedia untuk jenjang atau tingkat kelas Anda.',
            ], 403);
        }

        return response()->json([
            'status' => 'success',
            'data' => $this->formatQuizResource($quiz),
        ]);
    }

    public function apiStore(Request $request)
    {
        $isDraft = $request->input('action_type') === 'draft';

        $rules = [
            'judul' => 'required|string|max:255',
            'deskripsi' => 'nullable|string|max:3000',
            'id_jenjang' => 'required|integer',
            'id_tingkat_kelas' => ['required', 'integer', Rule::exists('tingkat_kelas', 'id_tingkat')->where('id_jenjang', $request->input('id_jenjang'))],
            'id_mapel' => 'nullable|integer',
            'id_tipequiz' => 'nullable|integer',
            'id_tingkatquiz' => 'nullable|integer',
            'waktu_kadaluarsa' => 'nullable|date',
            'mode_pengerjaan' => 'nullable|in:wayground,biasa',
            'durasi_total_menit' => 'nullable|integer|min:1|max:360',
            'opsi_preview' => 'nullable|in:lengkap,tipe_saja',
            'use_token' => 'nullable|boolean',
            'token' => 'nullable|string|max:50',
            'foto_quiz' => 'nullable|string',
            'soal' => $isDraft ? 'nullable|array' : 'required|array|min:1',
            'soal.*.pertanyaan' => 'nullable|string',
            'soal.*.jenis_soal' => 'nullable|in:kuis,true_false,isian_singkat',
            'soal.*.jawaban_singkat' => 'nullable|string|max:1000',
            'soal.*.poin' => 'nullable|integer|min:0',
            'soal.*.durasi_detik' => 'nullable|integer',
            'soal.*.foto_soal' => 'nullable|string',
            'soal.*.pilihan' => 'nullable|array',
            'soal.*.pilihan.*.label' => 'nullable|string',
            'soal.*.pilihan.*.teks_pilihan' => 'nullable|string|max:1000',
            'soal.*.pilihan.*.is_correct' => 'nullable|boolean',
        ];

        $validated = $request->validate($rules, $this->quizValidationMessages());

        // Cegah soal duplikat dalam satu kuis & antar-kuis pada jenjang/mapel yang sama
        $this->validateNoDuplicateQuestions(
            $request,
            $request->input('soal', []),
            (int) $validated['id_jenjang'],
            !empty($validated['id_mapel']) ? (int) $validated['id_mapel'] : null
        );

        $examPayload = $this->resolveExamModePayload($request, null, false);

        $fotoQuizPath = null;
        if ($request->hasFile('foto_quiz') && $request->file('foto_quiz')->isValid()) {
            $fotoQuizPath = $request->file('foto_quiz')->store('quiz/cover', 'public');
        } elseif ($request->filled('foto_quiz')) {
            $rawCover = $request->input('foto_quiz');
            if (str_starts_with($rawCover, 'data:image/')) {
                $fotoQuizPath = $this->saveBase64Image($rawCover, 'quiz/cover');
            } elseif (!str_starts_with($rawCover, 'http')) {
                $fotoQuizPath = $rawCover;
            }
        }

        $quiz = DB::transaction(function () use ($request, $validated, $examPayload, $fotoQuizPath, $isDraft) {
            $quizData = [
                'judul' => $validated['judul'],
                'deskripsi' => $validated['deskripsi'] ?? null,
                'id_jenjang' => $validated['id_jenjang'],
                'id_tipequiz' => $examPayload['id_tipequiz'],
                'id_tingkatquiz' => $validated['id_tingkatquiz'] ?? 1,
                'waktu_kadaluarsa' => $validated['waktu_kadaluarsa'] ?? null,
                'mode_pengerjaan' => $validated['mode_pengerjaan'] ?? 'wayground',
                'durasi_total_menit' => ($validated['mode_pengerjaan'] ?? 'wayground') === 'biasa' ? ($validated['durasi_total_menit'] ?? 30) : null,
                'opsi_preview' => $examPayload['opsi_preview'],
                'token' => $examPayload['token'],
                'foto_quiz' => $fotoQuizPath,
                'proggressQuiz' => $isDraft ? 'Draft' : 'Tersedia',
            ];
            if (Schema::hasColumn('quiz', 'waktu_mulai')) {
                $quizData['waktu_mulai'] = $request->waktu_mulai ?: null;
            }
            if (Schema::hasColumn('quiz', 'acak_soal')) {
                $quizData['acak_soal'] = $examPayload['acak_soal'];
            }
            if (Schema::hasColumn('quiz', 'batas_percobaan')) {
                $quizData['batas_percobaan'] = $examPayload['batas_percobaan'];
            }
            if (Schema::hasColumn('quiz', 'tampilkan_hasil_ujian')) {
                $quizData['tampilkan_hasil_ujian'] = $examPayload['tampilkan_hasil_ujian'];
            }
            if (Schema::hasColumn('quiz', 'id_mapel')) {
                $quizData['id_mapel'] = $validated['id_mapel'] ?? null;
            }
            if (Schema::hasColumn('quiz', 'id_tingkat_kelas')) {
                $quizData['id_tingkat_kelas'] = $validated['id_tingkat_kelas'] ?? null;
            }
            if (Schema::hasColumn('quiz', 'id_pembuat')) {
                $pembuatId = $this->resolvePembuatIdForStore($request);
                if ($pembuatId !== null) {
                    $quizData['id_pembuat'] = $pembuatId;
                }
            }
            $quiz = Quiz::create($quizData);

            $soalInput = $request->input('soal', []);
            if (is_array($soalInput)) {
                foreach ($soalInput as $index => $soalData) {
                    $typeStr = $soalData['jenis_soal'] ?? 'kuis';
                    $idJenisSoal = $typeStr === 'true_false' ? 3 : ($typeStr === 'isian_singkat' ? 2 : 1);
                    $fotoPath = null;
                    if ($request->hasFile("soal_foto.$index")) {
                        $foto = $request->file("soal_foto.$index");
                        if ($foto && $foto->isValid())
                            $fotoPath = $foto->store('soal/foto', 'public');
                    } elseif ($request->hasFile("soal.$index.foto_soal")) {
                        $foto = $request->file("soal.$index.foto_soal");
                        if ($foto && $foto->isValid())
                            $fotoPath = $foto->store('soal/foto', 'public');
                    } elseif (!empty($soalData['foto_soal'])) {
                        $rawFoto = $soalData['foto_soal'];
                        if (str_starts_with($rawFoto, 'data:image/')) {
                            $fotoPath = $this->saveBase64Image($rawFoto, 'soal/foto');
                        } elseif (!str_starts_with($rawFoto, 'http')) {
                            $fotoPath = $rawFoto;
                        }
                    }

                    $pertanyaan = trim($soalData['pertanyaan'] ?? '');
                    if ($pertanyaan === '') {
                        $pertanyaan = $fotoPath ? null : ($isDraft ? '(Draf Soal ' . ($index + 1) . ')' : null);
                    }
                    if (!$isDraft && empty($pertanyaan) && empty($fotoPath)) {
                        throw ValidationException::withMessages([
                            'soal' => "Soal no. " . ($index + 1) . " harus memiliki teks pertanyaan atau foto soal (tidak boleh kosong keduanya).",
                        ]);
                    }

                    $poin = (int) ($soalData['poin'] ?? 10);
                    $durasiDetik = (int) ($soalData['durasi_detik'] ?? 20);

                    $jawabanBenar = 'A';
                    if ($typeStr === 'isian_singkat') {
                        $jawabanBenar = trim($soalData['jawaban_singkat'] ?? '');
                    }

                    $pilihanList = $soalData['pilihan'] ?? [];
                    if (!empty($pilihanList) && is_array($pilihanList)) {
                        foreach ($pilihanList as $p) {
                            if (!empty($p['is_correct'])) {
                                $jawabanBenar = $p['label'] ?? 'A';
                                break;
                            }
                        }
                    }

                    $soal = Soal::create([
                        'id_quiz' => $quiz->id_quiz,
                        'id_jenjang' => $quiz->id_jenjang,
                        'pertanyaan' => $pertanyaan,
                        'id_jenis_soal' => $idJenisSoal,
                        'jawaban_benar' => $jawabanBenar,
                        'poin' => $poin,
                        'durasi_detik' => $durasiDetik,
                        'foto_soal' => $fotoPath,
                    ]);

                    if ($idJenisSoal === 1 || $idJenisSoal === 3) {
                        $defaultChoices = $idJenisSoal === 3
                            ? [['label' => 'A', 'teks_pilihan' => 'Benar', 'is_correct' => $jawabanBenar === 'A'], ['label' => 'B', 'teks_pilihan' => 'Salah', 'is_correct' => $jawabanBenar === 'B']]
                            : [
                                ['label' => 'A', 'teks_pilihan' => '', 'is_correct' => $jawabanBenar === 'A'],
                                ['label' => 'B', 'teks_pilihan' => '', 'is_correct' => $jawabanBenar === 'B'],
                                ['label' => 'C', 'teks_pilihan' => '', 'is_correct' => $jawabanBenar === 'C'],
                                ['label' => 'D', 'teks_pilihan' => '', 'is_correct' => $jawabanBenar === 'D'],
                            ];

                        $choicesToSave = !empty($pilihanList) ? $pilihanList : $defaultChoices;

                        foreach ($choicesToSave as $choice) {
                            PilihanSoal::create([
                                'id_soal' => $soal->id_soal,
                                'label' => $choice['label'] ?? 'A',
                                'teks_pilihan' => $choice['teks_pilihan'] ?? '',
                                'is_correct' => !empty($choice['is_correct']),
                            ]);
                        }
                    }
                }
            }

            return $quiz;
        });

        $relations = ['tipeQuiz', 'tingkatQuiz', 'jenjang', 'soal.pilihanSoal'];
        if (Schema::hasTable('tingkat_kelas')) {
            $relations[] = 'tingkatKelas';
        }
        if (Schema::hasTable('mapel')) {
            $relations[] = 'mapel';
        }
        $quiz->load($relations)->loadCount(['soal', 'hasil as participants_count']);

        return response()->json([
            'status' => 'success',
            'message' => 'Quiz berhasil dibuat.',
            'data' => $this->formatQuizResource($quiz),
        ], 201);
    }

    public function apiUpdate(Request $request, $id)
    {
        $quiz = Quiz::query()->find($id);
        if (!$quiz) {
            return response()->json([
                'status' => 'error',
                'message' => 'Quiz tidak ditemukan.',
            ], 404);
        }

        $isDraft = $request->input('action_type') === 'draft' || ($request->has('action_type') ? false : $quiz->isDraft());

        $rules = [
            'judul' => 'sometimes|required|string|max:255',
            'deskripsi' => 'nullable|string|max:3000',
            'id_jenjang' => 'sometimes|required|integer|exists:jenjang,id_jenjang',
            'id_tingkat_kelas' => ['required', 'integer', Rule::exists('tingkat_kelas', 'id_tingkat')->where('id_jenjang', $request->input('id_jenjang'))],
            'id_mapel' => 'nullable|integer',
            'id_tipequiz' => 'nullable|integer',
            'id_tingkatquiz' => 'nullable|integer',
            'waktu_kadaluarsa' => 'nullable|date',
            'mode_pengerjaan' => 'nullable|in:wayground,biasa',
            'durasi_total_menit' => 'nullable|integer|min:1|max:360',
            'opsi_preview' => 'nullable|in:lengkap,tipe_saja',
            'use_token' => 'nullable|boolean',
            'token' => 'nullable|string|max:50',
            'foto_quiz' => 'nullable|string',
            'hapus_foto_quiz' => 'nullable|boolean',
            'soal' => 'nullable|array',
            'soal.*.pertanyaan' => 'nullable|string',
            'soal.*.jenis_soal' => 'nullable|in:kuis,true_false,isian_singkat',
            'soal.*.jawaban_singkat' => 'nullable|string|max:1000',
            'soal.*.poin' => 'nullable|integer|min:0',
            'soal.*.durasi_detik' => 'nullable|integer',
            'soal.*.foto_soal' => 'nullable|string',
            'soal.*.pilihan' => 'nullable|array',
            'soal.*.pilihan.*.label' => 'nullable|string',
            'soal.*.pilihan.*.teks_pilihan' => 'nullable|string|max:1000',
            'soal.*.pilihan.*.is_correct' => 'nullable|boolean',
        ];

        $validated = $request->validate($rules, $this->quizValidationMessages());

        // Cegah soal duplikat dalam satu kuis & antar-kuis pada jenjang/mapel yang sama
        if ($request->has('soal') && is_array($request->input('soal'))) {
            $oldSoalList = $quiz->soal()->orderBy('id_soal')->get();
            $existingPhotos = $oldSoalList->mapWithKeys(fn($item, $idx) => [$idx => $item->foto_soal])->all();
            $this->validateNoDuplicateQuestions(
                $request,
                $request->input('soal', []),
                (int) ($validated['id_jenjang'] ?? $quiz->id_jenjang),
                isset($validated['id_mapel']) ? ($validated['id_mapel'] ? (int) $validated['id_mapel'] : null) : ($quiz->id_mapel ? (int) $quiz->id_mapel : null),
                (int) $quiz->id_quiz,
                $existingPhotos
            );
        }

        DB::transaction(function () use ($quiz, $request, $validated, $isDraft) {
            $updateData = [];
            if ($request->has('judul'))
                $updateData['judul'] = $validated['judul'];
            if ($request->has('deskripsi'))
                $updateData['deskripsi'] = $validated['deskripsi'];
            if ($request->has('id_jenjang'))
                $updateData['id_jenjang'] = $validated['id_jenjang'];
            if ($request->has('id_tingkat_kelas'))
                $updateData['id_tingkat_kelas'] = $validated['id_tingkat_kelas'] ?? null;
            if ($request->has('id_mapel'))
                $updateData['id_mapel'] = $validated['id_mapel'] ?? null;
            if ($request->has('id_tipequiz'))
                $updateData['id_tipequiz'] = $validated['id_tipequiz'];
            if ($request->has('id_tingkatquiz'))
                $updateData['id_tingkatquiz'] = $validated['id_tingkatquiz'];
            if ($request->has('waktu_kadaluarsa'))
                $updateData['waktu_kadaluarsa'] = $validated['waktu_kadaluarsa'];
            if ($request->has('mode_pengerjaan'))
                $updateData['mode_pengerjaan'] = $validated['mode_pengerjaan'];
            if ($request->has('durasi_total_menit'))
                $updateData['durasi_total_menit'] = $validated['durasi_total_menit'];
            if ($request->has('opsi_preview'))
                $updateData['opsi_preview'] = $validated['opsi_preview'];
            if ($request->has('action_type')) {
                $updateData['proggressQuiz'] = $isDraft ? 'Draft' : 'Tersedia';
            }
            if ($request->has('use_token') || $request->has('quiz_mode_type')) {
                $examPayload = $this->resolveExamModePayload($request, $quiz, $quiz->isDungeon());
                $updateData['token'] = $examPayload['token'];
                $updateData['id_tipequiz'] = $examPayload['id_tipequiz'];
                $updateData['opsi_preview'] = $examPayload['opsi_preview'];
                if (Schema::hasColumn('quiz', 'acak_soal')) {
                    $updateData['acak_soal'] = $examPayload['acak_soal'];
                }
                if (Schema::hasColumn('quiz', 'batas_percobaan')) {
                    $updateData['batas_percobaan'] = $examPayload['batas_percobaan'];
                }
                if (Schema::hasColumn('quiz', 'tampilkan_hasil_ujian')) {
                    $updateData['tampilkan_hasil_ujian'] = $examPayload['tampilkan_hasil_ujian'];
                }
            }
            if ($request->has('waktu_mulai') && Schema::hasColumn('quiz', 'waktu_mulai')) {
                $updateData['waktu_mulai'] = $request->waktu_mulai ?: null;
            }

            // Cover handling
            if ($request->boolean('hapus_foto_quiz')) {
                if ($quiz->foto_quiz && Storage::disk('public')->exists($quiz->foto_quiz)) {
                    Storage::disk('public')->delete($quiz->foto_quiz);
                }
                $updateData['foto_quiz'] = null;
            } elseif ($request->hasFile('foto_quiz') && $request->file('foto_quiz')->isValid()) {
                if ($quiz->foto_quiz && Storage::disk('public')->exists($quiz->foto_quiz)) {
                    Storage::disk('public')->delete($quiz->foto_quiz);
                }
                $updateData['foto_quiz'] = $request->file('foto_quiz')->store('quiz/cover', 'public');
            } elseif ($request->filled('foto_quiz')) {
                $rawCover = $request->input('foto_quiz');
                if (str_starts_with($rawCover, 'data:image/')) {
                    if ($quiz->foto_quiz && Storage::disk('public')->exists($quiz->foto_quiz)) {
                        Storage::disk('public')->delete($quiz->foto_quiz);
                    }
                    $updateData['foto_quiz'] = $this->saveBase64Image($rawCover, 'quiz/cover');
                } elseif (!str_starts_with($rawCover, 'http')) {
                    $updateData['foto_quiz'] = $rawCover;
                }
            }

            $quiz->update($updateData);

            if ($request->has('soal') && is_array($request->input('soal'))) {
                $oldSoalList = $quiz->soal()->orderBy('id_soal')->get();
                $oldPhotosByIndex = $oldSoalList->mapWithKeys(fn($item, $idx) => [$idx => $item->foto_soal]);

                $existingSoalIds = $oldSoalList->pluck('id_soal');
                PilihanSoal::whereIn('id_soal', $existingSoalIds)->delete();
                $quiz->soal()->delete();

                foreach ($request->input('soal') as $index => $soalData) {
                    $typeStr = $soalData['jenis_soal'] ?? 'kuis';
                    $idJenisSoal = $typeStr === 'true_false' ? 3 : ($typeStr === 'isian_singkat' ? 2 : 1);
                    $poin = (int) ($soalData['poin'] ?? 10);
                    $durasiDetik = (int) ($soalData['durasi_detik'] ?? 20);

                    $jawabanBenar = 'A';
                    if ($typeStr === 'isian_singkat') {
                        $jawabanBenar = trim($soalData['jawaban_singkat'] ?? '');
                    }

                    $pilihanList = $soalData['pilihan'] ?? [];
                    if (!empty($pilihanList) && is_array($pilihanList)) {
                        foreach ($pilihanList as $p) {
                            if (!empty($p['is_correct'])) {
                                $jawabanBenar = $p['label'] ?? 'A';
                                break;
                            }
                        }
                    }

                    $fotoPath = $oldPhotosByIndex[$index] ?? null;
                    if (!empty($soalData['remove_foto'])) {
                        if ($fotoPath && Storage::disk('public')->exists($fotoPath)) {
                            Storage::disk('public')->delete($fotoPath);
                        }
                        $fotoPath = null;
                    } elseif ($request->hasFile("soal_foto.$index")) {
                        $foto = $request->file("soal_foto.$index");
                        if ($foto && $foto->isValid()) {
                            if ($fotoPath && Storage::disk('public')->exists($fotoPath)) {
                                Storage::disk('public')->delete($fotoPath);
                            }
                            $fotoPath = $foto->store('soal/foto', 'public');
                        }
                    } elseif ($request->hasFile("soal.$index.foto_soal")) {
                        $foto = $request->file("soal.$index.foto_soal");
                        if ($foto && $foto->isValid()) {
                            if ($fotoPath && Storage::disk('public')->exists($fotoPath)) {
                                Storage::disk('public')->delete($fotoPath);
                            }
                            $fotoPath = $foto->store('soal/foto', 'public');
                        }
                    } elseif (!empty($soalData['foto_soal'])) {
                        $rawFoto = $soalData['foto_soal'];
                        if (str_starts_with($rawFoto, 'data:image/')) {
                            if ($fotoPath && Storage::disk('public')->exists($fotoPath)) {
                                Storage::disk('public')->delete($fotoPath);
                            }
                            $fotoPath = $this->saveBase64Image($rawFoto, 'soal/foto');
                        } elseif (!str_starts_with($rawFoto, 'http')) {
                            $fotoPath = $rawFoto;
                        }
                    }

                    $pertanyaan = trim($soalData['pertanyaan'] ?? '');
                    if ($pertanyaan === '') {
                        $pertanyaan = $fotoPath ? null : ($isDraft ? '(Draf Soal ' . ($index + 1) . ')' : null);
                    }
                    if (!$isDraft && empty($pertanyaan) && empty($fotoPath)) {
                        throw ValidationException::withMessages([
                            'soal' => "Soal no. " . ($index + 1) . " harus memiliki teks pertanyaan atau foto soal (tidak boleh kosong keduanya).",
                        ]);
                    }

                    $soal = Soal::create([
                        'id_quiz' => $quiz->id_quiz,
                        'id_jenjang' => $quiz->id_jenjang,
                        'pertanyaan' => $pertanyaan,
                        'id_jenis_soal' => $idJenisSoal,
                        'jawaban_benar' => $jawabanBenar,
                        'poin' => $poin,
                        'durasi_detik' => $durasiDetik,
                        'foto_soal' => $fotoPath,
                    ]);

                    if ($idJenisSoal === 1 || $idJenisSoal === 3) {
                        $defaultChoices = $idJenisSoal === 3
                            ? [['label' => 'A', 'teks_pilihan' => 'Benar', 'is_correct' => $jawabanBenar === 'A'], ['label' => 'B', 'teks_pilihan' => 'Salah', 'is_correct' => $jawabanBenar === 'B']]
                            : [
                                ['label' => 'A', 'teks_pilihan' => '', 'is_correct' => $jawabanBenar === 'A'],
                                ['label' => 'B', 'teks_pilihan' => '', 'is_correct' => $jawabanBenar === 'B'],
                                ['label' => 'C', 'teks_pilihan' => '', 'is_correct' => $jawabanBenar === 'C'],
                                ['label' => 'D', 'teks_pilihan' => '', 'is_correct' => $jawabanBenar === 'D'],
                            ];

                        $choicesToSave = !empty($pilihanList) ? $pilihanList : $defaultChoices;

                        foreach ($choicesToSave as $choice) {
                            PilihanSoal::create([
                                'id_soal' => $soal->id_soal,
                                'label' => $choice['label'] ?? 'A',
                                'teks_pilihan' => $choice['teks_pilihan'] ?? '',
                                'is_correct' => !empty($choice['is_correct']),
                            ]);
                        }
                    }
                }
            }
        });

        $relations = ['tipeQuiz', 'tingkatQuiz', 'jenjang', 'soal.pilihanSoal'];
        if (Schema::hasTable('tingkat_kelas')) {
            $relations[] = 'tingkatKelas';
        }
        if (Schema::hasTable('mapel')) {
            $relations[] = 'mapel';
        }
        $quiz->load($relations)->loadCount(['soal', 'hasil as participants_count']);

        return response()->json([
            'status' => 'success',
            'message' => 'Quiz berhasil diperbarui.',
            'data' => $this->formatQuizResource($quiz),
        ]);
    }

    public function apiDestroy($id)
    {
        $quiz = Quiz::query()->find($id);
        if (!$quiz) {
            return response()->json([
                'status' => 'error',
                'message' => 'Quiz tidak ditemukan.',
            ], 404);
        }

        DB::transaction(function () use ($quiz) {
            $soalIds = $quiz->soal()->pluck('id_soal');
            PilihanSoal::whereIn('id_soal', $soalIds)->delete();

            $soals = $quiz->soal()->get();
            foreach ($soals as $soal) {
                if ($soal->foto_soal && Storage::disk('public')->exists($soal->foto_soal)) {
                    Storage::disk('public')->delete($soal->foto_soal);
                }
            }
            $quiz->soal()->delete();

            if ($quiz->foto_quiz && Storage::disk('public')->exists($quiz->foto_quiz)) {
                Storage::disk('public')->delete($quiz->foto_quiz);
            }

            $quiz->delete();
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Quiz berhasil dihapus.',
        ]);
    }

    public function apiQuestionBank(Request $request)
    {
        $query = Soal::with(['pilihanSoal', 'jenjang', 'jenisSoal', 'quiz', 'mapel', 'penulis'])
            ->where(function ($q) {
                $q->whereNull('id_quiz')
                    ->orWhereHas('quiz', fn($k) => $k->bukanDungeon());
            });

        if ($request->filled('jenjang')) {
            $query->where('id_jenjang', $request->jenjang);
        }

        if ($request->filled('search')) {
            $query->where('pertanyaan', 'like', "%{$request->search}%");
        }

        $questions = $query->latest('id_soal')->paginate($request->input('per_page', 50));

        return response()->json([
            'status' => 'success',
            'data' => $questions,
        ]);
    }

    public function apiVerifyToken(Request $request, $id)
    {
        $quiz = Quiz::bukanDungeon()->find($id);
        if (!$quiz) {
            return response()->json(['status' => 'error', 'message' => 'Quiz tidak ditemukan.'], 404);
        }

        $user = $request->user();
        if ($user && $user->isSiswa() && (!$this->studentCanAccessQuiz($user, $quiz) || $quiz->isDraft())) {
            return response()->json([
                'status' => 'error',
                'message' => 'Kuis ini tidak tersedia untuk jenjang atau tingkat kelas Anda.',
                'data' => ['valid' => false],
            ], 403);
        }

        if ($quiz->belumDimulai()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Ujian ini belum dibuka. Jadwal mulai: ' . $quiz->waktu_mulai->translatedFormat('d M Y, H:i'),
                'data' => ['valid' => false],
            ], 422);
        }

        if ($quiz->sudahKadaluarsa()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Waktu ujian / kuis sudah berakhir.',
                'data' => ['valid' => false],
            ], 422);
        }

        if ($user && !$quiz->bolehDikerjakanLagiOleh($user)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Ujian ini hanya dapat dikerjakan 1 kali. Anda sudah menyelesaikan ujian ini.',
                'data' => ['valid' => false],
            ], 422);
        }

        if (!$quiz->perluToken()) {
            return response()->json([
                'status' => 'success',
                'message' => 'Quiz tidak memerlukan token.',
                'data' => ['valid' => true],
            ]);
        }

        $rateKey = "quiz-token-{$quiz->id_quiz}-" . ($user?->id_user ?? $request->ip());
        if (RateLimiter::tooManyAttempts($rateKey, 5)) {
            $seconds = RateLimiter::availableIn($rateKey);
            return response()->json([
                'status' => 'error',
                'message' => "Terlalu banyak percobaan token salah. Coba lagi dalam {$seconds} detik.",
                'data' => ['valid' => false],
            ], 429);
        }

        $tokenInput = trim((string) $request->input('token', ''));
        if ($tokenInput === '' || strcasecmp($tokenInput, (string) $quiz->token) !== 0) {
            RateLimiter::hit($rateKey, 60);
            return response()->json([
                'status' => 'error',
                'message' => 'Token ujian salah. Silakan tanyakan token kepada guru Anda.',
                'data' => ['valid' => false],
            ], 422);
        }

        RateLimiter::clear($rateKey);

        return response()->json([
            'status' => 'success',
            'message' => 'Token valid.',
            'data' => ['valid' => true],
        ]);
    }

    public function apiSubmitQuiz(Request $request, $id)
    {
        $quiz = Quiz::bukanDungeon()->with('soal.pilihanSoal')->find($id);
        if (!$quiz) {
            return response()->json(['status' => 'error', 'message' => 'Quiz tidak ditemukan.'], 404);
        }

        $user = $request->user();
        if (!$user) {
            return response()->json(['status' => 'error', 'message' => 'Unauthenticated.'], 401);
        }

        if ($user->isSiswa() && (!$this->studentCanAccessQuiz($user, $quiz) || $quiz->isDraft())) {
            return response()->json([
                'status' => 'error',
                'message' => 'Kuis ini tidak tersedia untuk jenjang atau tingkat kelas Anda.',
            ], 403);
        }

        if (!$quiz->bolehDikerjakanLagiOleh($user)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Batas percobaan untuk ujian ini telah tercapai (maksimal 1 kali).',
            ], 422);
        }

        $jawabanSiswa = $request->input('jawaban', []);
        $normalizedAnswers = [];
        if (is_array($jawabanSiswa)) {
            foreach ($jawabanSiswa as $key => $val) {
                if (is_array($val) && isset($val['id_soal'])) {
                    $normalizedAnswers[$val['id_soal']] = $val['jawaban'] ?? null;
                } else {
                    $normalizedAnswers[$key] = $val;
                }
            }
        }

        $totalPoinQuiz = (int) $quiz->soal->sum('poin');
        $poinDidapat = 0;
        $totalBenar = 0;
        $totalSalah = 0;
        $detailEvaluasi = [];

        foreach ($quiz->soal as $soal) {
            $jawaban = $normalizedAnswers[$soal->id_soal] ?? null;
            $isBenar = false;

            if ($soal->id_jenis_soal == 2) {
                $isBenar = !empty($jawaban) && strcasecmp(trim((string) $jawaban), trim((string) $soal->jawaban_benar)) === 0;
            } else {
                $pilihanBenar = $soal->pilihanSoal->firstWhere('is_correct', true);
                if ($pilihanBenar) {
                    $isBenar = !empty($jawaban) && (
                        strcasecmp(trim((string) $jawaban), trim((string) $pilihanBenar->label)) === 0
                        || (string) $jawaban === (string) $pilihanBenar->id_pilihan
                        || strcasecmp(trim((string) $jawaban), trim((string) $pilihanBenar->teks_pilihan)) === 0
                    );
                } else {
                    $isBenar = !empty($jawaban) && strcasecmp(trim((string) $jawaban), trim((string) $soal->jawaban_benar)) === 0;
                }
            }

            if ($isBenar) {
                $poinDidapat += (int) ($soal->poin ?? 10);
                $totalBenar++;
            } else {
                $totalSalah++;
            }

            $detailEvaluasi[] = [
                'id_soal' => (int) $soal->id_soal,
                'jawaban_siswa' => $jawaban,
                'jawaban_benar' => $soal->jawaban_benar,
                'is_correct' => $isBenar,
                'poin' => $isBenar ? (int) ($soal->poin ?? 10) : 0,
            ];
        }

        $persentase = $totalPoinQuiz > 0 ? round(($poinDidapat / $totalPoinQuiz) * 100, 1) : 0;
        $isLulus = $persentase >= 60;

        $sudahLulusSebelumnya = HasilQuizModul::where('id_user', $user->id_user)
            ->where('id_quiz', $quiz->id_quiz)
            ->where('is_lulus', true)
            ->exists();

        $poinDiberikan = ($isLulus && !$sudahLulusSebelumnya) ? $poinDidapat : 0;

        $hasil = HasilQuizModul::create([
            'id_user' => $user->id_user,
            'id_quiz' => $quiz->id_quiz,
            'total_poin' => $totalPoinQuiz,
            'poin_didapat' => $poinDidapat,
            'is_lulus' => $isLulus,
            'waktu_dapat' => now(),
        ]);

        if ($poinDiberikan > 0) {
            User::whereKey($user->id_user)->increment('total_poin', $poinDiberikan);
        }

        $showEval = $quiz->tampilkanEvaluasiUntuk($user) && ($quiz->opsi_preview === 'lengkap' || $quiz->isModeUjian());
        if ($quiz->isModeUjian() && !$quiz->tampilkanEvaluasiUntuk($user)) {
            $showEval = false;
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Hasil kuis berhasil disimpan.',
            'data' => [
                'id_hasil' => $hasil->id_hasil,
                'id_quiz' => $quiz->id_quiz,
                'judul' => $quiz->judul,
                'poin_didapat' => $poinDidapat,
                'total_poin' => $totalPoinQuiz,
                'persentase' => $persentase,
                'benar' => $totalBenar,
                'salah' => $totalSalah,
                'total_soal' => $quiz->soal->count(),
                'is_lulus' => $isLulus,
                'poin_diberikan' => $poinDiberikan,
                'evaluasi_disembunyikan' => !$showEval,
                'evaluasi' => $showEval ? $detailEvaluasi : [],
                'evaluasi_jawaban' => $showEval ? $detailEvaluasi : [],
            ],
        ]);
    }

    private function formatQuizResource(Quiz $quiz): array
    {
        $totalPoints = $quiz->relationLoaded('soal')
            ? (int) $quiz->soal->sum('poin')
            : (int) $quiz->soal()->sum('poin');

        $user = request()->user();
        $isStudent = $user && $user->isSiswa();
        $userResult = null;
        if ($user) {
            $latestHasil = HasilQuizModul::where('id_quiz', $quiz->id_quiz)
                ->where('id_user', $user->id_user)
                ->orderByDesc('id_hasil')
                ->first();
            if ($latestHasil) {
                $waktuDapat = null;
                if ($latestHasil->waktu_dapat instanceof \DateTimeInterface) {
                    $waktuDapat = $latestHasil->waktu_dapat->format('c');
                } elseif (!empty($latestHasil->waktu_dapat)) {
                    $waktuDapat = \Carbon\Carbon::parse($latestHasil->waktu_dapat)->toIso8601String();
                }

                $userResult = [
                    'id_hasil' => (int) $latestHasil->id_hasil,
                    'total_poin' => (int) $latestHasil->total_poin,
                    'poin_didapat' => (int) $latestHasil->poin_didapat,
                    'is_lulus' => (bool) $latestHasil->is_lulus,
                    'waktu_dapat' => $waktuDapat,
                ];
            }
        }

        $waktuKadaluarsa = null;
        if ($quiz->waktu_kadaluarsa instanceof \DateTimeInterface) {
            $waktuKadaluarsa = $quiz->waktu_kadaluarsa->format('c');
        } elseif (!empty($quiz->waktu_kadaluarsa)) {
            $waktuKadaluarsa = \Carbon\Carbon::parse($quiz->waktu_kadaluarsa)->toIso8601String();
        }

        $waktuMulai = null;
        if (!empty($quiz->waktu_mulai)) {
            $waktuMulai = $quiz->waktu_mulai instanceof \DateTimeInterface
                ? $quiz->waktu_mulai->format('c')
                : \Carbon\Carbon::parse($quiz->waktu_mulai)->toIso8601String();
        }

        $orderedSoal = $quiz->relationLoaded('soal')
            ? $quiz->getOrderedSoalForUser($isStudent ? $user->id_user : null)
            : collect();

        return [
            'id_quiz' => (int) $quiz->id_quiz,
            'kode_quiz' => $quiz->kode_quiz,
            'judul' => $quiz->judul,
            'deskripsi' => $quiz->deskripsi,
            'id_jenjang' => $quiz->id_jenjang ? (int) $quiz->id_jenjang : null,
            'nama_jenjang' => $quiz->jenjang->nama_tipe ?? $quiz->jenjang->nama_jenjang ?? null,
            'id_tingkat_kelas' => $quiz->id_tingkat_kelas ? (int) $quiz->id_tingkat_kelas : null,
            'nama_tingkat_kelas' => ($quiz->relationLoaded('tingkatKelas') && $quiz->tingkatKelas) ? $quiz->tingkatKelas->nama : null,
            'id_mapel' => (!empty($quiz->id_mapel)) ? (int) $quiz->id_mapel : null,
            'nama_mapel' => ($quiz->relationLoaded('mapel') && $quiz->mapel) ? $quiz->mapel->nama_mapel : null,
            'id_pembuat' => !empty($quiz->id_pembuat) ? (int) $quiz->id_pembuat : null,
            'nama_pembuat' => ($quiz->relationLoaded('pembuat') && $quiz->pembuat) ? $quiz->pembuat->nama : null,
            'id_tingkatquiz' => $quiz->id_tingkatquiz ? (int) $quiz->id_tingkatquiz : null,
            'nama_tingkat' => $quiz->tingkatQuiz->nama_tingkat ?? $quiz->tingkatQuiz->nama_tingkatquiz ?? null,
            'id_tipequiz' => $quiz->id_tipequiz ? (int) $quiz->id_tipequiz : null,
            'nama_tipe' => $quiz->tipeQuiz->nama_tipe ?? $quiz->tipeQuiz->nama_tipequiz ?? null,
            'mode_pengerjaan' => $quiz->mode_pengerjaan ?? 'wayground',
            'durasi_total_menit' => $quiz->durasi_total_menit ? (int) $quiz->durasi_total_menit : null,
            'waktu_mulai' => $waktuMulai,
            'waktu_kadaluarsa' => $waktuKadaluarsa,
            'not_started' => $quiz->belumDimulai(),
            'is_expired' => $quiz->sudahKadaluarsa(),
            'is_exam_mode' => $quiz->isModeUjian(),
            'acak_soal' => $quiz->shouldAcakSoal(),
            'max_attempts' => $quiz->getBatasPercobaanEfektif(),
            'attempts_used' => $quiz->jumlahPercobaanUser($user),
            'can_attempt' => $quiz->bolehDikerjakanLagiOleh($user) && !$quiz->sudahKadaluarsa() && !$quiz->belumDimulai(),
            'token' => $isStudent ? null : $quiz->token,
            'requires_token' => $quiz->perluToken(),
            'proggressQuiz' => $quiz->proggressQuiz ?? 'Draft',
            'is_draft' => $quiz->isDraft(),
            'foto_quiz' => $quiz->foto_quiz,
            'cover_url' => $quiz->cover_url,
            'opsi_preview' => $quiz->isModeUjian() ? 'tipe_saja' : ($quiz->opsi_preview ?? 'lengkap'),
            'questions_count' => (int) ($quiz->soal_count ?? ($quiz->relationLoaded('soal') ? $quiz->soal->count() : 0)),
            'participants_count' => (int) ($quiz->participants_count ?? 0),
            'total_points' => $totalPoints,
            'user_result' => $userResult,
            'soal' => $quiz->relationLoaded('soal') ? $orderedSoal->map(function ($s) use ($isStudent) {
                return [
                    'id_soal' => (int) $s->id_soal,
                    'kode_soal' => $s->kode_soal,
                    'pertanyaan' => $s->pertanyaan,
                    'id_jenis_soal' => (int) $s->id_jenis_soal,
                    'jenis_soal' => $s->id_jenis_soal == 3 ? 'true_false' : ($s->id_jenis_soal == 2 ? 'isian_singkat' : 'kuis'),
                    'jawaban_benar' => $isStudent ? null : $s->jawaban_benar,
                    'poin' => (int) ($s->poin ?? 10),
                    'durasi_detik' => (int) ($s->durasi_detik ?? 20),
                    'foto_soal' => $s->foto_soal ? asset('storage/' . $s->foto_soal) : null,
                    'pilihan' => $s->relationLoaded('pilihanSoal') ? $s->pilihanSoal->map(function ($p) use ($isStudent) {
                        return [
                            'id_pilihan' => (int) $p->id_pilihan,
                            'label' => $p->label,
                            'teks_pilihan' => $p->teks_pilihan,
                            'is_correct' => $isStudent ? false : (bool) $p->is_correct,
                        ];
                    })->values()->all() : [],
                ];
            })->values()->all() : [],
        ];
    }

    public function apiMapelIndex(Request $request)
    {
        $query = \App\Models\Mapel::with('jenjang');
        if ($request->filled('jenjang')) {
            $query->forJenjang($request->jenjang);
        }
        $mapels = $query->orderBy('nama_mapel')->get()->map(function ($m) {
            return [
                'id_mapel' => (int) $m->id_mapel,
                'nama_mapel' => $m->nama_mapel,
                'id_jenjang' => $m->id_jenjang ? (int) $m->id_jenjang : null,
                'nama_jenjang' => $m->jenjang->nama_tipe ?? null,
                'deskripsi' => $m->deskripsi,
                'icon' => $m->icon,
            ];
        });

        return response()->json([
            'status' => 'success',
            'data' => $mapels,
        ]);
    }
}
