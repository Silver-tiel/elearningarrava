<?php

namespace Tests\Feature;

use App\Models\MasterReferensi;
use App\Models\Quiz;
use App\Models\Soal;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\QuizSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class QuizKomprehensifSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_quiz_seeder_membuat_data_soal_dan_kuis_secara_lengkap_dan_beragam(): void
    {
        // Jalankan master data dan quiz seeder
        $this->seed(MasterDataSeeder::class);
        $this->seed(QuizSeeder::class);

        $mapels = DB::table('mapel')->orderBy('kode_mapel')->get();
        $jenjangKodes = [
            MasterReferensi::JENJANG_SD,
            MasterReferensi::JENJANG_SMP,
            MasterReferensi::JENJANG_SMA,
        ];
        $expectedQuizCount = $mapels->sum(function ($mapel) use ($jenjangKodes) {
            $availableJenjangs = $mapel->kode_jenjang === null
                ? array_values(array_filter(
                    $jenjangKodes,
                    fn (string $kode) => ! ($kode === MasterReferensi::JENJANG_SMA && in_array($mapel->kode_mapel, ['IPA', 'IPS'], true))
                ))
                : [$mapel->kode_jenjang];

            return count($availableJenjangs) * 10;
        });

        // Jumlah kuis mengikuti mapel dan jenjang yang tersedia di MasterDataSeeder.
        $this->assertSame($expectedQuizCount, Quiz::count(), 'Setiap kombinasi mapel dan jenjang harus memiliki 10 kuis');
        $this->assertSame(0, Quiz::whereNull('kode_tingkat_kelas')->count(), 'Semua kuis contoh harus terhubung ke tingkat kelas');

        $invalidGradeScopes = DB::table('kuis')
            ->leftJoin('tingkat_kelas', 'tingkat_kelas.kode_tingkat_kelas', '=', 'kuis.kode_tingkat_kelas')
            ->whereNull('tingkat_kelas.kode_tingkat_kelas')
            ->orWhereColumn('kuis.kode_jenjang', '!=', 'tingkat_kelas.kode_jenjang')
            ->count();
        $this->assertSame(0, $invalidGradeScopes, 'Tingkat kelas setiap kuis harus sesuai dengan jenjangnya');

        foreach ($mapels as $mapel) {
            if ($mapel->kode_jenjang === null) {
                foreach ($jenjangKodes as $jenjangKode) {
                    $expectedCount = ($jenjangKode === MasterReferensi::JENJANG_SMA && in_array($mapel->kode_mapel, ['IPA', 'IPS'], true)) ? 0 : 10;
                    $this->assertSame(
                        $expectedCount,
                        Quiz::where('kode_mapel', $mapel->kode_mapel)->where('kode_jenjang', $jenjangKode)->count(),
                        "Mapel '{$mapel->nama_mapel}' jenjang {$jenjangKode} harus memiliki tepat {$expectedCount} quiz"
                    );
                }
            } else {
                foreach ($jenjangKodes as $jenjangKode) {
                    $expectedCount = ($jenjangKode === $mapel->kode_jenjang) ? 10 : 0;
                    $this->assertSame(
                        $expectedCount,
                        Quiz::where('kode_mapel', $mapel->kode_mapel)->where('kode_jenjang', $jenjangKode)->count(),
                        "Mapel peminatan '{$mapel->nama_mapel}' jenjang {$jenjangKode} harus memiliki tepat {$expectedCount} quiz"
                    );
                }
            }
        }
        foreach ($jenjangKodes as $jenjangKode) {
            $this->assertGreaterThan(
                1,
                Quiz::where('kode_jenjang', $jenjangKode)->distinct()->count('kode_tingkat_kelas'),
                "Kuis jenjang {$jenjangKode} harus tersebar ke beberapa tingkat kelas"
            );
        }

        // 2. Verifikasi cakupan Jenjang: SD, SMP, SMA
        $this->assertTrue(Quiz::where('kode_jenjang', MasterReferensi::JENJANG_SD)->exists(), 'Kuis untuk SD harus tersedia');
        $this->assertTrue(Quiz::where('kode_jenjang', MasterReferensi::JENJANG_SMP)->exists(), 'Kuis untuk SMP harus tersedia');
        $this->assertTrue(Quiz::where('kode_jenjang', MasterReferensi::JENJANG_SMA)->exists(), 'Kuis untuk SMA harus tersedia');

        // 3. Verifikasi cakupan Mode Pengerjaan: 'biasa' dan 'wayground'
        $quizBiasa = Quiz::where('mode_pengerjaan', 'biasa')->get();
        $quizWayground = Quiz::where('mode_pengerjaan', 'wayground')->get();

        $this->assertTrue($quizBiasa->isNotEmpty(), 'Harus ada kuis dengan mode biasa');
        $this->assertTrue($quizWayground->isNotEmpty(), 'Harus ada kuis dengan mode wayground');

        // Kuis mode biasa harus memiliki durasi_total_menit
        foreach ($quizBiasa as $qb) {
            $this->assertNotNull($qb->durasi_total_menit, "Kuis mode biasa '{$qb->judul_kuis}' harus memiliki durasi_total_menit");
            $this->assertGreaterThan(0, $qb->durasi_total_menit);
        }

        // 4. Verifikasi cakupan Tipe Kuis & Token
        $this->assertTrue(Quiz::where('kode_tipe_kuis', MasterReferensi::KUIS_HARIAN)->exists(), 'Harus ada tipe quiz harian');
        $this->assertTrue(Quiz::where('kode_tipe_kuis', MasterReferensi::KUIS_ULANGAN)->exists(), 'Harus ada tipe quiz ulangan');
        $this->assertTrue(Quiz::whereNotNull('token_kuis')->exists(), 'Harus ada quiz dengan token akses');

        // 5. Verifikasi Bentuk Soal: Pilihan Ganda, Isian Singkat, Benar/Salah
        $soalPG = Soal::where('kode_jenis_soal', MasterReferensi::SOAL_PG)->get();
        $soalIsian = Soal::where('kode_jenis_soal', MasterReferensi::SOAL_ESAI)->get();
        $soalBS = Soal::where('kode_jenis_soal', MasterReferensi::SOAL_BS)->get();

        $this->assertTrue($soalPG->isNotEmpty(), 'Harus ada soal jenis Pilihan Ganda');
        $this->assertTrue($soalIsian->isNotEmpty(), 'Harus ada soal jenis Isian Singkat');
        $this->assertTrue($soalBS->isNotEmpty(), 'Harus ada soal jenis Benar/Salah');

        // Verifikasi Pilihan Ganda: memiliki 4 pilihan, tepat 1 jawaban benar
        foreach ($soalPG as $spg) {
            $pilihan = $spg->pilihanSoal;
            $this->assertCount(4, $pilihan, "Soal PG ID {$spg->kode_soal} harus punya 4 pilihan jawaban");
            $this->assertSame(1, $pilihan->where('status_benar', true)->count(), "Soal PG ID {$spg->kode_soal} harus punya tepat 1 pilihan benar");
            $this->assertNotEmpty($spg->jawaban_benar, "Soal PG ID {$spg->kode_soal} harus mencantumkan label jawaban benar");
        }

        // Verifikasi Benar / Salah: memiliki 2 pilihan (Benar & Salah), tepat 1 jawaban benar
        foreach ($soalBS as $sbs) {
            $pilihan = $sbs->pilihanSoal;
            $this->assertCount(2, $pilihan, "Soal Benar/Salah ID {$sbs->kode_soal} harus punya 2 pilihan jawaban");
            $this->assertSame(1, $pilihan->where('status_benar', true)->count(), "Soal Benar/Salah ID {$sbs->kode_soal} harus punya tepat 1 pilihan benar");
            $this->assertContains($sbs->jawaban_benar, ['A', 'B'], 'Kunci Benar/Salah harus A atau B');
        }

        // Verifikasi Isian Singkat: TIDAK memiliki pilihan_soal, kunci ada di jawaban_benar
        foreach ($soalIsian as $sis) {
            $this->assertCount(0, $sis->pilihanSoal, "Soal Isian Singkat ID {$sis->kode_soal} tidak boleh memiliki record di pilihan_soal");
            $this->assertNotEmpty($sis->jawaban_benar, "Soal Isian Singkat ID {$sis->kode_soal} harus memiliki kunci jawaban teks");
        }

        // 6. Verifikasi Idempotensi: seeding dua kali tidak boleh error / menduplikasi aneh
        $soalCountBefore = Soal::count();
        $this->seed(QuizSeeder::class);
        $this->assertSame($expectedQuizCount, Quiz::count(), 'Jumlah kuis harus tetap sama (idempotent)');
        $this->assertSame($soalCountBefore, Soal::count(), 'Jumlah soal harus tetap sama (idempotent)');
    }
}
