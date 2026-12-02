<?php

namespace Tests\Feature;

use App\Models\HasilQuizModul;
use App\Models\MasterReferensi;
use App\Models\Quiz;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SiswaProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterDataSeeder::class);
    }

    public function test_student_can_update_profile_without_changing_email(): void
    {
        Storage::fake('public');

        $student = User::create([
            'nama_pengguna' => 'Nama Lama',
            'nama_akun' => 'namalama',
            'email' => 'siswa@example.com',
            'password' => bcrypt('password123'),
            'nisn' => '0012345678',
            'nomor_hp' => '08123456789',
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
        ]);

        $this->actingAs($student)
            ->put(route('siswa.profil.update'), [
                'nama_pengguna' => 'Nama Baru',
                'nama_akun' => 'namabaru',
                'nisn' => '0098765432',
                'nomor_hp' => '08111111111',
                'kode_tingkat_kelas' => 'KLS-10',
                'asal_sekolah' => 'SMA Negeri 1',
                'kode_jenjang' => MasterReferensi::JENJANG_SMA,
                'foto_profil' => UploadedFile::fake()->image('profil.jpg'),
                'email' => 'email-baru@example.com',
            ])
            ->assertRedirect(route('siswa.profil'))
            ->assertSessionHas('success');

        $student->refresh();

        $this->assertSame('namabaru', $student->nama_akun);
        $this->assertSame('08111111111', $student->nomor_hp);
        $this->assertSame('siswa@example.com', $student->email);
        $this->assertSame('KLS-10', $student->kode_tingkat_kelas);
        $this->assertSame('SMA Negeri 1', $student->asal_sekolah);
        $this->assertNotEmpty($student->foto_profil);
        Storage::disk('public')->assertExists($student->foto_profil);

        $this->actingAs($student)
            ->get(route('siswa.profil'))
            ->assertOk()
            ->assertSee('namabaru')
            ->assertSee('Email')
            ->assertSee('Simpan Perubahan')
            ->assertSeeHtml('data-open-on-load="false"');

        User::create([
            'nama_pengguna' => 'Siswa Lain',
            'nama_akun' => 'lain',
            'email' => 'lain@example.com',
            'password' => bcrypt('password123'),
            'nisn' => '0088888888',
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
        ]);

        $this->actingAs($student)
            ->from(route('siswa.profil'))
            ->put(route('siswa.profil.update'), [
                'nama_akun' => 'lain', // Duplicate username should trigger error
                'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            ])
            ->assertRedirect(route('siswa.profil'))
            ->assertSessionHasErrors('nama_akun');

        $this->get(route('siswa.profil'))
            ->assertOk()
            ->assertSeeHtml('data-open-on-load="true"');

        $this->assertSame('namabaru', $student->fresh()->nama_akun);
    }

    public function test_profile_graph_groups_quiz_attempts_by_completion_date(): void
    {
        $student = User::create([
            'nama_pengguna' => 'Siswa Grafik',
            'nama_akun' => 'siswagrafik',
            'email' => 'grafik@example.com',
            'password' => bcrypt('password123'),
            'nisn' => '0011111111',
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
        ]);

        $quizIds = [];
        foreach (['Kuis Matematika', 'Kuis Bahasa', 'Kuis IPA', 'Kuis Sejarah', 'Kuis Geografi', 'Kuis Seni'] as $idx => $judul) {
            $quiz = Quiz::create([
                'kode_kuis' => 'KUIS-PROF-0' . ($idx + 1),
                'judul_kuis' => $judul,
                'kode_jenjang' => MasterReferensi::JENJANG_SMA,
                'kode_tipe_kuis' => MasterReferensi::KUIS_HARIAN,
                'kode_tingkat_kuis' => MasterReferensi::TINGKAT_MUDAH,
                'kode_mapel' => 'MTK',
                'status_kuis' => 'Tersedia',
            ]);
            $quizIds[] = $quiz->kode_kuis;
        }

        foreach ([0, 0, 0, 1, 1, 2] as $index => $dayOffset) {
            HasilQuizModul::create([
                'id_pengguna' => $student->id_pengguna,
                'kode_kuis' => $quizIds[$index],
                'skor_diperoleh' => 10,
                'poin_profil_diberikan' => 10,
                'status_lulus' => false,
                'waktu_pengerjaan' => now()->startOfDay()->addDays($dayOffset),
            ]);
        }

        $this->actingAs($student)
            ->get(route('siswa.profil'))
            ->assertOk()
            ->assertSee('Jumlah pengerjaan', false)
            ->assertSee('Tanggal')
            ->assertSee('3 pengerjaan')
            ->assertSee('2 pengerjaan')
            ->assertSee('1 pengerjaan')
            ->assertSee('viewBox="0 0 600 250"', false)
            ->assertSee('class="block h-auto w-full"', false)
            ->assertSee(\Illuminate\Support\Carbon::now()->startOfDay()->translatedFormat('d M'))
            ->assertSee('Lihat selengkapnya')
            ->assertSee('data-open-quiz-history', false)
            ->assertSee('id="quiz-history-modal"', false)
            ->assertSee('Beberapa kuis yang dikerjakan pada tanggal yang sama dihitung sebagai satu titik.');
    }

    public function test_profile_page_displays_qr_presensi_and_redirects_from_qr_route(): void
    {
        $student = User::create([
            'nama_pengguna' => 'Budi Siswa',
            'nama_akun' => 'budisiswa',
            'email' => 'budi@example.com',
            'password' => bcrypt('password'),
            'nisn' => '9988776655',
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
        ]);

        $this->actingAs($student)
            ->get(route('siswa.profil'))
            ->assertOk()
            ->assertSee('id="kartu-qr"', false)
            ->assertSee('QR Presensi Saya')
            ->assertSee('Budi Siswa')
            ->assertSee('btn-unduh-qr', false)
            ->assertSee('btn-cetak-qr', false);

        $this->actingAs($student)
            ->get(route('siswa.qr'))
            ->assertRedirect(route('siswa.profil') . '#kartu-qr');
    }
}
