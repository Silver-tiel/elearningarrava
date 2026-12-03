<?php

namespace Tests\Feature;

use App\Models\MasterReferensi;
use App\Models\Modul;
use App\Models\Quiz;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ModulDraftAndSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware();
        $this->seed(MasterDataSeeder::class);
    }

    public function test_admin_cannot_save_modul_as_draft_without_media(): void
    {
        $this->actingAs($this->makeAdmin());

        $response = $this->post(route('admin.modul.store'), [
            'action_type' => 'draft',
            'judul_modul' => 'Modul Konsep Belum Matang',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => 'KLS-01',
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
        ]);

        $response->assertSessionHasErrors('file_link');
        $this->assertDatabaseMissing('modul', ['judul_modul' => 'Modul Konsep Belum Matang']);
    }

    public function test_module_titles_allow_only_unicode_letters_numbers_spaces_dots_and_hyphens(): void
    {
        Storage::fake('public');
        $this->actingAs($this->makeAdmin());

        $this->post(route('admin.modul.store'), [
            'action_type' => 'publish',
            'judul_modul' => 'Modul: Aljabar',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => 'KLS-01',
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'file_link' => 'https://example.test/video',
        ])->assertSessionHasErrors('judul_modul');

        $this->post(route('admin.modul.store'), [
            'action_type' => 'publish',
            'judul_modul' => 'Modul Aljabar-Élan 2.1',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => 'KLS-01',
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'file_link' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        ])->assertRedirect(route('admin.modul'));

        $module = Modul::create([
            'judul_modul' => 'Modul Lama',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => 'KLS-01',
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'berkas_materi' => 'https://example.test/video',
            'tipe_berkas' => 'tautan',
            'status_modul' => 'Tersedia',
        ]);

        $this->put(route('admin.modul.update', $module->kode_modul), [
            'action_type' => 'publish',
            'judul_modul' => 'Modul (Baru)',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => 'KLS-01',
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'file_link' => 'https://example.test/video',
        ])->assertSessionHasErrors('judul_modul');

        $this->postJson('/api/modules', [
            'judul_modul' => 'API Modul #1',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => 'KLS-01',
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'file_link' => 'https://example.test/video',
        ])->assertStatus(422)->assertJsonValidationErrors('judul_modul');
    }

    public function test_video_module_links_must_be_youtube_video_urls_on_create_update_and_api(): void
    {
        Storage::fake('public');
        $this->actingAs($this->makeAdmin());

        $this->post(route('admin.modul.store'), [
            'action_type' => 'publish',
            'judul_modul' => 'Video Modul Baru',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => 'KLS-01',
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'file_link' => 'https://vimeo.com/123456789',
        ])->assertSessionHasErrors('file_link');

        $this->post(route('admin.modul.store'), [
            'action_type' => 'publish',
            'judul_modul' => 'Video Modul Youtube',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => 'KLS-01',
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'file_link' => 'https://youtu.be/dQw4w9WgXcQ',
        ])->assertRedirect(route('admin.modul'));

        $module = Modul::create([
            'judul_modul' => 'Video Modul Lama',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => 'KLS-01',
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'berkas_materi' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'tipe_berkas' => 'tautan',
            'status_modul' => 'Tersedia',
        ]);

        $this->put(route('admin.modul.update', $module->kode_modul), [
            'action_type' => 'publish',
            'judul_modul' => 'Video Modul Lama',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => 'KLS-01',
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'file_link' => 'https://example.test/not-youtube',
        ])->assertSessionHasErrors('file_link');

        $this->postJson('/api/modules', [
            'judul_modul' => 'API Video Modul',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => 'KLS-01',
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'file_link' => 'https://example.test/video',
        ])->assertStatus(422)->assertJsonValidationErrors('file_link');

        $this->putJson('/api/modules/' . $module->kode_modul, [
            'judul_modul' => 'Video Modul Lama',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => 'KLS-01',
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'file_link' => 'https://example.test/video',
        ])->assertStatus(422)->assertJsonValidationErrors('file_link');
    }

    public function test_module_quiz_is_optional_symbols_are_allowed_in_questions_and_choices_are_required(): void
    {
        Storage::fake('public');
        $this->actingAs($this->makeAdmin());
        $videoLink = 'https://youtu.be/dQw4w9WgXcQ';

        $this->post(route('admin.modul.store'), [
            'action_type' => 'draft',
            'judul_modul' => 'Modul Tanpa Kuis',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => 'KLS-01',
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'file_link' => $videoLink,
        ])->assertRedirect(route('admin.modul'));
        $this->assertDatabaseHas('modul', ['judul_modul' => 'Modul Tanpa Kuis']);

        $this->post(route('admin.modul.store'), [
            'action_type' => 'draft',
            'judul_modul' => 'Modul Pertanyaan Simbol',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => 'KLS-01',
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'file_link' => 'https://youtu.be/a1B2c3D4e5F',
            'soal' => [
                ['pertanyaan' => 'Apa itu aljabar?', 'pilihan' => [
                    ['teks' => 'Konsep matematika'],
                    ['teks' => 'Konsep bahasa'],
                ]],
            ],
        ])->assertRedirect(route('admin.modul'));
        $this->assertDatabaseHas('modul', ['judul_modul' => 'Modul Pertanyaan Simbol']);
        $this->assertDatabaseHas('soal', ['teks_pertanyaan' => 'Apa itu aljabar?']);

        $this->post(route('admin.modul.store'), [
            'action_type' => 'draft',
            'judul_modul' => 'Modul Pilihan Kurang',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => 'KLS-01',
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'file_link' => 'https://youtu.be/z9Y8x7W6v5U',
            'soal' => [
                ['pertanyaan' => 'Apa itu aljabar', 'pilihan' => [
                    ['teks' => 'Konsep matematika'],
                    ['teks' => ''],
                    ['teks' => ''],
                    ['teks' => ''],
                ]],
            ],
        ])->assertSessionHasErrors('soal.0.pilihan');
        $this->assertDatabaseMissing('modul', ['judul_modul' => 'Modul Pilihan Kurang']);

        $module = Modul::create([
            'judul_modul' => 'Modul Edit Kuis',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => 'KLS-01',
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'berkas_materi' => 'https://youtu.be/b2C3d4E5f6G',
            'tipe_berkas' => 'tautan',
            'status_modul' => 'Draf',
        ]);

        $this->put(route('admin.modul.update', $module->kode_modul), [
            'action_type' => 'draft',
            'judul_modul' => 'Modul Edit Kuis',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => 'KLS-01',
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'file_link' => 'https://youtu.be/b2C3d4E5f6G',
            'soal' => [
                ['pertanyaan' => 'Pertanyaan valid?! (2 + 2)', 'pilihan' => [
                    ['teks' => 'Jawaban satu'],
                    ['teks' => ''],
                    ['teks' => ''],
                    ['teks' => ''],
                ]],
            ],
        ])->assertSessionHasErrors('soal.0.pilihan');
    }

    public function test_admin_must_upload_pdf_for_pdf_module(): void
    {
        Storage::fake('public');
        $this->actingAs($this->makeAdmin());

        $this->post(route('admin.modul.store'), [
            'action_type' => 'publish',
            'judul_modul' => 'Modul PDF Tanpa Berkas',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => 'KLS-01',
            'kode_tipe_modul' => MasterReferensi::MODUL_PDF,
        ])->assertSessionHasErrors('file_upload');

        $this->assertDatabaseMissing('modul', ['judul_modul' => 'Modul PDF Tanpa Berkas']);
    }

    public function test_pdf_uploads_over_ten_mb_are_rejected(): void
    {
        Storage::fake('public');
        $this->actingAs($this->makeAdmin());

        $this->post(route('admin.modul.store'), [
            'action_type' => 'publish',
            'judul_modul' => 'Modul PDF Terlalu Besar',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => 'KLS-01',
            'kode_tipe_modul' => MasterReferensi::MODUL_PDF,
            'file_upload' => UploadedFile::fake()->create('materi-besar.pdf', 10241, 'application/pdf'),
        ])->assertSessionHasErrors('file_upload');

        $this->postJson('/api/modules', [
            'judul_modul' => 'API PDF Terlalu Besar',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => 'KLS-01',
            'kode_tipe_modul' => MasterReferensi::MODUL_PDF,
            'file_upload' => UploadedFile::fake()->create('materi-besar-api.pdf', 10241, 'application/pdf'),
        ])->assertStatus(422)->assertJsonValidationErrors('file_upload');
    }

    public function test_pdf_module_rejects_video_link_even_when_a_pdf_is_uploaded(): void
    {
        Storage::fake('public');
        $this->actingAs($this->makeAdmin());

        $this->post(route('admin.modul.store'), [
            'action_type' => 'publish',
            'judul_modul' => 'Modul PDF dengan Tautan Video',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => 'KLS-01',
            'kode_tipe_modul' => MasterReferensi::MODUL_PDF,
            'file_upload' => UploadedFile::fake()->create('materi.pdf', 10, 'application/pdf'),
            'file_link' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        ])->assertSessionHasErrors('file_link');

        $this->assertDatabaseMissing('modul', ['judul_modul' => 'Modul PDF dengan Tautan Video']);
    }

    public function test_admin_can_save_pdf_module_with_uploaded_pdf(): void
    {
        Storage::fake('public');
        $this->actingAs($this->makeAdmin());

        $this->post(route('admin.modul.store'), [
            'action_type' => 'publish',
            'judul_modul' => 'Modul PDF dengan Berkas',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => 'KLS-01',
            'kode_tipe_modul' => MasterReferensi::MODUL_PDF,
            'file_upload' => UploadedFile::fake()->create('materi.pdf', 10, 'application/pdf'),
        ])->assertRedirect(route('admin.modul'));

        $modul = Modul::where('judul_modul', 'Modul PDF dengan Berkas')->firstOrFail();
        $this->assertSame('pdf', $modul->tipe_berkas);
        Storage::disk('public')->assertExists($modul->berkas_materi);
    }

    public function test_api_rejects_modules_without_media_matching_the_selected_type(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin, 'sanctum');

        $this->postJson('/api/modules', [
            'judul_modul' => 'API Video Tanpa Tautan',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => 'KLS-01',
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
        ])->assertStatus(422)->assertJsonValidationErrors('file_link');

        $this->postJson('/api/modules', [
            'judul_modul' => 'API PDF Tanpa Berkas',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => 'KLS-01',
            'kode_tipe_modul' => MasterReferensi::MODUL_PDF,
        ])->assertStatus(422)->assertJsonValidationErrors('file_upload');

        $this->assertDatabaseMissing('modul', ['judul_modul' => 'API Video Tanpa Tautan']);
        $this->assertDatabaseMissing('modul', ['judul_modul' => 'API PDF Tanpa Berkas']);

        $modul = Modul::create([
            'judul_modul' => 'API Modul Lama Tanpa Media',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => 'KLS-01',
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'status_modul' => 'Tersedia',
        ]);
        $this->putJson('/api/modules/' . $modul->kode_modul, [
            'judul_modul' => 'API Modul Lama Tanpa Media',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => 'KLS-01',
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
        ])->assertStatus(422)->assertJsonValidationErrors('file_link');
    }

    public function test_admin_can_save_modul_as_draft_with_video_link(): void
    {
        $this->actingAs($this->makeAdmin());

        $response = $this->post(route('admin.modul.store'), [
            'action_type' => 'draft',
            'judul_modul' => 'Modul Draf dengan Tautan',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => 'KLS-01',
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'file_link' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        ]);

        $response->assertRedirect(route('admin.modul'));
        $response->assertSessionHas('success');

        $modul = Modul::where('judul_modul', 'Modul Draf dengan Tautan')->first();
        $this->assertNotNull($modul);
        $this->assertTrue($modul->isDraft());
        $this->assertSame('Draf', $modul->status_modul);
    }

    public function test_admin_can_publish_modul(): void
    {
        $this->actingAs($this->makeAdmin());

        $response = $this->post(route('admin.modul.store'), [
            'action_type' => 'publish',
            'judul_modul' => 'Modul Siap Terbit',
            'kode_jenjang' => MasterReferensi::JENJANG_SMP,
            'kode_tingkat_kelas' => 'KLS-07',
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'file_link' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        ]);

        $response->assertRedirect(route('admin.modul'));
        $modul = Modul::where('judul_modul', 'Modul Siap Terbit')->first();
        $this->assertNotNull($modul);
        $this->assertTrue($modul->isPublished());
        $this->assertSame('Tersedia', $modul->status_modul);
    }

    public function test_admin_cannot_publish_modul_with_removed_article_type(): void
    {
        $this->actingAs($this->makeAdmin());

        $response = $this->post(route('admin.modul.store'), [
            'action_type' => 'publish',
            'judul_modul' => 'Modul Tipe Tidak Tersedia',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => 'KLS-01',
            'kode_tipe_modul' => 'MDL-ARTIKEL-TIDAK-ADA',
            'file_link' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        ]);

        $response->assertSessionHasErrors('kode_tipe_modul');
        $this->assertDatabaseMissing('modul', ['judul_modul' => 'Modul Tipe Tidak Tersedia']);
    }

    public function test_modul_quiz_sync_allows_quiz_with_same_jenjang(): void
    {
        $this->actingAs($this->makeAdmin());

        $quizSma = Quiz::create([
            'judul_kuis' => 'Kuis Fisika SMA',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_tingkat_kelas' => 'KLS-10',
            'kode_tipe_kuis' => MasterReferensi::KUIS_HARIAN,
            'kode_tingkat_kuis' => MasterReferensi::TINGKAT_MUDAH,
            'status_kuis' => 'Tersedia',
        ]);

        $response = $this->post(route('admin.modul.store'), [
            'action_type' => 'publish',
            'judul_modul' => 'Modul Fisika Gelombang',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA, // Jenjang sama (SMA)
            'kode_tingkat_kelas' => 'KLS-10',
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'kode_kuis' => $quizSma->kode_kuis,
            'file_link' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        ]);

        $response->assertRedirect(route('admin.modul'));
        $modul = Modul::where('judul_modul', 'Modul Fisika Gelombang')->first();
        $this->assertNotNull($modul);
        $this->assertSame($quizSma->kode_kuis, $modul->kode_kuis);
    }

    public function test_modul_quiz_sync_rejects_quiz_with_different_jenjang(): void
    {
        $this->actingAs($this->makeAdmin());

        $quizSmp = Quiz::create([
            'judul_kuis' => 'Kuis IPA SMP',
            'kode_jenjang' => MasterReferensi::JENJANG_SMP, // SMP
            'kode_tingkat_kelas' => 'KLS-07',
            'kode_tipe_kuis' => MasterReferensi::KUIS_HARIAN,
            'kode_tingkat_kuis' => MasterReferensi::TINGKAT_MUDAH,
            'status_kuis' => 'Tersedia',
        ]);

        $response = $this->post(route('admin.modul.store'), [
            'action_type' => 'publish',
            'judul_modul' => 'Modul Biologi SMA',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA, // SMA (berbeda jenjang dengan quiz)
            'kode_tingkat_kelas' => 'KLS-10',
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'kode_kuis' => $quizSmp->kode_kuis,
            'file_link' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        ]);

        $response->assertSessionHasErrors('kode_kuis');
        $this->assertNull(Modul::where('judul_modul', 'Modul Biologi SMA')->first());
    }

    public function test_admin_can_update_modul_draft_to_published_and_vice_versa(): void
    {
        $this->actingAs($this->makeAdmin());

        $modul = Modul::create([
            'judul_modul' => 'Modul Draf Pertama',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => 'KLS-01',
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'status_modul' => 'Draf',
        ]);

        // Modul tanpa media tidak dapat diterbitkan.
        $this->put(route('admin.modul.update', $modul->kode_modul), [
            'action_type' => 'publish',
            'judul_modul' => 'Modul Draf Pertama',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => 'KLS-01',
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
        ])->assertSessionHasErrors('file_link');
        $this->assertTrue($modul->fresh()->isDraft());

        // Update ke Publish setelah tautan video diisi.
        $this->put(route('admin.modul.update', $modul->kode_modul), [
            'action_type' => 'publish',
            'judul_modul' => 'Modul Draf Pertama',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => 'KLS-01',
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'file_link' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        ])->assertRedirect(route('admin.modul'));

        $modul->refresh();
        $this->assertTrue($modul->isPublished());
        $this->assertSame('Tersedia', $modul->status_modul);

        // Update kembali ke Draf
        $this->put(route('admin.modul.update', $modul->kode_modul), [
            'action_type' => 'draft',
            'judul_modul' => 'Modul Draf Pertama',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => 'KLS-01',
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
        ])->assertRedirect(route('admin.modul'));

        $modul->refresh();
        $this->assertTrue($modul->isDraft());
        $this->assertSame('Draf', $modul->status_modul);
    }

    public function test_admin_can_filter_and_sort_modul(): void
    {
        $this->actingAs($this->makeAdmin());

        Modul::create([
            'judul_modul' => 'Modul Z Terbit SD',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => 'KLS-01',
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'status_modul' => 'Tersedia',
        ]);

        Modul::create([
            'judul_modul' => 'Modul A Draf SMP',
            'kode_jenjang' => MasterReferensi::JENJANG_SMP,
            'kode_tingkat_kelas' => 'KLS-07',
            'kode_tipe_modul' => MasterReferensi::MODUL_PDF,
            'status_modul' => 'Draf',
        ]);

        // Filter status: draft
        $this->get(route('admin.modul', ['status' => 'draft']))
            ->assertOk()
            ->assertSee('Modul A Draf SMP')
            ->assertDontSee('Modul Z Terbit SD');

        // Filter status: published
        $this->get(route('admin.modul', ['status' => 'published']))
            ->assertOk()
            ->assertSee('Modul Z Terbit SD')
            ->assertDontSee('Modul A Draf SMP');

        // Filter jenjang: JNJ-SD
        $this->get(route('admin.modul', ['jenjang' => MasterReferensi::JENJANG_SD]))
            ->assertOk()
            ->assertSee('Modul Z Terbit SD')
            ->assertDontSee('Modul A Draf SMP');
    }

    public function test_draft_modul_is_hidden_from_siswa(): void
    {
        $siswa = User::create([
            'nama_pengguna' => 'Siswa Pengakses',
            'email' => 'siswa-modul-draft@example.com',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
        ]);

        Modul::create([
            'judul_modul' => 'Modul Terbit Siswa',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'status_modul' => 'Tersedia',
        ]);

        Modul::create([
            'judul_modul' => 'Modul Rahasia Draf',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'status_modul' => 'Draf',
        ]);

        $this->actingAs($siswa);

        // Di halaman belajar / modul
        $this->get(route('siswa.modul'))
            ->assertOk()
            ->assertSee('Modul Terbit Siswa')
            ->assertDontSee('Modul Rahasia Draf');

        // Di dashboard siswa
        $this->get(route('siswa.dashboard'))
            ->assertOk()
            ->assertSee('Modul Terbit Siswa')
            ->assertDontSee('Modul Rahasia Draf');
    }

    public function test_siswa_cannot_access_draft_modul_detail_or_latihan(): void
    {
        $siswa = User::create([
            'nama_pengguna' => 'Siswa Coba Akses Draf',
            'email' => 'siswa-forbidden-modul@example.com',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
        ]);

        $modulDraft = Modul::create([
            'judul_modul' => 'Modul Draf Belum Boleh Dibuka',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'status_modul' => 'Draf',
        ]);

        $this->actingAs($siswa);

        // Detail materi modul
        $this->get(route('siswa.modul.materi', $modulDraft->kode_modul))
            ->assertRedirect(route('siswa.modul'))
            ->assertSessionHasErrors('modul');

        // Latihan soal modul
        $this->get(route('siswa.modul.latihan', $modulDraft->kode_modul))
            ->assertRedirect(route('siswa.modul'))
            ->assertSessionHasErrors('modul');
    }

    public function test_siswa_only_sees_modul_matching_their_jenjang(): void
    {
        $siswaSD = User::create([
            'nama_pengguna' => 'Siswa SD Jenjang 1',
            'email' => 'siswa-sd-' . uniqid() . '@example.com',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
        ]);

        Modul::create([
            'judul_modul' => 'Matematika Dasar SD Khusus',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'status_modul' => 'Tersedia',
        ]);

        Modul::create([
            'judul_modul' => 'Biologi Ekosistem SMP Khusus',
            'kode_jenjang' => MasterReferensi::JENJANG_SMP,
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'status_modul' => 'Tersedia',
        ]);

        $this->actingAs($siswaSD);

        // Halaman modul / belajar
        $this->get(route('siswa.modul'))
            ->assertOk()
            ->assertSee('Matematika Dasar SD Khusus')
            ->assertDontSee('Biologi Ekosistem SMP Khusus')
            ->assertDontSee('modul-jenjang-chips', false)
            ->assertDontSee('Jenjang Saya');

        // Parameter jenjang=Semua harus diabaikan dan tetap terkunci ke jenjang siswa
        $this->get(route('siswa.modul', ['jenjang' => 'Semua']))
            ->assertOk()
            ->assertSee('Matematika Dasar SD Khusus')
            ->assertDontSee('Biologi Ekosistem SMP Khusus')
            ->assertDontSee('modul-jenjang-chips', false)
            ->assertDontSee('Jenjang Saya');

        // Dashboard siswa
        $this->get(route('siswa.dashboard'))
            ->assertOk()
            ->assertSee('Matematika Dasar SD Khusus')
            ->assertDontSee('Biologi Ekosistem SMP Khusus');
    }

    public function test_siswa_cannot_access_different_jenjang_modul_detail_or_latihan(): void
    {
        $siswaSD = User::create([
            'nama_pengguna' => 'Siswa SD Penasaran',
            'email' => 'siswa-sd-penasaran-' . uniqid() . '@example.com',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
        ]);

        $modulSMA = Modul::create([
            'judul_modul' => 'Fisika Kuantum SMA',
            'kode_jenjang' => MasterReferensi::JENJANG_SMA,
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'status_modul' => 'Tersedia',
        ]);

        $this->actingAs($siswaSD);

        // Akses materi modul beda jenjang langsung via URL
        $this->get(route('siswa.modul.materi', $modulSMA->kode_modul))
            ->assertRedirect(route('siswa.modul'))
            ->assertSessionHasErrors('modul');

        // Akses latihan soal modul beda jenjang langsung via URL
        $this->get(route('siswa.modul.latihan', $modulSMA->kode_modul))
            ->assertRedirect(route('siswa.modul'))
            ->assertSessionHasErrors('modul');
    }

    private function makeAdmin(): User
    {
        return User::create([
            'nama_pengguna' => 'Admin Modul',
            'email' => 'admin-modul-' . uniqid() . '@example.com',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_ADMIN,
        ]);
    }
}
