<?php

namespace App\Services;

use App\Models\HasilQuizModul;
use App\Models\Presensi;
use App\Models\Quiz;
use App\Models\SesiPresensi;
use Illuminate\Database\Eloquent\Collection;

class PenilaianHarianService
{
    public const DEFAULT_BOBOT_KUIS = 30;

    public function opsiQuizUntukSesi(SesiPresensi $sesi): Collection
    {
        return Quiz::bukanDungeon()
            ->published()
            ->when($sesi->kode_jenjang, fn ($q, $jenjang) => $q->where('kode_jenjang', $jenjang))
            ->when($sesi->kode_tingkat_kelas, fn ($q, $tingkat) => $q->where(function ($sub) use ($tingkat) {
                $sub->whereNull('kode_tingkat_kelas')->orWhere('kode_tingkat_kelas', $tingkat);
            }))
            ->when($sesi->kode_mapel, fn ($q, $mapel) => $q->where(function ($sub) use ($mapel) {
                $sub->whereNull('kode_mapel')->orWhere('kode_mapel', $mapel);
            }))
            ->orderByRaw("CASE WHEN kode_tipe_kuis = 'KUIS-HARIAN' THEN 0 ELSE 1 END")
            ->orderByDesc('created_at')
            ->get(['kode_kuis', 'judul_kuis', 'kode_tipe_kuis', 'kode_jenjang', 'kode_tingkat_kelas', 'kode_mapel']);
    }

    public function nilaiQuizSiswa(?string $kodeKuis, string $idSiswa): ?float
    {
        if (empty($kodeKuis)) {
            return null;
        }

        $hasil = HasilQuizModul::where('kode_kuis', $kodeKuis)
            ->where('id_pengguna', $idSiswa)
            ->orderByDesc('id_hasil')
            ->first();

        if (! $hasil || (int) $hasil->total_poin <= 0) {
            return null;
        }

        return round(((float) $hasil->poin_didapat / (float) $hasil->total_poin) * 100, 2);
    }

    public function hitungNilaiFinal(?float $nilaiManual, ?float $nilaiQuiz, ?int $bobotQuiz): ?float
    {
        if ($nilaiManual === null) {
            return null;
        }

        if ($nilaiQuiz === null || $bobotQuiz === null || $bobotQuiz <= 0) {
            return round($nilaiManual, 2);
        }

        $bobot = max(0, min(100, $bobotQuiz));
        $bobotManual = 100 - $bobot;

        return round((($nilaiManual * $bobotManual) + ($nilaiQuiz * $bobot)) / 100, 2);
    }

    /**
     * Hitung snapshot kolom penilaian harian pada record presensi.
     */
    public function atributPenilaian(
        Presensi $record,
        ?string $kodeKuis,
        ?int $bobotQuiz,
        ?float $nilaiManual
    ): array {
        if ($record->status_kehadiran !== 'hadir') {
            return [
                'nilai_presensi' => null,
                'kode_kuis' => null,
                'bobot_kuis' => null,
                'nilai_kuis' => null,
                'nilai_harian_final' => null,
            ];
        }

        $efektifBobot = ! empty($kodeKuis) ? ($bobotQuiz ?? self::DEFAULT_BOBOT_KUIS) : null;
        $nilaiQuiz = $this->nilaiQuizSiswa($kodeKuis, (string) $record->id_siswa);
        $nilaiFinal = $this->hitungNilaiFinal($nilaiManual, $nilaiQuiz, $efektifBobot);

        return [
            'nilai_presensi' => $nilaiManual,
            'kode_kuis' => $kodeKuis,
            'bobot_kuis' => $efektifBobot,
            'nilai_kuis' => $nilaiQuiz,
            'nilai_harian_final' => $nilaiFinal,
        ];
    }

    /**
     * Simpan penilaian harian siswa (nilai manual, catatan, bintang, dan sinkron quiz)
     * atau bersihkan kolom penilaian bila siswa tidak berstatus hadir.
     */
    public function simpanPenilaianSiswa(SesiPresensi $sesi, Presensi $record, array $data = []): Presensi
    {
        if ($record->status_kehadiran !== 'hadir') {
            $record->update([
                'nilai_presensi' => null,
                'catatan_penilaian' => null,
                'kode_kuis' => null,
                'bobot_kuis' => null,
                'nilai_kuis' => null,
                'nilai_harian_final' => null,
                'status_bintang' => false,
            ]);

            return $record;
        }

        $nilaiManual = array_key_exists('nilai_presensi', $data)
            ? ($data['nilai_presensi'] !== null ? (float) $data['nilai_presensi'] : null)
            : ($record->nilai_presensi !== null ? (float) $record->nilai_presensi : null);
        $catatan = array_key_exists('catatan_penilaian', $data)
            ? (trim((string) $data['catatan_penilaian']) !== '' ? trim((string) $data['catatan_penilaian']) : null)
            : $record->catatan_penilaian;
        $isStar = array_key_exists('status_bintang', $data)
            ? (bool) $data['status_bintang']
            : (bool) $record->status_bintang;
        $kodeKuis = array_key_exists('kode_kuis', $data)
            ? (! empty($data['kode_kuis']) ? (string) $data['kode_kuis'] : null)
            : ($sesi->kode_kuis ?? $record->kode_kuis);
        $bobotKuis = $kodeKuis !== null
            ? (int) ($data['bobot_kuis'] ?? $sesi->bobot_kuis ?? $record->bobot_kuis ?? self::DEFAULT_BOBOT_KUIS)
            : null;

        $atribut = $this->atributPenilaian($record, $kodeKuis, $bobotKuis, $nilaiManual);

        if ($isStar) {
            Presensi::where('kode_sesi', $sesi->kode_sesi)
                ->where('id_siswa', '!=', $record->id_siswa)
                ->update(['status_bintang' => false]);
        }

        $record->update(array_merge($atribut, [
            'catatan_penilaian' => $catatan,
            'status_bintang' => $isStar,
        ]));

        return $record;
    }
}
