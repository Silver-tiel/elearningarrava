<?php

namespace Tests\Feature;

use App\Models\MasterReferensi;
use App\Models\Modul;
use App\Models\PilihanSoal;
use App\Models\ProgresModulSiswa;
use App\Models\Soal;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModulQuizIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware();
        $this->seed(MasterDataSeeder::class);
    }

    public function test_admin_dapat_membuat_modul_dengan_soal_kuis_evaluasi(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin);

        $payload = [
            'action_type' => 'publish',
            'judul_modul' => 'Matematika Aljabar Dasar',
            'kode_jenjang' => MasterReferensi::JENJANG_SMP,
            'kode_tingkat_kelas' => 'KLS-07',
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'file_link' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'poin_modul' => 80,
            'kkm_kuis' => 75,
            'soal' => [
                [
                    'pertanyaan' => 'Berapa nilai x jika 2x + 4 = 10?',
                    'kunci' => 1, // Opsi B (index 1) adalah benar
                    'pilihan' => [
                        ['teks' => '2'],
                        ['teks' => '3'],
                        ['teks' => '4'],
                        ['teks' => '5'],
                    ],
                ],
                [
                    'pertanyaan' => 'Hasil dari 5 x 6 adalah...',
                    'kunci' => 2, // Opsi C (index 2) adalah benar
                    'pilihan' => [
                        ['teks' => '25'],
                        ['teks' => '28'],
                        ['teks' => '30'],
                        ['teks' => '35'],
                    ],
                ],
            ],
        ];

        $response = $this->post(route('admin.modul.store'), $payload);
        $response->assertRedirect(route('admin.modul'));

        $modul = Modul::where('judul_modul', 'Matematika Aljabar Dasar')->first();
        $this->assertNotNull($modul);
        $this->assertSame(80, (int) $modul->poin_modul);
        $this->assertSame(75, (int) $modul->kkm_kuis);
        $this->assertTrue($modul->hasQuizModul());

        // Verifikasi soal tersimpan di tabel soal dengan kode_modul
        $soalList = Soal::where('kode_modul', $modul->kode_modul)->orderBy('urutan_soal')->get();
        $this->assertCount(2, $soalList);

        // Verifikasi pilihan dan kunci jawaban soal #1
        $soal1 = $soalList[0];
        $this->assertSame('Berapa nilai x jika 2x + 4 = 10?', $soal1->teks_pertanyaan);
        $pilihan1 = PilihanSoal::where('kode_soal', $soal1->kode_soal)->get();
        $this->assertCount(4, $pilihan1);
        $kunci1 = $pilihan1->firstWhere('status_benar', true);
        $this->assertNotNull($kunci1);
        $this->assertSame('3', $kunci1->teks_pilihan);
    }

    public function test_module_rejects_a_grade_from_another_jenjang(): void
    {
        $this->actingAs($this->makeAdmin());

        $this->from(route('admin.modul.create'))
            ->post(route('admin.modul.store'), [
                'action_type' => 'draft',
                'judul_modul' => 'Modul Dengan Kelas Tidak Cocok',
                'kode_jenjang' => MasterReferensi::JENJANG_SD,
                'kode_tingkat_kelas' => 'KLS-07',
                'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
                'file_link' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            ])
            ->assertRedirect(route('admin.modul.create'))
            ->assertSessionHasErrors('kode_tingkat_kelas');
    }

    public function test_student_cannot_open_or_submit_a_module_for_another_class(): void
    {
        $student = $this->makeSiswa(MasterReferensi::JENJANG_SD, 0);
        $this->actingAs($student);
        $module = Modul::create([
            'judul_modul' => 'Modul Kelas 2',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => 'KLS-02',
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'status_modul' => 'Tersedia',
        ]);

        $this->get(route('siswa.modul.materi', $module->kode_modul))
            ->assertRedirect(route('siswa.modul'))
            ->assertSessionHasErrors('modul');
        $this->post(route('siswa.modul.kuis_submit', $module->kode_modul))
            ->assertForbidden();
    }

    public function test_admin_dapat_memperbarui_soal_kuis_modul(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin);

        $modul = Modul::create([
            'judul_modul' => 'IPA Tata Surya',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => 'KLS-01',
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'status_modul' => 'Tersedia',
            'poin_modul' => 50,
            'kkm_kuis' => 70,
        ]);

        $updatePayload = [
            'action_type' => 'publish',
            'judul_modul' => 'IPA Tata Surya Revisi',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => 'KLS-01',
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'file_link' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'poin_modul' => 100,
            'kkm_kuis' => 80,
            'soal' => [
                [
                    'pertanyaan' => 'Planet terdekat dari matahari adalah...',
                    'kunci' => 0, // Merkurius (A)
                    'pilihan' => [
                        ['teks' => 'Merkurius'],
                        ['teks' => 'Venus'],
                        ['teks' => 'Bumi'],
                        ['teks' => 'Mars'],
                    ],
                ],
            ],
        ];

        $response = $this->put(route('admin.modul.update', $modul->kode_modul), $updatePayload);
        $response->assertRedirect(route('admin.modul'));

        $modul->refresh();
        $this->assertSame('IPA Tata Surya Revisi', $modul->judul_modul);
        $this->assertSame(100, (int) $modul->poin_modul);
        $this->assertSame(80, (int) $modul->kkm_kuis);

        $soalList = Soal::where('kode_modul', $modul->kode_modul)->get();
        $this->assertCount(1, $soalList);
        $this->assertSame('Planet terdekat dari matahari adalah...', $soalList->first()->teks_pertanyaan);
    }

    public function test_modul_dengan_kuis_belum_tuntas_jika_hanya_materi_selesai(): void
    {
        $siswa = $this->makeSiswa(MasterReferensi::JENJANG_SD, 0);
        $this->actingAs($siswa);

        $modul = $this->createModulWithQuiz(MasterReferensi::JENJANG_SD, 60, 70);

        // Siswa menandai materi selesai
        $response = $this->post(route('siswa.modul.selesai_materi', $modul->kode_modul));
        $response->assertSessionHas('success');

        $progres = ProgresModulSiswa::where('id_siswa', $siswa->id_pengguna)
            ->where('kode_modul', $modul->kode_modul)
            ->first();

        $this->assertNotNull($progres);
        $this->assertTrue($progres->materi_selesai);
        $this->assertFalse($progres->kuis_lulus);
        $this->assertFalse($progres->status_tuntas); // Belum tuntas karena ada kuis modul!
        $this->assertSame(0, (int) $siswa->fresh()->total_poin); // Poin belum diberikan!
    }

    public function test_siswa_gagal_kuis_jika_skor_dibawah_kkm_dan_tidak_dapat_poin(): void
    {
        $siswa = $this->makeSiswa(MasterReferensi::JENJANG_SD, 0);
        $this->actingAs($siswa);

        $modul = $this->createModulWithQuiz(MasterReferensi::JENJANG_SD, 50, 70);
        $soal = $modul->soalModul->first();
        $pilihanSalah = $soal->pilihanSoal->firstWhere('status_benar', false);

        // Siswa submit jawaban salah
        $response = $this->post(route('siswa.modul.kuis_submit', $modul->kode_modul), [
            'jawaban' => [
                $soal->kode_soal => $pilihanSalah->id_pilihan,
            ],
        ]);

        $response->assertSessionHas('error');

        $progres = ProgresModulSiswa::where('id_siswa', $siswa->id_pengguna)
            ->where('kode_modul', $modul->kode_modul)
            ->first();

        $this->assertNotNull($progres);
        $this->assertFalse($progres->kuis_lulus);
        $this->assertSame(0, (int) $progres->nilai_kuis);
        $this->assertFalse($progres->status_tuntas);
        $this->assertSame(0, (int) $siswa->fresh()->total_poin);
    }

    public function test_modul_tuntas_sempurna_dan_dapat_poin_saat_materi_selesai_dan_kuis_lulus(): void
    {
        $siswa = $this->makeSiswa(MasterReferensi::JENJANG_SD, 100);
        $this->actingAs($siswa);

        $modul = $this->createModulWithQuiz(MasterReferensi::JENJANG_SD, 50, 70);
        $soal = $modul->soalModul->first();
        $pilihanBenar = $soal->pilihanSoal->firstWhere('status_benar', true);

        // 1. Siswa selesaikan materi
        $this->post(route('siswa.modul.selesai_materi', $modul->kode_modul));

        // 2. Siswa kerjakan kuis dan lulus KKM (100 >= 70)
        $response = $this->post(route('siswa.modul.kuis_submit', $modul->kode_modul), [
            'jawaban' => [
                $soal->kode_soal => $pilihanBenar->id_pilihan,
            ],
        ]);

        $response->assertSessionHas('success');

        $progres = ProgresModulSiswa::where('id_siswa', $siswa->id_pengguna)
            ->where('kode_modul', $modul->kode_modul)
            ->first();

        $this->assertNotNull($progres);
        $this->assertTrue($progres->materi_selesai);
        $this->assertTrue($progres->kuis_lulus);
        $this->assertSame(100, (int) $progres->nilai_kuis);
        $this->assertTrue($progres->status_tuntas); // Keduanya terpenuhi -> Modul Tuntas!
        $this->assertSame(50, (int) $progres->poin_didapat);

        // Poin siswa bertambah dari 100 + 50 = 150
        $this->assertSame(150, (int) $siswa->fresh()->total_poin);
    }

    public function test_mengerjakan_ulang_kuis_setelah_tuntas_tidak_memberikan_poin_ganda(): void
    {
        $siswa = $this->makeSiswa(MasterReferensi::JENJANG_SD, 200);
        $this->actingAs($siswa);

        $modul = $this->createModulWithQuiz(MasterReferensi::JENJANG_SD, 50, 70);
        $soal = $modul->soalModul->first();
        $pilihanBenar = $soal->pilihanSoal->firstWhere('status_benar', true);

        // Langkah 1: Tuntaskan materi dan kuis pertama kali
        $this->post(route('siswa.modul.selesai_materi', $modul->kode_modul));
        $this->post(route('siswa.modul.kuis_submit', $modul->kode_modul), [
            'jawaban' => [$soal->kode_soal => $pilihanBenar->id_pilihan],
        ]);

        $this->assertSame(250, (int) $siswa->fresh()->total_poin);

        // Langkah 2: Siswa mengulang kuis dan lulus lagi
        $this->post(route('siswa.modul.kuis_submit', $modul->kode_modul), [
            'jawaban' => [$soal->kode_soal => $pilihanBenar->id_pilihan],
        ]);

        // Poin harus tetap 250 (tidak ada exploit farming)
        $this->assertSame(250, (int) $siswa->fresh()->total_poin);
    }

    public function test_modul_tanpa_kuis_langsung_tuntas_saat_materi_selesai(): void
    {
        $siswa = $this->makeSiswa(MasterReferensi::JENJANG_SD, 50);
        $this->actingAs($siswa);

        $modul = Modul::create([
            'judul_modul' => 'Modul Bacaan Ringan',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tipe_modul' => MasterReferensi::MODUL_PDF,
            'status_modul' => 'Tersedia',
            'poin_modul' => 30,
        ]);

        // Karena tidak punya soal kuis modul, menandai materi langsung menuntaskan modul
        $response = $this->post(route('siswa.modul.selesai_materi', $modul->kode_modul));
        $response->assertSessionHas('success');

        $progres = ProgresModulSiswa::where('id_siswa', $siswa->id_pengguna)
            ->where('kode_modul', $modul->kode_modul)
            ->first();

        $this->assertNotNull($progres);
        $this->assertTrue($progres->materi_selesai);
        $this->assertTrue($progres->status_tuntas);
        $this->assertSame(80, (int) $siswa->fresh()->total_poin); // 50 + 30
    }

    private function createModulWithQuiz(string $kodeJenjang = MasterReferensi::JENJANG_SD, int $poinModul = 50, int $kkm = 70): Modul
    {
        $modul = Modul::create([
            'judul_modul' => 'Modul Biologi Sel ' . uniqid(),
            'kode_jenjang' => $kodeJenjang,
            'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
            'status_modul' => 'Tersedia',
            'poin_modul' => $poinModul,
            'kkm_kuis' => $kkm,
        ]);

        $soal = Soal::create([
            'kode_modul' => $modul->kode_modul,
            'kode_jenis_soal' => MasterReferensi::SOAL_PG,
            'teks_pertanyaan' => 'Organel sel yang berfungsi sebagai pembangkit energi adalah?',
            'poin_soal' => 10,
            'urutan_soal' => 1,
        ]);

        PilihanSoal::create([
            'kode_soal' => $soal->kode_soal,
            'label_pilihan' => 'A',
            'teks_pilihan' => 'Mitokondria',
            'status_benar' => true,
        ]);

        PilihanSoal::create([
            'kode_soal' => $soal->kode_soal,
            'label_pilihan' => 'B',
            'teks_pilihan' => 'Ribosom',
            'status_benar' => false,
        ]);

        return $modul->load('soalModul.pilihanSoal');
    }

    private function makeAdmin(): User
    {
        return User::create([
            'nama_pengguna' => 'Admin Pengelola Modul',
            'email' => 'admin-modul-' . uniqid() . '@example.com',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_ADMIN,
        ]);
    }

    private function makeSiswa(string $jenjang = MasterReferensi::JENJANG_SD, int $initialPoin = 0): User
    {
        $siswa = User::create([
            'nama_pengguna' => 'Siswa Belajar Modul',
            'email' => 'siswa-modul-' . uniqid() . '@example.com',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
            'kode_jenjang' => $jenjang,
            'kode_tingkat_kelas' => $jenjang === MasterReferensi::JENJANG_SD ? 'KLS-01' : 'KLS-07',
        ]);

        if ($initialPoin > 0) {
            $dummyModul = Modul::create([
                'judul_modul' => 'Modul Awal Poin ' . uniqid(),
                'kode_jenjang' => $jenjang,
                'kode_tipe_modul' => MasterReferensi::MODUL_PDF,
                'status_modul' => 'Draf',
                'poin_modul' => $initialPoin,
            ]);

            ProgresModulSiswa::create([
                'id_siswa' => $siswa->id_pengguna,
                'kode_modul' => $dummyModul->kode_modul,
                'materi_selesai' => true,
                'kuis_selesai' => true,
                'kuis_lulus' => true,
                'nilai_kuis' => 100,
                'status_tuntas' => true,
                'poin_didapat' => $initialPoin,
            ]);
        }

        return $siswa->fresh();
    }
}
