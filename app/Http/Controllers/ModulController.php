<?php

namespace App\Http\Controllers;

use App\Models\Modul;
use App\Models\LogAktivitas;
use App\Models\ModulSoal;
use App\Models\ModulSoalPilihan;
use App\Models\TipeModul;
use App\Models\Jenjang;
use App\Models\Quiz;
use App\Models\ProgresModulSiswa;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ModulController extends Controller
{
    private function guruUsersForAssignment(?User $user)
    {
        if (!$user || !$user->isAdmin() || !Schema::hasTable('user')) {
            return collect();
        }

        return User::where('id_tipeuser', 2)->orderBy('nama')->get();
    }

    private function studentCanAccessModule(User $student, Modul $module): bool
    {
        if ($module->id_jenjang !== null
            && (int) $module->id_jenjang !== (int) $student->id_jenjang) {
            return false;
        }

        return $module->id_tingkat_kelas === null
            || (int) $module->id_tingkat_kelas === (int) $student->id_tingkat_kelas;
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

    private function isYoutubeVideoUrl(string $url): bool
    {
        $parts = parse_url($url);
        if (!is_array($parts) || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            return false;
        }

        $host = strtolower(rtrim($parts['host'] ?? '', '.'));
        $shortHosts = ['youtu.be', 'www.youtu.be'];
        $youtubeHosts = ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'music.youtube.com'];
        $embedHosts = ['youtube-nocookie.com', 'www.youtube-nocookie.com'];
        $videoId = null;

        if (in_array($host, $shortHosts, true)) {
            $videoId = trim($parts['path'] ?? '', '/');
        } elseif (in_array($host, $youtubeHosts, true) && ($parts['path'] ?? '') === '/watch') {
            parse_str($parts['query'] ?? '', $query);
            $videoId = $query['v'] ?? null;
        } elseif (in_array($host, [...$youtubeHosts, ...$embedHosts], true)
            && preg_match('#^/(?:embed|v|shorts|live)/([A-Za-z0-9_-]{11})(?:/|$)#', $parts['path'] ?? '', $matches)) {
            $videoId = $matches[1];
        }

        return is_string($videoId) && preg_match('/^[A-Za-z0-9_-]{11}$/', $videoId) === 1;
    }

    private function validateModuleQuestions(Request $request): void
    {
        $questions = $request->input('soal');
        if ($questions === null || $questions === []) {
            return;
        }

        $validator = Validator::make($request->all(), [
            'soal' => ['array'],
            'soal.*' => ['array'],
            'soal.*.pertanyaan' => ['required', 'string'],
            'soal.*.pilihan' => ['required', 'array'],
            'soal.*.pilihan.*.teks' => ['nullable', 'string'],
        ], [
            'soal.*.pertanyaan.required' => 'Teks pertanyaan kuis wajib diisi.',
            'soal.*.pilihan.required' => 'Setiap soal harus memiliki minimal 2 pilihan jawaban.',
        ]);
        $validator->validate();

        foreach ($questions as $index => $question) {
            $choices = collect($question['pilihan'] ?? [])
                ->pluck('teks')
                ->filter(fn ($text) => is_string($text) && trim($text) !== '')
                ->count();

            if ($choices < 2) {
                throw ValidationException::withMessages([
                    "soal.{$index}.pilihan" => 'Setiap soal kuis harus memiliki minimal 2 pilihan jawaban yang diisi.',
                ]);
            }
        }
    }

    private function validateModuleMedia(Request $request, ?int $idTipeModul, ?Modul $module = null): void
    {
        if (!in_array($idTipeModul, [1, 2], true)) {
            throw ValidationException::withMessages([
                'id_tipemodul' => 'Pilih jenis materi Video atau PDF.',
            ]);
        }

        $fileLink = trim((string) $request->input('file_link', ''));
        $hasExistingPdf = $module
            && (int) $module->id_tipemodul === 2
            && strtolower((string) $module->tipe_file) === 'pdf'
            && $module->file_materi
            && Storage::disk('public')->exists($module->file_materi);
        $hasExistingVideoLink = $module
            && (int) $module->id_tipemodul === 1
            && $module->tipe_file === 'link'
            && $this->isYoutubeVideoUrl((string) $module->file_materi);

        if ($idTipeModul === 2) {
            if ($fileLink !== '') {
                throw ValidationException::withMessages([
                    'file_link' => 'Modul PDF harus menggunakan berkas PDF, bukan tautan video.',
                ]);
            }

            if (!$request->hasFile('file_upload') && !$hasExistingPdf) {
                throw ValidationException::withMessages([
                    'file_upload' => 'Unggah berkas PDF sebelum menyimpan modul.',
                ]);
            }

            return;
        }

        if ($request->hasFile('file_upload')) {
            throw ValidationException::withMessages([
                'file_upload' => 'Modul Video harus menggunakan tautan video, bukan berkas PDF.',
            ]);
        }

        if ($fileLink !== '' && !$this->isYoutubeVideoUrl($fileLink)) {
            throw ValidationException::withMessages([
                'file_link' => 'Tautan materi harus berupa URL video YouTube yang valid.',
            ]);
        }

        if ($fileLink === '' && !$hasExistingVideoLink) {
            throw ValidationException::withMessages([
                'file_link' => 'Tautan video wajib diisi sebelum menyimpan modul.',
            ]);
        }
    }

    private function validateLinkedQuizScope(?int $quizId, int $idJenjang, int $idTingkatKelas): void
    {
        if (!$quizId) {
            return;
        }

        $quiz = Quiz::find($quizId);
        if (!$quiz) {
            throw ValidationException::withMessages([
                'id_quiz' => 'Kuis yang dipilih tidak ditemukan.',
            ]);
        }
        if ($quiz->isDungeon()) {
            throw ValidationException::withMessages([
                'id_quiz' => 'Kuis bertipe Dungeon tidak dapat dikaitkan dengan modul pembelajaran.',
            ]);
        }
        if ($quiz->id_jenjang !== null && (int) $quiz->id_jenjang !== $idJenjang) {
            throw ValidationException::withMessages([
                'id_quiz' => 'Jenjang kuis harus sama dengan jenjang modul.',
            ]);
        }
        if ($quiz->id_tingkat_kelas !== null && (int) $quiz->id_tingkat_kelas !== $idTingkatKelas) {
            throw ValidationException::withMessages([
                'id_quiz' => 'Tingkat kelas kuis harus sama dengan tingkat kelas modul.',
            ]);
        }
    }

    // Menampilkan daftar seluruh modul dengan relasinya, filter, dan sortir
    public function index(Request $request)
    {
        if (auth()->check()) {
            Gate::authorize('viewAny', Modul::class);
        }

        $hasMapel = Schema::hasTable('mapel')
            && Schema::hasColumn('modul', 'id_mapel');
        $hasPembuat = Schema::hasColumn('modul', 'id_pembuat');

        $relations = ['tipeModul', 'jenjang', 'quiz'];
        if (Schema::hasTable('tingkat_kelas')) {
            $relations[] = 'tingkatKelas';
        }
        if ($hasMapel) {
            $relations[] = 'mapel';
        }
        if ($hasPembuat && Schema::hasTable('user')) {
            $relations[] = 'pembuat';
        }
        $query = Modul::with($relations);

        if (Schema::hasTable('progres_modul_siswa')) {
            $query->withCount([
                'progresSiswa as jumlah_siswa' => function ($q) {
                    $q->select(DB::raw('count(distinct id_user)'));
                },
                'progresSiswa as jumlah_siswa_buka' => function ($q) {
                    $q->select(DB::raw('count(distinct id_user)'));
                },
                'progresSiswa as jumlah_siswa_selesai' => function ($q) {
                    $q->where('is_tuntas', true);
                },
            ]);
        }

        // Guru hanya melihat modul miliknya sendiri; admin melihat semua.
        if ($hasPembuat && $request->user() && $request->user()->isGuru()) {
            $query->where('id_pembuat', $request->user()->id_user);
        }

        // Filter Status (all, published, draft)
        $statusFilter = $request->query('status', 'all');
        if ($statusFilter === 'draft') {
            $query->draft();
        } elseif ($statusFilter === 'published') {
            $query->published();
        }

        // Filter Jenjang
        $jenjangFilter = $request->query('jenjang', 'all');
        if ($jenjangFilter !== 'all' && is_numeric($jenjangFilter)) {
            $query->where('id_jenjang', (int) $jenjangFilter);
        }

        $tingkatKelasFilter = $request->query('tingkat_kelas', 'all');
        if ($tingkatKelasFilter !== 'all' && is_numeric($tingkatKelasFilter)) {
            $query->where('id_tingkat_kelas', (int) $tingkatKelasFilter);
        }

        // Filter Tipe Modul
        $tipeFilter = $request->query('tipe', 'all');
        if ($tipeFilter !== 'all' && is_numeric($tipeFilter)) {
            $query->where('id_tipemodul', (int) $tipeFilter);
        }

        // Filter Mata Pelajaran
        $mapelFilter = $request->query('mapel', 'all');
        if ($hasMapel && $mapelFilter !== 'all' && is_numeric($mapelFilter)) {
            $query->where('id_mapel', (int) $mapelFilter);
        }

        // Pencarian Kata Kunci
        $search = trim((string) $request->query('q', ''));
        if ($search !== '') {
            $query->where(function ($q) use ($search, $hasMapel) {
                $q->where('judul_modul', 'like', '%' . $search . '%')
                  ->orWhereHas('jenjang', function ($j) use ($search) {
                      $j->where('nama_tipe', 'like', '%' . $search . '%');
                  })
                  ->orWhereHas('tipeModul', function ($t) use ($search) {
                      $t->where('nama_tipe', 'like', '%' . $search . '%');
                  });

                if ($hasMapel) {
                    $q->orWhereHas('mapel', function ($m) use ($search) {
                        $m->where('nama_mapel', 'like', '%' . $search . '%');
                    });
                }
            });
        }

        // Sortir / Pengurutan
        $sort = $request->query('sort', 'latest');
        $idPdf = TipeModul::where('nama_tipe', 'like', '%pdf%')->value('id_tipemodul') ?? 2;
        $idVideo = TipeModul::where('nama_tipe', 'like', '%video%')->value('id_tipemodul') ?? 1;

        match ($sort) {
            'oldest' => $query->oldest('id_modul'),
            'title_asc' => $query->orderBy('judul_modul', 'asc'),
            'title_desc' => $query->orderBy('judul_modul', 'desc'),
            'type_pdf' => $query->orderByRaw("CASE WHEN modul.id_tipemodul = {$idPdf} THEN 0 ELSE 1 END")->latest('modul.id_modul'),
            'type_video' => $query->orderByRaw("CASE WHEN modul.id_tipemodul = {$idVideo} THEN 0 ELSE 1 END")->latest('modul.id_modul'),
            'type_asc' => $query->leftJoin('tipemodul', 'modul.id_tipemodul', '=', 'tipemodul.id_tipemodul')
                                ->orderBy('tipemodul.nama_tipe', 'asc')
                                ->select('modul.*'),
            'type_desc' => $query->leftJoin('tipemodul', 'modul.id_tipemodul', '=', 'tipemodul.id_tipemodul')
                                 ->orderBy('tipemodul.nama_tipe', 'desc')
                                 ->select('modul.*'),
            default => $query->latest('id_modul'),
        };

        $moduls = $query->get();

        // Statistik
        $totalModul = Modul::count();
        $totalPublished = Modul::published()->count();
        $totalDraft = Modul::draft()->count();

        $masterJenjang = Jenjang::whereIn('id_jenjang', [1, 2, 3])->get();
        $masterTipe = TipeModul::all();
        $masterMapel = Schema::hasTable('mapel')
            ? \App\Models\Mapel::orderBy('nama_mapel')->get()
            : collect();
        $masterTingkatKelas = Schema::hasTable('tingkat_kelas')
            ? \App\Models\TingkatKelas::with('jenjang')->where('aktif', true)->orderBy('urutan')->get()
            : collect();

        return view('admin.modul.index', compact(
            'moduls',
            'totalModul',
            'totalPublished',
            'totalDraft',
            'statusFilter',
            'jenjangFilter',
            'tingkatKelasFilter',
            'tipeFilter',
            'mapelFilter',
            'search',
            'sort',
            'masterJenjang',
            'masterTipe',
            'masterMapel',
            'masterTingkatKelas'
        ));
    }

    // Menampilkan form tambah modul baru
    public function create()
    {
        if (auth()->check()) {
            Gate::authorize('create', Modul::class);
        }

        // Mengambil data master untuk dropdown
        $tipeModul = TipeModul::all();
        // Hanya ambil jenjang SD, SMP, SMA (id 1, 2, 3)
        $jenjang = Jenjang::whereIn('id_jenjang', [1, 2, 3])->get();
        $quizzes = Quiz::bukanDungeon()->with('jenjang')->orderBy('judul')->get();
        $mapelList = Schema::hasTable('mapel') ? \App\Models\Mapel::orderBy('nama_mapel')->get() : collect();
        $tingkatKelasList = Schema::hasTable('tingkat_kelas') ? \App\Models\TingkatKelas::where('aktif', true)->orderBy('urutan')->get() : collect();
        $guruUsers = $this->guruUsersForAssignment(auth()->user());

        return view('admin.modul.create', compact('tipeModul', 'jenjang', 'quizzes', 'mapelList', 'tingkatKelasList', 'guruUsers'));
    }

    // Menyimpan data modul baru & memproses upload file fisik / draf
    public function store(Request $request)
    {
        if (auth()->check()) {
            Gate::authorize('create', Modul::class);
        }

        $isDraft = $request->input('action_type') === 'draft';

        $trimmedJudul = trim((string) $request->input('judul_modul'));
        $request->merge(['judul_modul' => $trimmedJudul]);

        $rules = [
            'judul_modul' => ['required', 'string', 'max:255', 'regex:/^[\pL\pN .-]+$/u', 'unique:modul,judul_modul'],
            'id_jenjang' => 'required|integer|exists:jenjang,id_jenjang',
            'id_tingkat_kelas' => [
                'required',
                'integer',
                Rule::exists('tingkat_kelas', 'id_tingkat')->where('id_jenjang', $request->input('id_jenjang')),
            ],
            'id_mapel' => 'nullable|integer',
            'id_pembuat' => Schema::hasTable('user') ? 'nullable|integer|exists:user,id_user' : 'nullable|integer',
            'id_tipemodul' => $isDraft ? 'nullable|integer' : 'required|integer|exists:tipemodul,id_tipemodul',
            'id_quiz' => 'nullable|integer|exists:quiz,id_quiz',
            'file_upload' => 'nullable|file|mimes:pdf|max:2048',
            'file_link' => 'nullable|url',
            'foto_modul' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'kkm_quiz' => 'nullable|integer|min:0|max:100',
            'poin_modul' => 'nullable|integer|min:0|max:1000',
        ];

        $messages = [
            'judul_modul.required' => 'Judul modul wajib diisi.',
            'judul_modul.regex' => 'Judul modul hanya boleh berisi huruf, angka, spasi, titik, dan tanda hubung.',
            'judul_modul.unique' => 'Judul modul sudah digunakan, gunakan judul yang lain.',
            'id_jenjang.required' => 'Pilih jenjang pendidikan modul.',
            'id_jenjang.exists' => 'Jenjang pendidikan yang dipilih tidak valid.',
            'id_tipemodul.required' => 'Pilih jenis materi modul.',
            'file_upload.mimes' => 'Berkas materi harus berformat PDF.',
            'file_upload.max' => 'Ukuran berkas materi maksimal 2MB.',
            'file_link.url' => 'Format tautan eksternal tidak valid.',
            'foto_modul.image' => 'Sampul modul harus berupa gambar.',
        ];

        $validated = $request->validate($rules, $messages);
        $this->validateModuleQuestions($request);
        $this->validateModuleMedia(
            $request,
            isset($validated['id_tipemodul']) ? (int) $validated['id_tipemodul'] : null
        );

        // Validasi keunikan judul case-insensitive & trimmed
        $duplicateTitle = Modul::whereRaw('LOWER(TRIM(judul_modul)) = ?', [strtolower($trimmedJudul)])->first();
        if ($duplicateTitle) {
            throw ValidationException::withMessages([
                'judul_modul' => "Judul modul '{$trimmedJudul}' sudah digunakan oleh modul lain. Silakan gunakan judul yang berbeda.",
            ]);
        }

        // Validasi keunikan media (file berkas & tautan video)
        $this->validateUniqueMedia($request);

        // Sinkronisasi: Quiz yang dikaitkan harus memiliki jenjang yang sama dengan modul dan bukan bertipe Dungeon
        if (!empty($validated['id_quiz'])) {
            $quiz = Quiz::find($validated['id_quiz']);
            if ($quiz && $quiz->isDungeon()) {
                throw ValidationException::withMessages([
                    'id_quiz' => 'Kuis bertipe Dungeon tidak dapat dikaitkan dengan modul pembelajaran.',
                ]);
            }
            if ($quiz && $quiz->id_jenjang && (int) $quiz->id_jenjang !== (int) $validated['id_jenjang']) {
                $namaJenjangModul = Jenjang::find($validated['id_jenjang'])?->nama_tipe ?? 'yang dipilih';
                $namaJenjangQuiz = $quiz->jenjang?->nama_tipe ?? 'lain';
                throw ValidationException::withMessages([
                    'id_quiz' => "Kuis '{$quiz->judul}' berjenjang {$namaJenjangQuiz}. Modul ini berjenjang {$namaJenjangModul}. Kuis hanya dapat dikaitkan dengan modul yang memiliki jenjang yang sama.",
                ]);
            }
        }
        $this->validateLinkedQuizScope(
            !empty($validated['id_quiz']) ? (int) $validated['id_quiz'] : null,
            (int) $validated['id_jenjang'],
            (int) $validated['id_tingkat_kelas']
        );

        $pathFile = null;
        $tipeFile = null;

        if ($request->hasFile('file_upload')) {
            $file = $request->file('file_upload');
            $originalName = $file->getClientOriginalName();
            $safeName = preg_replace('/[^a-zA-Z0-9_.-]/', '_', $originalName);
            $pathFile = $file->storeAs('modul/files', time() . '_' . $safeName, 'public');
            $tipeFile = $file->getClientOriginalExtension();
        } elseif ($request->filled('file_link')) {
            $pathFile = $request->file_link;
            $tipeFile = 'link';
        }

        $pathFoto = null;
        if ($request->hasFile('foto_modul')) {
            $foto = $request->file('foto_modul');
            $pathFoto = $foto->store('modul/covers', 'public');
        }

        $modulData = [
            'judul_modul' => $validated['judul_modul'],
            'file_materi' => $pathFile,
            'tipe_file' => $tipeFile,
            'id_tipemodul' => $validated['id_tipemodul'] ?? 1,
            'id_jenjang' => $validated['id_jenjang'],
            'id_quiz' => !empty($validated['id_quiz']) ? $validated['id_quiz'] : null,
            'progressModul' => $isDraft ? 'Draft' : 'Tersedia',
            'foto_modul' => $pathFoto,
            'kkm_quiz' => $request->filled('kkm_quiz') ? (int) $request->kkm_quiz : 70,
            'poin_modul' => $request->filled('poin_modul') ? (int) $request->poin_modul : 50,
        ];
        if (Schema::hasColumn('modul', 'id_mapel')) {
            $modulData['id_mapel'] = $validated['id_mapel'] ?? null;
        }
        if (Schema::hasColumn('modul', 'id_tingkat_kelas')) {
            $modulData['id_tingkat_kelas'] = $validated['id_tingkat_kelas'] ?? null;
        }
        if (Schema::hasColumn('modul', 'id_pembuat')) {
            $pembuatId = $this->resolvePembuatIdForStore($request);
            if ($pembuatId !== null) {
                $modulData['id_pembuat'] = $pembuatId;
            }
        }
        $modulBaru = Modul::create($modulData);

        $this->saveSoalModul($modulBaru, $request->input('soal'));
        LogAktivitas::catat(
            $request->user() ?? auth()->user(),
            ($isDraft ? 'Menyimpan draf' : 'Menerbitkan') . " modul {$modulBaru->judul_modul}."
        );

        return redirect()->route('admin.modul')->with('success', $isDraft ? 'Draf modul berhasil disimpan! 📝' : 'Modul pembelajaran berhasil ditambahkan & dipublikasikan! 🎉');
    }

    // Menampilkan detail / preview modul
    public function show(Request $request, $id)
    {
        $modul = Modul::with(['tipeModul', 'jenjang', 'quiz'])->findOrFail($id);

        if ((int) $request->user()->id_tipeuser === 4) {
            $siswa = User::where('id_tipeuser', 3)
                ->whereIn('id_user', \App\Models\OrangtuaSiswa::where('id_orangtua', $request->user()->id_user)->select('id_siswa'))
                ->when($request->filled('siswa_id'), fn ($query) => $query->where('id_user', $request->input('siswa_id')))
                ->where(function ($query) use ($modul) {
                    if ($modul->id_jenjang === null) {
                        $query->whereNull('id_jenjang');
                    } else {
                        $query->where('id_jenjang', $modul->id_jenjang);
                    }
                })
                ->when($modul->id_tingkat_kelas !== null, fn ($query) => $query->where('id_tingkat_kelas', $modul->id_tingkat_kelas))
                ->first();

            abort_unless($siswa && $modul->isPublished(), 403, 'Modul ini tidak tersedia untuk anak Anda.');

            return view('modul.show', compact('modul', 'siswa'));
        }

        // Jika modul draf dan yang mengakses bukan admin (tipeuser != 1)
        if ($modul->isDraft() && auth()->check() && (int) auth()->user()->id_tipeuser !== 1) {
            return redirect()->route('siswa.modul')->withErrors([
                'modul' => 'Modul ini masih dalam bentuk draf dan belum tersedia untuk dipelajari.',
            ]);
        }

        if ($request->user()->isSiswa() && !$this->studentCanAccessModule($request->user(), $modul)) {
            abort(403, 'Modul ini tidak tersedia untuk jenjang atau tingkat kelas Anda.');
        }

        if (in_array((int) $request->user()->id_tipeuser, [1, 2], true)) {
            return view('modul.preview-admin', compact('modul'));
        }

        return view('modul.show', compact('modul'));
    }

    // Menampilkan form edit modul
    public function edit($id)
    {
        $module = Modul::with(['soalModul.pilihan'])->findOrFail($id);
        if (auth()->check()) {
            Gate::authorize('update', $module);
        }
        $tipeModul = TipeModul::all();
        $jenjang = Jenjang::whereIn('id_jenjang', [1, 2, 3])->get();
        $quizzes = Quiz::bukanDungeon()->with('jenjang')->orderBy('judul')->get();
        $mapelList = Schema::hasTable('mapel') ? \App\Models\Mapel::orderBy('nama_mapel')->get() : collect();
        $tingkatKelasList = Schema::hasTable('tingkat_kelas') ? \App\Models\TingkatKelas::where('aktif', true)->orderBy('urutan')->get() : collect();
        $guruUsers = $this->guruUsersForAssignment(auth()->user());

        return view('admin.modul.edit', compact('module', 'tipeModul', 'jenjang', 'quizzes', 'mapelList', 'tingkatKelasList', 'guruUsers'));
    }

    // Memproses update data modul (bisa simpan draf atau publikasikan)
    public function update(Request $request, $id)
    {
        $module = Modul::findOrFail($id);
        if (auth()->check()) {
            Gate::authorize('update', $module);
        }
        $isDraft = $request->input('action_type') === 'draft';

        $trimmedJudul = trim((string) $request->input('judul_modul'));
        $request->merge(['judul_modul' => $trimmedJudul]);

        $rules = [
            'judul_modul' => ['required', 'string', 'max:255', 'regex:/^[\pL\pN .-]+$/u', 'unique:modul,judul_modul,' . $module->id_modul . ',id_modul'],
            'id_jenjang' => 'required|integer|exists:jenjang,id_jenjang',
            'id_tingkat_kelas' => [
                'required',
                'integer',
                Rule::exists('tingkat_kelas', 'id_tingkat')->where('id_jenjang', $request->input('id_jenjang')),
            ],
            'id_mapel' => 'nullable|integer',
            'id_pembuat' => Schema::hasTable('user') ? 'nullable|integer|exists:user,id_user' : 'nullable|integer',
            'id_tipemodul' => $isDraft ? 'nullable|integer' : 'required|integer|exists:tipemodul,id_tipemodul',
            'id_quiz' => 'nullable|integer|exists:quiz,id_quiz',
            'file_upload' => 'nullable|file|mimes:pdf|max:2048',
            'file_link' => 'nullable|url',
            'foto_modul' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'kkm_quiz' => 'nullable|integer|min:0|max:100',
            'poin_modul' => 'nullable|integer|min:0|max:1000',
        ];

        $messages = [
            'judul_modul.required' => 'Judul modul wajib diisi.',
            'judul_modul.regex' => 'Judul modul hanya boleh berisi huruf, angka, spasi, titik, dan tanda hubung.',
            'judul_modul.unique' => 'Judul modul sudah digunakan oleh modul lain.',
            'id_jenjang.required' => 'Pilih jenjang pendidikan modul.',
            'id_jenjang.exists' => 'Jenjang pendidikan yang dipilih tidak valid.',
            'id_tipemodul.required' => 'Pilih jenis materi modul.',
            'file_upload.mimes' => 'Berkas materi harus berformat PDF.',
            'file_upload.max' => 'Ukuran berkas materi maksimal 2MB.',
            'file_link.url' => 'Format tautan eksternal tidak valid.',
            'foto_modul.image' => 'Sampul modul harus berupa gambar.',
        ];

        $validated = $request->validate($rules, $messages);
        $this->validateModuleQuestions($request);
        $this->validateModuleMedia(
            $request,
            isset($validated['id_tipemodul']) ? (int) $validated['id_tipemodul'] : null,
            $module
        );

        // Validasi keunikan judul (case-insensitive & trimmed, abaikan modul ini)
        $duplicateTitle = Modul::where('id_modul', '!=', $module->id_modul)
            ->whereRaw('LOWER(TRIM(judul_modul)) = ?', [strtolower($trimmedJudul)])
            ->first();

        if ($duplicateTitle) {
            throw ValidationException::withMessages([
                'judul_modul' => "Judul modul '{$trimmedJudul}' sudah digunakan oleh modul lain. Silakan gunakan judul yang berbeda.",
            ]);
        }

        // Validasi keunikan media (file berkas & tautan video, abaikan modul ini)
        $this->validateUniqueMedia($request, $module->id_modul);

        // Sinkronisasi: Quiz yang dikaitkan harus memiliki jenjang yang sama dengan modul dan bukan bertipe Dungeon
        if (!empty($validated['id_quiz'])) {
            $quiz = Quiz::find($validated['id_quiz']);
            if ($quiz && $quiz->isDungeon()) {
                throw ValidationException::withMessages([
                    'id_quiz' => 'Kuis bertipe Dungeon tidak dapat dikaitkan dengan modul pembelajaran.',
                ]);
            }
            if ($quiz && $quiz->id_jenjang && (int) $quiz->id_jenjang !== (int) $validated['id_jenjang']) {
                $namaJenjangModul = Jenjang::find($validated['id_jenjang'])?->nama_tipe ?? 'yang dipilih';
                $namaJenjangQuiz = $quiz->jenjang?->nama_tipe ?? 'lain';
                throw ValidationException::withMessages([
                    'id_quiz' => "Kuis '{$quiz->judul}' berjenjang {$namaJenjangQuiz}. Modul ini berjenjang {$namaJenjangModul}. Kuis hanya dapat dikaitkan dengan modul yang memiliki jenjang yang sama.",
                ]);
            }
        }
        $this->validateLinkedQuizScope(
            !empty($validated['id_quiz']) ? (int) $validated['id_quiz'] : null,
            (int) $validated['id_jenjang'],
            (int) $validated['id_tingkat_kelas']
        );

        $pathFile = $module->file_materi;
        $tipeFile = $module->tipe_file;

        if ($request->hasFile('file_upload')) {
            if ($module->file_materi && $module->tipe_file !== 'link' && Storage::disk('public')->exists($module->file_materi)) {
                Storage::disk('public')->delete($module->file_materi);
            }

            $file = $request->file('file_upload');
            $originalName = $file->getClientOriginalName();
            $safeName = preg_replace('/[^a-zA-Z0-9_.-]/', '_', $originalName);
            $pathFile = $file->storeAs('modul/files', time() . '_' . $safeName, 'public');
            $tipeFile = $file->getClientOriginalExtension();
        } elseif ($request->filled('file_link')) {
            if ($module->file_materi && $module->tipe_file !== 'link' && Storage::disk('public')->exists($module->file_materi)) {
                Storage::disk('public')->delete($module->file_materi);
            }
            $pathFile = $request->file_link;
            $tipeFile = 'link';
        }

        $pathFoto = $module->foto_modul;
        if ($request->hasFile('foto_modul')) {
            if ($module->foto_modul && Storage::disk('public')->exists($module->foto_modul)) {
                Storage::disk('public')->delete($module->foto_modul);
            }
            $foto = $request->file('foto_modul');
            $pathFoto = $foto->store('modul/covers', 'public');
        }

        $updateData = [
            'judul_modul' => $validated['judul_modul'],
            'file_materi' => $pathFile,
            'tipe_file' => $tipeFile,
            'id_tipemodul' => $validated['id_tipemodul'] ?? $module->id_tipemodul ?? 1,
            'id_jenjang' => $validated['id_jenjang'],
            'id_quiz' => !empty($validated['id_quiz']) ? $validated['id_quiz'] : null,
            'progressModul' => $isDraft ? 'Draft' : 'Tersedia',
            'foto_modul' => $pathFoto,
            'kkm_quiz' => $request->filled('kkm_quiz') ? (int) $request->kkm_quiz : ($module->kkm_quiz ?? 70),
            'poin_modul' => $request->filled('poin_modul') ? (int) $request->poin_modul : ($module->poin_modul ?? 50),
        ];
        if (Schema::hasColumn('modul', 'id_mapel')) {
            $updateData['id_mapel'] = $validated['id_mapel'] ?? null;
        }
        if (Schema::hasColumn('modul', 'id_tingkat_kelas')) {
            $updateData['id_tingkat_kelas'] = $validated['id_tingkat_kelas'] ?? null;
        }
        if (Schema::hasColumn('modul', 'id_pembuat') && auth()->user()?->isAdmin() && $request->has('id_pembuat')) {
            $updateData['id_pembuat'] = $request->filled('id_pembuat') ? (int) $request->input('id_pembuat') : null;
        }
        $module->update($updateData);

        $this->saveSoalModul($module, $request->input('soal'));
        LogAktivitas::catat(
            $request->user() ?? auth()->user(),
            ($isDraft ? 'Memperbarui draf' : 'Memperbarui') . " modul {$module->judul_modul}."
        );

        return redirect()->route('admin.modul')->with('success', $isDraft ? 'Draf modul berhasil diperbarui! 📝' : 'Modul pembelajaran berhasil diperbarui & dipublikasikan! 🎉');
    }

    /**
     * Menyimpan butir soal dan pilihan jawaban kuis modul
     */
    protected function saveSoalModul(Modul $module, ?array $soalList): void
    {
        if ($soalList === null) {
            return;
        }

        // Hapus soal lama modul (cascade menghapus pilihan)
        $module->soalModul()->delete();

        $urutan = 1;
        foreach ($soalList as $s) {
            $pertanyaan = trim((string) ($s['pertanyaan'] ?? ''));
            if ($pertanyaan === '') {
                continue;
            }

            $soal = ModulSoal::create([
                'id_modul' => $module->id_modul,
                'pertanyaan' => $pertanyaan,
                'poin' => !empty($s['poin']) ? (int) $s['poin'] : 10,
                'urutan' => $urutan++,
            ]);

            $pilihanList = $s['pilihan'] ?? [];
            $kunciIndex = (int) ($s['kunci'] ?? 0);
            $labels = ['A', 'B', 'C', 'D', 'E'];

            if (is_array($pilihanList)) {
                $pIdx = 0;
                foreach ($pilihanList as $p) {
                    $teks = is_array($p) ? trim((string) ($p['teks'] ?? '')) : trim((string) $p);
                    if ($teks === '') continue;

                    ModulSoalPilihan::create([
                        'id_soal' => $soal->id_soal,
                        'label' => $labels[$pIdx] ?? chr(65 + $pIdx),
                        'teks_pilihan' => $teks,
                        'is_benar' => ($pIdx === $kunciIndex),
                    ]);
                    $pIdx++;
                }
            }
        }
    }

    /**
     * Memvalidasi agar media materi (berkas fisik / tautan link) tidak ganda dengan modul lain.
     */
    protected function validateUniqueMedia(Request $request, ?int $ignoreModulId = null): void
    {
        // 1. Validasi Tautan Media (file_link)
        if ($request->filled('file_link')) {
            $inputLink = trim((string) $request->file_link);
            $inputYoutubeId = $this->extractYoutubeId($inputLink);

            $duplicateLinkQuery = Modul::query();
            if ($ignoreModulId) {
                $duplicateLinkQuery->where('id_modul', '!=', $ignoreModulId);
            }

            $otherModuls = $duplicateLinkQuery->whereNotNull('file_materi')->get();

            foreach ($otherModuls as $other) {
                // Periksa kesamaan tautan URL eksak
                if ($other->tipe_file === 'link' && strcasecmp(trim($other->file_materi), $inputLink) === 0) {
                    throw ValidationException::withMessages([
                        'file_link' => "Tautan media ini sudah digunakan oleh modul '{$other->judul_modul}'. Setiap modul harus menggunakan media yang unik.",
                    ]);
                }

                // Periksa kesamaan YouTube ID (mencegah link yang sama beda format watch/youtu.be)
                if ($inputYoutubeId && $other->youtube_id && $other->youtube_id === $inputYoutubeId) {
                    throw ValidationException::withMessages([
                        'file_link' => "Video YouTube ini sudah digunakan pada modul '{$other->judul_modul}'. Silakan gunakan video materi yang berbeda.",
                    ]);
                }
            }
        }

        // 2. Validasi Berkas Fisik (file_upload)
        if ($request->hasFile('file_upload')) {
            $uploadedFile = $request->file('file_upload');
            $originalName = $uploadedFile->getClientOriginalName();
            $uploadedHash = md5_file($uploadedFile->getRealPath());

            $query = Modul::query();
            if ($ignoreModulId) {
                $query->where('id_modul', '!=', $ignoreModulId);
            }

            $otherModuls = $query->whereNotNull('file_materi')->where('tipe_file', '!=', 'link')->get();

            foreach ($otherModuls as $other) {
                $storedFileName = basename($other->file_materi);

                // Periksa apakah nama berkas asli sama (baik exact match atau setelah prefix timestamp)
                $strippedStoredName = preg_replace('/^\d+_/', '', $storedFileName);
                if (strcasecmp($storedFileName, $originalName) === 0 || strcasecmp($strippedStoredName, $originalName) === 0) {
                    throw ValidationException::withMessages([
                        'file_upload' => "Berkas dengan nama '{$originalName}' sudah digunakan oleh modul '{$other->judul_modul}'. Silakan gunakan berkas materi lain atau ubah nama berkas.",
                    ]);
                }

                // Periksa isi berkas fisik (MD5 hash) jika berkas ada di public storage
                if (Storage::disk('public')->exists($other->file_materi)) {
                    $otherFullPath = Storage::disk('public')->path($other->file_materi);
                    if (file_exists($otherFullPath) && md5_file($otherFullPath) === $uploadedHash) {
                        throw ValidationException::withMessages([
                            'file_upload' => "Berkas materi yang Anda unggah identik dengan berkas materi pada modul '{$other->judul_modul}'. Setiap modul harus menggunakan media materi yang unik.",
                        ]);
                    }
                }
            }
        }
    }

    /**
     * Helper ekstraksi YouTube ID dari string URL atau embed code
     */
    protected function extractYoutubeId(?string $url): ?string
    {
        if (!$url) return null;
        $raw = trim($url);
        if (preg_match('/src=["\']([^"\']+)["\']/', $raw, $srcMatch)) {
            $raw = $srcMatch[1];
        }
        if (preg_match('%(?:youtube(?:-nocookie)?\.com/(?:[^/]+/.+/|(?:v|e(?:mbed)?|live|shorts)/|.*[?&]v=)|youtu\.be/)([^"&?/\s]{11})%i', $raw, $match)) {
            return $match[1];
        }
        if (preg_match('/^[a-zA-Z0-9_-]{11}$/', $raw)) {
            return $raw;
        }
        return null;
    }

    // Menghapus data modul dan file fisik terkait dari storage
    public function destroy($id)
    {
        $modul = Modul::findOrFail($id);
        $judulModul = $modul->judul_modul;
        if (auth()->check()) {
            Gate::authorize('delete', $modul);
        }

        // Hapus file materi dari storage jika ada & bukan link eksternal
        if ($modul->file_materi && $modul->tipe_file !== 'link' && Storage::disk('public')->exists($modul->file_materi)) {
            Storage::disk('public')->delete($modul->file_materi);
        }

        // Hapus foto cover dari storage jika ada
        if ($modul->foto_modul && Storage::disk('public')->exists($modul->foto_modul)) {
            Storage::disk('public')->delete($modul->foto_modul);
        }

        $modul->delete();
        LogAktivitas::catat(auth()->user(), "Menghapus modul {$judulModul}.");

        return redirect()->route('admin.modul')->with('success', 'Modul berhasil dihapus.');
    }
    // API: mengambil semua modul
    public function apiIndex(Request $request)
    {
        $user = $request->user();
        $supportsPembuat = Schema::hasColumn('modul', 'id_pembuat')
            && Schema::hasTable('user');
        $relations = ['tipeModul', 'jenjang', 'quiz'];
        if (Schema::hasTable('tingkat_kelas')) {
            $relations[] = 'tingkatKelas';
        }
        if (Schema::hasTable('mapel')) {
            $relations[] = 'mapel';
        }
        if ($supportsPembuat) {
            $relations[] = 'pembuat';
        }
        $query = Modul::with($relations);

        if (Schema::hasTable('progres_modul_siswa')) {
            $query->withCount([
                'progresSiswa as jumlah_siswa' => function ($q) {
                    $q->select(DB::raw('count(distinct id_user)'));
                },
                'progresSiswa as jumlah_siswa_buka' => function ($q) {
                    $q->select(DB::raw('count(distinct id_user)'));
                },
                'progresSiswa as jumlah_siswa_selesai' => function ($q) {
                    $q->where('is_tuntas', true);
                },
            ]);
        }

        // Guru hanya mengelola modul miliknya sendiri
        if ($supportsPembuat && $user && $user->isGuru()) {
            $query->where('id_pembuat', $user->id_user);
        }

        // Siswa otomatis hanya dapat melihat modul published
        if ($user && $user->isSiswa()) {
            $query->published();
        }

        // Filter jenjang: utamakan request jika ada, jika siswa default ke jenjangnya sendiri
        if ($request->filled('jenjang') && $request->jenjang !== 'all' && $request->jenjang !== '0') {
            $query->where('id_jenjang', $request->jenjang);
        }

        if ($user && $user->isSiswa()) {
            $query->where(function ($sub) use ($user) {
                if ($user->id_jenjang) {
                    $sub->whereNull('id_jenjang')->orWhere('id_jenjang', $user->id_jenjang);
                } else {
                    $sub->whereNull('id_jenjang');
                }
            });
        }

        // Filter tingkat kelas: utamakan request jika ada, jika siswa default ke kelasnya atau konten umum sejenjang
        if ($request->filled('tingkat_kelas') && $request->tingkat_kelas !== 'all' && $request->tingkat_kelas !== '0') {
            $query->where('id_tingkat_kelas', $request->tingkat_kelas);
        }

        if ($user && $user->isSiswa()) {
            $query->where(function ($sub) use ($user) {
                $sub->whereNull('id_tingkat_kelas')
                    ->when($user->id_tingkat_kelas, fn ($grade) => $grade->orWhere('id_tingkat_kelas', $user->id_tingkat_kelas));
            });
        }

        if (Schema::hasColumn('modul', 'id_mapel') && $request->filled('mapel')) {
            $query->where('id_mapel', $request->mapel);
        }

        if ($request->filled('status')) {
            if ($request->status === 'published') {
                $query->published();
            } elseif ($request->status === 'draft') {
                $query->draft();
            }
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('judul_modul', 'like', "%{$search}%")
                  ->orWhere('file_materi', 'like', "%{$search}%");
            });
        }

        /** @var Collection<int, Modul> $modulCollection */
        $modulCollection = $query->latest()->get();
        $moduls = $modulCollection->map(function (Modul $modul) use ($user) {
            return $this->formatModuleResource($modul, $user);
        });

        return response()->json([
            'success' => true,
            'message' => 'Data modul berhasil diambil.',
            'data' => $moduls,
        ], 200);
    }

    // API: menampilkan detail modul
    public function apiShow(Request $request, $id)
    {
        $relations = ['tipeModul', 'jenjang', 'quiz', 'catatan', 'soalModul.pilihan'];
        if (Schema::hasTable('mapel')) {
            $relations[] = 'mapel';
        }
        if (Schema::hasColumn('modul', 'id_pembuat')
            && Schema::hasTable('user')) {
            $relations[] = 'pembuat';
        }
        $modul = Modul::with($relations)->find($id);

        if (!$modul) {
            return response()->json([
                'success' => false,
                'message' => 'Modul tidak ditemukan.',
            ], 404);
        }

        $user = $request->user();
        if ($user && $user->isSiswa() && !$this->studentCanAccessModule($user, $modul)) {
            return response()->json([
                'success' => false,
                'message' => 'Materi modul ini tidak tersedia untuk jenjang atau tingkat kelas Anda.',
            ], 403);
        }
        if ($user && $user->isSiswa() && $modul->isDraft()) {
            return response()->json([
                'success' => false,
                'message' => 'Modul ini masih dalam bentuk draf dan belum tersedia.',
            ], 403);
        }

        // Catat otomatis bahwa siswa telah membuka modul ini (sinkron dengan web SiswaController@materiVideo)
        if ($user && $user->isSiswa() && Schema::hasTable('progres_modul_siswa')) {
            ProgresModulSiswa::firstOrCreate(
                ['id_user' => $user->id_user, 'id_modul' => $modul->id_modul],
                [
                    'materi_selesai' => false,
                    'quiz_selesai' => false,
                    'quiz_lulus' => false,
                    'nilai_quiz' => 0,
                    'is_tuntas' => false,
                    'poin_didapat' => 0,
                ]
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Detail modul berhasil diambil.',
            'data' => $this->formatModuleResource($modul, $user),
        ], 200);
    }

    private function formatModuleResource(Modul $modul, $user = null): array
    {
        $progres = ($user && $user->isSiswa())
            ? ProgresModulSiswa::where('id_user', $user->id_user)->where('id_modul', $modul->id_modul)->first()
            : null;

        $jumlahSiswaBuka = isset($modul->jumlah_siswa_buka)
            ? (int) $modul->jumlah_siswa_buka
            : (Schema::hasTable('progres_modul_siswa')
                ? ProgresModulSiswa::where('id_modul', $modul->id_modul)->distinct('id_user')->count('id_user')
                : 0);

        $jumlahSiswaSelesai = isset($modul->jumlah_siswa_selesai)
            ? (int) $modul->jumlah_siswa_selesai
            : (Schema::hasTable('progres_modul_siswa')
                ? ProgresModulSiswa::where('id_modul', $modul->id_modul)->where('is_tuntas', true)->count()
                : 0);

        $totalSiswa = Schema::hasTable('user')
            ? User::where('id_tipeuser', 3)
                ->when($modul->id_jenjang, fn($q) => $q->where('id_jenjang', $modul->id_jenjang))
                ->when($modul->id_tingkat_kelas, fn($q) => $q->where('id_tingkat_kelas', $modul->id_tingkat_kelas))
                ->count()
            : 0;

        $fileUrl = null;
        if ($modul->file_materi) {
            if (filter_var($modul->file_materi, FILTER_VALIDATE_URL)) {
                $fileUrl = $modul->file_materi;
            } else {
                $fileUrl = asset('storage/' . ltrim($modul->file_materi, '/'));
            }
        }

        $fotoUrl = null;
        if ($modul->foto_modul) {
            $fotoUrl = asset('storage/' . ltrim($modul->foto_modul, '/'));
        }

        $soalModulData = [];
        if ($modul->relationLoaded('soalModul')) {
            $soalModulData = $modul->soalModul->map(function ($s) {
                return [
                    'id_soal' => (int) $s->id_soal,
                    'pertanyaan' => $s->pertanyaan,
                    'poin' => (int) ($s->poin ?: 10),
                    'urutan' => (int) ($s->urutan ?: 0),
                    'pilihan' => $s->pilihan->map(function ($p) {
                        return [
                            'id_pilihan' => (int) $p->id_pilihan,
                            'label' => $p->label,
                            'teks_pilihan' => $p->teks_pilihan,
                        ];
                    })->values()->all(),
                ];
            })->values()->all();
        }

        $catatanData = [];
        if ($modul->relationLoaded('catatan')) {
            $catatanData = $modul->catatan->map(function ($c) {
                return [
                    'id_catatan' => (int) $c->id_catatan,
                    'judul' => $c->judul,
                    'isi' => $c->isi,
                    'urutan' => (int) ($c->urutan ?: 0),
                ];
            })->values()->all();
        }

        return [
            'id_modul' => (int) $modul->id_modul,
            'judul_modul' => $modul->judul_modul,
            'file_materi' => $modul->file_materi,
            'file_url' => $fileUrl,
            'tipe_file' => $modul->tipe_file,
            'id_tipemodul' => $modul->id_tipemodul ? (int) $modul->id_tipemodul : null,
            'nama_tipe' => $modul->tipeModul->nama_tipe ?? ($modul->id_tipemodul == 2 ? 'PDF' : 'Video'),
            'id_jenjang' => $modul->id_jenjang ? (int) $modul->id_jenjang : null,
            'nama_jenjang' => $modul->jenjang->nama_tipe ?? $modul->jenjang->nama_jenjang ?? null,
            'id_tingkat_kelas' => $modul->id_tingkat_kelas ? (int) $modul->id_tingkat_kelas : null,
            'nama_tingkat_kelas' => ($modul->relationLoaded('tingkatKelas') && $modul->tingkatKelas) ? $modul->tingkatKelas->nama : null,
            'id_mapel' => $modul->id_mapel ? (int) $modul->id_mapel : null,
            'nama_mapel' => $modul->mapel->nama_mapel ?? null,
            'id_pembuat' => !empty($modul->id_pembuat) ? (int) $modul->id_pembuat : null,
            'nama_pembuat' => $modul->relationLoaded('pembuat') ? ($modul->pembuat?->nama ?? null) : null,
            'id_quiz' => $modul->id_quiz ? (int) $modul->id_quiz : null,
            'quiz' => $modul->quiz ? [
                'id_quiz' => (int) $modul->quiz->id_quiz,
                'judul' => $modul->quiz->judul,
                'durasi_total_menit' => $modul->quiz->durasi_total_menit,
            ] : null,
            'progressModul' => $modul->progressModul ?? 'Published',
            'is_draft' => $modul->isDraft(),
            'foto_modul' => $modul->foto_modul,
            'foto_url' => $fotoUrl,
            'poin_modul' => (int) ($modul->poin_modul ?: 50),
            'kkm_quiz' => (int) ($modul->kkm_quiz ?: 70),
            'is_video' => (bool) $modul->is_video,
            'is_pdf' => (bool) $modul->is_pdf,
            'youtube_id' => $modul->youtube_id,
            'youtube_embed_url' => $modul->youtube_embed_url,
            'soal_modul' => $soalModulData,
            'catatan' => $catatanData,
            'jumlah_siswa_buka' => $jumlahSiswaBuka,
            'jumlah_siswa_selesai' => $jumlahSiswaSelesai,
            'total_siswa' => $totalSiswa,
            'statistik_siswa' => [
                'jumlah_buka' => $jumlahSiswaBuka,
                'jumlah_selesai' => $jumlahSiswaSelesai,
                'total_siswa' => $totalSiswa,
            ],
            'progres' => $progres ? [
                'materi_selesai' => (bool) $progres->materi_selesai,
                'quiz_selesai' => (bool) $progres->quiz_selesai,
                'quiz_lulus' => (bool) $progres->quiz_lulus,
                'nilai_quiz' => (int) $progres->nilai_quiz,
                'is_tuntas' => (bool) $progres->is_tuntas,
                'poin_didapat' => (int) $progres->poin_didapat,
            ] : null,
        ];
    }

    // API: menyimpan data modul baru
    public function apiStore(Request $request)
    {
        if (auth()->check()) {
            Gate::authorize('create', Modul::class);
        }

        $request->validate([
            'judul_modul' => ['required', 'string', 'max:255', 'regex:/^[\pL\pN .-]+$/u'],
            'id_tipemodul' => 'required|integer',
            'id_jenjang' => 'required|integer',
            'id_tingkat_kelas' => [
                'required',
                'integer',
                Rule::exists('tingkat_kelas', 'id_tingkat')->where('id_jenjang', $request->input('id_jenjang')),
            ],
            'id_quiz' => 'nullable|integer|exists:quiz,id_quiz',
            'id_mapel' => 'nullable|integer',
            'file_upload' => 'nullable|file|mimes:pdf|max:2048',
            'file_link' => 'nullable|url',
            'foto_modul' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
        ], [
            'file_upload.max' => 'Ukuran berkas materi maksimal 2MB.',
        ]);
        $this->validateModuleMedia($request, (int) $request->input('id_tipemodul'));

        if ($request->filled('id_quiz')) {
            $quiz = Quiz::find($request->id_quiz);
            if ($quiz && $quiz->isDungeon()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Kuis bertipe Dungeon tidak dapat dikaitkan dengan modul.',
                ], 422);
            }
        }
        $this->validateLinkedQuizScope(
            $request->filled('id_quiz') ? (int) $request->input('id_quiz') : null,
            (int) $request->input('id_jenjang'),
            (int) $request->input('id_tingkat_kelas')
        );

        $pathFile = null;
        $tipeFile = null;

        if ($request->hasFile('file_upload')) {
            $file = $request->file('file_upload');
            $pathFile = $file->store('modul/files', 'public');
            $tipeFile = $file->getClientOriginalExtension();
        } elseif ($request->filled('file_link')) {
            $pathFile = $request->file_link;
            $tipeFile = 'link';
        }

        $pathFoto = null;
        if ($request->hasFile('foto_modul')) {
            $foto = $request->file('foto_modul');
            $pathFoto = $foto->store('modul/covers', 'public');
        }

        $modulData = [
            'judul_modul' => $request->judul_modul,
            'file_materi' => $pathFile,
            'tipe_file' => $tipeFile,
            'id_tipemodul' => $request->id_tipemodul,
            'id_jenjang' => $request->id_jenjang,
            'id_quiz' => $request->id_quiz ?: null,
            'progressModul' => 'Tersedia',
            'foto_modul' => $pathFoto,
        ];
        if (Schema::hasColumn('modul', 'id_mapel')) {
            $modulData['id_mapel'] = $request->id_mapel ?: null;
        }
        if (Schema::hasColumn('modul', 'id_tingkat_kelas')) {
            $modulData['id_tingkat_kelas'] = $request->id_tingkat_kelas ?: null;
        }
        if (Schema::hasColumn('modul', 'id_pembuat')) {
            $pembuatId = $this->resolvePembuatIdForStore($request);
            if ($pembuatId !== null) {
                $modulData['id_pembuat'] = $pembuatId;
            }
        }
        $modul = Modul::create($modulData);

        return response()->json([
            'success' => true,
            'message' => 'Modul berhasil ditambahkan.',
            'data' => $modul,
        ], 201);
    }

    // API: update data modul
    public function apiUpdate(Request $request, $id)
    {
        /** @var Modul|null $module */
        $module = Modul::query()->find($id);

        if (!$module) {
            return response()->json([
                'success' => false,
                'message' => 'Modul tidak ditemukan.',
            ], 404);
        }

        if (auth()->check()) {
            Gate::authorize('update', $module);
        }

        $request->validate([
            'judul_modul' => ['required', 'string', 'max:255', 'regex:/^[\pL\pN .-]+$/u'],
            'id_tipemodul' => 'required|integer',
            'id_jenjang' => 'required|integer',
            'id_tingkat_kelas' => [
                'required',
                'integer',
                Rule::exists('tingkat_kelas', 'id_tingkat')->where('id_jenjang', $request->input('id_jenjang')),
            ],
            'id_quiz' => 'nullable|integer|exists:quiz,id_quiz',
            'id_mapel' => 'nullable|integer',
            'file_upload' => 'nullable|file|mimes:pdf|max:2048',
            'file_link' => 'nullable|url',
            'foto_modul' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
        ], [
            'file_upload.max' => 'Ukuran berkas materi maksimal 2MB.',
        ]);
        $this->validateModuleMedia($request, (int) $request->input('id_tipemodul'), $module);

        if ($request->filled('id_quiz')) {
            $quiz = Quiz::find($request->id_quiz);
            if ($quiz && $quiz->isDungeon()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Kuis bertipe Dungeon tidak dapat dikaitkan dengan modul.',
                ], 422);
            }
        }
        $this->validateLinkedQuizScope(
            $request->filled('id_quiz') ? (int) $request->input('id_quiz') : null,
            (int) $request->input('id_jenjang'),
            (int) $request->input('id_tingkat_kelas')
        );

        $pathFile = $module->file_materi;
        $tipeFile = $module->tipe_file;

        if ($request->hasFile('file_upload')) {
            if ($module->file_materi && $module->tipe_file !== 'link' && Storage::disk('public')->exists($module->file_materi)) {
                Storage::disk('public')->delete($module->file_materi);
            }

            $file = $request->file('file_upload');
            $pathFile = $file->store('modul/files', 'public');
            $tipeFile = $file->getClientOriginalExtension();
        } elseif ($request->filled('file_link')) {
            if ($module->file_materi && $module->tipe_file !== 'link' && Storage::disk('public')->exists($module->file_materi)) {
                Storage::disk('public')->delete($module->file_materi);
            }
            $pathFile = $request->file_link;
            $tipeFile = 'link';
        }

        $pathFoto = $module->foto_modul;
        if ($request->hasFile('foto_modul')) {
            if ($module->foto_modul && Storage::disk('public')->exists($module->foto_modul)) {
                Storage::disk('public')->delete($module->foto_modul);
            }
            $foto = $request->file('foto_modul');
            $pathFoto = $foto->store('modul/covers', 'public');
        }

        $updateData = [
            'judul_modul' => $request->judul_modul,
            'file_materi' => $pathFile,
            'tipe_file' => $tipeFile,
            'id_tipemodul' => $request->id_tipemodul,
            'id_jenjang' => $request->id_jenjang,
            'id_quiz' => $request->id_quiz ?: null,
            'foto_modul' => $pathFoto,
        ];
        if (Schema::hasColumn('modul', 'id_mapel')) {
            $updateData['id_mapel'] = $request->id_mapel ?: null;
        }
        if (Schema::hasColumn('modul', 'id_tingkat_kelas')) {
            $updateData['id_tingkat_kelas'] = $request->id_tingkat_kelas ?: null;
        }
        $module->update($updateData);

        return response()->json([
            'success' => true,
            'message' => 'Modul berhasil diperbarui.',
            'data' => $module,
        ], 200);
    }

    // API: hapus modul
    public function apiDestroy($id)
    {
        /** @var Modul|null $modul */
        $modul = Modul::query()->find($id);

        if (!$modul) {
            return response()->json([
                'success' => false,
                'message' => 'Modul tidak ditemukan.',
            ], 404);
        }

        if (auth()->check()) {
            Gate::authorize('delete', $modul);
        }

        if ($modul->file_materi && $modul->tipe_file !== 'link' && Storage::disk('public')->exists($modul->file_materi)) {
            Storage::disk('public')->delete($modul->file_materi);
        }

        if ($modul->foto_modul && Storage::disk('public')->exists($modul->foto_modul)) {
            Storage::disk('public')->delete($modul->foto_modul);
        }

        $modul->delete();

        return response()->json([
            'success' => true,
            'message' => 'Modul berhasil dihapus.',
        ], 200);
    }
}
