<?php

namespace App\Http\Controllers;

use App\Models\AttendanceSession;
use App\Models\Jenjang;
use App\Models\LogPemindaian;
use App\Models\Mapel;
use App\Models\PresensiSiswa;
use App\Models\SesiPresensi;
use App\Models\TingkatKelas;
use App\Models\User;
use App\Services\AttendanceService;
use App\Services\PresensiSiswaService;
use App\Support\QrToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use LogicException;

class PresensiController extends Controller
{
    private const BATAS_GAGAL_PER_MENIT = 10;

    public function index(Request $request, AttendanceService $attendanceService)
    {
        Gate::authorize('viewAny', SesiPresensi::class);

        $user = $request->user();
        $hariIni = now()->toDateString();
        $sesiQuery = SesiPresensi::query()
            ->with(['jenjang', 'tingkatKelas', 'mapel', 'laporanHarian'])
            ->withCount([
                'presensiSiswa as total_siswa',
                'presensiSiswa as hadir_count' => fn ($query) => $query->where('status', 'hadir'),
            ]);

        if ($user->isGuru()) {
            $sesiQuery->where('id_guru', $user->id_user);
        }

        $sesiHariIni = (clone $sesiQuery)
            ->whereDate('tanggal', $hariIni)
            ->whereNotNull('id_jenjang')
            ->whereNotNull('id_tingkat_kelas')
            ->whereNotNull('id_mapel')
            ->orderByDesc('id_sesi')
            ->get();

        $rentang = $request->query('rentang') === 'bulan' ? 'bulan' : 'minggu';
        $hari = (int) $request->query('hari');
        $hari = $hari >= 1 && $hari <= 7 ? $hari : null;
        $mulai = $rentang === 'bulan'
            ? now()->subDays(30)->toDateString()
            : now()->startOfWeek(Carbon::MONDAY)->toDateString();

        $riwayat = (clone $sesiQuery)
            ->whereDate('tanggal', '>=', $mulai)
            ->whereDate('tanggal', '<', $hariIni)
            ->whereNotNull('id_jenjang')
            ->whereNotNull('id_tingkat_kelas')
            ->whereNotNull('id_mapel')
            ->orderByDesc('tanggal')
            ->orderByDesc('id_sesi')
            ->limit(300)
            ->get();

        if ($hari !== null) {
            $riwayat = $riwayat->filter(fn (SesiPresensi $sesi) => $sesi->tanggal->dayOfWeekIso === $hari)->values();
        }

        $activeTab = $user->isGuru()
            ? match ($request->query('tab')) {
                'pelaporan', 'guru' => 'pelaporan',
                'mentor', 'absen-mentor' => 'mentor',
                default => 'presensi',
            }
        : null;

        $laporanSesi = null;
        if ($user->isGuru()) {
            $laporanSesi = SesiPresensi::with([
                'jenjang',
                'tingkatKelas',
                'mapel',
                'laporanHarian.mapel',
                'laporanHarian.guru',
                'presensiSiswa',
            ])
                ->where('id_guru', $user->id_user)
                ->whereNotNull('id_jenjang')
                ->whereNotNull('id_tingkat_kelas')
                ->whereNotNull('id_mapel')
                ->orderByDesc('tanggal')
                ->orderByDesc('id_sesi')
                ->paginate(20, ['*'], 'laporan_page')
                ->withQueryString();
        }

        $adminPresensiTab = null;
        $attendanceSessions = null;
        if ($user->isAdmin()) {
            $adminPresensiTab = $request->query('tab') === 'guru' ? 'guru' : 'siswa';
            Gate::authorize('viewAny', AttendanceSession::class);
            $attendanceService->markExpired();
            if ($adminPresensiTab === 'guru') {
                $attendanceSessions = AttendanceSession::query()
                    ->withCount([
                        'records as hadir_count' => fn ($query) => $query->where('status', 'hadir'),
                        'records as terlambat_count' => fn ($query) => $query->where('status', 'terlambat'),
                    ])
                    ->orderByDesc('starts_at')
                    ->paginate(15)
                    ->withQueryString();
            }
        }

        return view('guru.presensi.index', [
            'sesiHariIni' => $sesiHariIni,
            'riwayatPerTanggal' => $riwayat->groupBy(fn (SesiPresensi $sesi) => $sesi->tanggal->toDateString()),
            'rentang' => $rentang,
            'hari' => $hari,
            'jenjangs' => Jenjang::orderBy('nama_tipe')->get(),
            'tingkatKelasList' => TingkatKelas::with('jenjang')->where('aktif', true)->orderBy('urutan')->get(),
            'mapelList' => Mapel::orderBy('nama_mapel')->get(),
            'activeTab' => $activeTab,
            'laporanSesi' => $laporanSesi,
            'adminPresensiTab' => $adminPresensiTab,
            'attendanceSessions' => $attendanceSessions,
        ]);
    }

    public function mulai(Request $request, PresensiSiswaService $presensiSiswaService)
    {
        Gate::authorize('viewAny', SesiPresensi::class);

        $data = $request->validate([
            'id_jenjang' => ['required', 'integer', 'exists:jenjang,id_jenjang'],
            'id_tingkat_kelas' => [
                'required',
                'integer',
                Rule::exists('tingkat_kelas', 'id_tingkat')->where(
                    fn ($query) => $query->where('id_jenjang', $request->input('id_jenjang'))->where('aktif', true)
                ),
            ],
            'id_mapel' => [
                'required',
                'integer',
                Rule::exists('mapel', 'id_mapel')->where(function ($query) use ($request) {
                    $query->where(function ($jenjang) use ($request) {
                        $jenjang->whereNull('id_jenjang')
                            ->orWhere('id_jenjang', $request->input('id_jenjang'));
                    });
                }),
            ],
        ], [
            'id_tingkat_kelas.exists' => 'Tingkat kelas tidak termasuk dalam jenjang yang dipilih atau sudah tidak aktif.',
            'id_mapel.exists' => 'Mata pelajaran tidak tersedia untuk jenjang yang dipilih.',
        ]);

        $scope = [
            'tanggal' => now()->startOfDay(),
            'id_jenjang' => (int) $data['id_jenjang'],
            'id_tingkat_kelas' => (int) $data['id_tingkat_kelas'],
            'id_mapel' => (int) $data['id_mapel'],
            'id_guru' => (int) $request->user()->id_user,
        ];

        $sesi = DB::transaction(function () use ($scope, $presensiSiswaService) {
            $sesi = SesiPresensi::firstOrCreate($scope, [
                'id_kelas' => null,
                'judul' => 'Presensi '.now()->locale('id')->translatedFormat('d F Y'),
                'pertemuan_ke' => null,
                'status' => 'buka',
            ]);

            if ($sesi->isBuka()) {
                $presensiSiswaService->sinkronkan($sesi);
            }

            return $sesi;
        });

        return redirect()->route('guru.presensi.scan', $sesi->id_sesi);
    }

    public function sesiAktif(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', SesiPresensi::class);

        $query = SesiPresensi::with(['jenjang', 'tingkatKelas', 'mapel'])
            ->withCount([
                'presensiSiswa as total_siswa',
                'presensiSiswa as hadir_count' => fn ($builder) => $builder->where('status', 'hadir'),
            ])
            ->whereDate('tanggal', now()->toDateString())
            ->where('status', 'buka')
            ->whereNotNull('id_jenjang')
            ->whereNotNull('id_tingkat_kelas')
            ->whereNotNull('id_mapel');

        if ($request->user()->isGuru()) {
            $query->where('id_guru', $request->user()->id_user);
        }

        $data = $query->orderByDesc('id_sesi')->get()->map(fn (SesiPresensi $sesi) => [
            'id_sesi' => (int) $sesi->id_sesi,
            'tanggal' => $sesi->tanggal?->toDateString(),
            'status' => $sesi->statusTampil(),
            'jenjang' => $sesi->jenjang?->nama_tipe,
            'tingkat_kelas' => $sesi->tingkatKelas?->nama,
            'mapel' => $sesi->mapel?->nama_mapel,
            'total_siswa' => (int) $sesi->total_siswa,
            'hadir' => (int) $sesi->hadir_count,
        ])->values();

        return response()->json(['success' => true, 'data' => $data]);
    }

    public function rekapApi($id_sesi, PresensiSiswaService $presensiSiswaService): JsonResponse
    {
        $sesi = SesiPresensi::with(['jenjang', 'tingkatKelas', 'mapel'])->findOrFail($id_sesi);
        Gate::authorize('view', $sesi);
        abort_if(! $sesi->id_jenjang || ! $sesi->id_tingkat_kelas || ! $sesi->id_mapel, 404);

        $baris = PresensiSiswa::with('siswa:id_user,nama,nisn')
            ->where('id_sesi_presensi', $sesi->id_sesi)
            ->orderBy('id_siswa')
            ->get()
            ->map(fn (PresensiSiswa $record) => [
                'id_siswa' => (int) $record->id_siswa,
                'nama' => $record->siswa?->nama,
                'nisn' => $record->siswa?->nisn,
                'status' => $record->status,
                'waktu_scan' => $record->waktu_scan?->format('H:i'),
                'keterangan' => $record->keterangan,
            ])
            ->values();

        return response()->json([
            'success' => true,
            'data' => [
                'sesi' => [
                    'id_sesi' => (int) $sesi->id_sesi,
                    'tanggal' => $sesi->tanggal?->toDateString(),
                    'status' => $sesi->statusTampil(),
                    'jenjang' => $sesi->jenjang?->nama_tipe,
                    'tingkat_kelas' => $sesi->tingkatKelas?->nama,
                    'mapel' => $sesi->mapel?->nama_mapel,
                ],
                'ringkasan' => $presensiSiswaService->ringkasan($sesi),
                'siswa' => $baris,
            ],
        ]);
    }

    public function scan($id, PresensiSiswaService $presensiSiswaService)
    {
        $sesi = SesiPresensi::with(['jenjang', 'tingkatKelas', 'mapel'])->findOrFail($id);
        Gate::authorize('scan', $sesi);
        abort_if(! $sesi->id_jenjang || ! $sesi->id_tingkat_kelas || ! $sesi->id_mapel, 404);

        if ($sesi->isBuka() && $sesi->isHariIni()) {
            $presensiSiswaService->sinkronkan($sesi);
        }

        if ($sesi->kedaluwarsa()) {
            return redirect()->route('guru.presensi.rekap', $sesi->id_sesi)
                ->withErrors(['sesi' => 'Sesi presensi ini sudah lewat tanggal. Riwayat dan status siswa tetap dapat dilihat.']);
        }

        $riwayat = LogPemindaian::with('siswa:id_user,nama')
            ->where('id_sesi', $sesi->id_sesi)
            ->orderByDesc('id_log')
            ->limit(10)
            ->get()
            ->map(fn ($log) => [
                'hasil' => $log->hasil,
                'nama' => $log->siswa?->nama,
                'waktu' => $log->created_at?->format('H:i:s'),
            ]);

        return view('guru.presensi.scan', [
            'sesi' => $sesi,
            'riwayat' => $riwayat,
            'baris' => $sesi->presensiSiswa()->with('siswa')->orderBy('id_siswa')->get(),
            'ringkasan' => $presensiSiswaService->ringkasan($sesi),
        ]);
    }

    public function prosesScan(Request $request, $id, PresensiSiswaService $presensiSiswaService): JsonResponse
    {
        $sesi = SesiPresensi::with(['jenjang', 'tingkatKelas'])->findOrFail($id);
        if (Gate::denies('scan', $sesi)) {
            return $this->balas('ditolak', 'Anda tidak memiliki akses untuk memindai sesi ini.', 403);
        }

        $guru = $request->user();
        $kunciGagal = 'scan-gagal:'.$guru->id_user;
        if (RateLimiter::tooManyAttempts($kunciGagal, self::BATAS_GAGAL_PER_MENIT)) {
            $detik = RateLimiter::availableIn($kunciGagal);

            return $this->balas('dibatasi', "Terlalu banyak QR tidak valid. Coba lagi dalam {$detik} detik.", 429);
        }

        $token = (string) $request->input('token', '');
        if (! $sesi->id_jenjang || ! $sesi->id_tingkat_kelas || ! $sesi->id_mapel) {
            return $this->balas('legacy', 'Sesi lama belum memiliki jenjang, tingkat kelas, dan mata pelajaran.', 422);
        }
        if (! $sesi->isBuka()) {
            $this->catat($request, $sesi, null, $token, 'sesi_ditutup');

            return $this->balas('sesi_ditutup', 'Sesi presensi ini sudah ditutup.', 422);
        }
        if (! $sesi->isHariIni()) {
            $this->catat($request, $sesi, null, $token, 'kedaluwarsa');

            return $this->balas('kedaluwarsa', 'Sesi presensi hanya bisa dipindai pada tanggal yang sama.', 422);
        }

        $uuid = QrToken::uuidDariPayload($token);
        if ($uuid === null) {
            RateLimiter::hit($kunciGagal, 60);
            $this->catat($request, $sesi, null, $token, 'tidak_valid');

            return $this->balas('tidak_valid', 'QR tidak dikenali. Pastikan yang dipindai adalah QR presensi Arava.', 422);
        }

        $siswa = User::where('qr_token', $uuid)->where('id_tipeuser', 3)->first();
        if (! $siswa) {
            RateLimiter::hit($kunciGagal, 60);
            $this->catat($request, $sesi, null, $token, 'tidak_valid');

            return $this->balas('tidak_valid', 'QR ini sudah tidak berlaku atau tidak terdaftar.', 422);
        }
        if (($siswa->status_akun ?? 'Aktif') === 'Nonaktif') {
            $this->catat($request, $sesi, $siswa->id_user, $token, 'tidak_aktif');

            return $this->balas('tidak_aktif', 'Akun siswa ini sedang nonaktif.', 422);
        }
        if ((int) $siswa->id_jenjang !== (int) $sesi->id_jenjang
            || (int) $siswa->id_tingkat_kelas !== (int) $sesi->id_tingkat_kelas) {
            $this->catat($request, $sesi, $siswa->id_user, $token, 'bukan_anggota');

            return $this->balas(
                'bukan_anggota',
                'Siswa terdaftar pada jenjang atau tingkat kelas yang berbeda dari sesi ini.',
                422
            );
        }

        $hasil = DB::transaction(function () use ($sesi, $siswa) {
            $record = PresensiSiswa::where('id_sesi_presensi', $sesi->id_sesi)
                ->where('id_siswa', $siswa->id_user)
                ->lockForUpdate()
                ->first();

            if (! $record) {
                return ['status' => 'belum_terdaftar'];
            }
            if ($record->status === 'hadir') {
                return ['status' => 'duplikat', 'waktu' => $record->waktu_scan];
            }

            $record->update([
                'status' => 'hadir',
                'waktu_scan' => now(),
                'keterangan' => null,
            ]);

            return ['status' => 'hadir', 'waktu' => $record->fresh()->waktu_scan];
        });

        if ($hasil['status'] === 'belum_terdaftar') {
            $this->catat($request, $sesi, $siswa->id_user, $token, 'bukan_anggota');

            return $this->balas('belum_terdaftar', 'Siswa belum terdaftar pada daftar peserta sesi. Buka kembali sesi untuk menyinkronkan peserta.', 422);
        }

        $this->catat($request, $sesi, $siswa->id_user, $token, $hasil['status']);
        $waktu = $hasil['waktu']?->format('H:i');
        $sesi->load(['jenjang', 'tingkatKelas']);

        return $this->balas(
            $hasil['status'],
            $hasil['status'] === 'duplikat' ? 'Siswa sudah absen.' : 'Kehadiran tercatat.',
            200,
            [
                'siswa' => ['nama' => $siswa->nama, 'jenjang' => $sesi->jenjang?->nama_tipe, 'kelas' => $sesi->tingkatKelas?->nama],
                'waktu' => $waktu,
                'ringkasan' => $presensiSiswaService->ringkasan($sesi),
            ]
        );
    }

    public function updateStatusSiswa(Request $request, $id, $idSiswa)
    {
        $sesi = SesiPresensi::findOrFail($id);
        Gate::authorize('update', $sesi);

        $data = $request->validate([
            'status' => ['required', Rule::in(['hadir', 'izin', 'sakit', 'alpa'])],
            'keterangan' => ['nullable', 'string', 'max:1000'],
        ]);

        $record = PresensiSiswa::where('id_sesi_presensi', $sesi->id_sesi)
            ->where('id_siswa', $idSiswa)
            ->firstOrFail();
        $record->update([
            'status' => $data['status'],
            'waktu_scan' => $data['status'] === 'hadir' ? now() : null,
            'keterangan' => $data['keterangan'] ?? null,
        ]);

        return back()->with('success', 'Status presensi siswa berhasil diperbarui.');
    }

    public function tutup($id)
    {
        $sesi = SesiPresensi::findOrFail($id);
        Gate::authorize('tutup', $sesi);

        $statusBelumAbsen = config('attendance.unmarked_status_when_session_closed');
        if (! in_array($statusBelumAbsen, ['alpa', 'belum_absen'], true)) {
            throw new LogicException('Pengaturan status presensi sesi ditutup harus alpa atau belum_absen.');
        }

        DB::transaction(function () use ($sesi, $statusBelumAbsen): void {
            $sesi->update(['status' => 'tutup']);
            if ($statusBelumAbsen === 'alpa') {
                PresensiSiswa::where('id_sesi_presensi', $sesi->id_sesi)
                    ->where('status', 'belum_absen')
                    ->update(['status' => 'alpa']);
            }
        });

        return redirect()->route('guru.presensi.rekap', $sesi->id_sesi)->with('success', 'Sesi presensi ditutup.');
    }

    public function buka($id, PresensiSiswaService $presensiSiswaService)
    {
        $sesi = SesiPresensi::findOrFail($id);
        Gate::authorize('reopen', $sesi);

        if (! $sesi->isHariIni()) {
            return redirect()->route('guru.presensi.rekap', $sesi->id_sesi)
                ->withErrors(['sesi' => 'Sesi yang sudah lewat tanggal tidak dapat dibuka kembali agar riwayat presensi tetap utuh.']);
        }

        DB::transaction(function () use ($sesi, $presensiSiswaService): void {
            $sesi->update(['status' => 'buka']);
            $presensiSiswaService->sinkronkan($sesi);
        });

        return redirect()->route('guru.presensi.scan', $sesi->id_sesi)->with('success', 'Sesi dibuka kembali dan daftar siswa disinkronkan.');
    }

    public function simpanNilai(Request $request, $id)
    {
        $sesi = SesiPresensi::findOrFail($id);
        Gate::authorize('update', $sesi);

        $data = $request->validate([
            'nilai' => ['nullable', 'array'],
            'nilai.*' => ['nullable', 'numeric', 'between:0,100'],
            'id_siswa_bintang' => [
                'nullable',
                'integer',
                Rule::exists('presensi_siswa', 'id_siswa')->where(
                    fn ($query) => $query->where('id_sesi_presensi', $sesi->id_sesi)->where('status', 'hadir')
                ),
            ],
        ]);

        DB::transaction(function () use ($data, $sesi): void {
            $idSiswaHadir = PresensiSiswa::where('id_sesi_presensi', $sesi->id_sesi)
                ->where('status', 'hadir')
                ->pluck('id_siswa')
                ->all();

            foreach ($data['nilai'] ?? [] as $idSiswa => $nilai) {
                if (! in_array((int) $idSiswa, $idSiswaHadir, true)) {
                    continue;
                }

                PresensiSiswa::where('id_sesi_presensi', $sesi->id_sesi)
                    ->where('id_siswa', $idSiswa)
                    ->update(['nilai' => $nilai === '' || $nilai === null ? null : $nilai]);
            }

            PresensiSiswa::where('id_sesi_presensi', $sesi->id_sesi)->update(['is_bintang' => false]);
            if (! empty($data['id_siswa_bintang'])) {
                PresensiSiswa::where('id_sesi_presensi', $sesi->id_sesi)
                    ->where('id_siswa', $data['id_siswa_bintang'])
                    ->where('status', 'hadir')
                    ->update(['is_bintang' => true]);
            }
        });

        return back()->with('success', 'Nilai dan siswa bintang berhasil disimpan.');
    }

    public function rekap($id, PresensiSiswaService $presensiSiswaService)
    {
        $sesi = SesiPresensi::with(['jenjang', 'tingkatKelas', 'mapel'])->findOrFail($id);
        Gate::authorize('view', $sesi);
        abort_if(! $sesi->id_jenjang || ! $sesi->id_tingkat_kelas || ! $sesi->id_mapel, 404);

        return view('guru.presensi.rekap', [
            'sesi' => $sesi,
            'baris' => $sesi->presensiSiswa()->with('siswa')->orderBy('id_siswa')->get(),
            'ringkasan' => $presensiSiswaService->ringkasan($sesi),
        ]);
    }

    private function catat(Request $request, SesiPresensi $sesi, ?int $idSiswa, string $token, string $hasil): void
    {
        LogPemindaian::create([
            'id_sesi' => $sesi->id_sesi,
            'id_guru' => $request->user()->id_user,
            'id_siswa' => $idSiswa,
            'token_hash' => $token !== '' ? QrToken::hash($token) : null,
            'hasil' => $hasil,
            'ip' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
            'created_at' => now(),
        ]);
    }

    private function balas(string $status, string $pesan, int $http, array $extra = []): JsonResponse
    {
        return response()->json(['status' => $status, 'pesan' => $pesan] + $extra, $http);
    }
}
