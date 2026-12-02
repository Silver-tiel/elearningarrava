<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DungeonSesi;
use App\Models\Mapel;
use App\Models\MasterReferensi;
use App\Services\DungeonService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class DungeonApiController extends Controller
{
    public function __construct(protected DungeonService $dungeonService)
    {
    }

    protected function resolveMapel(mixed $mapelId): Mapel
    {
        $mapel = Mapel::find((string) $mapelId);
        if ($mapel) {
            return $mapel;
        }

        return Mapel::where('nama_mapel', (string) $mapelId)->firstOrFail();
    }

    private function resolveJenjangKode(?string $raw, string $fallback = MasterReferensi::JENJANG_SD): string
    {
        if (empty($raw)) {
            return $fallback;
        }
        $str = strtoupper(trim($raw));
        return match ($str) {
            '1', 'SD', MasterReferensi::JENJANG_SD => MasterReferensi::JENJANG_SD,
            '2', 'SMP', MasterReferensi::JENJANG_SMP => MasterReferensi::JENJANG_SMP,
            '3', 'SMA', MasterReferensi::JENJANG_SMA => MasterReferensi::JENJANG_SMA,
            default => $raw,
        };
    }

    /**
     * List mata pelajaran dan status dungeon untuk jenjang pemain.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $kodeJenjang = $this->resolveJenjangKode($user->kode_jenjang ?? null);
        $kunciAktif = DungeonService::kunciAktifUntukUser($user);

        $mapelList = Mapel::forJenjang($kodeJenjang)
            ->orderBy('nama_mapel')
            ->get();

        $dungeons = [];
        foreach ($mapelList as $mapel) {
            $status = $this->dungeonService->cekStatusDungeon($mapel->kode_mapel, $kodeJenjang);

            $rekor = DungeonSesi::where('id_pengguna', $user->id_pengguna)
                ->where('kode_mapel', $mapel->kode_mapel)
                ->where('status_uji_coba', false)
                ->whereNotNull('waktu_selesai')
                ->max('skor_dungeon') ?? 0;

            $lantai = DungeonSesi::where('id_pengguna', $user->id_pengguna)
                ->where('kode_mapel', $mapel->kode_mapel)
                ->where('status_uji_coba', false)
                ->whereNotNull('waktu_selesai')
                ->max('lantai_tertinggi') ?? 1;

            $sesiAktif = DungeonSesi::where('kunci_aktif', $kunciAktif)
                ->where('id_pengguna', $user->id_pengguna)
                ->where('kode_mapel', $mapel->kode_mapel)
                ->first();

            $dungeons[] = [
                'kode_mapel' => $mapel->kode_mapel,
                'nama_mapel' => $mapel->nama_mapel,
                'terbuka' => $status['terbuka'],
                'alasan_terkunci' => $status['alasan'],
                'total_soal' => $status['total_soal'],
                'rekor_skor' => $rekor,
                'lantai_tertinggi' => $lantai,
                'ada_sesi_aktif' => $sesiAktif !== null,
            ];
        }

        return response()->json([
            'success' => true,
            'kode_jenjang' => $kodeJenjang,
            'dungeons' => $dungeons,
        ]);
    }

    /**
     * Detail status dungeon untuk mapel tertentu.
     */
    public function status(Request $request, mixed $mapelId): JsonResponse
    {
        $user = $request->user();
        $mapel = $this->resolveMapel($mapelId);
        $kodeJenjang = $this->resolveJenjangKode($user->kode_jenjang ?? $mapel->kode_jenjang);

        $status = $this->dungeonService->cekStatusDungeon($mapel->kode_mapel, $kodeJenjang);

        $sesiAktif = DungeonSesi::where('kunci_aktif', DungeonService::kunciAktifUntukUser($user))
            ->where('id_pengguna', $user->id_pengguna)
            ->where('kode_mapel', $mapel->kode_mapel)
            ->first();

        $soalAktif = $sesiAktif ? $this->dungeonService->ambilSoalAktif($sesiAktif) : null;

        $rekor = DungeonSesi::where('id_pengguna', $user->id_pengguna)
            ->where('kode_mapel', $mapel->kode_mapel)
            ->where('status_uji_coba', false)
            ->whereNotNull('waktu_selesai')
            ->max('skor_dungeon') ?? 0;

        return response()->json([
            'success' => true,
            'mapel' => [
                'kode_mapel' => $mapel->kode_mapel,
                'nama_mapel' => $mapel->nama_mapel,
            ],
            'status_dungeon' => $status,
            'rekor_pribadi' => $rekor,
            'sesi_aktif' => $sesiAktif,
            'soal_aktif' => $soalAktif,
        ]);
    }

    /**
     * Mulai sesi dungeon baru atau resume sesi aktif.
     */
    public function mulai(Request $request, mixed $mapelId): JsonResponse
    {
        $user = $request->user();
        $mapel = $this->resolveMapel($mapelId);

        $isStaff = $user->isAdmin() || $user->isGuru();
        $isUjiCoba = $isStaff && $request->boolean('uji_coba', false);
        $rawJenjang = $isStaff ? ($request->input('kode_jenjang') ?? $request->input('id_jenjang')) : null;
        $kodeJenjangOverride = $this->resolveJenjangKode($rawJenjang ?: ($user->kode_jenjang ?? $mapel->kode_jenjang));

        try {
            $hasil = $this->dungeonService->mulaiSesi(
                user: $user,
                kodeMapel: $mapel->kode_mapel,
                isUjiCoba: $isUjiCoba,
                kodeJenjangOverride: $kodeJenjangOverride
            );

            return response()->json([
                'success' => true,
                'sesi' => $hasil['sesi'],
                'soal' => $hasil['soal'],
                'is_resume' => $hasil['is_resume'],
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal memulai petualangan Dungeon: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Ambil soal yang sedang aktif pada sesi pemain.
     */
    public function ambilSoalAktif(Request $request, mixed $mapelId): JsonResponse
    {
        $user = $request->user();
        $mapel = $this->resolveMapel($mapelId);

        $sesi = DungeonSesi::where('kunci_aktif', DungeonService::kunciAktifUntukUser($user))
            ->where('id_pengguna', $user->id_pengguna)
            ->where('kode_mapel', $mapel->kode_mapel)
            ->first();

        if (!$sesi) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak ada petualangan Dungeon yang sedang aktif.',
            ], 404);
        }

        $soal = $this->dungeonService->ambilSoalAktif($sesi);
        if (!$soal) {
            $soalBaru = $this->dungeonService->pilihSoalBerikutnya($sesi);
            if ($soalBaru) {
                $soal = $this->dungeonService->siapkanSoalUntukPemain($sesi, $soalBaru);
            } else {
                $sesi = $this->dungeonService->tutupSesi($sesi, 'tuntas');
                return response()->json([
                    'success' => true,
                    'sesi' => $sesi,
                    'soal' => null,
                    'selesai' => true,
                    'alasan' => 'tuntas',
                ]);
            }
        }

        return response()->json([
            'success' => true,
            'sesi' => $sesi,
            'soal' => $soal,
        ]);
    }

    /**
     * Mengirimkan jawaban untuk soal dungeon.
     */
    public function jawab(Request $request, mixed $mapelId): JsonResponse
    {
        if (!$request->has('kode_soal') && $request->has('id_soal')) {
            $request->merge(['kode_soal' => $request->input('id_soal')]);
        }

        $request->validate([
            'kode_soal' => 'required|string',
            'jawaban' => 'required',
        ]);

        $user = $request->user();
        $mapel = $this->resolveMapel($mapelId);

        $sesi = DungeonSesi::where('kunci_aktif', DungeonService::kunciAktifUntukUser($user))
            ->where('id_pengguna', $user->id_pengguna)
            ->where('kode_mapel', $mapel->kode_mapel)
            ->first();

        if (!$sesi) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak ada sesi Dungeon aktif yang sedang berjalan.',
            ], 400);
        }

        $kodeSoal = (string) $request->input('kode_soal');
        $jawaban = $request->input('jawaban');

        try {
            $hasil = $this->dungeonService->jawabSoal($sesi, $kodeSoal, $jawaban);

            return response()->json([
                'success' => true,
                'hasil' => $hasil,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal memproses jawaban: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Mengakhiri / Menyerah dari sesi petualangan.
     */
    public function selesai(Request $request, mixed $mapelId): JsonResponse
    {
        $user = $request->user();
        $mapel = $this->resolveMapel($mapelId);

        $sesi = DungeonSesi::where('kunci_aktif', DungeonService::kunciAktifUntukUser($user))
            ->where('id_pengguna', $user->id_pengguna)
            ->where('kode_mapel', $mapel->kode_mapel)
            ->first();

        if (!$sesi) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak ada sesi Dungeon aktif yang ditemukan.',
            ], 404);
        }

        $sesiTertutup = $this->dungeonService->tutupSesi($sesi, 'keluar');

        return response()->json([
            'success' => true,
            'message' => 'Petualangan selesai.',
            'sesi' => $sesiTertutup,
        ]);
    }

    /**
     * Melaporkan soal.
     */
    public function lapor(Request $request, mixed $mapelId): JsonResponse
    {
        if (!$request->has('kode_soal') && $request->has('id_soal')) {
            $request->merge(['kode_soal' => $request->input('id_soal')]);
        }

        $request->validate([
            'kode_soal' => 'required|string|exists:soal,kode_soal',
            'alasan' => 'required|string|max:500',
        ]);

        $user = $request->user();
        $kodeSoal = (string) $request->input('kode_soal');
        $alasan = trim((string) $request->input('alasan'));

        $hasil = $this->dungeonService->laporkanSoal($kodeSoal, $user, $alasan);

        return response()->json([
            'success' => true,
            'message' => 'Laporan soal berhasil dikirim.',
            'data' => $hasil,
        ]);
    }

    /**
     * Riwayat Dungeon pemain.
     */
    public function riwayat(Request $request): JsonResponse
    {
        $user = $request->user();

        $riwayat = DungeonSesi::with('mapel:kode_mapel,nama_mapel')
            ->where('id_pengguna', $user->id_pengguna)
            ->whereNotNull('waktu_selesai')
            ->orderByDesc('waktu_selesai')
            ->paginate(15);

        return response()->json([
            'success' => true,
            'riwayat' => $riwayat,
        ]);
    }
}
