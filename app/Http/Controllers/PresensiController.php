<?php

namespace App\Http\Controllers;

use App\Models\LogPemindaian;
use App\Models\JadwalGuru;
use App\Models\Kelas;
use App\Models\Mapel;
use App\Models\MasterReferensi;
use App\Models\Presensi;
use App\Models\PresensiGuru;
use App\Models\SesiPresensi;
use App\Models\User;
use App\Services\AttendanceService;
use App\Services\PresensiGuruService;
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

    public function index(
        Request $request,
        AttendanceService $attendanceService,
        PresensiGuruService $presensiGuruService,
        PresensiSiswaService $presensiSiswaService
    ) {
        Gate::authorize('viewAny', SesiPresensi::class);

        $user = $request->user();
        $hariIni = now()->toDateString();
        $presensiSiswaService->generateFromJadwal(
            now(),
            $user->isGuru() ? $user->id_pengguna : null
        );
        $sesiQuery = SesiPresensi::query()
            ->siswaSessions()
            ->with([
                'jenjang',
                'tingkatKelas',
                'mapel',
                'kelas:kode_kelas,nama_kelas',
                'guru:id_pengguna,nama_pengguna',
            ])
            ->withCount([
                'presensi as total_siswa',
                'presensi as hadir_count' => fn ($query) => $query->where('status_kehadiran', 'hadir'),
            ]);

        if ($user->isGuru()) {
            $sesiQuery->where('id_guru', $user->id_pengguna);
        }

        $sesiHariIni = (clone $sesiQuery)
            ->whereDate('tanggal_sesi', $hariIni)
            ->whereNotNull('kode_jenjang')
            ->whereNotNull('kode_tingkat_kelas')
            ->whereNotNull('kode_mapel')
            ->orderByDesc('kode_sesi')
            ->get();

        $rentang = $request->query('rentang') === 'bulan' ? 'bulan' : 'minggu';
        $hari = (int) $request->query('hari');
        $hari = $hari >= 1 && $hari <= 7 ? $hari : null;
        $mulai = $rentang === 'bulan'
            ? now()->subDays(30)->toDateString()
            : now()->startOfWeek(Carbon::MONDAY)->toDateString();

        $riwayat = (clone $sesiQuery)
            ->whereDate('tanggal_sesi', '>=', $mulai)
            ->whereDate('tanggal_sesi', '<', $hariIni)
            ->whereNotNull('kode_jenjang')
            ->whereNotNull('kode_tingkat_kelas')
            ->whereNotNull('kode_mapel')
            ->orderByDesc('tanggal_sesi')
            ->orderByDesc('kode_sesi')
            ->limit(300)
            ->get();

        if ($hari !== null) {
            $riwayat = $riwayat->filter(fn (SesiPresensi $sesi) => $sesi->tanggal_sesi->dayOfWeekIso === $hari)->values();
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
            $laporanSesi = SesiPresensi::siswaSessions()
                ->with(['kelas', 'jenjang', 'tingkatKelas', 'mapel', 'guru', 'presensi'])
                ->where('id_guru', $user->id_pengguna)
                ->whereNotNull('kode_jenjang')
                ->whereNotNull('kode_tingkat_kelas')
                ->whereNotNull('kode_mapel')
                ->orderByDesc('tanggal_sesi')
                ->orderByDesc('kode_sesi')
                ->paginate(20, ['*'], 'laporan_page')
                ->withQueryString();
        }

        $adminPresensiTab = null;
        $presensiHariIni = null;
        $tanggalPresensiGuru = null;
        $kelasList = null;
        $jadwalList = null;
        $jadwalEdit = null;
        $tanggalJadwal = null;
        $guruList = null;
        $mapelList = null;
        if ($user->isAdmin()) {
            $adminPresensiTab = in_array($request->query('tab'), ['kelas', 'guru'], true)
                ? $request->query('tab')
                : 'siswa';
            Gate::authorize('viewAny', SesiPresensi::class);
            $attendanceService->markExpired();
            if ($adminPresensiTab === 'kelas') {
                Gate::authorize('kelola-sistem');
                $filters = $request->validate([
                    'tanggal_jadwal' => ['nullable', 'date_format:Y-m-d'],
                ]);
                $tanggalJadwal = $filters['tanggal_jadwal'] ?? $hariIni;
                $kelasList = Kelas::with(['jenjang', 'tingkatKelas', 'guru'])
                    ->withCount([
                        'guru',
                        'jadwalGuru as jadwal_aktif_count' => fn ($query) => $query->where('status_aktif', true),
                    ])
                    ->orderByDesc('status_aktif')
                    ->orderByDesc('tahun_ajaran')
                    ->orderBy('nama_kelas')
                    ->get();
                $kelasList->each(fn (Kelas $kelas) => $kelas->setAttribute('peserta_count', $kelas->anggota()->count()));
                $jadwalList = JadwalGuru::with([
                    'kelas.tingkatKelas',
                    'guru:id_pengguna,nama_pengguna',
                    'mapel:kode_mapel,nama_mapel',
                ])
                    ->whereDate('tanggal_sesi', $tanggalJadwal)
                    ->orderBy('nomor_sesi')
                    ->orderBy('kode_tingkat_kelas')
                    ->get();
                $jadwalEdit = $request->filled('edit_jadwal')
                    ? JadwalGuru::with(['kelas.tingkatKelas', 'guru', 'mapel'])
                        ->where('kode_jadwal_guru', $request->query('edit_jadwal'))
                        ->where('status_aktif', true)
                        ->first()
                    : null;
                $guruList = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_GURU)
                    ->orderBy('nama_pengguna')
                    ->get(['id_pengguna', 'nama_pengguna']);
                $mapelList = Mapel::orderBy('nama_mapel')->get(['kode_mapel', 'kode_jenjang', 'nama_mapel']);
            } elseif ($adminPresensiTab === 'guru') {
                $tanggalPresensiGuru = now();
                $presensiGuruService->generateForDate($tanggalPresensiGuru);
                $presensiGuruService->finalizePastOccurrences($tanggalPresensiGuru);
                $presensiHariIni = PresensiGuru::with([
                    'guru:id_pengguna,nama_pengguna',
                    'dikorektor:id_pengguna,nama_pengguna',
                    'jadwalGuru.kelas:kode_kelas,nama_kelas,kode_tingkat_kelas',
                    'jadwalGuru.mapel:kode_mapel,nama_mapel',
                ])
                    ->whereDate('tanggal_sesi', $hariIni)
                    ->orderBy('waktu_mulai_rencana')
                    ->paginate(30)
                    ->withQueryString();
            }
        }

        return view('guru.presensi.index', [
            'sesiHariIni' => $sesiHariIni,
            'riwayatPerTanggal' => $riwayat->groupBy(fn (SesiPresensi $sesi) => $sesi->tanggal_sesi->toDateString()),
            'rentang' => $rentang,
            'hari' => $hari,
            'activeTab' => $activeTab,
            'laporanSesi' => $laporanSesi,
            'adminPresensiTab' => $adminPresensiTab,
            'presensiHariIni' => $presensiHariIni,
            'tanggalPresensiGuru' => $tanggalPresensiGuru,
            'kelasList' => $kelasList,
            'jadwalList' => $jadwalList,
            'jadwalEdit' => $jadwalEdit,
            'tanggalJadwal' => $tanggalJadwal,
            'guruList' => $guruList,
            'mapelList' => $mapelList,
        ]);
    }

    public function sesiAktif(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', SesiPresensi::class);

        $query = SesiPresensi::siswaSessions()
            ->with(['jenjang', 'tingkatKelas', 'mapel'])
            ->withCount([
                'presensi as total_siswa',
                'presensi as hadir_count' => fn ($builder) => $builder->where('status_kehadiran', 'hadir'),
            ])
            ->whereDate('tanggal_sesi', now()->toDateString())
            ->where('status_sesi', 'buka')
            ->whereNotNull('kode_jenjang')
            ->whereNotNull('kode_tingkat_kelas')
            ->whereNotNull('kode_mapel');

        if ($request->user()->isGuru()) {
            $query->where('id_guru', $request->user()->id_pengguna);
        }

        $data = $query->orderByDesc('kode_sesi')->get()->map(fn (SesiPresensi $sesi) => [
            'kode_sesi' => $sesi->kode_sesi,
            'tanggal_sesi' => $sesi->tanggal_sesi?->toDateString(),
            'status' => $sesi->statusTampil(),
            'jenjang' => $sesi->jenjang?->nama_referensi,
            'tingkat_kelas' => $sesi->tingkatKelas?->nama_tingkat_kelas,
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
        abort_if(! $sesi->kode_jenjang || ! $sesi->kode_tingkat_kelas || ! $sesi->kode_mapel, 404);

        $baris = Presensi::with('siswa:id_pengguna,nama_pengguna,nisn')
            ->where('kode_sesi', $sesi->kode_sesi)
            ->orderBy('id_siswa')
            ->get()
            ->map(fn (Presensi $record) => [
                'id_siswa' => $record->id_siswa,
                'nama' => $record->siswa?->nama_pengguna,
                'nisn' => $record->siswa?->nisn,
                'status' => $record->status_kehadiran,
                'waktu_scan' => $record->waktu_scan?->format('H:i'),
                'keterangan' => $record->keterangan_presensi,
            ])
            ->values();

        return response()->json([
            'success' => true,
            'data' => [
                'sesi' => [
                    'kode_sesi' => $sesi->kode_sesi,
                    'tanggal_sesi' => $sesi->tanggal_sesi?->toDateString(),
                    'status' => $sesi->statusTampil(),
                    'jenjang' => $sesi->jenjang?->nama_referensi,
                    'tingkat_kelas' => $sesi->tingkatKelas?->nama_tingkat_kelas,
                    'mapel' => $sesi->mapel?->nama_mapel,
                ],
                'ringkasan' => $presensiSiswaService->ringkasan($sesi),
                'siswa' => $baris,
            ],
        ]);
    }

    public function scan($id, PresensiSiswaService $presensiSiswaService)
    {
        $sesi = SesiPresensi::with(['kelas', 'jenjang', 'tingkatKelas', 'mapel'])->findOrFail($id);
        Gate::authorize('scan', $sesi);
        abort_if(! $sesi->kode_jenjang || ! $sesi->kode_tingkat_kelas || ! $sesi->kode_mapel, 404);

        if ($sesi->isBuka() && $sesi->isHariIni()) {
            $presensiSiswaService->sinkronkan($sesi);
        }

        if ($sesi->kedaluwarsa()) {
            return redirect()->route('guru.presensi.rekap', $sesi->kode_sesi)
                ->withErrors(['sesi' => 'Sesi presensi ini sudah lewat tanggal. Riwayat dan status siswa tetap dapat dilihat.']);
        }

        $riwayat = LogPemindaian::with('siswa:id_pengguna,nama_pengguna')
            ->where('kode_sesi', $sesi->kode_sesi)
            ->orderByDesc('id_log_pemindaian')
            ->limit(10)
            ->get()
            ->map(fn ($log) => [
                'hasil' => $log->hasil_pemindaian,
                'nama' => $log->siswa?->nama_pengguna,
                'waktu' => $log->created_at?->format('H:i:s'),
            ]);

        return view('guru.presensi.scan', [
            'sesi' => $sesi,
            'riwayat' => $riwayat,
            'baris' => $sesi->presensi()->with('siswa')->orderBy('id_siswa')->get(),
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
        $kunciGagal = 'scan-gagal:'.$guru->id_pengguna;
        if (RateLimiter::tooManyAttempts($kunciGagal, self::BATAS_GAGAL_PER_MENIT)) {
            $detik = RateLimiter::availableIn($kunciGagal);

            return $this->balas('dibatasi', "Terlalu banyak QR tidak valid. Coba lagi dalam {$detik} detik.", 429);
        }

        $token = (string) $request->input('token', '');
        if (! $sesi->kode_jenjang || ! $sesi->kode_tingkat_kelas || ! $sesi->kode_mapel) {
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

        $siswa = User::where('token_qr', $uuid)->where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)->first();
        if (! $siswa) {
            RateLimiter::hit($kunciGagal, 60);
            $this->catat($request, $sesi, null, $token, 'tidak_valid');

            return $this->balas('tidak_valid', 'QR ini sudah tidak berlaku atau tidak terdaftar.', 422);
        }
        if (($siswa->status_akun ?? 'Aktif') === 'Nonaktif') {
            $this->catat($request, $sesi, $siswa->id_pengguna, $token, 'tidak_aktif');

            return $this->balas('tidak_aktif', 'Akun siswa ini sedang nonaktif.', 422);
        }
        if ((string) $siswa->kode_jenjang !== (string) $sesi->kode_jenjang
            || (string) $siswa->kode_tingkat_kelas !== (string) $sesi->kode_tingkat_kelas) {
            $this->catat($request, $sesi, $siswa->id_pengguna, $token, 'bukan_anggota');

            return $this->balas(
                'bukan_anggota',
                'Siswa terdaftar pada jenjang atau tingkat kelas yang berbeda dari sesi ini.',
                422
            );
        }

        $hasil = DB::transaction(function () use ($sesi, $siswa, $guru) {
            $record = Presensi::where('kode_sesi', $sesi->kode_sesi)
                ->where('id_siswa', $siswa->id_pengguna)
                ->lockForUpdate()
                ->first();

            if (! $record) {
                return ['status' => 'belum_terdaftar'];
            }
            if ($record->status_kehadiran === 'hadir') {
                return ['status' => 'duplikat', 'waktu' => $record->waktu_scan];
            }

            $record->update([
                'status_kehadiran' => 'hadir',
                'id_guru_pemindai' => $guru->id_pengguna,
                'waktu_scan' => now(),
                'keterangan_presensi' => null,
            ]);

            return ['status' => 'hadir', 'waktu' => $record->fresh()->waktu_scan];
        });

        if ($hasil['status'] === 'belum_terdaftar') {
            $this->catat($request, $sesi, $siswa->id_pengguna, $token, 'bukan_anggota');

            return $this->balas('belum_terdaftar', 'Siswa belum terdaftar pada daftar peserta sesi. Buka kembali sesi untuk menyinkronkan peserta.', 422);
        }

        $this->catat($request, $sesi, $siswa->id_pengguna, $token, $hasil['status']);
        $waktu = $hasil['waktu']?->format('H:i');
        $sesi->load(['jenjang', 'tingkatKelas']);

        return $this->balas(
            $hasil['status'],
            $hasil['status'] === 'duplikat' ? 'Siswa sudah absen.' : 'Kehadiran tercatat.',
            200,
            [
                'siswa' => ['nama' => $siswa->nama_pengguna, 'jenjang' => $sesi->jenjang?->nama_referensi, 'kelas' => $sesi->tingkatKelas?->nama_tingkat_kelas],
                'waktu' => $waktu,
                'ringkasan' => $presensiSiswaService->ringkasan($sesi),
            ]
        );
    }

    public function updateStatusSiswa(Request $request, $id, $idSiswa)
    {
        $sesi = SesiPresensi::findOrFail($id);
        Gate::authorize('update', $sesi);

        $rawStatus = $request->input('status_kehadiran', $request->input('status'));
        if ($rawStatus === 'alpa') {
            $rawStatus = 'alpha';
        }
        $request->merge(['status_kehadiran' => $rawStatus]);

        $data = $request->validate([
            'status_kehadiran' => ['required', Rule::in(['hadir', 'izin', 'sakit', 'alpha'])],
            'keterangan' => ['nullable', 'string', 'max:1000'],
        ]);

        $record = Presensi::where('kode_sesi', $sesi->kode_sesi)
            ->where('id_siswa', $idSiswa)
            ->firstOrFail();

        $record->update([
            'status_kehadiran' => $data['status_kehadiran'],
            'waktu_scan' => $data['status_kehadiran'] === 'hadir' ? now() : null,
            'keterangan_presensi' => $data['keterangan'] ?? null,
            'nilai_presensi' => $data['status_kehadiran'] === 'hadir' ? $record->nilai_presensi : null,
            'status_bintang' => $data['status_kehadiran'] === 'hadir' && $record->status_bintang,
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Status presensi siswa berhasil diperbarui.',
                'data' => [
                    'id_siswa' => $record->id_siswa,
                    'status' => $record->status_kehadiran,
                    'waktu_scan' => $record->waktu_scan?->format('H:i'),
                    'keterangan' => $record->keterangan_presensi,
                ],
            ]);
        }

        return back()->with('success', 'Status presensi siswa berhasil diperbarui.');
    }

    public function tutup($id)
    {
        $sesi = SesiPresensi::findOrFail($id);
        Gate::authorize('tutup', $sesi);

        $statusBelumAbsen = config('attendance.unmarked_status_when_session_closed');
        if ($statusBelumAbsen === 'alpa') {
            $statusBelumAbsen = 'alpha';
        }
        if (! in_array($statusBelumAbsen, ['alpha', 'belum_absen'], true)) {
            throw new LogicException('Pengaturan status presensi sesi ditutup harus alpha atau belum_absen.');
        }

        DB::transaction(function () use ($sesi, $statusBelumAbsen): void {
            $sesi->update(['status_sesi' => 'tutup']);
            if ($statusBelumAbsen === 'alpha') {
                Presensi::where('kode_sesi', $sesi->kode_sesi)
                    ->where('status_kehadiran', 'belum_absen')
                    ->update(['status_kehadiran' => 'alpha']);
            }
        });

        return redirect()->route('guru.presensi.rekap', $sesi->kode_sesi)->with('success', 'Sesi presensi ditutup.');
    }

    public function buka($id, PresensiSiswaService $presensiSiswaService)
    {
        $sesi = SesiPresensi::findOrFail($id);
        Gate::authorize('reopen', $sesi);

        if (! $sesi->isHariIni()) {
            return redirect()->route('guru.presensi.rekap', $sesi->kode_sesi)
                ->withErrors(['sesi' => 'Sesi yang sudah lewat tanggal tidak dapat dibuka kembali agar riwayat presensi tetap utuh.']);
        }

        DB::transaction(function () use ($sesi, $presensiSiswaService): void {
            $sesi->update(['status_sesi' => 'buka']);
            $presensiSiswaService->sinkronkan($sesi);
        });

        return redirect()->route('guru.presensi.scan', $sesi->kode_sesi)->with('success', 'Sesi dibuka kembali dan daftar siswa disinkronkan.');
    }

    public function rekap($id, PresensiSiswaService $presensiSiswaService)
    {
        $sesi = SesiPresensi::with(['jenjang', 'tingkatKelas', 'mapel'])->findOrFail($id);
        Gate::authorize('view', $sesi);
        abort_if(! $sesi->kode_jenjang || ! $sesi->kode_tingkat_kelas || ! $sesi->kode_mapel, 404);

        return view('guru.presensi.rekap', [
            'sesi' => $sesi,
            'baris' => $sesi->presensi()->with('siswa')->orderBy('id_siswa')->get(),
            'ringkasan' => $presensiSiswaService->ringkasan($sesi),
        ]);
    }

    private function catat(Request $request, SesiPresensi $sesi, ?string $idSiswa, string $token, string $hasil): void
    {
        LogPemindaian::create([
            'kode_sesi' => $sesi->kode_sesi,
            'id_guru' => $request->user()->id_pengguna,
            'id_siswa' => $idSiswa,
            'hash_token' => $token !== '' ? QrToken::hash($token) : null,
            'hasil_pemindaian' => $hasil,
            'alamat_ip' => $request->ip(),
            'info_perangkat' => Str::limit((string) $request->userAgent(), 250, ''),
            'created_at' => now(),
        ]);
    }

    private function balas(string $status, string $pesan, int $http, array $extra = []): JsonResponse
    {
        return response()->json(['status' => $status, 'pesan' => $pesan] + $extra, $http);
    }
}
