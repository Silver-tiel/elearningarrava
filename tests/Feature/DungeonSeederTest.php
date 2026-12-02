<?php

namespace Tests\Feature;

use App\Models\DungeonPengaturan;
use App\Models\Mapel;
use App\Models\MasterReferensi;
use App\Models\Quiz;
use App\Services\DungeonService;
use Database\Seeders\DungeonSeeder;
use Database\Seeders\MapelSeeder;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DungeonSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_dungeon_seeder_generates_quizzes_settings_and_initial_bank(): void
    {
        $this->seed(MasterDataSeeder::class);
        $this->seed(MapelSeeder::class);
        $this->seed(DungeonSeeder::class);
        $jenjangList = MasterReferensi::jenjang()->get();

        // 1. Verifikasi pengaturan terisi
        $this->assertEquals(3, (int) DungeonPengaturan::getNilai('nyawa_awal'));
        $this->assertEquals(2, (int) DungeonPengaturan::getNilai('toleransi_jaringan'));
        $this->assertEquals(30, (int) DungeonPengaturan::getNilai('syarat_total_soal_aktif'));
        $this->assertEquals(8, (int) DungeonPengaturan::getNilai('syarat_soal_per_tingkat'));

        // 2. Verifikasi kuis Dungeon dibuat untuk mapel yang tersedia di setiap jenjang.
        $dungeonQuizzes = Quiz::where('kode_tipe_kuis', MasterReferensi::KUIS_DUNGEON)->get();
        $expectedDungeonCount = Mapel::all()->sum(function (Mapel $mapel) use ($jenjangList) {
            $jenjangKodes = $mapel->kode_jenjang
                ? [$mapel->kode_jenjang]
                : $jenjangList->pluck('kode_referensi')->all();

            return collect($jenjangKodes)
                ->reject(fn (string $kodeJenjang) => $kodeJenjang === MasterReferensi::JENJANG_SMA && in_array($mapel->kode_mapel, ['IPA', 'IPS'], true))
                ->count();
        });
        $this->assertCount($expectedDungeonCount, $dungeonQuizzes);

        // 3. Verifikasi Bank Soal Awal Matematika SD & IPA SD langsung terbuka (masing-masing 60 soal: 20 mudah, 20 sedang, 20 sulit)
        $service = app(DungeonService::class);
        $statusMatematikaSd = $service->cekStatusDungeon('MTK', MasterReferensi::JENJANG_SD);
        $this->assertTrue($statusMatematikaSd['terbuka']);
        $this->assertEquals(60, $statusMatematikaSd['total_soal']);
        $this->assertEquals(20, $statusMatematikaSd['mudah']);
        $this->assertEquals(20, $statusMatematikaSd['sedang']);
        $this->assertEquals(20, $statusMatematikaSd['sulit']);

        $statusIpaSd = $service->cekStatusDungeon('IPA', MasterReferensi::JENJANG_SD);
        $this->assertTrue($statusIpaSd['terbuka']);
        $this->assertEquals(60, $statusIpaSd['total_soal']);
        $this->assertEquals(20, $statusIpaSd['mudah']);
        $this->assertEquals(20, $statusIpaSd['sedang']);
        $this->assertEquals(20, $statusIpaSd['sulit']);

        // 4. Verifikasi seluruh dungeon yang dibuat kini TERBUKA dan siap dimainkan
        foreach ($dungeonQuizzes as $dq) {
            $status = $service->cekStatusDungeon((string) $dq->kode_mapel, (string) $dq->kode_jenjang);
            $this->assertTrue($status['terbuka'], "Dungeon mapel {$dq->kode_mapel} jenjang {$dq->kode_jenjang} harusnya terbuka.");
            $this->assertGreaterThanOrEqual(30, $status['total_soal']);
            $this->assertGreaterThanOrEqual(8, $status['mudah']);
            $this->assertGreaterThanOrEqual(8, $status['sedang']);
            $this->assertGreaterThanOrEqual(8, $status['sulit']);
        }

        // 5. Seeder idempoten jika dijalankan ulang
        $this->seed(DungeonSeeder::class);
        $dungeonQuizzesUlang = Quiz::where('kode_tipe_kuis', MasterReferensi::KUIS_DUNGEON)->get();
        $this->assertCount($expectedDungeonCount, $dungeonQuizzesUlang);
    }
}
