<?php

namespace Tests\Feature;

use App\Models\Achievement;
use App\Models\HasilQuizModul;
use App\Models\MasterReferensi;
use App\Models\Quiz;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiswaRankTierTest extends TestCase
{
    use RefreshDatabase;

    private Quiz $quiz;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterDataSeeder::class);
        Achievement::query()->delete();

        $this->quiz = Quiz::create([
            'kode_kuis' => 'KUIS-RANK-TEST',
            'judul_kuis' => 'Kuis Rank Test',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_tipe_kuis' => MasterReferensi::KUIS_HARIAN,
            'kode_tingkat_kuis' => MasterReferensi::TINGKAT_MUDAH,
            'kode_mapel' => 'MTK',
            'status_kuis' => 'Tersedia',
        ]);

        // Seed 3 active achievements for testing tiers
        Achievement::create([
            'nama_penghargaan' => 'Lower Beginner',
            'minimal_poin_penghargaan' => 20,
            'status_aktif' => true,
        ]);
        Achievement::create([
            'nama_penghargaan' => 'Upper Beginner',
            'minimal_poin_penghargaan' => 100,
            'status_aktif' => true,
        ]);
        Achievement::create([
            'nama_penghargaan' => 'Advance',
            'minimal_poin_penghargaan' => 500,
            'status_aktif' => true,
        ]);
    }

    private function buatSiswaDenganPoin(string $nama, string $email, int $poin): User
    {
        $user = User::create([
            'nama_pengguna' => $nama,
            'email' => $email,
            'password' => bcrypt('password'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'status_akun' => 'Aktif',
        ]);

        if ($poin > 0) {
            HasilQuizModul::create([
                'id_pengguna' => $user->id_pengguna,
                'kode_kuis' => $this->quiz->kode_kuis,
                'skor_diperoleh' => 100,
                'poin_profil_diberikan' => $poin,
                'status_lulus' => true,
                'waktu_pengerjaan' => now(),
            ]);
        }

        return $user->fresh();
    }

    public function test_rank_tier_calculation_for_novice(): void
    {
        $user = $this->buatSiswaDenganPoin('Budi Siswa', 'budi@test.com', 10);

        $rank = $user->rank_tier;

        $this->assertSame('Pemula', $rank['current_rank']);
        $this->assertSame('Lower Beginner', $rank['next_rank']);
        $this->assertSame(10, $rank['current_points']);
        $this->assertSame(20, $rank['next_points']);
        $this->assertSame(10, $rank['points_needed']);
        $this->assertSame(50, $rank['percent']); // 10/20 = 50%
        $this->assertFalse($rank['is_max']);
    }

    public function test_rank_tier_calculation_for_intermediate_progress(): void
    {
        $user = $this->buatSiswaDenganPoin('Siti Siswa', 'siti@test.com', 60);

        $rank = $user->rank_tier;

        // 60 points: unlocked Lower Beginner (20), targeting Upper Beginner (100)
        // Span = 100 - 20 = 80. Earned = 60 - 20 = 40. Percent = 40/80 = 50%
        $this->assertSame('Lower Beginner', $rank['current_rank']);
        $this->assertSame('Upper Beginner', $rank['next_rank']);
        $this->assertSame(60, $rank['current_points']);
        $this->assertSame(100, $rank['next_points']);
        $this->assertSame(40, $rank['points_needed']);
        $this->assertSame(50, $rank['percent']);
        $this->assertFalse($rank['is_max']);
    }

    public function test_rank_tier_calculation_for_max_tier(): void
    {
        $user = $this->buatSiswaDenganPoin('Joko Siswa', 'joko@test.com', 600);

        $rank = $user->rank_tier;

        $this->assertSame('Advance', $rank['current_rank']);
        $this->assertNull($rank['next_rank']);
        $this->assertSame(600, $rank['current_points']);
        $this->assertSame(0, $rank['points_needed']);
        $this->assertSame(100, $rank['percent']);
        $this->assertTrue($rank['is_max']);
    }

    public function test_dashboard_displays_rank_and_exp_bar(): void
    {
        $user = $this->buatSiswaDenganPoin('Ani Siswa', 'ani@test.com', 40);

        $response = $this->actingAs($user)->get(route('siswa.dashboard'));

        $response->assertOk();
        $response->assertSee('Peringkat &amp; EXP', false);
        $response->assertSee('Lower Beginner');
        $response->assertSee('Upper Beginner');
        $response->assertSee('assets/widget/exp.png');
    }

    public function test_profile_displays_rank_and_exp_bar(): void
    {
        $user = $this->buatSiswaDenganPoin('Doni Siswa', 'doni@test.com', 80);

        $response = $this->actingAs($user)->get(route('siswa.profil'));

        $response->assertOk();
        $response->assertSee('Peringkat &amp; EXP Belajar', false);
        $response->assertSee('Rank: Lower Beginner');
        $response->assertSee('assets/widget/exp.png');
    }

    public function test_level_up_modal_is_rendered_when_rank_up_session_is_present(): void
    {
        $user = $this->buatSiswaDenganPoin('Rina Siswa', 'rina@test.com', 120);

        $response = $this->actingAs($user)
            ->withSession([
                'rank_up' => [
                    'old_rank' => 'Lower Beginner',
                    'new_rank' => 'Upper Beginner',
                    'badge_url' => '/storage/achievements/upper_beginner.png',
                    'poin' => 120,
                    'poin_diberikan' => 40,
                ],
            ])
            ->get(route('siswa.dashboard'));

        $response->assertOk();
        $response->assertSee('LEVEL UP! RANK BARU TERBUKA');
        $response->assertSee('Upper Beginner');
        $response->assertSee('assets/levelUp/littleLevelUp.gif');
        $response->assertSee('Keren, Lanjutkan Belajar!');
    }

    public function test_level_up_modal_preview_via_query_param(): void
    {
        $user = $this->buatSiswaDenganPoin('Kevin Siswa', 'kevin@test.com', 50);

        $response = $this->actingAs($user)->get(route('siswa.dashboard', ['preview_levelup' => 1]));

        $response->assertOk();
        $response->assertSee('LEVEL UP! RANK BARU TERBUKA');
        $response->assertSee('assets/levelUp/littleLevelUp.gif');
    }

    public function test_siswa_can_view_leaderboard_page(): void
    {
        // Buat 5 siswa untuk menguji podium top 3 dan list siswa lainnya
        for ($i = 1; $i <= 5; $i++) {
            $this->buatSiswaDenganPoin("Siswa {$i}", "siswa{$i}@test.com", $i * 100);
        }

        $siswa = User::where('email', 'siswa1@test.com')->first();
        $response = $this->actingAs($siswa)->get(route('siswa.leaderboard'));

        $response->assertOk();
        $response->assertSee('Papan Peringkat');
        $response->assertSee('Tiga Besar Pembelajar Terbaik');
        $response->assertSee('Daftar Peringkat Siswa Lainnya');
        $response->assertSee('Siswa 5');
        $response->assertSee('Siswa 4');
        $response->assertSee('Siswa 1');
    }
}
