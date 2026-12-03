<?php

namespace Tests\Feature;

use App\Models\MasterReferensi;
use App\Models\Modul;
use App\Models\Quiz;
use App\Models\TingkatKelas;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\ModulSeeder;
use Database\Seeders\QuizSeeder;
use Database\Seeders\UserAwalSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GuruModulQuizOwnershipAndMapelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterDataSeeder::class);
    }

    private function gradeCode(string $kodeJenjang): string
    {
        return (string) TingkatKelas::where('kode_jenjang', $kodeJenjang)
            ->orderBy('urutan_tingkat')
            ->firstOrFail()
            ->kode_tingkat_kelas;
    }

    private function createUserWithRole(string $tipeUser, string $nama, string $email, string $nisn, ?string $jenjang = MasterReferensi::JENJANG_SD): User
    {
        return User::create([
            'nama_pengguna' => $nama,
            'email' => $email,
            'password' => Hash::make('password'),
            'nisn' => $nisn,
            'kode_tipe_pengguna' => $tipeUser,
            'kode_jenjang' => $jenjang,
            'status_akun' => 'Aktif',
        ]);
    }

    public function test_seeder_modul_memiliki_mapel_dan_terhubung_ke_akun_guru(): void
    {
        Storage::fake('public');
        $this->seed(UserAwalSeeder::class);
        $this->seed(QuizSeeder::class);
        $this->seed(ModulSeeder::class);

        $guruUser = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_GURU)->firstOrFail();

        $modulSd = Modul::where('judul_modul', 'Dasar-Dasar Matematika SD')->firstOrFail();
        $modulSmp = Modul::where('judul_modul', 'Ilmu Pengetahuan Alam SMP: Ekosistem')->firstOrFail();
        $modulSma = Modul::where('judul_modul', 'Fisika SMA: Kinematika Gerak Lurus')->firstOrFail();

        $this->assertSame('MTK', $modulSd->kode_mapel);
        $this->assertSame('IPA', $modulSmp->kode_mapel);
        $this->assertSame('FIS', $modulSma->kode_mapel);
        $this->assertSame('https://youtu.be/P88N7DmPiX8', $modulSd->berkas_materi);
        $this->assertSame('https://youtu.be/KdZWZy8YmYw', $modulSmp->berkas_materi);
        $this->assertSame('https://youtu.be/3YCRAse9irs', $modulSma->berkas_materi);
        foreach ([$modulSd, $modulSmp, $modulSma] as $modul) {
            $this->assertSame('tautan', $modul->tipe_berkas);
            $this->assertNotNull($modul->getYoutubeIdAttribute());
        }
        $this->assertSame(
            TingkatKelas::where('kode_jenjang', MasterReferensi::JENJANG_SD)->where('urutan_tingkat', 4)->value('kode_tingkat_kelas'),
            $modulSd->kode_tingkat_kelas
        );
        $this->assertSame($this->gradeCode(MasterReferensi::JENJANG_SMP), $modulSmp->kode_tingkat_kelas);
        $this->assertSame($this->gradeCode(MasterReferensi::JENJANG_SMA), $modulSma->kode_tingkat_kelas);
        foreach ([$modulSd, $modulSmp, $modulSma] as $modul) {
            $quizTerkait = Quiz::findOrFail($modul->kode_kuis);
            $this->assertSame($modul->kode_jenjang, $quizTerkait->kode_jenjang);
            $this->assertSame($modul->kode_tingkat_kelas, $quizTerkait->kode_tingkat_kelas);
            $this->assertSame($modul->kode_mapel, $quizTerkait->kode_mapel);
        }

        $this->assertSame($guruUser->id_pengguna, $modulSd->id_pembuat);
        $this->assertSame($guruUser->id_pengguna, $modulSmp->id_pembuat);
        $this->assertSame($guruUser->id_pengguna, $modulSma->id_pembuat);

        $this->assertTrue(Quiz::where('id_pembuat', $guruUser->id_pengguna)->exists());
        $videoModules = $guruUser->moduls()
            ->where('kode_tipe_modul', MasterReferensi::MODUL_VIDEO)
            ->get();
        $pdfModules = $guruUser->moduls()
            ->where('kode_tipe_modul', MasterReferensi::MODUL_PDF)
            ->get();
        $this->assertCount(63, $videoModules);
        $this->assertCount(63, $pdfModules);
        $this->assertSame(
            63,
            $videoModules
                ->map(fn (Modul $modul) => "{$modul->kode_tingkat_kelas}|{$modul->kode_mapel}")
                ->unique()
                ->count()
        );
        $this->assertSame(
            63,
            $videoModules->filter(fn (Modul $modul) => $modul->getYoutubeIdAttribute() !== null)->count()
        );
        $this->assertSame(
            63,
            $pdfModules
                ->map(fn (Modul $modul) => "{$modul->kode_tingkat_kelas}|{$modul->kode_mapel}")
                ->unique()
                ->count()
        );
        foreach ($pdfModules as $pdfModul) {
            $this->assertSame('pdf', $pdfModul->tipe_berkas);
            $this->assertStringContainsString(' Kelas ', $pdfModul->judul_modul);
            $this->assertStringEndsWith(' (PDF)', $pdfModul->judul_modul);
            $this->assertTrue(Storage::disk('public')->exists($pdfModul->berkas_materi));
        }

        $modulSd->update(['kode_tingkat_kelas' => $this->gradeCode(MasterReferensi::JENJANG_SD)]);
        $this->seed(ModulSeeder::class);
        $this->assertSame('https://youtu.be/P88N7DmPiX8', $modulSd->fresh()->berkas_materi);
        $this->assertSame(
            TingkatKelas::where('kode_jenjang', MasterReferensi::JENJANG_SD)->where('urutan_tingkat', 4)->value('kode_tingkat_kelas'),
            $modulSd->fresh()->kode_tingkat_kelas,
            'Seeder harus menerapkan ulang cakupan kelas yang ditetapkan untuk modul contoh'
        );

        $siswaSd = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)->where('kode_jenjang', MasterReferensi::JENJANG_SD)->firstOrFail();
        $siswaSd->update(['kode_tingkat_kelas' => $modulSd->fresh()->kode_tingkat_kelas]);
        $siswaPage = $this->actingAs($siswaSd)->get(route('siswa.modul'));
        $siswaPage->assertOk();
        $siswaPage->assertSee('Matematika');
        $siswaPage->assertSee('Semua Mapel');
    }

    public function test_guru_membuat_modul_dan_quiz_otomatis_tersambung_dan_terisolasi_per_guru(): void
    {
        $guruA = $this->createUserWithRole(MasterReferensi::PERAN_GURU, 'Guru Alpha', 'alpha@arrava.test', '3201000000000101');
        $guruB = $this->createUserWithRole(MasterReferensi::PERAN_GURU, 'Guru Beta', 'beta@arrava.test', '3201000000000102');

        $this->actingAs($guruA)->post(route('admin.modul.store'), [
            'judul_modul' => 'Modul Milik Alpha',
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => $this->gradeCode(MasterReferensi::JENJANG_SD),
            'kode_mapel' => 'MTK',
            'file_link' => 'https://youtu.be/dQw4w9WgXcQ',
            'action_type' => 'publish',
        ])->assertRedirect(route('admin.modul'));

        $this->actingAs($guruA)->post(route('admin.quiz.store'), [
            'judul_kuis' => 'Quiz Milik Alpha',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => $this->gradeCode(MasterReferensi::JENJANG_SD),
            'kode_mapel' => 'MTK',
            'kode_tingkat_kuis' => MasterReferensi::TINGKAT_MUDAH,
            'mode_pengerjaan' => 'wayground',
            'action_type' => 'draft',
        ])->assertRedirect(route('admin.quiz'));

        $modulAlpha = Modul::where('judul_modul', 'Modul Milik Alpha')->firstOrFail();
        $quizAlpha = Quiz::where('judul_kuis', 'Quiz Milik Alpha')->firstOrFail();

        $this->assertSame($guruA->id_pengguna, $modulAlpha->id_pembuat);
        $this->assertSame($guruA->id_pengguna, $quizAlpha->id_pembuat);

        // Modul milik Beta untuk uji isolasi
        $modulBeta = Modul::create([
            'judul_modul' => 'Modul Milik Beta',
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => $this->gradeCode(MasterReferensi::JENJANG_SD),
            'kode_mapel' => 'MTK',
            'id_pembuat' => $guruB->id_pengguna,
            'status_modul' => 'Tersedia',
        ]);

        // Guru Alpha melihat modul & quiz miliknya sendiri, tidak melihat milik Beta
        $modulIndexAlpha = $this->actingAs($guruA)->get(route('admin.modul'));
        $modulIndexAlpha->assertOk();
        $modulIndexAlpha->assertSee('Modul Milik Alpha');
        $modulIndexAlpha->assertSee('Guru Alpha');
        $modulIndexAlpha->assertDontSee('Modul Milik Beta');

        $quizIndexAlpha = $this->actingAs($guruA)->get(route('admin.quiz'));
        $quizIndexAlpha->assertOk();
        $quizIndexAlpha->assertSee('Quiz Milik Alpha');
        $quizIndexAlpha->assertSee('Guru Alpha');

        // Dashboard /admin milik Alpha terfilter hanya kontennya
        $dashboardAlpha = $this->actingAs($guruA)->get(route('admin'));
        $dashboardAlpha->assertOk();
        $dashboardAlpha->assertViewHas('modulCount', 1);
        $dashboardAlpha->assertViewHas('quizCount', 1);

        // Guru Alpha tidak boleh mengedit modul milik Beta
        $this->actingAs($guruA)->get(route('admin.modul.edit', $modulBeta->kode_modul))->assertForbidden();
    }

    public function test_admin_dapat_menugaskan_pembuat_guru_dan_halaman_guru_menampilkan_jumlah_konten(): void
    {
        $admin = $this->createUserWithRole(MasterReferensi::PERAN_ADMIN, 'Admin Utama', 'admin.owner@arrava.test', 'ADM-OWN-001', null);
        $guru = $this->createUserWithRole(MasterReferensi::PERAN_GURU, 'Guru Assigned', 'assigned@arrava.test', '3201000000000201');

        $this->actingAs($admin)->post(route('admin.modul.store'), [
            'judul_modul' => 'Modul Penugasan Admin',
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => $this->gradeCode(MasterReferensi::JENJANG_SD),
            'kode_mapel' => 'MTK',
            'id_pembuat' => $guru->id_pengguna,
            'file_link' => 'https://youtu.be/9bZkp7q19f0',
            'action_type' => 'publish',
        ])->assertRedirect(route('admin.modul'));

        $this->actingAs($admin)->post(route('admin.quiz.store'), [
            'judul_kuis' => 'Quiz Penugasan Admin',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => $this->gradeCode(MasterReferensi::JENJANG_SD),
            'kode_mapel' => 'MTK',
            'kode_tingkat_kuis' => MasterReferensi::TINGKAT_MUDAH,
            'id_pembuat' => $guru->id_pengguna,
            'mode_pengerjaan' => 'wayground',
            'action_type' => 'draft',
        ])->assertRedirect(route('admin.quiz'));

        $guruPage = $this->actingAs($admin)->get(route('admin.guru'));
        $guruPage->assertOk();
        $guruPage->assertSee('Guru Assigned');

        $apiTeachers = $this->actingAs($admin, 'sanctum')->getJson('/api/teachers');
        $apiTeachers->assertOk()
            ->assertJsonFragment([
                'nama_pengguna' => 'Guru Assigned',
                'jumlah_modul' => 1,
                'jumlah_quiz' => 1,
            ]);
    }
}
