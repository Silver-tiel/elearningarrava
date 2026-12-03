<?php

namespace App\Http\Controllers;

use App\Models\LogAktivitas;
use App\Models\Mapel;
use App\Models\MasterReferensi;
use App\Models\Modul;
use App\Models\OrangtuaSiswa;
use App\Models\PilihanSoal;
use App\Models\ProgresModulSiswa;
use App\Models\Quiz;
use App\Models\Soal;
use App\Models\TingkatKelas;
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
        if (!$user || !$user->isAdmin() || !Schema::hasTable('pengguna')) {
            return collect();
        }

        return User::where('kode_tipe_pengguna', MasterReferensi::PERAN_GURU)
            ->orderBy('nama_pengguna')
            ->get();
    }

    private function studentCanAccessModule(User $student, Modul $module): bool
    {
        if ($module->kode_jenjang !== null
            && (string) $module->kode_jenjang !== (string) $student->kode_jenjang) {
            return false;
        }

        return $module->kode_tingkat_kelas === null
            || (string) $module->kode_tingkat_kelas === (string) $student->kode_tingkat_kelas;
    }

    private function resolvePembuatIdForStore(Request $request): ?string
    {
        $user = $request->user() ?? auth()->user();
        if (!$user) {
            return null;
        }
        if ($user->isGuru()) {
            return $user->id_pengguna;
        }
        if ($user->isAdmin() && $request->filled('id_pembuat')) {
            return (string) $request->input('id_pembuat');
        }

        return $user->id_pengguna;
    }

    private function normalizeModuleInputs(Request $request): void
    {
        if (!$request->has('kode_jenjang') && $request->has('id_jenjang')) {
            $request->merge(['kode_jenjang' => $request->input('id_jenjang')]);
        }
        if (!$request->has('kode_tingkat_kelas') && $request->has('id_tingkat_kelas')) {
            $request->merge(['kode_tingkat_kelas' => $request->input('id_tingkat_kelas')]);
        }
        if (!$request->has('kode_mapel') && $request->has('id_mapel')) {
            $request->merge(['kode_mapel' => $request->input('id_mapel')]);
        }
        if (!$request->has('kode_tipe_modul') && $request->has('id_tipemodul')) {
            $request->merge(['kode_tipe_modul' => $request->input('id_tipemodul')]);
        }
        if (!$request->has('kode_kuis') && $request->has('id_quiz')) {
            $request->merge(['kode_kuis' => $request->input('id_quiz')]);
        }
        if (!$request->has('kkm_kuis') && $request->has('kkm_quiz')) {
            $request->merge(['kkm_kuis' => $request->input('kkm_quiz')]);
        }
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

    private function validateModuleMedia(Request $request, ?string $kodeTipeModul, ?Modul $module = null): void
    {
        if (!in_array($kodeTipeModul, [MasterReferensi::MODUL_VIDEO, MasterReferensi::MODUL_PDF], true)) {
            throw ValidationException::withMessages([
                'kode_tipe_modul' => 'Pilih jenis materi Video atau PDF.',
            ]);
        }

        $fileLink = trim((string) $request->input('file_link', ''));
        $hasExistingPdf = $module
            && $module->kode_tipe_modul === MasterReferensi::MODUL_PDF
            && strtolower((string) $module->tipe_berkas) === 'pdf'
            && $module->berkas_materi
            && Storage::disk('public')->exists($module->berkas_materi);
        $hasExistingVideoLink = $module
            && $module->kode_tipe_modul === MasterReferensi::MODUL_VIDEO
            && in_array($module->tipe_berkas, ['tautan', 'video'], true)
            && $this->isYoutubeVideoUrl((string) $module->berkas_materi);

        if ($kodeTipeModul === MasterReferensi::MODUL_PDF) {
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

    private function validateLinkedQuizScope(?string $kodeKuis, string $kodeJenjang, string $kodeTingkatKelas): void
    {
        if (!$kodeKuis) {
            return;
        }

        $quiz = Quiz::find($kodeKuis);
        if (!$quiz) {
            throw ValidationException::withMessages([
                'kode_kuis' => 'Kuis yang dipilih tidak ditemukan.',
            ]);
        }
        if ($quiz->isDungeon()) {
            throw ValidationException::withMessages([
                'kode_kuis' => 'Kuis bertipe Dungeon tidak dapat dikaitkan dengan modul pembelajaran.',
            ]);
        }
        if ($quiz->kode_jenjang !== null && $quiz->kode_jenjang !== $kodeJenjang) {
            throw ValidationException::withMessages([
                'kode_kuis' => 'Jenjang kuis harus sama dengan jenjang modul.',
            ]);
        }
        if ($quiz->kode_tingkat_kelas !== null && $quiz->kode_tingkat_kelas !== $kodeTingkatKelas) {
            throw ValidationException::withMessages([
                'kode_kuis' => 'Tingkat kelas kuis harus sama dengan tingkat kelas modul.',
            ]);
        }
    }

    public function index(Request $request)
    {
        if (auth()->check()) {
            Gate::authorize('viewAny', Modul::class);
        }

        $relations = ['tipeModul', 'jenjang', 'quiz', 'tingkatKelas', 'mapel', 'pembuat'];
        $query = Modul::with($relations);

        if (Schema::hasTable('progres_modul_siswa')) {
            $query->withCount([
                'progresSiswa as jumlah_siswa' => function ($q) {
                    $q->select(DB::raw('count(distinct id_siswa)'));
                },
                'progresSiswa as jumlah_siswa_buka' => function ($q) {
                    $q->select(DB::raw('count(distinct id_siswa)'));
                },
                'progresSiswa as jumlah_siswa_selesai' => function ($q) {
                    $q->where('status_tuntas', true);
                },
            ]);
        }

        if ($request->user() && $request->user()->isGuru()) {
            $query->where('id_pembuat', $request->user()->id_pengguna);
        }

        $statusFilter = $request->query('status', 'all');
        if ($statusFilter === 'draft') {
            $query->draft();
        } elseif ($statusFilter === 'published') {
            $query->published();
        }

        $jenjangFilter = $request->query('jenjang', 'all');
        if ($jenjangFilter !== 'all' && $jenjangFilter !== '') {
            $query->where('kode_jenjang', $jenjangFilter);
        }

        $tingkatKelasFilter = $request->query('tingkat_kelas', 'all');
        if ($tingkatKelasFilter !== 'all' && $tingkatKelasFilter !== '') {
            $query->where('kode_tingkat_kelas', $tingkatKelasFilter);
        }

        $tipeFilter = $request->query('tipe', 'all');
        if ($tipeFilter !== 'all' && $tipeFilter !== '') {
            $query->where('kode_tipe_modul', $tipeFilter);
        }

        $mapelFilter = $request->query('mapel', 'all');
        if ($mapelFilter !== 'all' && $mapelFilter !== '') {
            $query->where('kode_mapel', $mapelFilter);
        }

        $search = trim((string) $request->query('q', ''));
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('judul_modul', 'like', '%' . $search . '%')
                    ->orWhereHas('jenjang', function ($j) use ($search) {
                        $j->where('nama_referensi', 'like', '%' . $search . '%');
                    })
                    ->orWhereHas('tipeModul', function ($t) use ($search) {
                        $t->where('nama_referensi', 'like', '%' . $search . '%');
                    })
                    ->orWhereHas('mapel', function ($m) use ($search) {
                        $m->where('nama_mapel', 'like', '%' . $search . '%');
                    });
            });
        }

        $sort = $request->query('sort', 'latest');
        $kodePdf = MasterReferensi::MODUL_PDF;
        $kodeVideo = MasterReferensi::MODUL_VIDEO;

        match ($sort) {
            'oldest' => $query->oldest('kode_modul'),
            'title_asc' => $query->orderBy('judul_modul', 'asc'),
            'title_desc' => $query->orderBy('judul_modul', 'desc'),
            'type_pdf' => $query->orderByRaw("CASE WHEN modul.kode_tipe_modul = ? THEN 0 ELSE 1 END", [$kodePdf])->latest('modul.kode_modul'),
            'type_video' => $query->orderByRaw("CASE WHEN modul.kode_tipe_modul = ? THEN 0 ELSE 1 END", [$kodeVideo])->latest('modul.kode_modul'),
            'type_asc' => $query->leftJoin('master_referensi', 'modul.kode_tipe_modul', '=', 'master_referensi.kode_referensi')
                ->orderBy('master_referensi.nama_referensi', 'asc')
                ->select('modul.*'),
            'type_desc' => $query->leftJoin('master_referensi', 'modul.kode_tipe_modul', '=', 'master_referensi.kode_referensi')
                ->orderBy('master_referensi.nama_referensi', 'desc')
                ->select('modul.*'),
            default => $query->latest('kode_modul'),
        };

        $moduls = $query->get();

        $totalModul = Modul::count();
        $totalPublished = Modul::published()->count();
        $totalDraft = Modul::draft()->count();

        $masterJenjang = MasterReferensi::jenjang()->orderBy('urutan')->get();
        $masterTipe = MasterReferensi::tipeModul()->orderBy('urutan')->get();
        $masterMapel = Mapel::orderBy('nama_mapel')->get();
        $masterTingkatKelas = TingkatKelas::with('jenjang')->where('status_aktif', true)->orderBy('urutan_tingkat')->get();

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

    public function create()
    {
        if (auth()->check()) {
            Gate::authorize('create', Modul::class);
        }

        $tipeModul = MasterReferensi::tipeModul()->orderBy('urutan')->get();
        $jenjang = MasterReferensi::jenjang()->orderBy('urutan')->get();
        $quizzes = Quiz::bukanDungeon()->with('jenjang')->orderBy('judul_kuis')->get();
        $mapelList = Mapel::orderBy('nama_mapel')->get();
        $tingkatKelasList = TingkatKelas::where('status_aktif', true)->orderBy('urutan_tingkat')->get();
        $guruUsers = $this->guruUsersForAssignment(auth()->user());

        return view('admin.modul.create', compact('tipeModul', 'jenjang', 'quizzes', 'mapelList', 'tingkatKelasList', 'guruUsers'));
    }

    public function store(Request $request)
    {
        if (auth()->check()) {
            Gate::authorize('create', Modul::class);
        }

        $this->normalizeModuleInputs($request);
        $isDraft = $request->input('action_type') === 'draft';

        $trimmedJudul = trim((string) $request->input('judul_modul'));
        $request->merge(['judul_modul' => $trimmedJudul]);

        $rules = [
            'judul_modul' => ['required', 'string', 'max:150', 'regex:/^[\pL\pN .-]+$/u', 'unique:modul,judul_modul'],
            'kode_jenjang' => ['required', 'string', Rule::exists('master_referensi', 'kode_referensi')->where('grup_referensi', MasterReferensi::GRUP_JENJANG)],
            'kode_tingkat_kelas' => [
                'required',
                'string',
                Rule::exists('tingkat_kelas', 'kode_tingkat_kelas')->where('kode_jenjang', $request->input('kode_jenjang')),
            ],
            'kode_mapel' => 'nullable|string|exists:mapel,kode_mapel',
            'id_pembuat' => 'nullable|string|exists:pengguna,id_pengguna',
            'kode_tipe_modul' => $isDraft ? 'nullable|string' : ['required', 'string', Rule::exists('master_referensi', 'kode_referensi')->where('grup_referensi', MasterReferensi::GRUP_TIPE_MODUL)],
            'kode_kuis' => 'nullable|string|exists:kuis,kode_kuis',
            'file_upload' => 'nullable|file|mimes:pdf|max:10240',
            'file_link' => 'nullable|url',
            'foto_modul' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'kkm_kuis' => 'nullable|integer|min:0|max:100',
            'poin_modul' => 'nullable|integer|min:0|max:1000',
        ];

        $messages = [
            'judul_modul.required' => 'Judul modul wajib diisi.',
            'judul_modul.regex' => 'Judul modul hanya boleh berisi huruf, angka, spasi, titik, dan tanda hubung.',
            'judul_modul.unique' => 'Judul modul sudah digunakan, gunakan judul yang lain.',
            'kode_jenjang.required' => 'Pilih jenjang pendidikan modul.',
            'kode_jenjang.exists' => 'Jenjang pendidikan yang dipilih tidak valid.',
            'kode_tipe_modul.required' => 'Pilih jenis materi modul.',
            'file_upload.mimes' => 'Berkas materi harus berformat PDF.',
            'file_upload.max' => 'Ukuran berkas materi maksimal 10MB.',
            'file_link.url' => 'Format tautan eksternal tidak valid.',
            'foto_modul.image' => 'Sampul modul harus berupa gambar.',
        ];

        $validated = $request->validate($rules, $messages);
        $this->validateModuleQuestions($request);
        $this->validateModuleMedia($request, $validated['kode_tipe_modul'] ?? null);

        $duplicateTitle = Modul::whereRaw('LOWER(TRIM(judul_modul)) = ?', [strtolower($trimmedJudul)])->first();
        if ($duplicateTitle) {
            throw ValidationException::withMessages([
                'judul_modul' => "Judul modul '{$trimmedJudul}' sudah digunakan oleh modul lain. Silakan gunakan judul yang berbeda.",
            ]);
        }

        $this->validateUniqueMedia($request);

        if (!empty($validated['kode_kuis'])) {
            $quiz = Quiz::find($validated['kode_kuis']);
            if ($quiz && $quiz->isDungeon()) {
                throw ValidationException::withMessages([
                    'kode_kuis' => 'Kuis bertipe Dungeon tidak dapat dikaitkan dengan modul pembelajaran.',
                ]);
            }
            if ($quiz && $quiz->kode_jenjang && $quiz->kode_jenjang !== $validated['kode_jenjang']) {
                $namaJenjangModul = MasterReferensi::find($validated['kode_jenjang'])?->nama_referensi ?? 'yang dipilih';
                $namaJenjangQuiz = $quiz->jenjang?->nama_referensi ?? 'lain';
                throw ValidationException::withMessages([
                    'kode_kuis' => "Kuis '{$quiz->judul_kuis}' berjenjang {$namaJenjangQuiz}. Modul ini berjenjang {$namaJenjangModul}. Kuis hanya dapat dikaitkan dengan modul yang memiliki jenjang yang sama.",
                ]);
            }
        }
        $this->validateLinkedQuizScope(
            $validated['kode_kuis'] ?? null,
            $validated['kode_jenjang'],
            $validated['kode_tingkat_kelas']
        );

        $pathFile = null;
        $tipeBerkas = null;

        if ($request->hasFile('file_upload')) {
            $file = $request->file('file_upload');
            $safeName = preg_replace('/[^a-zA-Z0-9_.-]/', '_', $file->getClientOriginalName());
            $pathFile = $file->storeAs('modul/files', time() . '_' . $safeName, 'public');
            $tipeBerkas = 'pdf';
        } elseif ($request->filled('file_link')) {
            $pathFile = $request->file_link;
            $tipeBerkas = 'tautan';
        }

        $pathFoto = null;
        if ($request->hasFile('foto_modul')) {
            $pathFoto = $request->file('foto_modul')->store('modul/covers', 'public');
        }

        $modulData = [
            'judul_modul' => $validated['judul_modul'],
            'berkas_materi' => $pathFile,
            'tipe_berkas' => $tipeBerkas,
            'kode_tipe_modul' => $validated['kode_tipe_modul'] ?? MasterReferensi::MODUL_VIDEO,
            'kode_jenjang' => $validated['kode_jenjang'],
            'kode_tingkat_kelas' => $validated['kode_tingkat_kelas'],
            'kode_mapel' => $validated['kode_mapel'] ?? null,
            'kode_kuis' => $validated['kode_kuis'] ?? null,
            'status_modul' => $isDraft ? 'Draf' : 'Tersedia',
            'foto_modul' => $pathFoto,
            'kkm_kuis' => $request->filled('kkm_kuis') ? (int) $request->kkm_kuis : 70,
            'poin_modul' => $request->filled('poin_modul') ? (int) $request->poin_modul : 50,
            'id_pembuat' => $this->resolvePembuatIdForStore($request),
        ];

        $modulBaru = Modul::create($modulData);

        $this->saveSoalModul($modulBaru, $request->input('soal'));
        LogAktivitas::catat(
            $request->user() ?? auth()->user(),
            ($isDraft ? 'Menyimpan draf' : 'Menerbitkan') . " modul {$modulBaru->judul_modul}."
        );

        return redirect()->route('admin.modul')->with('success', $isDraft ? 'Draf modul berhasil disimpan! 📝' : 'Modul pembelajaran berhasil ditambahkan & dipublikasikan! 🎉');
    }

    public function show(Request $request, $id)
    {
        $modul = Modul::with(['tipeModul', 'jenjang', 'quiz'])->findOrFail($id);

        if ($request->user()->isOrangtua()) {
            $siswa = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)
                ->whereIn('id_pengguna', OrangtuaSiswa::where('id_orangtua', $request->user()->id_pengguna)->select('id_siswa'))
                ->when($request->filled('siswa_id'), fn ($query) => $query->where('id_pengguna', $request->input('siswa_id')))
                ->where(function ($query) use ($modul) {
                    if ($modul->kode_jenjang === null) {
                        $query->whereNull('kode_jenjang');
                    } else {
                        $query->where('kode_jenjang', $modul->kode_jenjang);
                    }
                })
                ->when($modul->kode_tingkat_kelas !== null, fn ($query) => $query->where('kode_tingkat_kelas', $modul->kode_tingkat_kelas))
                ->first();

            abort_unless($siswa && $modul->isPublished(), 403, 'Modul ini tidak tersedia untuk anak Anda.');

            return view('modul.show', compact('modul', 'siswa'));
        }

        if ($modul->isDraft() && auth()->check() && !auth()->user()->isAdmin()) {
            return redirect()->route('siswa.modul')->withErrors([
                'modul' => 'Modul ini masih dalam bentuk draf dan belum tersedia untuk dipelajari.',
            ]);
        }

        if ($request->user()->isSiswa() && !$this->studentCanAccessModule($request->user(), $modul)) {
            abort(403, 'Modul ini tidak tersedia untuk jenjang atau tingkat kelas Anda.');
        }

        if ($request->user()->isAdmin() || $request->user()->isGuru()) {
            return view('modul.preview-admin', compact('modul'));
        }

        return view('modul.show', compact('modul'));
    }

    public function edit($id)
    {
        $module = Modul::with(['soalModul.pilihanSoal'])->findOrFail($id);
        if (auth()->check()) {
            Gate::authorize('update', $module);
        }

        $tipeModul = MasterReferensi::tipeModul()->orderBy('urutan')->get();
        $jenjang = MasterReferensi::jenjang()->orderBy('urutan')->get();
        $quizzes = Quiz::bukanDungeon()->with('jenjang')->orderBy('judul_kuis')->get();
        $mapelList = Mapel::orderBy('nama_mapel')->get();
        $tingkatKelasList = TingkatKelas::where('status_aktif', true)->orderBy('urutan_tingkat')->get();
        $guruUsers = $this->guruUsersForAssignment(auth()->user());

        return view('admin.modul.edit', compact('module', 'tipeModul', 'jenjang', 'quizzes', 'mapelList', 'tingkatKelasList', 'guruUsers'));
    }

    public function update(Request $request, $id)
    {
        $module = Modul::findOrFail($id);
        if (auth()->check()) {
            Gate::authorize('update', $module);
        }

        $this->normalizeModuleInputs($request);
        $isDraft = $request->input('action_type') === 'draft';

        $trimmedJudul = trim((string) $request->input('judul_modul'));
        $request->merge(['judul_modul' => $trimmedJudul]);

        $rules = [
            'judul_modul' => ['required', 'string', 'max:150', 'regex:/^[\pL\pN .-]+$/u', Rule::unique('modul', 'judul_modul')->ignore($module->kode_modul, 'kode_modul')],
            'kode_jenjang' => ['required', 'string', Rule::exists('master_referensi', 'kode_referensi')->where('grup_referensi', MasterReferensi::GRUP_JENJANG)],
            'kode_tingkat_kelas' => [
                'required',
                'string',
                Rule::exists('tingkat_kelas', 'kode_tingkat_kelas')->where('kode_jenjang', $request->input('kode_jenjang')),
            ],
            'kode_mapel' => 'nullable|string|exists:mapel,kode_mapel',
            'id_pembuat' => 'nullable|string|exists:pengguna,id_pengguna',
            'kode_tipe_modul' => $isDraft ? 'nullable|string' : ['required', 'string', Rule::exists('master_referensi', 'kode_referensi')->where('grup_referensi', MasterReferensi::GRUP_TIPE_MODUL)],
            'kode_kuis' => 'nullable|string|exists:kuis,kode_kuis',
            'file_upload' => 'nullable|file|mimes:pdf|max:10240',
            'file_link' => 'nullable|url',
            'foto_modul' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'kkm_kuis' => 'nullable|integer|min:0|max:100',
            'poin_modul' => 'nullable|integer|min:0|max:1000',
        ];

        $messages = [
            'judul_modul.required' => 'Judul modul wajib diisi.',
            'judul_modul.regex' => 'Judul modul hanya boleh berisi huruf, angka, spasi, titik, dan tanda hubung.',
            'judul_modul.unique' => 'Judul modul sudah digunakan oleh modul lain.',
            'kode_jenjang.required' => 'Pilih jenjang pendidikan modul.',
            'kode_jenjang.exists' => 'Jenjang pendidikan yang dipilih tidak valid.',
            'kode_tipe_modul.required' => 'Pilih jenis materi modul.',
            'file_upload.mimes' => 'Berkas materi harus berformat PDF.',
            'file_upload.max' => 'Ukuran berkas materi maksimal 10MB.',
            'file_link.url' => 'Format tautan eksternal tidak valid.',
            'foto_modul.image' => 'Sampul modul harus berupa gambar.',
        ];

        $validated = $request->validate($rules, $messages);
        $this->validateModuleQuestions($request);
        $this->validateModuleMedia($request, $validated['kode_tipe_modul'] ?? null, $module);

        $duplicateTitle = Modul::where('kode_modul', '!=', $module->kode_modul)
            ->whereRaw('LOWER(TRIM(judul_modul)) = ?', [strtolower($trimmedJudul)])
            ->first();

        if ($duplicateTitle) {
            throw ValidationException::withMessages([
                'judul_modul' => "Judul modul '{$trimmedJudul}' sudah digunakan oleh modul lain. Silakan gunakan judul yang berbeda.",
            ]);
        }

        $this->validateUniqueMedia($request, $module->kode_modul);

        if (!empty($validated['kode_kuis'])) {
            $quiz = Quiz::find($validated['kode_kuis']);
            if ($quiz && $quiz->isDungeon()) {
                throw ValidationException::withMessages([
                    'kode_kuis' => 'Kuis bertipe Dungeon tidak dapat dikaitkan dengan modul pembelajaran.',
                ]);
            }
            if ($quiz && $quiz->kode_jenjang && $quiz->kode_jenjang !== $validated['kode_jenjang']) {
                $namaJenjangModul = MasterReferensi::find($validated['kode_jenjang'])?->nama_referensi ?? 'yang dipilih';
                $namaJenjangQuiz = $quiz->jenjang?->nama_referensi ?? 'lain';
                throw ValidationException::withMessages([
                    'kode_kuis' => "Kuis '{$quiz->judul_kuis}' berjenjang {$namaJenjangQuiz}. Modul ini berjenjang {$namaJenjangModul}. Kuis hanya dapat dikaitkan dengan modul yang memiliki jenjang yang sama.",
                ]);
            }
        }
        $this->validateLinkedQuizScope(
            $validated['kode_kuis'] ?? null,
            $validated['kode_jenjang'],
            $validated['kode_tingkat_kelas']
        );

        $pathFile = $module->berkas_materi;
        $tipeBerkas = $module->tipe_berkas;

        if ($request->hasFile('file_upload')) {
            if ($module->berkas_materi && $module->tipe_berkas !== 'tautan' && Storage::disk('public')->exists($module->berkas_materi)) {
                Storage::disk('public')->delete($module->berkas_materi);
            }

            $file = $request->file('file_upload');
            $safeName = preg_replace('/[^a-zA-Z0-9_.-]/', '_', $file->getClientOriginalName());
            $pathFile = $file->storeAs('modul/files', time() . '_' . $safeName, 'public');
            $tipeBerkas = 'pdf';
        } elseif ($request->filled('file_link')) {
            if ($module->berkas_materi && $module->tipe_berkas !== 'tautan' && Storage::disk('public')->exists($module->berkas_materi)) {
                Storage::disk('public')->delete($module->berkas_materi);
            }
            $pathFile = $request->file_link;
            $tipeBerkas = 'tautan';
        }

        $pathFoto = $module->foto_modul;
        if ($request->hasFile('foto_modul')) {
            if ($module->foto_modul && Storage::disk('public')->exists($module->foto_modul)) {
                Storage::disk('public')->delete($module->foto_modul);
            }
            $pathFoto = $request->file('foto_modul')->store('modul/covers', 'public');
        }

        $updateData = [
            'judul_modul' => $validated['judul_modul'],
            'berkas_materi' => $pathFile,
            'tipe_berkas' => $tipeBerkas,
            'kode_tipe_modul' => $validated['kode_tipe_modul'] ?? $module->kode_tipe_modul ?? MasterReferensi::MODUL_VIDEO,
            'kode_jenjang' => $validated['kode_jenjang'],
            'kode_tingkat_kelas' => $validated['kode_tingkat_kelas'],
            'kode_mapel' => $validated['kode_mapel'] ?? null,
            'kode_kuis' => $validated['kode_kuis'] ?? null,
            'status_modul' => $isDraft ? 'Draf' : 'Tersedia',
            'foto_modul' => $pathFoto,
            'kkm_kuis' => $request->filled('kkm_kuis') ? (int) $request->kkm_kuis : ($module->kkm_kuis ?? 70),
            'poin_modul' => $request->filled('poin_modul') ? (int) $request->poin_modul : ($module->poin_modul ?? 50),
        ];
        if (auth()->user()?->isAdmin() && $request->has('id_pembuat')) {
            $updateData['id_pembuat'] = $request->filled('id_pembuat') ? (string) $request->input('id_pembuat') : null;
        }
        $module->update($updateData);

        $this->saveSoalModul($module, $request->input('soal'));
        LogAktivitas::catat(
            $request->user() ?? auth()->user(),
            ($isDraft ? 'Memperbarui draf' : 'Memperbarui') . " modul {$module->judul_modul}."
        );

        return redirect()->route('admin.modul')->with('success', $isDraft ? 'Draf modul berhasil diperbarui! 📝' : 'Modul pembelajaran berhasil diperbarui & dipublikasikan! 🎉');
    }

    protected function saveSoalModul(Modul $module, ?array $soalList): void
    {
        if ($soalList === null) {
            return;
        }

        $module->soalModul()->delete();

        $urutan = 1;
        foreach ($soalList as $s) {
            $pertanyaan = trim((string) ($s['pertanyaan'] ?? ''));
            if ($pertanyaan === '') {
                continue;
            }

            $pilihanList = $s['pilihan'] ?? [];
            $kunciIndex = (int) ($s['kunci'] ?? 0);
            $labels = ['A', 'B', 'C', 'D', 'E'];
            $jawabanBenar = $labels[$kunciIndex] ?? 'A';

            $soal = Soal::create([
                'kode_modul' => $module->kode_modul,
                'kode_jenjang' => $module->kode_jenjang,
                'kode_mapel' => $module->kode_mapel,
                'kode_jenis_soal' => MasterReferensi::SOAL_PG,
                'kategori_bank' => 'modul',
                'teks_pertanyaan' => $pertanyaan,
                'jawaban_benar' => $jawabanBenar,
                'poin_soal' => !empty($s['poin']) ? (int) $s['poin'] : 10,
                'urutan_soal' => $urutan++,
                'status_aktif' => true,
            ]);

            if (is_array($pilihanList)) {
                $pIdx = 0;
                foreach ($pilihanList as $p) {
                    $teks = is_array($p) ? trim((string) ($p['teks'] ?? '')) : trim((string) $p);
                    if ($teks === '') {
                        continue;
                    }

                    PilihanSoal::create([
                        'kode_soal' => $soal->kode_soal,
                        'label_pilihan' => $labels[$pIdx] ?? chr(65 + $pIdx),
                        'teks_pilihan' => $teks,
                        'status_benar' => ($pIdx === $kunciIndex),
                    ]);
                    $pIdx++;
                }
            }
        }
    }

    protected function validateUniqueMedia(Request $request, ?string $ignoreModulKode = null): void
    {
        if ($request->filled('file_link')) {
            $inputLink = trim((string) $request->file_link);
            $inputYoutubeId = $this->extractYoutubeId($inputLink);

            $duplicateLinkQuery = Modul::query();
            if ($ignoreModulKode) {
                $duplicateLinkQuery->where('kode_modul', '!=', $ignoreModulKode);
            }

            $otherModuls = $duplicateLinkQuery->whereNotNull('berkas_materi')->get();

            foreach ($otherModuls as $other) {
                if ($other->tipe_berkas === 'tautan' && strcasecmp(trim($other->berkas_materi), $inputLink) === 0) {
                    throw ValidationException::withMessages([
                        'file_link' => "Tautan media ini sudah digunakan oleh modul '{$other->judul_modul}'. Setiap modul harus menggunakan media yang unik.",
                    ]);
                }

                if ($inputYoutubeId && $other->youtube_id && $other->youtube_id === $inputYoutubeId) {
                    throw ValidationException::withMessages([
                        'file_link' => "Video YouTube ini sudah digunakan pada modul '{$other->judul_modul}'. Silakan gunakan video materi yang berbeda.",
                    ]);
                }
            }
        }

        if ($request->hasFile('file_upload')) {
            $uploadedFile = $request->file('file_upload');
            $originalName = $uploadedFile->getClientOriginalName();
            $uploadedHash = md5_file($uploadedFile->getRealPath());

            $query = Modul::query();
            if ($ignoreModulKode) {
                $query->where('kode_modul', '!=', $ignoreModulKode);
            }

            $otherModuls = $query->whereNotNull('berkas_materi')->where('tipe_berkas', '!=', 'tautan')->get();

            foreach ($otherModuls as $other) {
                $storedFileName = basename($other->berkas_materi);
                $strippedStoredName = preg_replace('/^\d+_/', '', $storedFileName);
                if (strcasecmp($storedFileName, $originalName) === 0 || strcasecmp($strippedStoredName, $originalName) === 0) {
                    throw ValidationException::withMessages([
                        'file_upload' => "Berkas dengan nama '{$originalName}' sudah digunakan oleh modul '{$other->judul_modul}'. Silakan gunakan berkas materi lain atau ubah nama berkas.",
                    ]);
                }

                if (Storage::disk('public')->exists($other->berkas_materi)) {
                    $otherFullPath = Storage::disk('public')->path($other->berkas_materi);
                    if (file_exists($otherFullPath) && md5_file($otherFullPath) === $uploadedHash) {
                        throw ValidationException::withMessages([
                            'file_upload' => "Berkas materi yang Anda unggah identik dengan berkas materi pada modul '{$other->judul_modul}'. Setiap modul harus menggunakan media materi yang unik.",
                        ]);
                    }
                }
            }
        }
    }

    protected function extractYoutubeId(?string $url): ?string
    {
        if (!$url) {
            return null;
        }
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

    public function destroy($id)
    {
        $modul = Modul::findOrFail($id);
        $judulModul = $modul->judul_modul;
        if (auth()->check()) {
            Gate::authorize('delete', $modul);
        }

        if ($modul->berkas_materi && $modul->tipe_berkas !== 'tautan' && Storage::disk('public')->exists($modul->berkas_materi)) {
            Storage::disk('public')->delete($modul->berkas_materi);
        }

        if ($modul->foto_modul && Storage::disk('public')->exists($modul->foto_modul)) {
            Storage::disk('public')->delete($modul->foto_modul);
        }

        $modul->delete();
        LogAktivitas::catat(auth()->user(), "Menghapus modul {$judulModul}.");

        return redirect()->route('admin.modul')->with('success', 'Modul berhasil dihapus.');
    }

    public function apiIndex(Request $request)
    {
        $user = $request->user();
        $relations = ['tipeModul', 'jenjang', 'quiz', 'tingkatKelas', 'mapel', 'pembuat'];
        $query = Modul::with($relations);

        if (Schema::hasTable('progres_modul_siswa')) {
            $query->withCount([
                'progresSiswa as jumlah_siswa' => function ($q) {
                    $q->select(DB::raw('count(distinct id_siswa)'));
                },
                'progresSiswa as jumlah_siswa_buka' => function ($q) {
                    $q->select(DB::raw('count(distinct id_siswa)'));
                },
                'progresSiswa as jumlah_siswa_selesai' => function ($q) {
                    $q->where('status_tuntas', true);
                },
            ]);
        }

        if ($user && $user->isGuru()) {
            $query->where('id_pembuat', $user->id_pengguna);
        }

        if ($user && $user->isSiswa()) {
            $query->published();
        }

        if ($request->filled('jenjang') && $request->jenjang !== 'all' && $request->jenjang !== '0') {
            $query->where('kode_jenjang', $request->jenjang);
        }

        if ($user && $user->isSiswa()) {
            $query->where(function ($sub) use ($user) {
                if ($user->kode_jenjang) {
                    $sub->whereNull('kode_jenjang')->orWhere('kode_jenjang', $user->kode_jenjang);
                } else {
                    $sub->whereNull('kode_jenjang');
                }
            });
        }

        if ($request->filled('tingkat_kelas') && $request->tingkat_kelas !== 'all' && $request->tingkat_kelas !== '0') {
            $query->where('kode_tingkat_kelas', $request->tingkat_kelas);
        }

        if ($user && $user->isSiswa()) {
            $query->where(function ($sub) use ($user) {
                $sub->whereNull('kode_tingkat_kelas')
                    ->when($user->kode_tingkat_kelas, fn ($grade) => $grade->orWhere('kode_tingkat_kelas', $user->kode_tingkat_kelas));
            });
        }

        if ($request->filled('mapel')) {
            $query->where('kode_mapel', $request->mapel);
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
                    ->orWhere('berkas_materi', 'like', "%{$search}%");
            });
        }

        /** @var Collection<int, Modul> $modulCollection */
        $modulCollection = $query->latest()->get();
        $moduls = $modulCollection->map(fn (Modul $modul) => $this->formatModuleResource($modul, $user));

        return response()->json([
            'success' => true,
            'message' => 'Data modul berhasil diambil.',
            'data' => $moduls,
        ], 200);
    }

    public function apiShow(Request $request, $id)
    {
        $relations = ['tipeModul', 'jenjang', 'quiz', 'catatan', 'soalModul.pilihanSoal', 'mapel', 'pembuat'];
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

        if ($user && $user->isSiswa() && Schema::hasTable('progres_modul_siswa')) {
            ProgresModulSiswa::firstOrCreate(
                ['id_siswa' => $user->id_pengguna, 'kode_modul' => $modul->kode_modul],
                [
                    'materi_selesai' => false,
                    'kuis_selesai' => false,
                    'kuis_lulus' => false,
                    'nilai_kuis' => 0,
                    'status_tuntas' => false,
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
            ? ProgresModulSiswa::where('id_siswa', $user->id_pengguna)->where('kode_modul', $modul->kode_modul)->first()
            : null;

        $jumlahSiswaBuka = isset($modul->jumlah_siswa_buka)
            ? (int) $modul->jumlah_siswa_buka
            : (Schema::hasTable('progres_modul_siswa')
                ? ProgresModulSiswa::where('kode_modul', $modul->kode_modul)->distinct('id_siswa')->count('id_siswa')
                : 0);

        $jumlahSiswaSelesai = isset($modul->jumlah_siswa_selesai)
            ? (int) $modul->jumlah_siswa_selesai
            : (Schema::hasTable('progres_modul_siswa')
                ? ProgresModulSiswa::where('kode_modul', $modul->kode_modul)->where('status_tuntas', true)->count()
                : 0);

        $totalSiswa = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)
            ->when($modul->kode_jenjang, fn ($q) => $q->where('kode_jenjang', $modul->kode_jenjang))
            ->when($modul->kode_tingkat_kelas, fn ($q) => $q->where('kode_tingkat_kelas', $modul->kode_tingkat_kelas))
            ->count();

        $fileUrl = null;
        if ($modul->berkas_materi) {
            $fileUrl = filter_var($modul->berkas_materi, FILTER_VALIDATE_URL)
                ? $modul->berkas_materi
                : asset('storage/' . ltrim($modul->berkas_materi, '/'));
        }

        $fotoUrl = $modul->foto_modul ? asset('storage/' . ltrim($modul->foto_modul, '/')) : null;

        $soalModulData = [];
        if ($modul->relationLoaded('soalModul')) {
            $soalModulData = $modul->soalModul->map(function (Soal $s) {
                return [
                    'kode_soal' => $s->kode_soal,
                    'teks_pertanyaan' => $s->teks_pertanyaan,
                    'poin_soal' => (int) ($s->poin_soal ?: 10),
                    'urutan_soal' => (int) ($s->urutan_soal ?: 0),
                    'pilihan' => $s->pilihanSoal->map(function ($p) {
                        return [
                            'id_pilihan' => (int) $p->id_pilihan,
                            'label_pilihan' => $p->label_pilihan,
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
                    'kode_catatan' => $c->kode_catatan,
                    'judul_catatan' => $c->judul_catatan,
                    'isi_catatan' => $c->isi_catatan,
                    'urutan_catatan' => (int) ($c->urutan_catatan ?: 0),
                ];
            })->values()->all();
        }

        return [
            'kode_modul' => $modul->kode_modul,
            'judul_modul' => $modul->judul_modul,
            'berkas_materi' => $modul->berkas_materi,
            'file_url' => $fileUrl,
            'tipe_berkas' => $modul->tipe_berkas,
            'kode_tipe_modul' => $modul->kode_tipe_modul,
            'nama_tipe' => $modul->tipeModul->nama_referensi ?? ($modul->kode_tipe_modul === MasterReferensi::MODUL_PDF ? 'PDF' : 'Video'),
            'kode_jenjang' => $modul->kode_jenjang,
            'nama_jenjang' => $modul->jenjang->nama_referensi ?? null,
            'kode_tingkat_kelas' => $modul->kode_tingkat_kelas,
            'nama_tingkat_kelas' => ($modul->relationLoaded('tingkatKelas') && $modul->tingkatKelas) ? $modul->tingkatKelas->nama_tingkat_kelas : null,
            'kode_mapel' => $modul->kode_mapel,
            'nama_mapel' => $modul->mapel->nama_mapel ?? null,
            'id_pembuat' => $modul->id_pembuat,
            'nama_pembuat' => $modul->relationLoaded('pembuat') ? ($modul->pembuat?->nama_pengguna ?? null) : null,
            'kode_kuis' => $modul->kode_kuis,
            'quiz' => $modul->quiz ? [
                'kode_kuis' => $modul->quiz->kode_kuis,
                'judul_kuis' => $modul->quiz->judul_kuis,
                'durasi_total_menit' => $modul->quiz->durasi_total_menit,
            ] : null,
            'status_modul' => $modul->status_modul ?? 'Tersedia',
            'is_draft' => $modul->isDraft(),
            'foto_modul' => $modul->foto_modul,
            'foto_url' => $fotoUrl,
            'poin_modul' => (int) ($modul->poin_modul ?: 50),
            'kkm_kuis' => (int) ($modul->kkm_kuis ?: 70),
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
                'kuis_selesai' => (bool) $progres->kuis_selesai,
                'kuis_lulus' => (bool) $progres->kuis_lulus,
                'nilai_kuis' => (int) $progres->nilai_kuis,
                'status_tuntas' => (bool) $progres->status_tuntas,
                'poin_didapat' => (int) $progres->poin_didapat,
            ] : null,
        ];
    }

    public function apiStore(Request $request)
    {
        if (auth()->check()) {
            Gate::authorize('create', Modul::class);
        }

        $this->normalizeModuleInputs($request);

        $request->validate([
            'judul_modul' => ['required', 'string', 'max:150', 'regex:/^[\pL\pN .-]+$/u'],
            'kode_tipe_modul' => ['required', 'string', Rule::exists('master_referensi', 'kode_referensi')->where('grup_referensi', MasterReferensi::GRUP_TIPE_MODUL)],
            'kode_jenjang' => ['required', 'string', Rule::exists('master_referensi', 'kode_referensi')->where('grup_referensi', MasterReferensi::GRUP_JENJANG)],
            'kode_tingkat_kelas' => [
                'required',
                'string',
                Rule::exists('tingkat_kelas', 'kode_tingkat_kelas')->where('kode_jenjang', $request->input('kode_jenjang')),
            ],
            'kode_kuis' => 'nullable|string|exists:kuis,kode_kuis',
            'kode_mapel' => 'nullable|string|exists:mapel,kode_mapel',
            'file_upload' => 'nullable|file|mimes:pdf|max:10240',
            'file_link' => 'nullable|url',
            'foto_modul' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
        ], [
            'file_upload.max' => 'Ukuran berkas materi maksimal 10MB.',
        ]);
        $this->validateModuleMedia($request, $request->input('kode_tipe_modul'));

        if ($request->filled('kode_kuis')) {
            $quiz = Quiz::find($request->input('kode_kuis'));
            if ($quiz && $quiz->isDungeon()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Kuis bertipe Dungeon tidak dapat dikaitkan dengan modul.',
                ], 422);
            }
        }
        $this->validateLinkedQuizScope(
            $request->input('kode_kuis'),
            $request->input('kode_jenjang'),
            $request->input('kode_tingkat_kelas')
        );

        $pathFile = null;
        $tipeBerkas = null;

        if ($request->hasFile('file_upload')) {
            $file = $request->file('file_upload');
            $pathFile = $file->store('modul/files', 'public');
            $tipeBerkas = 'pdf';
        } elseif ($request->filled('file_link')) {
            $pathFile = $request->file_link;
            $tipeBerkas = 'tautan';
        }

        $pathFoto = $request->hasFile('foto_modul') ? $request->file('foto_modul')->store('modul/covers', 'public') : null;

        $modul = Modul::create([
            'judul_modul' => $request->input('judul_modul'),
            'berkas_materi' => $pathFile,
            'tipe_berkas' => $tipeBerkas,
            'kode_tipe_modul' => $request->input('kode_tipe_modul'),
            'kode_jenjang' => $request->input('kode_jenjang'),
            'kode_tingkat_kelas' => $request->input('kode_tingkat_kelas'),
            'kode_mapel' => $request->input('kode_mapel'),
            'kode_kuis' => $request->input('kode_kuis'),
            'status_modul' => 'Tersedia',
            'foto_modul' => $pathFoto,
            'id_pembuat' => $this->resolvePembuatIdForStore($request),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Modul berhasil ditambahkan.',
            'data' => $modul,
        ], 201);
    }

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

        $this->normalizeModuleInputs($request);

        $request->validate([
            'judul_modul' => ['required', 'string', 'max:150', 'regex:/^[\pL\pN .-]+$/u'],
            'kode_tipe_modul' => ['required', 'string', Rule::exists('master_referensi', 'kode_referensi')->where('grup_referensi', MasterReferensi::GRUP_TIPE_MODUL)],
            'kode_jenjang' => ['required', 'string', Rule::exists('master_referensi', 'kode_referensi')->where('grup_referensi', MasterReferensi::GRUP_JENJANG)],
            'kode_tingkat_kelas' => [
                'required',
                'string',
                Rule::exists('tingkat_kelas', 'kode_tingkat_kelas')->where('kode_jenjang', $request->input('kode_jenjang')),
            ],
            'kode_kuis' => 'nullable|string|exists:kuis,kode_kuis',
            'kode_mapel' => 'nullable|string|exists:mapel,kode_mapel',
            'file_upload' => 'nullable|file|mimes:pdf|max:10240',
            'file_link' => 'nullable|url',
            'foto_modul' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
        ], [
            'file_upload.max' => 'Ukuran berkas materi maksimal 10MB.',
        ]);
        $this->validateModuleMedia($request, $request->input('kode_tipe_modul'), $module);

        if ($request->filled('kode_kuis')) {
            $quiz = Quiz::find($request->input('kode_kuis'));
            if ($quiz && $quiz->isDungeon()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Kuis bertipe Dungeon tidak dapat dikaitkan dengan modul.',
                ], 422);
            }
        }
        $this->validateLinkedQuizScope(
            $request->input('kode_kuis'),
            $request->input('kode_jenjang'),
            $request->input('kode_tingkat_kelas')
        );

        $pathFile = $module->berkas_materi;
        $tipeBerkas = $module->tipe_berkas;

        if ($request->hasFile('file_upload')) {
            if ($module->berkas_materi && $module->tipe_berkas !== 'tautan' && Storage::disk('public')->exists($module->berkas_materi)) {
                Storage::disk('public')->delete($module->berkas_materi);
            }

            $file = $request->file('file_upload');
            $pathFile = $file->store('modul/files', 'public');
            $tipeBerkas = 'pdf';
        } elseif ($request->filled('file_link')) {
            if ($module->berkas_materi && $module->tipe_berkas !== 'tautan' && Storage::disk('public')->exists($module->berkas_materi)) {
                Storage::disk('public')->delete($module->berkas_materi);
            }
            $pathFile = $request->file_link;
            $tipeBerkas = 'tautan';
        }

        $pathFoto = $module->foto_modul;
        if ($request->hasFile('foto_modul')) {
            if ($module->foto_modul && Storage::disk('public')->exists($module->foto_modul)) {
                Storage::disk('public')->delete($module->foto_modul);
            }
            $pathFoto = $request->file('foto_modul')->store('modul/covers', 'public');
        }

        $module->update([
            'judul_modul' => $request->input('judul_modul'),
            'berkas_materi' => $pathFile,
            'tipe_berkas' => $tipeBerkas,
            'kode_tipe_modul' => $request->input('kode_tipe_modul'),
            'kode_jenjang' => $request->input('kode_jenjang'),
            'kode_tingkat_kelas' => $request->input('kode_tingkat_kelas'),
            'kode_mapel' => $request->input('kode_mapel'),
            'kode_kuis' => $request->input('kode_kuis'),
            'foto_modul' => $pathFoto,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Modul berhasil diperbarui.',
            'data' => $module,
        ], 200);
    }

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

        if ($modul->berkas_materi && $modul->tipe_berkas !== 'tautan' && Storage::disk('public')->exists($modul->berkas_materi)) {
            Storage::disk('public')->delete($modul->berkas_materi);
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
