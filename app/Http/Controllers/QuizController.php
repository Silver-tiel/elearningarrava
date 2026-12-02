<?php

namespace App\Http\Controllers;

use App\Models\HasilQuizModul;
use App\Models\LogAktivitas;
use App\Models\Mapel;
use App\Models\MasterReferensi;
use App\Models\PilihanSoal;
use App\Models\Quiz;
use App\Models\Soal;
use App\Models\TingkatKelas;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

// Controller khusus untuk mengelola data kuis pembelajaran.
class QuizController extends Controller
{
    private function resolveJenjangKode($raw): ?string
    {
        if ($raw === null || $raw === '' || $raw === 'all' || $raw === '0') {
            return null;
        }
        $str = strtoupper(trim((string) $raw));
        return match ($str) {
            '1', 'SD', MasterReferensi::JENJANG_SD => MasterReferensi::JENJANG_SD,
            '2', 'SMP', MasterReferensi::JENJANG_SMP => MasterReferensi::JENJANG_SMP,
            '3', 'SMA', MasterReferensi::JENJANG_SMA => MasterReferensi::JENJANG_SMA,
            default => (string) $raw,
        };
    }

    private function resolveTipeKuisKode($raw): string
    {
        $str = strtoupper(trim((string) $raw));
        return match ($str) {
            '2', 'ULANGAN', 'UJIAN', 'EVALUASI', MasterReferensi::KUIS_ULANGAN => MasterReferensi::KUIS_ULANGAN,
            '3', 'DUNGEON', MasterReferensi::KUIS_DUNGEON => MasterReferensi::KUIS_DUNGEON,
            '1', 'HARIAN', MasterReferensi::KUIS_HARIAN => MasterReferensi::KUIS_HARIAN,
            default => Str::startsWith($str, 'KUIS-') ? $str : MasterReferensi::KUIS_HARIAN,
        };
    }

    private function resolveTingkatKuisKode($raw): string
    {
        $str = strtoupper(trim((string) $raw));
        return match ($str) {
            '2', 'SEDANG', MasterReferensi::TINGKAT_SEDANG => MasterReferensi::TINGKAT_SEDANG,
            '3', 'SULIT', MasterReferensi::TINGKAT_SULIT => MasterReferensi::TINGKAT_SULIT,
            '1', 'MUDAH', MasterReferensi::TINGKAT_MUDAH => MasterReferensi::TINGKAT_MUDAH,
            default => Str::startsWith($str, 'TKT-') ? $str : MasterReferensi::TINGKAT_MUDAH,
        };
    }

    private function resolveOpsiPratinjau(?string $raw, string $fallback = 'lengkap'): string
    {
        $lower = strtolower(trim((string) $raw));
        if ($lower === 'tipe_saja' || $lower === 'ringkas') {
            return 'ringkas';
        }
        if ($lower === 'sembunyikan') {
            return 'sembunyikan';
        }
        if ($lower === 'lengkap') {
            return 'lengkap';
        }
        return $fallback;
    }

    private function resolveJenisSoalKode($raw): string
    {
        $upper = strtoupper(trim((string) $raw));
        if (in_array($upper, [MasterReferensi::SOAL_PG, MasterReferensi::SOAL_ESAI, MasterReferensi::SOAL_BS], true)) {
            return $upper;
        }
        $lower = strtolower(trim((string) $raw));
        if (in_array($lower, ['2', 'isian_singkat', 'isian', 'essay', 'esai'], true)) {
            return MasterReferensi::SOAL_ESAI;
        }
        if (in_array($lower, ['3', 'true_false', 'benar_salah', 'tf'], true)) {
            return MasterReferensi::SOAL_BS;
        }
        return MasterReferensi::SOAL_PG;
    }

    private function mergeQuizInputAliases(Request $request): void
    {
        $merged = [];
        if (!$request->has('judul_kuis') && $request->has('judul')) {
            $merged['judul_kuis'] = $request->input('judul');
        }
        if (!$request->has('deskripsi_kuis') && $request->has('deskripsi')) {
            $merged['deskripsi_kuis'] = $request->input('deskripsi');
        }
        if (!$request->has('kode_jenjang') && $request->has('id_jenjang')) {
            $merged['kode_jenjang'] = $this->resolveJenjangKode($request->input('id_jenjang'));
        } elseif ($request->has('kode_jenjang')) {
            $merged['kode_jenjang'] = $this->resolveJenjangKode($request->input('kode_jenjang'));
        }
        if (!$request->has('kode_tingkat_kelas') && $request->has('id_tingkat_kelas')) {
            $merged['kode_tingkat_kelas'] = $request->input('id_tingkat_kelas');
        }
        if (!$request->has('kode_mapel') && $request->has('id_mapel')) {
            $merged['kode_mapel'] = $request->input('id_mapel');
        }
        if (!$request->has('kode_tipe_kuis') && $request->has('id_tipequiz')) {
            $merged['kode_tipe_kuis'] = $this->resolveTipeKuisKode($request->input('id_tipequiz'));
        } elseif ($request->has('kode_tipe_kuis')) {
            $merged['kode_tipe_kuis'] = $this->resolveTipeKuisKode($request->input('kode_tipe_kuis'));
        }
        if (!$request->has('kode_tingkat_kuis') && $request->has('id_tingkatquiz')) {
            $merged['kode_tingkat_kuis'] = $this->resolveTingkatKuisKode($request->input('id_tingkatquiz'));
        } elseif ($request->has('kode_tingkat_kuis')) {
            $merged['kode_tingkat_kuis'] = $this->resolveTingkatKuisKode($request->input('kode_tingkat_kuis'));
        }
        if (!$request->has('opsi_pratinjau') && $request->has('opsi_preview')) {
            $merged['opsi_pratinjau'] = $this->resolveOpsiPratinjau($request->input('opsi_preview'));
        } elseif ($request->has('opsi_pratinjau')) {
            $merged['opsi_pratinjau'] = $this->resolveOpsiPratinjau($request->input('opsi_pratinjau'));
        }
        if (!$request->has('token_kuis') && $request->has('token')) {
            $merged['token_kuis'] = $request->input('token');
        }
        if (!empty($merged)) {
            $request->merge($merged);
        }
    }

    private function studentCanAccessQuiz(User $student, Quiz $quiz): bool
    {
        return ($quiz->kode_jenjang === null || (string) $quiz->kode_jenjang === (string) $student->kode_jenjang)
            && ($quiz->kode_tingkat_kelas === null || (string) $quiz->kode_tingkat_kelas === (string) $student->kode_tingkat_kelas);
    }

    private function guruUsersForAssignment(?User $user)
    {
        if (!$user || !$user->isAdmin() || !Schema::hasTable('pengguna')) {
            return collect();
        }

        return User::where('kode_tipe_pengguna', MasterReferensi::PERAN_GURU)
            ->orderBy('nama_pengguna')
            ->get();
    }

    private function resolvePembuatIdForStore(Request $request): ?string
    {
        $user = $request->user() ?? auth()->user();
        if (!$user) {
            return null;
        }
        if ($user->isGuru()) {
            return (string) $user->id_pengguna;
        }
        if ($user->isAdmin() && $request->filled('id_pembuat')) {
            return (string) $request->input('id_pembuat');
        }

        return (string) $user->id_pengguna;
    }

    // Mengubah pengaturan Mode Ujian (token) secara konsisten di web & API.
    private function resolveExamModePayload(Request $request, ?Quiz $existingQuiz = null, bool $isDungeon = false): array
    {
        if ($isDungeon) {
            return [
                'token_kuis' => null,
                'kode_tipe_kuis' => $this->resolveTipeKuisKode($request->input('kode_tipe_kuis', $existingQuiz?->kode_tipe_kuis ?? MasterReferensi::KUIS_DUNGEON)),
                'opsi_pratinjau' => 'ringkas',
                'acak_soal' => false,
                'batas_percobaan' => null,
                'tampilkan_hasil_ujian' => true,
            ];
        }

        $isExamMode = $request->boolean('use_token') || $request->input('quiz_mode_type') === 'ujian';

        $token = null;
        if ($isExamMode) {
            $rawToken = trim((string) ($request->input('token_kuis') ?? $request->input('token', '')));
            $token = $rawToken !== '' ? $rawToken : ($existingQuiz?->token_kuis ?: strtoupper(Str::random(6)));
        }

        $tipeDefault = $request->filled('kode_tipe_kuis')
            ? $this->resolveTipeKuisKode($request->input('kode_tipe_kuis'))
            : ($existingQuiz?->kode_tipe_kuis ?? MasterReferensi::KUIS_HARIAN);

        if (!$isExamMode && $existingQuiz && $existingQuiz->isModeUjian()) {
            $tipeDefault = MasterReferensi::KUIS_HARIAN;
        }

        $rawPratinjau = $request->input('opsi_pratinjau') ?? $request->input('opsi_preview');

        return [
            'token_kuis' => $token,
            'kode_tipe_kuis' => $isExamMode ? MasterReferensi::KUIS_ULANGAN : $tipeDefault,
            'opsi_pratinjau' => $isExamMode
                ? 'ringkas'
                : $this->resolveOpsiPratinjau($rawPratinjau, $existingQuiz?->opsi_pratinjau ?? 'lengkap'),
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
            'tingkat_kelas' => ['nullable', 'string', 'exists:tingkat_kelas,kode_tingkat_kelas'],
            'tingkat' => ['nullable', 'string', Rule::exists('master_referensi', 'kode_referensi')->where('grup_referensi', 'tingkat_kuis')],
            'status' => ['nullable', 'in:all,published,draft,kadaluarsa'],
            'mode' => ['nullable', 'in:all,wayground,biasa,klasik,ujian'],
            'sort' => ['nullable', 'in:terbaru,terlama'],
        ]);

        if (auth()->check()) {
            Gate::authorize('viewAny', Quiz::class);
        }

        $hasPembuat = Schema::hasColumn('kuis', 'id_pembuat');
        $relations = ['tipeQuiz', 'tingkatQuiz', 'jenjang'];
        if (Schema::hasTable('tingkat_kelas')) {
            $relations[] = 'tingkatKelas';
        }
        if (Schema::hasTable('mapel')) {
            $relations[] = 'mapel';
        }
        if ($hasPembuat && Schema::hasTable('pengguna')) {
            $relations[] = 'pembuat';
        }
        $query = Quiz::with($relations)->withCount('soal');

        if ($hasPembuat && $request->user() && $request->user()->isGuru()) {
            $query->where('id_pembuat', $request->user()->id_pengguna);
        }

        if (!empty($filters['jenjang']) && $filters['jenjang'] !== 'all') {
            $jenjangVal = trim($filters['jenjang']);
            if (strtolower($jenjangVal) === 'umum') {
                $query->whereNull('kode_jenjang');
            } else {
                $kodeJenjang = $this->resolveJenjangKode($jenjangVal);
                if ($kodeJenjang) {
                    $query->where('kode_jenjang', $kodeJenjang);
                }
            }
        }

        if (!empty($filters['tingkat_kelas'])) {
            $query->where('kode_tingkat_kelas', $filters['tingkat_kelas']);
        }

        if (Schema::hasColumn('kuis', 'kode_mapel') && $request->filled('mapel') && $request->input('mapel') !== 'all') {
            $query->where('kode_mapel', $request->input('mapel'));
        }

        if (!empty($filters['tingkat'])) {
            $query->where('kode_tingkat_kuis', $this->resolveTingkatKuisKode($filters['tingkat']));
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
                $query->whereNotNull('token_kuis')->where('token_kuis', '!=', '');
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
        $jenjangList = MasterReferensi::jenjang()->get();
        $tingkatQuizList = MasterReferensi::tingkatKuis()->get();
        $tingkatKelasList = Schema::hasTable('tingkat_kelas')
            ? TingkatKelas::with('jenjang')->where('status_aktif', true)->orderBy('urutan_tingkat')->get()
            : collect();
        $mapelList = Schema::hasTable('mapel') ? Mapel::orderBy('nama_mapel')->get() : collect();

        return view('admin.quiz.index', compact('quizzes', 'jenjangList', 'tingkatQuizList', 'tingkatKelasList', 'mapelList'));
    }

    // Menampilkan form untuk menambah kuis baru (bergaya Kahoot).
    public function create()
    {
        if (auth()->check()) {
            Gate::authorize('create', Quiz::class);
        }

        $jenjangList = MasterReferensi::jenjang()->get();
        $tingkatQuizList = MasterReferensi::tingkatKuis()->get();
        $mapelList = Schema::hasTable('mapel') ? Mapel::orderBy('nama_mapel')->get() : collect();
        $tingkatKelasList = Schema::hasTable('tingkat_kelas')
            ? TingkatKelas::where('status_aktif', true)->orderBy('urutan_tingkat')->get()
            : collect();
        $guruUsers = $this->guruUsersForAssignment(auth()->user());
        $questions = $this->questionEditorState(old('soal', []));

        return view('admin.quiz.create', compact('jenjangList', 'tingkatQuizList', 'mapelList', 'tingkatKelasList', 'guruUsers', 'questions'));
    }

    public function edit($id)
    {
        $quiz = Quiz::with('soal.pilihanSoal')->where('kode_kuis', $id)->firstOrFail();
        if (auth()->check()) {
            Gate::authorize('update', $quiz);
        }

        $jenjangList = MasterReferensi::jenjang()->get();
        $tingkatQuizList = MasterReferensi::tingkatKuis()->get();
        $mapelList = Schema::hasTable('mapel') ? Mapel::orderBy('nama_mapel')->get() : collect();
        $tingkatKelasList = Schema::hasTable('tingkat_kelas')
            ? TingkatKelas::where('status_aktif', true)->orderBy('urutan_tingkat')->get()
            : collect();
        $guruUsers = $this->guruUsersForAssignment(auth()->user());

        $savedQuestions = $quiz->soal->map(function (Soal $soal) {
            $type = match ($soal->kode_jenis_soal) {
                MasterReferensi::SOAL_ESAI => 'isian_singkat',
                MasterReferensi::SOAL_BS => 'true_false',
                default => 'kuis',
            };

            $choices = collect(['A', 'B', 'C', 'D'])->map(function (string $label) use ($soal, $type) {
                $choice = $soal->pilihanSoal->firstWhere('label_pilihan', $label);
                return [
                    'label' => $label,
                    'label_pilihan' => $label,
                    'teks' => $choice->teks_pilihan ?? ($type === 'true_false' && $label === 'A' ? 'Benar' : ($type === 'true_false' && $label === 'B' ? 'Salah' : '')),
                    'is_correct' => (int) ($choice->status_benar ?? false),
                    'tetap_di_bawah' => !empty($choice->tetap_di_bawah),
                ];
            })->all();

            return [
                'kode_soal' => $soal->kode_soal,
                'jenis_soal' => $type,
                'kode_jenis_soal' => $soal->kode_jenis_soal,
                'tingkat_soal' => $soal->tingkat_soal ?? 'sedang',
                'teks_pertanyaan' => $soal->teks_pertanyaan,
                'pertanyaan' => $soal->teks_pertanyaan,
                'timer' => (string) ($soal->durasi_detik ?? 20),
                'poin' => (int) ($soal->poin_soal ?? 10),
                'poin_soal' => (int) ($soal->poin_soal ?? 10),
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

    private function resolveQuestionImageHash(Request $request, int $index, ?string $existingPath = null, ?string $rawString = null): ?string
    {
        foreach (["soal_foto.$index", "soal.$index.foto_soal"] as $fileKey) {
            if ($request->hasFile($fileKey) && $request->file($fileKey)->isValid()) {
                $path = $request->file($fileKey)->getRealPath();
                if ($path && file_exists($path)) {
                    return md5_file($path) ?: null;
                }
            }
        }

        if (!empty($rawString) && str_starts_with($rawString, 'data:image/')) {
            $data = substr($rawString, strpos($rawString, ',') + 1);
            $decoded = base64_decode($data);
            if ($decoded !== false) {
                return md5($decoded);
            }
        }

        $targetPath = $existingPath ?: (!empty($rawString) && !str_starts_with($rawString, 'http') ? $rawString : null);
        if ($targetPath && Storage::disk('public')->exists($targetPath)) {
            $fullPath = Storage::disk('public')->path($targetPath);
            if (file_exists($fullPath)) {
                return md5_file($fullPath) ?: null;
            }
        }

        return null;
    }

    private function validateNoDuplicateQuestions(
        Request $request,
        array $soalInput,
        string $kodeJenjang,
        ?string $kodeMapel = null,
        ?string $currentKodeKuis = null,
        array $existingPhotos = []
    ): void {
        $items = [];
        foreach (array_values($soalInput) as $idx => $s) {
            $teksRaw = trim((string) ($s['teks_pertanyaan'] ?? $s['pertanyaan'] ?? ''));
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

        $textGroups = [];
        foreach ($items as $item) {
            if ($item['teks'] !== '') {
                $textGroups[$item['teks']][] = $item;
            }
        }
        foreach ($textGroups as $groupItems) {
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

        $hashGroups = [];
        foreach ($items as $item) {
            if ($item['hash'] !== null) {
                $hashGroups[$item['hash']][] = $item;
            }
        }
        foreach ($hashGroups as $groupItems) {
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

        if (Schema::hasTable('kuis') && Schema::hasTable('soal')) {
            $currentQuiz = $currentKodeKuis ? Quiz::find($currentKodeKuis) : null;
            $isCurrentDungeon = ($currentQuiz && $currentQuiz->isDungeon())
                || ($request->input('kode_tipe_kuis') === MasterReferensi::KUIS_DUNGEON);

            $crossErrors = [];
            $crossWarnings = [];

            foreach ($items as $item) {
                if ($item['teks'] === '') {
                    continue;
                }

                $query = DB::table('soal')
                    ->join('kuis', 'soal.kode_kuis', '=', 'kuis.kode_kuis')
                    ->where('kuis.kode_jenjang', $kodeJenjang)
                    ->whereRaw('LOWER(TRIM(soal.teks_pertanyaan)) = ?', [$item['teks']]);

                if ($kodeMapel !== null && Schema::hasColumn('kuis', 'kode_mapel')) {
                    $query->where('kuis.kode_mapel', $kodeMapel);
                }
                if ($currentKodeKuis !== null) {
                    $query->where('kuis.kode_kuis', '!=', $currentKodeKuis);
                }

                if ($isCurrentDungeon) {
                    $query->where(function ($sub) {
                        $sub->where('kuis.kode_tipe_kuis', MasterReferensi::KUIS_ULANGAN)
                            ->orWhereNotNull('kuis.token_kuis');
                    });
                    $found = $query->select('kuis.judul_kuis')->first();
                    if ($found) {
                        $preview = mb_strlen($item['teks_raw']) > 50
                            ? mb_substr($item['teks_raw'], 0, 50) . '…'
                            : $item['teks_raw'];
                        $crossWarnings[] = "Soal no. {$item['nomor']} cocok dengan kuis bertipe Ujian/Evaluasi '{$found->judul_kuis}' (\"{$preview}\").";
                    }
                } else {
                    $query->where(function ($sub) {
                        $sub->whereNull('kuis.kode_tipe_kuis')
                            ->orWhere('kuis.kode_tipe_kuis', '!=', MasterReferensi::KUIS_DUNGEON);
                    });
                    $found = $query->select('kuis.judul_kuis')->first();
                    if ($found) {
                        $preview = mb_strlen($item['teks_raw']) > 50
                            ? mb_substr($item['teks_raw'], 0, 50) . '…'
                            : $item['teks_raw'];
                        $crossErrors[] = "Soal no. {$item['nomor']} sudah pernah digunakan pada Kuis '{$found->judul_kuis}' untuk jenjang dan mapel yang sama (\"{$preview}\").";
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

        $this->mergeQuizInputAliases($request);

        $isDraft = $request->input('action_type') === 'draft';
        $isDungeon = $request->input('kode_tipe_kuis') === MasterReferensi::KUIS_DUNGEON;

        if ($isDraft) {
            $validated = $request->validate([
                'judul_kuis' => 'required|string|max:255|unique:kuis,judul_kuis|regex:/^[a-zA-Z0-9\s]+$/',
                'deskripsi_kuis' => 'nullable|string|max:3000',
                'kode_jenjang' => ['required', 'string', Rule::exists('master_referensi', 'kode_referensi')->where('grup_referensi', 'jenjang')],
                'kode_tingkat_kelas' => ['required', 'string', Rule::exists('tingkat_kelas', 'kode_tingkat_kelas')->where('kode_jenjang', $request->input('kode_jenjang'))],
                'kode_mapel' => 'nullable|string|exists:mapel,kode_mapel',
                'id_pembuat' => Schema::hasTable('pengguna') ? 'nullable|string|exists:pengguna,id_pengguna' : 'nullable|string',
                'kode_tipe_kuis' => 'nullable|string',
                'kode_tingkat_kuis' => 'nullable|string',
                'waktu_kadaluarsa' => ['nullable', 'date'],
                'waktu_mulai' => ['nullable', 'date'],
                'mode_pengerjaan' => 'nullable|in:wayground,biasa',
                'durasi_total_menit' => 'nullable|integer|min:1|max:360',
                'opsi_pratinjau' => 'nullable|in:lengkap,ringkas,sembunyikan',
                'use_token' => 'nullable|boolean',
                'quiz_mode_type' => 'nullable|in:harian,ujian',
                'acak_soal' => 'nullable|boolean',
                'batas_percobaan' => 'nullable|integer|min:0|max:99',
                'tampilkan_hasil_ujian' => 'nullable|boolean',
                'token_kuis' => 'nullable|string|max:50',
                'foto_quiz' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
                'soal' => 'nullable|array',
                'soal.*.pertanyaan' => 'nullable|string',
                'soal.*.teks_pertanyaan' => 'nullable|string',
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
                'judul_kuis' => 'required|string|max:255|unique:kuis,judul_kuis|regex:/^[a-zA-Z0-9\s]+$/',
                'deskripsi_kuis' => 'nullable|string|max:3000',
                'kode_jenjang' => ['required', 'string', Rule::exists('master_referensi', 'kode_referensi')->where('grup_referensi', 'jenjang')],
                'kode_tingkat_kelas' => ['required', 'string', Rule::exists('tingkat_kelas', 'kode_tingkat_kelas')->where('kode_jenjang', $request->input('kode_jenjang'))],
                'kode_mapel' => 'nullable|string|exists:mapel,kode_mapel',
                'id_pembuat' => Schema::hasTable('pengguna') ? 'nullable|string|exists:pengguna,id_pengguna' : 'nullable|string',
                'kode_tipe_kuis' => 'nullable|string',
                'kode_tingkat_kuis' => 'nullable|string',
                'waktu_kadaluarsa' => ['nullable', 'date', 'after_or_equal:now'],
                'waktu_mulai' => ['nullable', 'date'],
                'mode_pengerjaan' => 'required|in:wayground,biasa',
                'durasi_total_menit' => 'nullable|required_if:mode_pengerjaan,biasa|integer|min:1|max:360',
                'opsi_pratinjau' => 'nullable|in:lengkap,ringkas,sembunyikan',
                'use_token' => 'nullable|boolean',
                'quiz_mode_type' => 'nullable|in:harian,ujian',
                'acak_soal' => 'nullable|boolean',
                'batas_percobaan' => 'nullable|integer|min:0|max:99',
                'tampilkan_hasil_ujian' => 'nullable|boolean',
                'token_kuis' => 'nullable|required_if:use_token,1|string|max:50',
                'foto_quiz' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
                'soal' => $isDungeon ? 'nullable|array' : 'required|array|min:1',
                'soal.*.pertanyaan' => 'nullable|string',
                'soal.*.teks_pertanyaan' => 'nullable|string',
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
                            "soal.{$sIdx}.tingkat_soal" => 'Soal no. ' . ($sIdx + 1) . ': Soal Benar/Salah hanya boleh dibuat pada tingkat Mudah di kuis Dungeon.',
                        ]);
                    }
                }
            }

            $questions = !empty($validated['soal']) ? $this->normalizeQuestionAnswers($validated['soal'], false, $request) : [];
        }

        $this->validateNoDuplicateQuestions(
            $request,
            $validated['soal'] ?? [],
            (string) $validated['kode_jenjang'],
            !empty($validated['kode_mapel']) ? (string) $validated['kode_mapel'] : null
        );

        if (!$isDraft && $request->filled('waktu_kadaluarsa')) {
            $waktuKadaluarsa = Carbon::parse($request->waktu_kadaluarsa);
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

        DB::transaction(function () use ($request, $validated, $questions, $examPayload, $fotoQuizPath, $isDraft) {
            $quizData = [
                'judul_kuis' => $validated['judul_kuis'],
                'deskripsi_kuis' => ($validated['deskripsi_kuis'] ?? null) ?: null,
                'kode_jenjang' => $validated['kode_jenjang'],
                'kode_tipe_kuis' => $examPayload['kode_tipe_kuis'],
                'kode_tingkat_kuis' => $this->resolveTingkatKuisKode($validated['kode_tingkat_kuis'] ?? MasterReferensi::TINGKAT_MUDAH),
                'kode_tingkat_kelas' => ($validated['kode_tingkat_kelas'] ?? null) ?: null,
                'kode_mapel' => ($validated['kode_mapel'] ?? null) ?: null,
                'waktu_mulai' => $request->waktu_mulai ?: null,
                'waktu_kadaluarsa' => $request->waktu_kadaluarsa ?: null,
                'mode_pengerjaan' => $request->mode_pengerjaan ?: 'wayground',
                'durasi_total_menit' => $request->mode_pengerjaan === 'biasa' ? $request->durasi_total_menit : null,
                'opsi_pratinjau' => $examPayload['opsi_pratinjau'],
                'token_kuis' => $examPayload['token_kuis'],
                'acak_soal' => $examPayload['acak_soal'],
                'batas_percobaan' => $examPayload['batas_percobaan'],
                'tampilkan_hasil_ujian' => $examPayload['tampilkan_hasil_ujian'],
                'foto_kuis' => $fotoQuizPath,
                'status_kuis' => $isDraft ? 'Draf' : 'Tersedia',
            ];

            $pembuatId = $this->resolvePembuatIdForStore($request);
            if ($pembuatId !== null) {
                $quizData['id_pembuat'] = $pembuatId;
            }

            $quiz = Quiz::create($quizData);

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

                $soal = Soal::create([
                    'kode_kuis' => $quiz->kode_kuis,
                    'kode_mapel' => $quiz->kode_mapel,
                    'kode_soal_induk' => $soalData['kode_soal_induk'] ?? null,
                    'kode_jenjang' => $quiz->kode_jenjang,
                    'kode_jenis_soal' => $soalData['kode_jenis_soal'],
                    'kategori_bank' => $quiz->isDungeon() ? 'dungeon' : ($quiz->isModeUjian() ? 'ujian' : 'umum'),
                    'tingkat_soal' => $soalData['tingkat_soal'] ?? 'sedang',
                    'teks_pertanyaan' => $soalData['teks_pertanyaan'],
                    'jawaban_benar' => $soalData['jawaban_benar'],
                    'poin_soal' => $soalData['poin_soal'],
                    'durasi_detik' => $soalData['durasi_detik'] ?? 20,
                    'urutan_soal' => $index + 1,
                    'foto_soal' => $fotoPath,
                    'id_penulis' => auth()->id(),
                    'status_aktif' => true,
                ]);

                foreach ($soalData['pilihan'] as $pilihanData) {
                    $pilihanInsert = [
                        'kode_soal' => $soal->kode_soal,
                        'label_pilihan' => $pilihanData['label_pilihan'],
                        'teks_pilihan' => $pilihanData['teks_pilihan'],
                        'status_benar' => $pilihanData['status_benar'],
                    ];
                    if (Schema::hasColumn('pilihan_soal', 'tetap_di_bawah')) {
                        $pilihanInsert['tetap_di_bawah'] = !empty($pilihanData['tetap_di_bawah']);
                    }
                    PilihanSoal::create($pilihanInsert);
                }
            }
        });

        LogAktivitas::catat(
            $request->user() ?? auth()->user(),
            ($isDraft ? 'Menyimpan draf' : 'Menerbitkan') . " kuis {$validated['judul_kuis']}."
        );

        return redirect()->route('admin.quiz')->with('success', $isDraft ? 'Draf quiz berhasil disimpan! 📝' : 'Quiz berhasil dipublikasikan! 🎉');
    }

    public function update(Request $request, $id)
    {
        $quiz = Quiz::query()->where('kode_kuis', $id)->firstOrFail();
        if (auth()->check()) {
            Gate::authorize('update', $quiz);
        }

        $this->mergeQuizInputAliases($request);
        $isDraft = $request->input('action_type') === 'draft';

        $oldSoalList = $quiz->soal()->orderBy('urutan_soal')->orderBy('kode_soal')->get();
        $existingPhotos = $oldSoalList->mapWithKeys(fn($item, $idx) => [$idx => $item->foto_soal])->all();

        $uniqueRule = Rule::unique('kuis', 'judul_kuis')->ignore($quiz->kode_kuis, 'kode_kuis');

        if ($isDraft) {
            $validated = $request->validate([
                'judul_kuis' => ['required', 'string', 'max:255', $uniqueRule, 'regex:/^[a-zA-Z0-9\s]+$/'],
                'deskripsi_kuis' => 'nullable|string|max:3000',
                'kode_jenjang' => ['required', 'string', Rule::exists('master_referensi', 'kode_referensi')->where('grup_referensi', 'jenjang')],
                'kode_tingkat_kelas' => ['required', 'string', Rule::exists('tingkat_kelas', 'kode_tingkat_kelas')->where('kode_jenjang', $request->input('kode_jenjang'))],
                'kode_mapel' => 'nullable|string|exists:mapel,kode_mapel',
                'id_pembuat' => Schema::hasTable('pengguna') ? 'nullable|string|exists:pengguna,id_pengguna' : 'nullable|string',
                'kode_tipe_kuis' => 'nullable|string',
                'kode_tingkat_kuis' => 'nullable|string',
                'waktu_kadaluarsa' => ['nullable', 'date'],
                'waktu_mulai' => ['nullable', 'date'],
                'mode_pengerjaan' => 'nullable|in:wayground,biasa',
                'durasi_total_menit' => 'nullable|integer|min:1|max:360',
                'opsi_pratinjau' => 'nullable|in:lengkap,ringkas,sembunyikan',
                'use_token' => 'nullable|boolean',
                'quiz_mode_type' => 'nullable|in:harian,ujian',
                'acak_soal' => 'nullable|boolean',
                'batas_percobaan' => 'nullable|integer|min:0|max:99',
                'tampilkan_hasil_ujian' => 'nullable|boolean',
                'token_kuis' => 'nullable|string|max:50',
                'foto_quiz' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
                'hapus_foto_quiz' => 'nullable|boolean',
                'soal' => 'nullable|array',
                'soal.*.pertanyaan' => 'nullable|string',
                'soal.*.teks_pertanyaan' => 'nullable|string',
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
                'judul_kuis' => ['required', 'string', 'max:255', $uniqueRule, 'regex:/^[a-zA-Z0-9\s]+$/'],
                'deskripsi_kuis' => 'nullable|string|max:3000',
                'kode_jenjang' => ['required', 'string', Rule::exists('master_referensi', 'kode_referensi')->where('grup_referensi', 'jenjang')],
                'kode_tingkat_kelas' => ['required', 'string', Rule::exists('tingkat_kelas', 'kode_tingkat_kelas')->where('kode_jenjang', $request->input('kode_jenjang'))],
                'kode_mapel' => 'nullable|string|exists:mapel,kode_mapel',
                'id_pembuat' => Schema::hasTable('pengguna') ? 'nullable|string|exists:pengguna,id_pengguna' : 'nullable|string',
                'kode_tipe_kuis' => 'nullable|string',
                'kode_tingkat_kuis' => 'nullable|string',
                'waktu_kadaluarsa' => ['nullable', 'date'],
                'waktu_mulai' => ['nullable', 'date'],
                'mode_pengerjaan' => 'required|in:wayground,biasa',
                'durasi_total_menit' => 'nullable|required_if:mode_pengerjaan,biasa|integer|min:1|max:360',
                'opsi_pratinjau' => 'nullable|in:lengkap,ringkas,sembunyikan',
                'use_token' => 'nullable|boolean',
                'quiz_mode_type' => 'nullable|in:harian,ujian',
                'acak_soal' => 'nullable|boolean',
                'batas_percobaan' => 'nullable|integer|min:0|max:99',
                'tampilkan_hasil_ujian' => 'nullable|boolean',
                'token_kuis' => 'nullable|required_if:use_token,1|string|max:50',
                'foto_quiz' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
                'hapus_foto_quiz' => 'nullable|boolean',
                'soal' => $isDungeon ? 'nullable|array' : 'required|array|min:1',
                'soal.*.pertanyaan' => 'nullable|string',
                'soal.*.teks_pertanyaan' => 'nullable|string',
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
                            "soal.{$sIdx}.tingkat_soal" => 'Soal no. ' . ($sIdx + 1) . ': Soal Benar/Salah hanya boleh dibuat pada tingkat Mudah di kuis Dungeon.',
                        ]);
                    }
                }
            }

            $questions = !empty($validated['soal']) ? $this->normalizeQuestionAnswers($validated['soal'], false, $request, $existingPhotos) : [];
        }

        $this->validateNoDuplicateQuestions(
            $request,
            $validated['soal'] ?? [],
            (string) $validated['kode_jenjang'],
            !empty($validated['kode_mapel']) ? (string) $validated['kode_mapel'] : null,
            (string) $quiz->kode_kuis,
            $existingPhotos
        );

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

        $fotoQuizPath = $quiz->foto_kuis;
        if ($request->boolean('hapus_foto_quiz')) {
            if ($quiz->foto_kuis && Storage::disk('public')->exists($quiz->foto_kuis)) {
                Storage::disk('public')->delete($quiz->foto_kuis);
            }
            $fotoQuizPath = null;
        }

        if ($request->hasFile('foto_quiz') && $request->file('foto_quiz')->isValid()) {
            if ($quiz->foto_kuis && Storage::disk('public')->exists($quiz->foto_kuis)) {
                Storage::disk('public')->delete($quiz->foto_kuis);
            }
            $fotoQuizPath = $request->file('foto_quiz')->store('quiz/cover', 'public');
        }

        DB::transaction(function () use ($quiz, $validated, $questions, $request, $examPayload, $fotoQuizPath, $isDraft) {
            $updateData = [
                'judul_kuis' => $validated['judul_kuis'],
                'deskripsi_kuis' => ($validated['deskripsi_kuis'] ?? null) ?: null,
                'kode_jenjang' => $validated['kode_jenjang'],
                'kode_tipe_kuis' => $examPayload['kode_tipe_kuis'],
                'kode_tingkat_kuis' => $this->resolveTingkatKuisKode($validated['kode_tingkat_kuis'] ?? $quiz->kode_tingkat_kuis),
                'kode_tingkat_kelas' => ($validated['kode_tingkat_kelas'] ?? null) ?: null,
                'kode_mapel' => ($validated['kode_mapel'] ?? null) ?: null,
                'waktu_mulai' => $request->waktu_mulai ?: null,
                'waktu_kadaluarsa' => $validated['waktu_kadaluarsa'] ?? null,
                'mode_pengerjaan' => $validated['mode_pengerjaan'] ?? $quiz->mode_pengerjaan,
                'durasi_total_menit' => ($validated['mode_pengerjaan'] ?? $quiz->mode_pengerjaan) === 'biasa'
                    ? ($validated['durasi_total_menit'] ?? $quiz->durasi_total_menit)
                    : null,
                'opsi_pratinjau' => $examPayload['opsi_pratinjau'],
                'token_kuis' => $examPayload['token_kuis'],
                'acak_soal' => $examPayload['acak_soal'],
                'batas_percobaan' => $examPayload['batas_percobaan'],
                'tampilkan_hasil_ujian' => $examPayload['tampilkan_hasil_ujian'],
                'foto_kuis' => $fotoQuizPath,
                'status_kuis' => $isDraft ? 'Draf' : 'Tersedia',
            ];

            if (auth()->user()?->isAdmin() && $request->has('id_pembuat')) {
                $updateData['id_pembuat'] = $request->filled('id_pembuat') ? (string) $request->input('id_pembuat') : null;
            }

            $quiz->update($updateData);
            $this->replaceQuestions($quiz, $questions, (string) $validated['kode_jenjang'], $request);
        });

        LogAktivitas::catat(
            $request->user() ?? auth()->user(),
            ($isDraft ? 'Memperbarui draf' : 'Memperbarui') . " kuis {$quiz->judul_kuis}."
        );

        if ($quiz->isDungeon()) {
            return redirect()->route('dungeon.index', ['jenjang' => $quiz->kode_jenjang])->with('success', 'Bank soal Dungeon berhasil diperbarui! 🎉');
        }

        return redirect()->route('admin.quiz')->with('success', $isDraft ? 'Draf quiz berhasil diperbarui! 📝' : 'Quiz berhasil dipublikasikan! 🎉');
    }

    public function destroy($id)
    {
        $quiz = Quiz::query()->where('kode_kuis', $id)->firstOrFail();
        $judulQuiz = $quiz->judul_kuis;
        if (auth()->check()) {
            Gate::authorize('delete', $quiz);
        }

        DB::transaction(function () use ($quiz) {
            $oldSoalList = $quiz->soal()->get();
            $questionCodes = $oldSoalList->pluck('kode_soal');

            if ($quiz->foto_kuis && Storage::disk('public')->exists($quiz->foto_kuis)) {
                Storage::disk('public')->delete($quiz->foto_kuis);
            }

            foreach ($oldSoalList as $oldSoal) {
                if ($oldSoal->foto_soal && Storage::disk('public')->exists($oldSoal->foto_soal)) {
                    Storage::disk('public')->delete($oldSoal->foto_soal);
                }
            }

            PilihanSoal::whereIn('kode_soal', $questionCodes)->delete();
            $quiz->soal()->delete();
            $quiz->delete();
        });

        LogAktivitas::catat(auth()->user(), "Menghapus kuis {$judulQuiz}.");

        return redirect()->route('admin.quiz')->with('success', 'Quiz dan seluruh soalnya berhasil dihapus.');
    }

    private function replaceQuestions(Quiz $quiz, array $questions, string $kodeJenjang, ?Request $request = null): void
    {
        $oldSoalList = $quiz->soal()->orderBy('urutan_soal')->orderBy('kode_soal')->get();
        $oldPhotosByIndex = $oldSoalList->mapWithKeys(fn($item, $idx) => [$idx => $item->foto_soal]);

        $questionCodes = $oldSoalList->pluck('kode_soal');
        PilihanSoal::whereIn('kode_soal', $questionCodes)->delete();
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

            $tingkat = $questionData['tingkat_soal'] ?? 'sedang';
            if ($quiz->isDungeon() && $questionData['kode_jenis_soal'] === MasterReferensi::SOAL_BS) {
                $tingkat = 'mudah';
            }

            $soal = Soal::create([
                'kode_kuis' => $quiz->kode_kuis,
                'kode_mapel' => $quiz->kode_mapel,
                'kode_soal_induk' => $questionData['kode_soal_induk'] ?? null,
                'kode_jenjang' => $kodeJenjang,
                'kode_jenis_soal' => $questionData['kode_jenis_soal'],
                'kategori_bank' => $quiz->isDungeon() ? 'dungeon' : ($quiz->isModeUjian() ? 'ujian' : 'umum'),
                'tingkat_soal' => $tingkat,
                'teks_pertanyaan' => $questionData['teks_pertanyaan'],
                'jawaban_benar' => $questionData['jawaban_benar'],
                'poin_soal' => $questionData['poin_soal'],
                'durasi_detik' => $questionData['durasi_detik'] ?? 20,
                'urutan_soal' => $index + 1,
                'foto_soal' => $fotoPath,
                'id_penulis' => auth()->id(),
                'status_aktif' => true,
            ]);

            foreach ($questionData['pilihan'] as $choice) {
                $pilihanInsert = [
                    'kode_soal' => $soal->kode_soal,
                    'label_pilihan' => $choice['label_pilihan'],
                    'teks_pilihan' => $choice['teks_pilihan'],
                    'status_benar' => $choice['status_benar'],
                ];
                if (Schema::hasColumn('pilihan_soal', 'tetap_di_bawah')) {
                    $pilihanInsert['tetap_di_bawah'] = !empty($choice['tetap_di_bawah']);
                }
                PilihanSoal::create($pilihanInsert);
            }
        }
    }

    private function normalizeQuestionAnswers(array $questions, bool $isDraft = false, ?Request $request = null, array $existingPhotos = []): array
    {
        $normalized = [];
        $errors = [];

        foreach ($questions as $index => $question) {
            $nomorSoal = $index + 1;
            $pertanyaanRaw = trim((string) ($question['teks_pertanyaan'] ?? $question['pertanyaan'] ?? ''));

            $hasPhoto = false;
            if ($request) {
                $hasPhoto = $request->hasFile("soal_foto.$index")
                    || $request->hasFile("soal.$index.foto_soal")
                    || !empty($existingPhotos[$index])
                    || !empty($question['foto_soal']);
            }

            if ($pertanyaanRaw !== '') {
                // Teks terisi
            } elseif ($hasPhoto) {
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
                $answer = trim((string) ($question['jawaban_singkat'] ?? ''));
                if ($answer === '' && !$isDraft) {
                    $errors["soal.$index.jawaban_singkat"] = "Soal #{$nomorSoal}: Kunci jawaban isian singkat wajib diisi.";
                }
                $kodeJenisSoal = MasterReferensi::SOAL_ESAI;
            } elseif ($type === 'true_false') {
                $submittedChoices = array_values($question['pilihan'] ?? []);
                $correctIndexes = [];
                foreach ([0, 1] as $choiceIndex) {
                    $flag = $submittedChoices[$choiceIndex]['status_benar']
                        ?? $submittedChoices[$choiceIndex]['is_correct']
                        ?? null;
                    if (in_array($flag, [1, '1', true], true)) {
                        $correctIndexes[] = $choiceIndex;
                    }
                }

                if (count($correctIndexes) !== 1 && !$isDraft) {
                    $errors["soal.$index.pilihan"] = "Soal #{$nomorSoal}: Pilih tepat satu jawaban benar untuk soal Benar/Salah.";
                }

                $choices = [
                    ['label_pilihan' => 'A', 'teks_pilihan' => 'Benar', 'status_benar' => in_array(0, $correctIndexes, true)],
                    ['label_pilihan' => 'B', 'teks_pilihan' => 'Salah', 'status_benar' => in_array(1, $correctIndexes, true)],
                ];
                $answer = in_array(1, $correctIndexes, true) ? 'B' : 'A';
                $kodeJenisSoal = MasterReferensi::SOAL_BS;
            } else {
                $submittedChoices = array_values($question['pilihan'] ?? []);
                $seenLabels = [];
                $seenTexts = [];
                foreach ($submittedChoices as $choice) {
                    $label = strtoupper(trim((string) ($choice['label_pilihan'] ?? $choice['label'] ?? '')));
                    $text = trim((string) ($choice['teks_pilihan'] ?? ''));
                    $flag = $choice['status_benar'] ?? $choice['is_correct'] ?? null;
                    $isCorrect = in_array($flag, [1, '1', true], true);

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
                        'label_pilihan' => $label ?: 'A',
                        'teks_pilihan' => $text,
                        'status_benar' => $isCorrect,
                        'tetap_di_bawah' => !empty($choice['tetap_di_bawah']),
                    ];
                    if ($isCorrect && !$correctChoice) {
                        $correctChoice = $choices[array_key_last($choices)];
                    }
                }

                if (!$isDraft) {
                    $correctCount = count(array_filter($choices, fn(array $choice): bool => $choice['status_benar']));
                    if (count($choices) < 2) {
                        $errors["soal.$index.pilihan"] = "Soal #{$nomorSoal}: Soal pilihan ganda wajib memiliki minimal dua pilihan terisi.";
                    }
                    if ($correctCount !== 1) {
                        $errors["soal.$index.pilihan"] = "Soal #{$nomorSoal}: Pilih tepat satu jawaban benar dari pilihan yang terisi.";
                    }
                } else {
                    if (empty($choices)) {
                        $choices = [
                            ['label_pilihan' => 'A', 'teks_pilihan' => '', 'status_benar' => true],
                            ['label_pilihan' => 'B', 'teks_pilihan' => '', 'status_benar' => false],
                            ['label_pilihan' => 'C', 'teks_pilihan' => '', 'status_benar' => false],
                            ['label_pilihan' => 'D', 'teks_pilihan' => '', 'status_benar' => false],
                        ];
                        $correctChoice = $choices[0];
                    }
                }

                $answer = $correctChoice['label_pilihan'] ?? ($choices[0]['label_pilihan'] ?? 'A');
                $kodeJenisSoal = MasterReferensi::SOAL_PG;
            }

            $parentCode = $question['kode_soal_induk'] ?? $question['parent_soal_id'] ?? null;

            $normalized[] = [
                'teks_pertanyaan' => ($pertanyaanRaw !== '' && $pertanyaanRaw !== null) ? $pertanyaanRaw : ($isDraft && !$hasPhoto ? '(Draf Soal #' . ($index + 1) . ')' : ''),
                'kode_jenis_soal' => $kodeJenisSoal,
                'tingkat_soal' => $question['tingkat_soal'] ?? 'sedang',
                'jawaban_benar' => $answer ?: 'A',
                'poin_soal' => (int) ($question['poin_soal'] ?? $question['poin'] ?? 10),
                'durasi_detik' => (int) ($question['durasi_detik'] ?? 20),
                'pilihan' => $choices,
                'kode_soal_induk' => $parentCode ? (string) $parentCode : null,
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
                    'teks_pertanyaan' => '',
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
            $points = $question['poin_soal'] ?? $question['poin'] ?? 10;
            $choices = collect(['A', 'B', 'C', 'D'])->map(function (string $label, int $index) use ($submittedChoices, $type) {
                $choice = is_array($submittedChoices[$index] ?? null) ? $submittedChoices[$index] : [];
                $text = $choice['teks_pilihan'] ?? '';
                $flag = $choice['status_benar'] ?? $choice['is_correct'] ?? null;
                $correct = in_array($flag, [1, '1', true], true) ? 1 : 0;

                if ($type === 'true_false') {
                    $text = $index === 0 ? 'Benar' : ($index === 1 ? 'Salah' : '');
                    if ($index > 1) {
                        $correct = 0;
                    }
                } elseif ($type === 'isian_singkat') {
                    $text = '';
                    $correct = 0;
                }

                return [
                    'label' => $label,
                    'label_pilihan' => $label,
                    'teks' => is_scalar($text) ? (string) $text : '',
                    'is_correct' => $correct,
                    'tetap_di_bawah' => !empty($choice['tetap_di_bawah']),
                ];
            })->all();

            $qText = $question['teks_pertanyaan'] ?? $question['pertanyaan'] ?? '';

            return [
                'jenis_soal' => $type,
                'tingkat_soal' => $question['tingkat_soal'] ?? null,
                'pertanyaan' => is_scalar($qText) ? (string) $qText : '',
                'teks_pertanyaan' => is_scalar($qText) ? (string) $qText : '',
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
            'label_pilihan' => $label,
            'teks' => '',
            'is_correct' => 0,
        ])->all();
    }

    private function quizValidationMessages(): array
    {
        return [
            'judul_kuis.required' => 'Judul quiz wajib diisi.',
            'judul_kuis.max' => 'Judul quiz maksimal 255 karakter.',
            'judul_kuis.unique' => 'Judul quiz sudah digunakan, gunakan judul lain.',
            'judul_kuis.regex' => 'Judul quiz hanya boleh berisi huruf, angka, dan spasi.',
            'kode_jenjang.required' => 'Jenjang quiz wajib dipilih.',
            'kode_jenjang.exists' => 'Jenjang quiz tidak valid.',
            'waktu_kadaluarsa.date' => 'Format waktu kadaluarsa tidak valid.',
            'waktu_kadaluarsa.after_or_equal' => 'Waktu kadaluarsa tidak boleh lebih awal dari sekarang.',
            'mode_pengerjaan.required' => 'Mode pengerjaan wajib dipilih.',
            'mode_pengerjaan.in' => 'Mode pengerjaan tidak valid.',
            'durasi_total_menit.required_if' => 'Durasi seluruh quiz wajib diisi untuk mode kuis biasa.',
            'durasi_total_menit.integer' => 'Durasi quiz harus berupa angka bulat.',
            'durasi_total_menit.min' => 'Durasi quiz minimal 1 menit.',
            'durasi_total_menit.max' => 'Durasi quiz maksimal 360 menit.',
            'deskripsi_kuis.max' => 'Deskripsi quiz maksimal 3000 karakter.',
            'token_kuis.required_if' => 'Token quiz wajib diisi jika opsi token diaktifkan.',
            'token_kuis.max' => 'Token quiz maksimal 50 karakter.',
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
        if (empty($base64Data)) {
            return null;
        }
        if (preg_match('/^data:image\/(\w+);base64,/', $base64Data, $type)) {
            $data = substr($base64Data, strpos($base64Data, ',') + 1);
            $type = strtolower($type[1]);
            if (!in_array($type, ['jpg', 'jpeg', 'gif', 'png', 'webp'])) {
                $type = 'png';
            }
            $decoded = base64_decode($data);
            if ($decoded === false) {
                return null;
            }
            $filename = $folder . '/' . Str::random(40) . '.' . $type;
            Storage::disk('public')->put($filename, $decoded);
            return $filename;
        }
        return null;
    }

    public function apiIndex(Request $request)
    {
        $supportsPembuat = Schema::hasColumn('kuis', 'id_pembuat') && Schema::hasTable('pengguna');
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

        if ($supportsPembuat && $user && $user->isGuru()) {
            $query->where('id_pembuat', $user->id_pengguna);
        }

        if ($request->filled('jenjang') && $request->jenjang !== 'all' && $request->jenjang !== '0') {
            $kodeJenjang = $this->resolveJenjangKode($request->jenjang);
            if ($kodeJenjang) {
                $query->where('kode_jenjang', $kodeJenjang);
            }
        }

        if ($request->filled('tingkat_kelas') && $request->tingkat_kelas !== 'all' && $request->tingkat_kelas !== '0') {
            $query->where('kode_tingkat_kelas', $request->tingkat_kelas);
        }

        if ($user && $user->isSiswa()) {
            $query->published()->where(function ($scope) use ($user) {
                if ($user->kode_jenjang) {
                    $scope->whereNull('kode_jenjang')->orWhere('kode_jenjang', $user->kode_jenjang);
                } else {
                    $scope->whereNull('kode_jenjang');
                }
            });
            $query->where(function ($sub) use ($user) {
                $sub->whereNull('kode_tingkat_kelas')
                    ->when($user->kode_tingkat_kelas, fn($grade) => $grade->orWhere('kode_tingkat_kelas', $user->kode_tingkat_kelas));
            });
        }

        if (Schema::hasColumn('kuis', 'kode_mapel') && $request->filled('mapel') && $request->mapel !== 'all') {
            $query->where('kode_mapel', $request->mapel);
        }

        if ($request->filled('tingkat')) {
            $query->where('kode_tingkat_kuis', $this->resolveTingkatKuisKode($request->tingkat));
        }

        if ($request->filled('status')) {
            $status = strtolower((string) $request->status);
            if ($status === 'draft' || $status === 'draf') {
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
                $q->where('judul_kuis', 'like', "%{$search}%")
                    ->orWhere('deskripsi_kuis', 'like', "%{$search}%")
                    ->orWhere('kode_kuis', 'like', "%{$search}%");
            });
        }

        $sort = $request->input('sort', 'terbaru');
        $query->orderBy('created_at', $sort === 'terlama' ? 'asc' : 'desc')
            ->orderBy('kode_kuis', $sort === 'terlama' ? 'asc' : 'desc');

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
        if (Schema::hasColumn('kuis', 'id_pembuat') && Schema::hasTable('pengguna')) {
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
        $this->mergeQuizInputAliases($request);
        $isDraft = $request->input('action_type') === 'draft';

        $rules = [
            'judul_kuis' => 'required|string|max:255',
            'deskripsi_kuis' => 'nullable|string|max:3000',
            'kode_jenjang' => ['required', 'string', Rule::exists('master_referensi', 'kode_referensi')->where('grup_referensi', 'jenjang')],
            'kode_tingkat_kelas' => ['required', 'string', Rule::exists('tingkat_kelas', 'kode_tingkat_kelas')->where('kode_jenjang', $request->input('kode_jenjang'))],
            'kode_mapel' => 'nullable|string|exists:mapel,kode_mapel',
            'kode_tipe_kuis' => 'nullable|string',
            'kode_tingkat_kuis' => 'nullable|string',
            'waktu_kadaluarsa' => 'nullable|date',
            'mode_pengerjaan' => 'nullable|in:wayground,biasa',
            'durasi_total_menit' => 'nullable|integer|min:1|max:360',
            'opsi_pratinjau' => 'nullable|in:lengkap,ringkas,sembunyikan',
            'use_token' => 'nullable|boolean',
            'token_kuis' => 'nullable|string|max:50',
            'foto_quiz' => 'nullable|string',
            'soal' => $isDraft ? 'nullable|array' : 'required|array|min:1',
            'soal.*.pertanyaan' => 'nullable|string',
            'soal.*.teks_pertanyaan' => 'nullable|string',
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

        $this->validateNoDuplicateQuestions(
            $request,
            $request->input('soal', []),
            (string) $validated['kode_jenjang'],
            !empty($validated['kode_mapel']) ? (string) $validated['kode_mapel'] : null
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
                'judul_kuis' => $validated['judul_kuis'],
                'deskripsi_kuis' => $validated['deskripsi_kuis'] ?? null,
                'kode_jenjang' => $validated['kode_jenjang'],
                'kode_tipe_kuis' => $examPayload['kode_tipe_kuis'],
                'kode_tingkat_kuis' => $this->resolveTingkatKuisKode($validated['kode_tingkat_kuis'] ?? MasterReferensi::TINGKAT_MUDAH),
                'kode_tingkat_kelas' => $validated['kode_tingkat_kelas'] ?? null,
                'kode_mapel' => $validated['kode_mapel'] ?? null,
                'waktu_mulai' => $request->waktu_mulai ?: null,
                'waktu_kadaluarsa' => $validated['waktu_kadaluarsa'] ?? null,
                'mode_pengerjaan' => $validated['mode_pengerjaan'] ?? 'wayground',
                'durasi_total_menit' => ($validated['mode_pengerjaan'] ?? 'wayground') === 'biasa' ? ($validated['durasi_total_menit'] ?? 30) : null,
                'opsi_pratinjau' => $examPayload['opsi_pratinjau'],
                'token_kuis' => $examPayload['token_kuis'],
                'acak_soal' => $examPayload['acak_soal'],
                'batas_percobaan' => $examPayload['batas_percobaan'],
                'tampilkan_hasil_ujian' => $examPayload['tampilkan_hasil_ujian'],
                'foto_kuis' => $fotoQuizPath,
                'status_kuis' => $isDraft ? 'Draf' : 'Tersedia',
            ];

            $pembuatId = $this->resolvePembuatIdForStore($request);
            if ($pembuatId !== null) {
                $quizData['id_pembuat'] = $pembuatId;
            }

            $quiz = Quiz::create($quizData);

            $soalInput = $request->input('soal', []);
            if (is_array($soalInput)) {
                foreach ($soalInput as $index => $soalData) {
                    $typeStr = $soalData['jenis_soal'] ?? 'kuis';
                    $kodeJenisSoal = $this->resolveJenisSoalKode($soalData['kode_jenis_soal'] ?? $typeStr);
                    $fotoPath = null;
                    if ($request->hasFile("soal_foto.$index")) {
                        $foto = $request->file("soal_foto.$index");
                        if ($foto && $foto->isValid()) {
                            $fotoPath = $foto->store('soal/foto', 'public');
                        }
                    } elseif ($request->hasFile("soal.$index.foto_soal")) {
                        $foto = $request->file("soal.$index.foto_soal");
                        if ($foto && $foto->isValid()) {
                            $fotoPath = $foto->store('soal/foto', 'public');
                        }
                    } elseif (!empty($soalData['foto_soal'])) {
                        $rawFoto = $soalData['foto_soal'];
                        if (str_starts_with($rawFoto, 'data:image/')) {
                            $fotoPath = $this->saveBase64Image($rawFoto, 'soal/foto');
                        } elseif (!str_starts_with($rawFoto, 'http')) {
                            $fotoPath = $rawFoto;
                        }
                    }

                    $pertanyaan = trim((string) ($soalData['teks_pertanyaan'] ?? $soalData['pertanyaan'] ?? ''));
                    if ($pertanyaan === '') {
                        $pertanyaan = $fotoPath ? '' : ($isDraft ? '(Draf Soal ' . ($index + 1) . ')' : '');
                    }
                    if (!$isDraft && $pertanyaan === '' && empty($fotoPath)) {
                        throw ValidationException::withMessages([
                            'soal' => 'Soal no. ' . ($index + 1) . ' harus memiliki teks pertanyaan atau foto soal (tidak boleh kosong keduanya).',
                        ]);
                    }

                    $poin = (int) ($soalData['poin_soal'] ?? $soalData['poin'] ?? 10);
                    $durasiDetik = (int) ($soalData['durasi_detik'] ?? 20);

                    $jawabanBenar = 'A';
                    if ($kodeJenisSoal === MasterReferensi::SOAL_ESAI) {
                        $jawabanBenar = trim((string) ($soalData['jawaban_singkat'] ?? ''));
                    }

                    $pilihanList = $soalData['pilihan'] ?? [];
                    if (!empty($pilihanList) && is_array($pilihanList)) {
                        foreach ($pilihanList as $p) {
                            if (!empty($p['status_benar']) || !empty($p['is_correct'])) {
                                $jawabanBenar = $p['label_pilihan'] ?? $p['label'] ?? 'A';
                                break;
                            }
                        }
                    }

                    $soal = Soal::create([
                        'kode_kuis' => $quiz->kode_kuis,
                        'kode_mapel' => $quiz->kode_mapel,
                        'kode_jenjang' => $quiz->kode_jenjang,
                        'kode_jenis_soal' => $kodeJenisSoal,
                        'kategori_bank' => $quiz->isModeUjian() ? 'ujian' : 'umum',
                        'tingkat_soal' => $soalData['tingkat_soal'] ?? 'sedang',
                        'teks_pertanyaan' => $pertanyaan,
                        'jawaban_benar' => $jawabanBenar,
                        'poin_soal' => $poin,
                        'durasi_detik' => $durasiDetik,
                        'urutan_soal' => $index + 1,
                        'foto_soal' => $fotoPath,
                        'id_penulis' => auth()->id(),
                        'status_aktif' => true,
                    ]);

                    if ($kodeJenisSoal === MasterReferensi::SOAL_PG || $kodeJenisSoal === MasterReferensi::SOAL_BS) {
                        $defaultChoices = $kodeJenisSoal === MasterReferensi::SOAL_BS
                            ? [
                                ['label_pilihan' => 'A', 'teks_pilihan' => 'Benar', 'status_benar' => $jawabanBenar === 'A'],
                                ['label_pilihan' => 'B', 'teks_pilihan' => 'Salah', 'status_benar' => $jawabanBenar === 'B'],
                            ]
                            : [
                                ['label_pilihan' => 'A', 'teks_pilihan' => '', 'status_benar' => $jawabanBenar === 'A'],
                                ['label_pilihan' => 'B', 'teks_pilihan' => '', 'status_benar' => $jawabanBenar === 'B'],
                                ['label_pilihan' => 'C', 'teks_pilihan' => '', 'status_benar' => $jawabanBenar === 'C'],
                                ['label_pilihan' => 'D', 'teks_pilihan' => '', 'status_benar' => $jawabanBenar === 'D'],
                            ];

                        $choicesToSave = !empty($pilihanList) ? $pilihanList : $defaultChoices;

                        foreach ($choicesToSave as $choice) {
                            PilihanSoal::create([
                                'kode_soal' => $soal->kode_soal,
                                'label_pilihan' => $choice['label_pilihan'] ?? $choice['label'] ?? 'A',
                                'teks_pilihan' => $choice['teks_pilihan'] ?? '',
                                'status_benar' => !empty($choice['status_benar']) || !empty($choice['is_correct']),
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

        $this->mergeQuizInputAliases($request);
        $isDraft = $request->input('action_type') === 'draft' || ($request->has('action_type') ? false : $quiz->isDraft());

        $rules = [
            'judul_kuis' => 'sometimes|required|string|max:255',
            'deskripsi_kuis' => 'nullable|string|max:3000',
            'kode_jenjang' => ['sometimes', 'required', 'string', Rule::exists('master_referensi', 'kode_referensi')->where('grup_referensi', 'jenjang')],
            'kode_tingkat_kelas' => ['sometimes', 'required', 'string', Rule::exists('tingkat_kelas', 'kode_tingkat_kelas')->where('kode_jenjang', $request->input('kode_jenjang', $quiz->kode_jenjang))],
            'kode_mapel' => 'nullable|string|exists:mapel,kode_mapel',
            'kode_tipe_kuis' => 'nullable|string',
            'kode_tingkat_kuis' => 'nullable|string',
            'waktu_kadaluarsa' => 'nullable|date',
            'mode_pengerjaan' => 'nullable|in:wayground,biasa',
            'durasi_total_menit' => 'nullable|integer|min:1|max:360',
            'opsi_pratinjau' => 'nullable|in:lengkap,ringkas,sembunyikan',
            'use_token' => 'nullable|boolean',
            'token_kuis' => 'nullable|string|max:50',
            'foto_quiz' => 'nullable|string',
            'hapus_foto_quiz' => 'nullable|boolean',
            'soal' => 'nullable|array',
            'soal.*.pertanyaan' => 'nullable|string',
            'soal.*.teks_pertanyaan' => 'nullable|string',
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

        if ($request->has('soal') && is_array($request->input('soal'))) {
            $oldSoalList = $quiz->soal()->orderBy('urutan_soal')->orderBy('kode_soal')->get();
            $existingPhotos = $oldSoalList->mapWithKeys(fn($item, $idx) => [$idx => $item->foto_soal])->all();
            $this->validateNoDuplicateQuestions(
                $request,
                $request->input('soal', []),
                (string) ($validated['kode_jenjang'] ?? $quiz->kode_jenjang),
                isset($validated['kode_mapel']) ? ($validated['kode_mapel'] ? (string) $validated['kode_mapel'] : null) : $quiz->kode_mapel,
                (string) $quiz->kode_kuis,
                $existingPhotos
            );
        }

        DB::transaction(function () use ($quiz, $request, $validated, $isDraft) {
            $updateData = [];
            if ($request->has('judul_kuis')) {
                $updateData['judul_kuis'] = $validated['judul_kuis'];
            }
            if ($request->has('deskripsi_kuis')) {
                $updateData['deskripsi_kuis'] = $validated['deskripsi_kuis'];
            }
            if ($request->has('kode_jenjang')) {
                $updateData['kode_jenjang'] = $validated['kode_jenjang'];
            }
            if ($request->has('kode_tingkat_kelas')) {
                $updateData['kode_tingkat_kelas'] = $validated['kode_tingkat_kelas'] ?? null;
            }
            if ($request->has('kode_mapel')) {
                $updateData['kode_mapel'] = $validated['kode_mapel'] ?? null;
            }
            if ($request->has('kode_tipe_kuis')) {
                $updateData['kode_tipe_kuis'] = $this->resolveTipeKuisKode($validated['kode_tipe_kuis']);
            }
            if ($request->has('kode_tingkat_kuis')) {
                $updateData['kode_tingkat_kuis'] = $this->resolveTingkatKuisKode($validated['kode_tingkat_kuis']);
            }
            if ($request->has('waktu_kadaluarsa')) {
                $updateData['waktu_kadaluarsa'] = $validated['waktu_kadaluarsa'];
            }
            if ($request->has('mode_pengerjaan')) {
                $updateData['mode_pengerjaan'] = $validated['mode_pengerjaan'];
            }
            if ($request->has('durasi_total_menit')) {
                $updateData['durasi_total_menit'] = $validated['durasi_total_menit'];
            }
            if ($request->has('opsi_pratinjau')) {
                $updateData['opsi_pratinjau'] = $validated['opsi_pratinjau'];
            }
            if ($request->has('action_type')) {
                $updateData['status_kuis'] = $isDraft ? 'Draf' : 'Tersedia';
            }
            if ($request->has('use_token') || $request->has('quiz_mode_type')) {
                $examPayload = $this->resolveExamModePayload($request, $quiz, $quiz->isDungeon());
                $updateData['token_kuis'] = $examPayload['token_kuis'];
                $updateData['kode_tipe_kuis'] = $examPayload['kode_tipe_kuis'];
                $updateData['opsi_pratinjau'] = $examPayload['opsi_pratinjau'];
                $updateData['acak_soal'] = $examPayload['acak_soal'];
                $updateData['batas_percobaan'] = $examPayload['batas_percobaan'];
                $updateData['tampilkan_hasil_ujian'] = $examPayload['tampilkan_hasil_ujian'];
            }
            if ($request->has('waktu_mulai')) {
                $updateData['waktu_mulai'] = $request->waktu_mulai ?: null;
            }

            if ($request->boolean('hapus_foto_quiz')) {
                if ($quiz->foto_kuis && Storage::disk('public')->exists($quiz->foto_kuis)) {
                    Storage::disk('public')->delete($quiz->foto_kuis);
                }
                $updateData['foto_kuis'] = null;
            } elseif ($request->hasFile('foto_quiz') && $request->file('foto_quiz')->isValid()) {
                if ($quiz->foto_kuis && Storage::disk('public')->exists($quiz->foto_kuis)) {
                    Storage::disk('public')->delete($quiz->foto_kuis);
                }
                $updateData['foto_kuis'] = $request->file('foto_quiz')->store('quiz/cover', 'public');
            } elseif ($request->filled('foto_quiz')) {
                $rawCover = $request->input('foto_quiz');
                if (str_starts_with($rawCover, 'data:image/')) {
                    if ($quiz->foto_kuis && Storage::disk('public')->exists($quiz->foto_kuis)) {
                        Storage::disk('public')->delete($quiz->foto_kuis);
                    }
                    $updateData['foto_kuis'] = $this->saveBase64Image($rawCover, 'quiz/cover');
                } elseif (!str_starts_with($rawCover, 'http')) {
                    $updateData['foto_kuis'] = $rawCover;
                }
            }

            $quiz->update($updateData);

            if ($request->has('soal') && is_array($request->input('soal'))) {
                $oldSoalList = $quiz->soal()->orderBy('urutan_soal')->orderBy('kode_soal')->get();
                $oldPhotosByIndex = $oldSoalList->mapWithKeys(fn($item, $idx) => [$idx => $item->foto_soal]);

                $existingSoalCodes = $oldSoalList->pluck('kode_soal');
                PilihanSoal::whereIn('kode_soal', $existingSoalCodes)->delete();
                $quiz->soal()->delete();

                foreach ($request->input('soal') as $index => $soalData) {
                    $typeStr = $soalData['jenis_soal'] ?? 'kuis';
                    $kodeJenisSoal = $this->resolveJenisSoalKode($soalData['kode_jenis_soal'] ?? $typeStr);
                    $poin = (int) ($soalData['poin_soal'] ?? $soalData['poin'] ?? 10);
                    $durasiDetik = (int) ($soalData['durasi_detik'] ?? 20);

                    $jawabanBenar = 'A';
                    if ($kodeJenisSoal === MasterReferensi::SOAL_ESAI) {
                        $jawabanBenar = trim((string) ($soalData['jawaban_singkat'] ?? ''));
                    }

                    $pilihanList = $soalData['pilihan'] ?? [];
                    if (!empty($pilihanList) && is_array($pilihanList)) {
                        foreach ($pilihanList as $p) {
                            if (!empty($p['status_benar']) || !empty($p['is_correct'])) {
                                $jawabanBenar = $p['label_pilihan'] ?? $p['label'] ?? 'A';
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

                    $pertanyaan = trim((string) ($soalData['teks_pertanyaan'] ?? $soalData['pertanyaan'] ?? ''));
                    if ($pertanyaan === '') {
                        $pertanyaan = $fotoPath ? '' : ($isDraft ? '(Draf Soal ' . ($index + 1) . ')' : '');
                    }
                    if (!$isDraft && $pertanyaan === '' && empty($fotoPath)) {
                        throw ValidationException::withMessages([
                            'soal' => 'Soal no. ' . ($index + 1) . ' harus memiliki teks pertanyaan atau foto soal (tidak boleh kosong keduanya).',
                        ]);
                    }

                    $soal = Soal::create([
                        'kode_kuis' => $quiz->kode_kuis,
                        'kode_mapel' => $quiz->kode_mapel,
                        'kode_jenjang' => $quiz->kode_jenjang,
                        'kode_jenis_soal' => $kodeJenisSoal,
                        'kategori_bank' => $quiz->isModeUjian() ? 'ujian' : 'umum',
                        'tingkat_soal' => $soalData['tingkat_soal'] ?? 'sedang',
                        'teks_pertanyaan' => $pertanyaan,
                        'jawaban_benar' => $jawabanBenar,
                        'poin_soal' => $poin,
                        'durasi_detik' => $durasiDetik,
                        'urutan_soal' => $index + 1,
                        'foto_soal' => $fotoPath,
                        'id_penulis' => auth()->id(),
                        'status_aktif' => true,
                    ]);

                    if ($kodeJenisSoal === MasterReferensi::SOAL_PG || $kodeJenisSoal === MasterReferensi::SOAL_BS) {
                        $defaultChoices = $kodeJenisSoal === MasterReferensi::SOAL_BS
                            ? [
                                ['label_pilihan' => 'A', 'teks_pilihan' => 'Benar', 'status_benar' => $jawabanBenar === 'A'],
                                ['label_pilihan' => 'B', 'teks_pilihan' => 'Salah', 'status_benar' => $jawabanBenar === 'B'],
                            ]
                            : [
                                ['label_pilihan' => 'A', 'teks_pilihan' => '', 'status_benar' => $jawabanBenar === 'A'],
                                ['label_pilihan' => 'B', 'teks_pilihan' => '', 'status_benar' => $jawabanBenar === 'B'],
                                ['label_pilihan' => 'C', 'teks_pilihan' => '', 'status_benar' => $jawabanBenar === 'C'],
                                ['label_pilihan' => 'D', 'teks_pilihan' => '', 'status_benar' => $jawabanBenar === 'D'],
                            ];

                        $choicesToSave = !empty($pilihanList) ? $pilihanList : $defaultChoices;

                        foreach ($choicesToSave as $choice) {
                            PilihanSoal::create([
                                'kode_soal' => $soal->kode_soal,
                                'label_pilihan' => $choice['label_pilihan'] ?? $choice['label'] ?? 'A',
                                'teks_pilihan' => $choice['teks_pilihan'] ?? '',
                                'status_benar' => !empty($choice['status_benar']) || !empty($choice['is_correct']),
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
            $soalCodes = $quiz->soal()->pluck('kode_soal');
            PilihanSoal::whereIn('kode_soal', $soalCodes)->delete();

            $soals = $quiz->soal()->get();
            foreach ($soals as $soal) {
                if ($soal->foto_soal && Storage::disk('public')->exists($soal->foto_soal)) {
                    Storage::disk('public')->delete($soal->foto_soal);
                }
            }
            $quiz->soal()->delete();

            if ($quiz->foto_kuis && Storage::disk('public')->exists($quiz->foto_kuis)) {
                Storage::disk('public')->delete($quiz->foto_kuis);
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
            ->whereNull('kode_modul')
            ->where(function ($q) {
                $q->whereNull('kode_kuis')
                    ->orWhereHas('quiz', fn($k) => $k->bukanDungeon());
            });

        if ($request->filled('jenjang')) {
            $kodeJenjang = $this->resolveJenjangKode($request->jenjang);
            if ($kodeJenjang) {
                $query->where('kode_jenjang', $kodeJenjang);
            }
        }

        if ($request->filled('search')) {
            $query->where('teks_pertanyaan', 'like', "%{$request->search}%");
        }

        $questions = $query->orderByDesc('created_at')
            ->orderByDesc('kode_soal')
            ->paginate($request->input('per_page', 50));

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

        $rateKey = "quiz-token-{$quiz->kode_kuis}-" . ($user?->id_pengguna ?? $request->ip());
        if (RateLimiter::tooManyAttempts($rateKey, 5)) {
            $seconds = RateLimiter::availableIn($rateKey);
            return response()->json([
                'status' => 'error',
                'message' => "Terlalu banyak percobaan token salah. Coba lagi dalam {$seconds} detik.",
                'data' => ['valid' => false],
            ], 429);
        }

        $tokenInput = trim((string) ($request->input('token_kuis') ?? $request->input('token', '')));
        if ($tokenInput === '' || strcasecmp($tokenInput, (string) $quiz->token_kuis) !== 0) {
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
                if (is_array($val) && (isset($val['kode_soal']) || isset($val['id_soal']))) {
                    $kodeSoalKey = (string) ($val['kode_soal'] ?? $val['id_soal']);
                    $normalizedAnswers[$kodeSoalKey] = $val['jawaban'] ?? null;
                } else {
                    $normalizedAnswers[(string) $key] = $val;
                }
            }
        }

        $totalPoinQuiz = (int) $quiz->soal->sum('poin_soal');
        $poinDidapat = 0;
        $totalBenar = 0;
        $totalSalah = 0;
        $detailEvaluasi = [];

        foreach ($quiz->soal as $soal) {
            $jawaban = $normalizedAnswers[(string) $soal->kode_soal] ?? null;
            $isBenar = false;

            if ($soal->kode_jenis_soal === MasterReferensi::SOAL_ESAI) {
                $isBenar = !empty($jawaban) && strcasecmp(trim((string) $jawaban), trim((string) $soal->jawaban_benar)) === 0;
            } else {
                $pilihanBenar = $soal->pilihanSoal->firstWhere('status_benar', true);
                if ($pilihanBenar) {
                    $isBenar = !empty($jawaban) && (
                        strcasecmp(trim((string) $jawaban), trim((string) $pilihanBenar->label_pilihan)) === 0
                        || (string) $jawaban === (string) $pilihanBenar->id_pilihan
                        || strcasecmp(trim((string) $jawaban), trim((string) $pilihanBenar->teks_pilihan)) === 0
                    );
                } else {
                    $isBenar = !empty($jawaban) && strcasecmp(trim((string) $jawaban), trim((string) $soal->jawaban_benar)) === 0;
                }
            }

            if ($isBenar) {
                $poinDidapat += (int) ($soal->poin_soal ?? 10);
                $totalBenar++;
            } else {
                $totalSalah++;
            }

            $detailEvaluasi[] = [
                'kode_soal' => $soal->kode_soal,
                'jawaban_siswa' => $jawaban,
                'jawaban_benar' => $soal->jawaban_benar,
                'is_correct' => $isBenar,
                'status_benar' => $isBenar,
                'poin' => $isBenar ? (int) ($soal->poin_soal ?? 10) : 0,
            ];
        }

        $persentase = $totalPoinQuiz > 0 ? round(($poinDidapat / $totalPoinQuiz) * 100, 1) : 0;
        $isLulus = $persentase >= 60;

        $sudahLulusSebelumnya = HasilQuizModul::where('id_pengguna', $user->id_pengguna)
            ->where('kode_kuis', $quiz->kode_kuis)
            ->where('status_lulus', true)
            ->exists();

        $poinDiberikan = ($isLulus && !$sudahLulusSebelumnya) ? $poinDidapat : 0;

        $hasil = HasilQuizModul::create([
            'id_pengguna' => $user->id_pengguna,
            'kode_kuis' => $quiz->kode_kuis,
            'total_poin' => $totalPoinQuiz,
            'poin_didapat' => $poinDidapat,
            'poin_profil_diberikan' => $poinDiberikan,
            'status_lulus' => $isLulus,
            'waktu_pengerjaan' => now(),
        ]);

        $showEval = $quiz->tampilkanEvaluasiUntuk($user) && (($quiz->opsi_pratinjau ?? 'lengkap') === 'lengkap' || $quiz->isModeUjian());
        if ($quiz->isModeUjian() && !$quiz->tampilkanEvaluasiUntuk($user)) {
            $showEval = false;
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Hasil kuis berhasil disimpan.',
            'data' => [
                'id_hasil' => $hasil->id_hasil,
                'kode_kuis' => $quiz->kode_kuis,
                'judul_kuis' => $quiz->judul_kuis,
                'poin_didapat' => $poinDidapat,
                'total_poin' => $totalPoinQuiz,
                'persentase' => $persentase,
                'benar' => $totalBenar,
                'salah' => $totalSalah,
                'total_soal' => $quiz->soal->count(),
                'status_lulus' => $isLulus,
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
            ? (int) $quiz->soal->sum('poin_soal')
            : (int) $quiz->soal()->sum('poin_soal');

        $user = request()->user();
        $isStudent = $user && $user->isSiswa();
        $userResult = null;
        if ($user) {
            $latestHasil = HasilQuizModul::where('kode_kuis', $quiz->kode_kuis)
                ->where('id_pengguna', $user->id_pengguna)
                ->orderByDesc('id_hasil')
                ->first();
            if ($latestHasil) {
                $waktuPengerjaan = null;
                if ($latestHasil->waktu_pengerjaan instanceof \DateTimeInterface) {
                    $waktuPengerjaan = $latestHasil->waktu_pengerjaan->format('c');
                } elseif (!empty($latestHasil->waktu_pengerjaan)) {
                    $waktuPengerjaan = Carbon::parse($latestHasil->waktu_pengerjaan)->toIso8601String();
                }

                $userResult = [
                    'id_hasil' => (int) $latestHasil->id_hasil,
                    'total_poin' => (int) $latestHasil->total_poin,
                    'poin_didapat' => (int) $latestHasil->poin_didapat,
                    'status_lulus' => (bool) $latestHasil->status_lulus,
                    'waktu_pengerjaan' => $waktuPengerjaan,
                ];
            }
        }

        $waktuKadaluarsa = null;
        if ($quiz->waktu_kadaluarsa instanceof \DateTimeInterface) {
            $waktuKadaluarsa = $quiz->waktu_kadaluarsa->format('c');
        } elseif (!empty($quiz->waktu_kadaluarsa)) {
            $waktuKadaluarsa = Carbon::parse($quiz->waktu_kadaluarsa)->toIso8601String();
        }

        $waktuMulai = null;
        if (!empty($quiz->waktu_mulai)) {
            $waktuMulai = $quiz->waktu_mulai instanceof \DateTimeInterface
                ? $quiz->waktu_mulai->format('c')
                : Carbon::parse($quiz->waktu_mulai)->toIso8601String();
        }

        $orderedSoal = $quiz->relationLoaded('soal')
            ? $quiz->getOrderedSoalForUser($isStudent ? (string) $user->id_pengguna : null)
            : collect();

        return [
            'kode_kuis' => $quiz->kode_kuis,
            'judul_kuis' => $quiz->judul_kuis,
            'deskripsi_kuis' => $quiz->deskripsi_kuis,
            'kode_jenjang' => $quiz->kode_jenjang,
            'nama_jenjang' => $quiz->jenjang?->nama_referensi,
            'kode_tingkat_kelas' => $quiz->kode_tingkat_kelas,
            'nama_tingkat_kelas' => ($quiz->relationLoaded('tingkatKelas') && $quiz->tingkatKelas) ? $quiz->tingkatKelas->nama_tingkat_kelas : null,
            'kode_mapel' => $quiz->kode_mapel,
            'nama_mapel' => ($quiz->relationLoaded('mapel') && $quiz->mapel) ? $quiz->mapel->nama_mapel : null,
            'id_pembuat' => $quiz->id_pembuat,
            'nama_pembuat' => ($quiz->relationLoaded('pembuat') && $quiz->pembuat) ? $quiz->pembuat->nama_pengguna : null,
            'kode_tingkat_kuis' => $quiz->kode_tingkat_kuis,
            'nama_tingkat' => $quiz->tingkatQuiz?->nama_referensi,
            'kode_tipe_kuis' => $quiz->kode_tipe_kuis,
            'nama_tipe' => $quiz->tipeQuiz?->nama_referensi,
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
            'token_kuis' => $isStudent ? null : $quiz->token_kuis,
            'requires_token' => $quiz->perluToken(),
            'status_kuis' => $quiz->status_kuis ?? 'Draf',
            'is_draft' => $quiz->isDraft(),
            'foto_kuis' => $quiz->foto_kuis,
            'cover_url' => $quiz->cover_url,
            'opsi_pratinjau' => $quiz->isModeUjian() ? 'ringkas' : ($quiz->opsi_pratinjau ?? 'lengkap'),
            'questions_count' => (int) ($quiz->soal_count ?? ($quiz->relationLoaded('soal') ? $quiz->soal->count() : 0)),
            'participants_count' => (int) ($quiz->participants_count ?? 0),
            'total_points' => $totalPoints,
            'user_result' => $userResult,
            'soal' => $quiz->relationLoaded('soal') ? $orderedSoal->map(function ($s) use ($isStudent) {
                $jenisSlug = $s->kode_jenis_soal === MasterReferensi::SOAL_BS
                    ? 'true_false'
                    : ($s->kode_jenis_soal === MasterReferensi::SOAL_ESAI ? 'isian_singkat' : 'kuis');

                return [
                    'kode_soal' => $s->kode_soal,
                    'teks_pertanyaan' => $s->teks_pertanyaan,
                    'kode_jenis_soal' => $s->kode_jenis_soal,
                    'jenis_soal' => $jenisSlug,
                    'jawaban_benar' => $isStudent ? null : $s->jawaban_benar,
                    'poin_soal' => (int) ($s->poin_soal ?? 10),
                    'durasi_detik' => (int) ($s->durasi_detik ?? 20),
                    'foto_soal' => $s->foto_soal ? asset('storage/' . $s->foto_soal) : null,
                    'pilihan' => $s->relationLoaded('pilihanSoal') ? $s->pilihanSoal->map(function ($p) use ($isStudent) {
                        return [
                            'id_pilihan' => (int) $p->id_pilihan,
                            'label_pilihan' => $p->label_pilihan,
                            'teks_pilihan' => $p->teks_pilihan,
                            'status_benar' => $isStudent ? false : (bool) $p->status_benar,
                        ];
                    })->values()->all() : [],
                ];
            })->values()->all() : [],
        ];
    }

    public function apiMapelIndex(Request $request)
    {
        $query = Mapel::with('jenjang');
        if ($request->filled('jenjang')) {
            $kodeJenjang = $this->resolveJenjangKode($request->jenjang);
            if ($kodeJenjang) {
                $query->forJenjang($kodeJenjang);
            }
        }
        $mapels = $query->orderBy('nama_mapel')->get()->map(function ($m) {
            return [
                'kode_mapel' => $m->kode_mapel,
                'nama_mapel' => $m->nama_mapel,
                'kode_jenjang' => $m->kode_jenjang,
                'nama_jenjang' => $m->jenjang?->nama_referensi,
                'deskripsi_mapel' => $m->deskripsi_mapel,
                'ikon_mapel' => $m->ikon_mapel,
            ];
        });

        return response()->json([
            'status' => 'success',
            'data' => $mapels,
        ]);
    }
}
