<?php

namespace Tests\Feature;

use App\Models\Achievement;
use App\Models\HasilQuizModul;
use App\Models\MasterReferensi;
use App\Models\Quiz;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminAchievementTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterDataSeeder::class);

        $this->admin = User::create([
            'nama_pengguna' => 'Admin Test',
            'email' => 'admin@test.com',
            'password' => bcrypt('password'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_ADMIN,
            'status_akun' => 'Aktif',
        ]);

        $this->student = User::create([
            'nama_pengguna' => 'Siswa Hebat',
            'email' => 'siswa@test.com',
            'password' => bcrypt('password'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'status_akun' => 'Aktif',
        ]);

        $quiz = Quiz::create([
            'judul_kuis' => 'Kuis Poin Awal',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tipe_kuis' => MasterReferensi::KUIS_HARIAN,
            'kode_tingkat_kuis' => MasterReferensi::TINGKAT_MUDAH,
        ]);

        HasilQuizModul::create([
            'id_pengguna' => $this->student->id_pengguna,
            'kode_kuis' => $quiz->kode_kuis,
            'total_poin' => 150,
            'poin_didapat' => 150,
            'poin_profil_diberikan' => 150,
            'status_lulus' => true,
            'waktu_pengerjaan' => now(),
        ]);
    }

    public function test_admin_can_view_achievement_index_page(): void
    {
        Achievement::create([
            'nama_penghargaan' => 'Juara Matematika',
            'minimal_poin_penghargaan' => 100,
            'status_aktif' => true,
        ]);

        $response = $this->actingAs($this->admin)->get(route('admin.achievement'));

        $response->assertOk();
        $response->assertSee('Penghargaan &amp; Achievement Siswa', false);
        $response->assertSee('Juara Matematika');
        $response->assertSee('100 Poin');
    }

    public function test_admin_can_create_achievement_with_upload(): void
    {
        Storage::fake('public');

        $file = UploadedFile::fake()->image('lencana.png', 200, 200);

        $response = $this->actingAs($this->admin)->post(route('admin.achievement.store'), [
            'nama_penghargaan' => 'Bintang Belajar',
            'minimal_poin_penghargaan' => 100,
            'gambar_penghargaan' => $file,
            'deskripsi_penghargaan' => 'Diberikan kepada siswa yang giat belajar',
            'status_aktif' => 1,
        ]);

        $response->assertRedirect(route('admin.achievement'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('penghargaan', [
            'nama_penghargaan' => 'Bintang Belajar',
            'minimal_poin_penghargaan' => 100,
            'deskripsi_penghargaan' => 'Diberikan kepada siswa yang giat belajar',
            'status_aktif' => true,
        ]);

        $achievement = Achievement::where('nama_penghargaan', 'Bintang Belajar')->first();
        $this->assertNotNull($achievement);
        $this->assertNotNull($achievement->gambar_penghargaan);
        Storage::disk('public')->assertExists($achievement->gambar_penghargaan);

        // Siswa dengan 150 poin harus otomatis mendapat pencapaian ini
        $this->assertDatabaseHas('pencapaian_pengguna', [
            'id_pengguna' => $this->student->id_pengguna,
            'kode_penghargaan' => $achievement->kode_penghargaan,
        ]);
    }

    public function test_create_achievement_requires_name_points_and_image(): void
    {
        $response = $this->actingAs($this->admin)->post(route('admin.achievement.store'), [
            'nama_penghargaan' => '',
            'minimal_poin_penghargaan' => '',
            'gambar_penghargaan' => '',
        ]);

        $response->assertSessionHasErrors(['nama_penghargaan', 'minimal_poin_penghargaan', 'gambar_penghargaan']);
    }

    public function test_admin_can_update_achievement(): void
    {
        Storage::fake('public');

        $oldFile = UploadedFile::fake()->image('old_badge.png');
        $oldPath = $oldFile->store('achievements', 'public');

        $achievement = Achievement::create([
            'nama_penghargaan' => 'Nama Awal',
            'minimal_poin_penghargaan' => 50,
            'gambar_penghargaan' => $oldPath,
            'deskripsi_penghargaan' => 'Deskripsi lama',
            'status_aktif' => true,
        ]);

        $newFile = UploadedFile::fake()->image('new_badge.png');

        $response = $this->actingAs($this->admin)->put(route('admin.achievement.update', $achievement->kode_penghargaan), [
            'nama_penghargaan' => 'Nama Diperbarui',
            'minimal_poin_penghargaan' => 200,
            'gambar_penghargaan' => $newFile,
            'deskripsi_penghargaan' => 'Deskripsi baru',
            'status_aktif' => 1,
        ]);

        $response->assertRedirect(route('admin.achievement'));

        $achievement->refresh();
        $this->assertSame('Nama Diperbarui', $achievement->nama_penghargaan);
        $this->assertSame(200, $achievement->minimal_poin_penghargaan);
        $this->assertSame('Deskripsi baru', $achievement->deskripsi_penghargaan);

        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($achievement->gambar_penghargaan);
    }

    public function test_admin_can_delete_achievement(): void
    {
        Storage::fake('public');

        $file = UploadedFile::fake()->image('badge_delete.png');
        $path = $file->store('achievements', 'public');

        $achievement = Achievement::create([
            'nama_penghargaan' => 'Penghargaan Dihapus',
            'minimal_poin_penghargaan' => 300,
            'gambar_penghargaan' => $path,
            'status_aktif' => true,
        ]);

        $response = $this->actingAs($this->admin)->delete(route('admin.achievement.destroy', $achievement->kode_penghargaan));

        $response->assertRedirect(route('admin.achievement'));
        $this->assertDatabaseMissing('penghargaan', [
            'kode_penghargaan' => $achievement->kode_penghargaan,
        ]);
        Storage::disk('public')->assertMissing($path);
    }
}
