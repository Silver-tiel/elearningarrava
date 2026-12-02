<?php

namespace Tests\Feature;

use App\Models\Kelas;
use App\Models\MasterReferensi;
use App\Models\Presensi;
use App\Models\SesiPresensi;
use App\Models\TingkatKelas;
use App\Models\User;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** API aplikasi mobile: absensi mentor (QR), riwayat presensi, dan kelas berjadwal. */
class MobileApiAbsensiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterDataSeeder::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ---------- helper ----------

    private function user(string $role, string $nama, ?string $jenjang = null): User
    {
        return User::create([
            'nama_pengguna' => $nama,
            'email' => strtolower(preg_replace('/[^a-z0-9]+/i', '', $nama) . Str::random(4)) . '@example.com',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => $role,
            'kode_jenjang' => $jenjang,
        ]);
    }

    private function masuk(User $user): User
    {
        Sanctum::actingAs($user, ['*']);

        return $user;
    }

    private function tingkatKelas(string $nama = 'Kelas 1', string $jenjang = MasterReferensi::JENJANG_SD): string
    {
        $tingkat = TingkatKelas::where('kode_jenjang', $jenjang)->where('nama_tingkat_kelas', $nama)->first();
        if ($tingkat) {
            return $tingkat->kode_tingkat_kelas;
        }

        return TingkatKelas::create([
            'kode_tingkat_kelas' => 'KLS-' . strtoupper(Str::random(5)),
            'kode_jenjang' => $jenjang,
            'nama_tingkat_kelas' => $nama,
            'urutan_tingkat' => 1,
            'status_aktif' => true,
        ])->kode_tingkat_kelas;
    }

    private function sesiMentor(array $ubah = []): SesiPresensi
    {
        $adminId = $ubah['id_guru'] ?? User::where('kode_tipe_pengguna', MasterReferensi::PERAN_ADMIN)->value('id_pengguna')
            ?? $this->user(MasterReferensi::PERAN_ADMIN, 'Admin Seed')->id_pengguna;
        $mulai = isset($ubah['starts_at']) ? Carbon::parse($ubah['starts_at']) : now()->subMinutes(5);
        $selesai = isset($ubah['expires_at']) ? Carbon::parse($ubah['expires_at']) : now()->addHour();
        unset($ubah['starts_at'], $ubah['expires_at']);

        return SesiPresensi::create(array_merge([
            'id_guru' => $adminId,
            'judul_sesi' => 'Absensi Mentor',
            'tanggal_sesi' => $mulai->toDateString(),
            'waktu_mulai' => $mulai->format('H:i:s'),
            'waktu_selesai' => $selesai->format('H:i:s'),
            'batas_kadaluarsa' => $selesai,
            'toleransi_telat_menit' => null,
            'token_sesi' => Str::random(64),
            'status_sesi' => SesiPresensi::STATUS_BUKA,
        ], $ubah));
    }

    private function dataSesi(array $ubah = []): array
    {
        return array_merge([
            'title' => 'Absensi Mentor Pagi',
            'starts_at' => now()->format('Y-m-d H:i'),
            'expires_at' => now()->addHours(2)->format('Y-m-d H:i'),
            'late_after_minutes' => 15,
        ], $ubah);
    }

    // ================= Absensi mentor: admin =================

    public function test_admin_membuat_sesi_dan_menerima_token_serta_tautan_qr(): void
    {
        $this->masuk($this->user(MasterReferensi::PERAN_ADMIN, 'Admin Api'));

        $res = $this->postJson('/api/attendance/sessions', $this->dataSesi())->assertCreated();

        $token = $res->json('data.token');
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{64}$/', $token);
        $this->assertStringContainsString($token, $res->json('data.check_in_url'));
        $this->assertSame(SesiPresensi::STATUS_BUKA, $res->json('data.status'));
        $this->assertDatabaseHas('sesi_presensi', ['judul_sesi' => 'Absensi Mentor Pagi', 'token_sesi' => $token]);
    }

    public function test_validasi_pembuatan_sesi_via_api(): void
    {
        $this->masuk($this->user(MasterReferensi::PERAN_ADMIN, 'Admin Api'));

        $this->postJson('/api/attendance/sessions', $this->dataSesi(['title' => '']))->assertStatus(422)->assertJsonValidationErrors('title');
        $this->postJson('/api/attendance/sessions', $this->dataSesi([
            'starts_at' => now()->addHour()->format('Y-m-d H:i'),
            'expires_at' => now()->format('Y-m-d H:i'),
        ]))->assertStatus(422)->assertJsonValidationErrors('expires_at');

        $this->assertSame(0, SesiPresensi::count());
    }

    public function test_daftar_sesi_tidak_membocorkan_token_tetapi_detail_admin_berisi_token(): void
    {
        $this->masuk($this->user(MasterReferensi::PERAN_ADMIN, 'Admin Api'));
        $sesi = $this->sesiMentor();

        $daftar = $this->getJson('/api/attendance/sessions')->assertOk();
        $daftar->assertJsonPath('data.0.title', 'Absensi Mentor');
        $this->assertStringNotContainsString($sesi->token_sesi, $daftar->getContent());

        $this->getJson('/api/attendance/sessions/' . $sesi->kode_sesi)
            ->assertOk()
            ->assertJsonPath('data.token', $sesi->token_sesi);
    }

    public function test_guru_siswa_dan_orangtua_tidak_bisa_mengelola_sesi_lewat_api(): void
    {
        $sesi = $this->sesiMentor();

        foreach ([
            $this->user(MasterReferensi::PERAN_GURU, 'Guru X'),
            $this->user(MasterReferensi::PERAN_SISWA, 'Siswa X'),
            $this->user(MasterReferensi::PERAN_ORTU, 'Ortu X'),
        ] as $u) {
            $this->masuk($u);
            $this->getJson('/api/attendance/sessions')->assertForbidden();
            $this->postJson('/api/attendance/sessions', $this->dataSesi())->assertForbidden();
            $this->getJson('/api/attendance/sessions/' . $sesi->kode_sesi)->assertForbidden();
            $this->getJson('/api/attendance/sessions/' . $sesi->kode_sesi . '/report')->assertForbidden();
            $this->patchJson('/api/attendance/sessions/' . $sesi->kode_sesi . '/close')->assertForbidden();
        }

        $this->assertSame(SesiPresensi::STATUS_BUKA, $sesi->fresh()->status_sesi);
    }

    public function test_admin_melihat_rekap_dan_menutup_sesi(): void
    {
        $sesi = $this->sesiMentor(['toleransi_telat_menit' => 0, 'starts_at' => now()->subMinutes(30)]);
        $hadir = $this->user(MasterReferensi::PERAN_GURU, 'Guru Hadir');
        $this->user(MasterReferensi::PERAN_GURU, 'Guru Belum');

        $this->masuk($hadir);
        $this->postJson('/api/attendance/check-in', ['token' => $sesi->token_sesi])->assertOk();

        $this->masuk($this->user(MasterReferensi::PERAN_ADMIN, 'Admin Api'));
        $rekap = $this->getJson('/api/attendance/sessions/' . $sesi->kode_sesi . '/report')->assertOk();
        $rekap->assertJsonPath('data.ringkasan.terlambat', 1)
            ->assertJsonPath('data.ringkasan.belum', 1)
            ->assertJsonPath('data.records.0.nama_pengguna', 'Guru Hadir')
            ->assertJsonPath('data.belum.0.nama_pengguna', 'Guru Belum');

        $this->patchJson('/api/attendance/sessions/' . $sesi->kode_sesi . '/close')->assertOk()->assertJsonPath('data.status', SesiPresensi::STATUS_TUTUP);
        $this->assertSame(SesiPresensi::STATUS_TUTUP, $sesi->fresh()->status_sesi);
    }

    // ================= Absensi mentor: guru =================

    public function test_guru_check_in_via_api(): void
    {
        $guru = $this->masuk($this->user(MasterReferensi::PERAN_GURU, 'Guru Api'));
        $sesi = $this->sesiMentor();

        $this->postJson('/api/attendance/check-in', ['token' => $sesi->token_sesi])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('status_kehadiran', 'hadir');

        $this->assertSame($guru->id_pengguna, Presensi::firstOrFail()->id_siswa);
    }

    public function test_check_in_menerima_tautan_penuh_dari_qr(): void
    {
        $this->masuk($this->user(MasterReferensi::PERAN_GURU, 'Guru Api'));
        $sesi = $this->sesiMentor();

        $this->postJson('/api/attendance/check-in', ['token' => $sesi->checkInUrl()])->assertOk()->assertJsonPath('success', true);
    }

    public function test_check_in_api_gagal_dengan_alasan_yang_jelas(): void
    {
        $this->masuk($this->user(MasterReferensi::PERAN_GURU, 'Guru Api'));
        $sesi = $this->sesiMentor();
        $tutup = $this->sesiMentor(['token_sesi' => Str::random(64), 'status_sesi' => SesiPresensi::STATUS_TUTUP]);

        $this->postJson('/api/attendance/check-in', ['token' => Str::random(64)])->assertStatus(422)->assertJsonPath('reason', 'token_invalid');
        $this->postJson('/api/attendance/check-in', ['token' => $tutup->token_sesi])->assertStatus(422)->assertJsonPath('reason', 'session_closed');

        $this->postJson('/api/attendance/check-in', ['token' => $sesi->token_sesi])->assertOk();
        $this->postJson('/api/attendance/check-in', ['token' => $sesi->token_sesi])->assertStatus(409)->assertJsonPath('reason', 'already_checked_in');
    }

    public function test_user_id_dari_klien_diabaikan_pada_check_in_api(): void
    {
        $korban = $this->user(MasterReferensi::PERAN_GURU, 'Guru Korban');
        $pelaku = $this->masuk($this->user(MasterReferensi::PERAN_GURU, 'Guru Pelaku'));
        $sesi = $this->sesiMentor();

        $this->postJson('/api/attendance/check-in', ['token' => $sesi->token_sesi, 'user_id' => $korban->id_pengguna])->assertOk();

        $this->assertSame($pelaku->id_pengguna, Presensi::firstOrFail()->id_siswa);
    }

    public function test_siswa_orangtua_dan_admin_tidak_bisa_check_in_lewat_api(): void
    {
        $sesi = $this->sesiMentor();

        foreach ([
            $this->user(MasterReferensi::PERAN_ADMIN, 'Admin Api'),
            $this->user(MasterReferensi::PERAN_SISWA, 'Siswa Api'),
            $this->user(MasterReferensi::PERAN_ORTU, 'Ortu Api'),
        ] as $u) {
            $this->masuk($u);
            $this->postJson('/api/attendance/check-in', ['token' => $sesi->token_sesi])->assertForbidden();
            $this->getJson('/api/attendance/my-records')->assertForbidden();
        }

        $this->assertSame(0, Presensi::count());
    }

    public function test_guru_melihat_riwayat_check_in_miliknya_saja(): void
    {
        $saya = $this->user(MasterReferensi::PERAN_GURU, 'Guru Saya');
        $lain = $this->user(MasterReferensi::PERAN_GURU, 'Guru Lain');
        $sesi = $this->sesiMentor(['judul_sesi' => 'Sesi Riwayat']);

        $this->masuk($lain);
        $this->postJson('/api/attendance/check-in', ['token' => $sesi->token_sesi])->assertOk();
        $this->masuk($saya);
        $this->postJson('/api/attendance/check-in', ['token' => $sesi->token_sesi])->assertOk();

        $res = $this->getJson('/api/attendance/my-records')->assertOk();
        $this->assertCount(1, $res->json('data'));
        $res->assertJsonPath('data.0.title', 'Sesi Riwayat');
    }

    // ================= Kelas berjadwal (admin) =================

    public function test_admin_membuat_kelas_dan_sesi_presensi_hari_ini_otomatis_dibuat(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-04 07:00:00')); // Rabu
        $this->masuk($this->user(MasterReferensi::PERAN_ADMIN, 'Admin Api'));
        $kodeTingkat = $this->tingkatKelas();
        $guru = $this->user(MasterReferensi::PERAN_GURU, 'Guru Kelas API');

        $res = $this->postJson('/api/kelas', [
            'nama_kelas' => 'Kelas API',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => $kodeTingkat,
            'id_guru' => $guru->id_pengguna,
            'deskripsi_kelas' => 'Kelas fokus literasi.',
            'jam_batas' => '08:15',
            'jam_tutup_presensi' => '15:30',
        ])->assertCreated();

        $res->assertJsonPath('data.aktif_hari_ini', true)
            ->assertJsonPath('data.kode_tingkat_kelas', $kodeTingkat)
            ->assertJsonPath('data.deskripsi_kelas', 'Kelas fokus literasi.')
            ->assertJsonPath('data.jam_batas', '08:15')
            ->assertJsonPath('data.jam_tutup_presensi', '15:30')
            ->assertJsonPath('data.guru.0.nama_pengguna', 'Guru Kelas API');

        $kelas = Kelas::where('nama_kelas', 'Kelas API')->firstOrFail();
        $this->assertDatabaseHas('kelas_guru', [
            'kode_kelas' => $kelas->kode_kelas,
            'id_guru' => $guru->id_pengguna,
        ]);
        $sesi = SesiPresensi::where('kode_kelas', $kelas->kode_kelas)->firstOrFail();
        $this->assertSame('2026-11-04', $sesi->tanggal_sesi->toDateString());
        $this->assertSame('2026-11-04 08:15:00', $sesi->batas_tepat_waktu->format('Y-m-d H:i:s'));
    }

    public function test_kelas_di_luar_jadwal_tidak_langsung_punya_sesi_dan_tampil_tidak_aktif_hari_ini(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-04 07:00:00')); // Rabu (3)
        $this->masuk($this->user(MasterReferensi::PERAN_ADMIN, 'Admin Api'));
        $kodeTingkat = $this->tingkatKelas('Kelas Kamis');
        $guru = $this->user(MasterReferensi::PERAN_GURU, 'Guru Kamis');

        $this->postJson('/api/kelas', [
            'nama_kelas' => 'Kelas Kamis',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => $kodeTingkat,
            'id_guru' => $guru->id_pengguna,
            'hari_jadwal' => [4],
        ])->assertCreated();

        $this->assertSame(0, SesiPresensi::count());
        $this->getJson('/api/kelas')->assertOk()
            ->assertJsonPath('data.0.nama_kelas', 'Kelas Kamis')
            ->assertJsonPath('data.0.aktif_hari_ini', false)
            ->assertJsonPath('data.0.hari_jadwal', [4]);
    }

    public function test_admin_mengubah_jadwal_kelas_dan_validasi(): void
    {
        $this->masuk($this->user(MasterReferensi::PERAN_ADMIN, 'Admin Api'));
        $kodeTingkat = $this->tingkatKelas('Kelas Ubah');
        $kelas = Kelas::create([
            'nama_kelas' => 'Kelas Ubah',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => $kodeTingkat,
            'status_aktif' => true,
        ]);

        $this->putJson('/api/kelas/' . $kelas->kode_kelas, [
            'nama_kelas' => 'Kelas Ubah 2',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => $kodeTingkat,
            'tahun_ajaran' => '2026/2027',
            'deskripsi_kelas' => 'Deskripsi hasil edit.',
            'hari_jadwal' => [1, 3],
            'status_aktif' => false,
        ])->assertOk()->assertJsonPath('data.nama_kelas', 'Kelas Ubah 2')->assertJsonPath('data.status_aktif', false);

        $this->assertSame('1,3', $kelas->fresh()->hari_jadwal);
        $this->assertSame('Deskripsi hasil edit.', $kelas->fresh()->deskripsi_kelas);

        // jenjang wajib; akhir tidak boleh sebelum mulai
        $this->postJson('/api/kelas', ['nama_kelas' => 'Tanpa Jenjang'])->assertStatus(422)->assertJsonValidationErrors('kode_jenjang');
        $this->postJson('/api/kelas', [
            'nama_kelas' => 'Salah Tanggal', 'kode_jenjang' => MasterReferensi::JENJANG_SD, 'berlaku_dari' => '2026-12-10', 'berlaku_sampai' => '2026-12-01',
        ])->assertStatus(422)->assertJsonValidationErrors('berlaku_sampai');
    }

    public function test_admin_menugaskan_dan_mencabut_guru(): void
    {
        $this->masuk($this->user(MasterReferensi::PERAN_ADMIN, 'Admin Api'));
        $kelas = Kelas::create([
            'nama_kelas' => 'Kelas Guru',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => $this->tingkatKelas('Kelas Guru'),
            'status_aktif' => true,
        ]);
        $guru = $this->user(MasterReferensi::PERAN_GURU, 'Guru Ditugaskan');
        $guruUtama = $this->user(MasterReferensi::PERAN_GURU, 'Guru Utama');
        $kelas->guru()->attach($guruUtama->id_pengguna);
        $siswa = $this->user(MasterReferensi::PERAN_SISWA, 'Siswa Bukan Guru');

        $this->postJson("/api/kelas/{$kelas->kode_kelas}/guru", ['id_guru' => $guru->id_pengguna])
            ->assertOk()->assertJsonPath('data.guru.0.nama_pengguna', 'Guru Ditugaskan');
        $this->postJson("/api/kelas/{$kelas->kode_kelas}/guru", ['id_guru' => $siswa->id_pengguna])->assertStatus(422);

        $this->deleteJson("/api/kelas/{$kelas->kode_kelas}/guru/{$guru->id_pengguna}")
            ->assertOk()->assertJsonPath('data.guru.0.nama_pengguna', 'Guru Utama');
    }

    public function test_opsi_formulir_kelas_berisi_jenjang_guru_dan_hari(): void
    {
        $this->masuk($this->user(MasterReferensi::PERAN_ADMIN, 'Admin Api'));
        $this->user(MasterReferensi::PERAN_GURU, 'Guru Opsi');
        $this->tingkatKelas();

        $this->getJson('/api/kelas/options')->assertOk()
            ->assertJsonPath('data.jenjang.0.nama', 'SD')
            ->assertJsonPath('data.guru.0.nama_pengguna', 'Guru Opsi')
            ->assertJsonPath('data.tingkat_kelas.0.nama_tingkat_kelas', 'Kelas 1')
            ->assertJsonPath('data.hari.0.nama', 'Senin')
            ->assertJsonCount(7, 'data.hari');
    }

    public function test_guru_siswa_dan_orangtua_tidak_bisa_mengelola_kelas(): void
    {
        $kelas = Kelas::create(['nama_kelas' => 'Kelas Terlarang', 'kode_jenjang' => MasterReferensi::JENJANG_SD, 'status_aktif' => true]);

        foreach ([
            $this->user(MasterReferensi::PERAN_GURU, 'Guru K'),
            $this->user(MasterReferensi::PERAN_SISWA, 'Siswa K'),
            $this->user(MasterReferensi::PERAN_ORTU, 'Ortu K'),
        ] as $u) {
            $this->masuk($u);
            $this->getJson('/api/kelas')->assertForbidden();
            $this->postJson('/api/kelas', ['nama_kelas' => 'X', 'kode_jenjang' => MasterReferensi::JENJANG_SD])->assertForbidden();
            $this->putJson('/api/kelas/' . $kelas->kode_kelas, ['nama_kelas' => 'X', 'kode_jenjang' => MasterReferensi::JENJANG_SD])->assertForbidden();
            $this->postJson("/api/kelas/{$kelas->kode_kelas}/guru", ['id_guru' => 'USR-GUR-0001'])->assertForbidden();
        }

        $this->assertSame('Kelas Terlarang', $kelas->fresh()->nama_kelas);
    }

    // ================= Riwayat presensi siswa =================

    private function sesiRiwayat(Kelas $kelas, User $pembuat, string $judul, string $tanggal): void
    {
        SesiPresensi::create([
            'kode_kelas' => $kelas->kode_kelas,
            'kode_jenjang' => $kelas->kode_jenjang,
            'kode_tingkat_kelas' => $kelas->kode_tingkat_kelas ?? $this->tingkatKelas(),
            'kode_mapel' => 'MTK',
            'id_guru' => $pembuat->id_pengguna,
            'judul_sesi' => $judul,
            'tanggal_sesi' => $tanggal,
            'status_sesi' => 'buka',
        ]);
    }

    private function judulRiwayat($response): array
    {
        return collect($response->json('data.groups'))->flatMap(fn ($g) => collect($g['sesi'])->pluck('judul_sesi'))->all();
    }

    public function test_riwayat_default_minggu_ini_bulan_dan_filter_hari(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-04 10:00:00')); // Rabu; minggu ini mulai Senin 2 Nov
        $guru = $this->user(MasterReferensi::PERAN_GURU, 'Guru Riwayat');
        $kelasA = Kelas::create(['nama_kelas' => 'Kelas A', 'kode_jenjang' => MasterReferensi::JENJANG_SD, 'status_aktif' => true]);
        $kelasB = Kelas::create(['nama_kelas' => 'Kelas B', 'kode_jenjang' => MasterReferensi::JENJANG_SD, 'status_aktif' => true]);
        $kelasA->guru()->attach($guru->id_pengguna);

        $this->sesiRiwayat($kelasA, $guru, 'A Senin Ini', '2026-11-02');
        $this->sesiRiwayat($kelasA, $guru, 'A Selasa Lalu', '2026-10-27');
        $this->sesiRiwayat($kelasA, $guru, 'A Terlalu Lama', '2026-09-20');
        $this->sesiRiwayat($kelasB, $guru, 'B Senin Ini', '2026-11-02');

        $this->masuk($guru);

        $minggu = $this->getJson('/api/sesi-riwayat')->assertOk()->assertJsonPath('data.rentang', 'minggu');
        $this->assertSame(['A Senin Ini'], $this->judulRiwayat($minggu)); // kelas B bukan miliknya

        $bulan = $this->getJson('/api/sesi-riwayat?rentang=bulan')->assertOk();
        $this->assertEqualsCanonicalizing(['A Senin Ini', 'A Selasa Lalu'], $this->judulRiwayat($bulan));

        $selasa = $this->getJson('/api/sesi-riwayat?rentang=bulan&hari=2')->assertOk();
        $this->assertSame(['A Selasa Lalu'], $this->judulRiwayat($selasa));
        $selasa->assertJsonPath('data.hari', 2);
    }

    public function test_admin_melihat_riwayat_semua_kelas_dan_siswa_ditolak(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-04 10:00:00'));
        $admin = $this->user(MasterReferensi::PERAN_ADMIN, 'Admin Riwayat');
        $kelasB = Kelas::create(['nama_kelas' => 'Kelas B', 'kode_jenjang' => MasterReferensi::JENJANG_SD, 'status_aktif' => true]);
        $this->sesiRiwayat($kelasB, $admin, 'B Senin Ini', '2026-11-02');

        $this->masuk($admin);
        $this->assertSame(['B Senin Ini'], $this->judulRiwayat($this->getJson('/api/sesi-riwayat')->assertOk()));

        $this->masuk($this->user(MasterReferensi::PERAN_SISWA, 'Siswa Riwayat'));
        $this->getJson('/api/sesi-riwayat')->assertForbidden();
    }

    public function test_endpoint_baru_menolak_pengguna_belum_login(): void
    {
        $this->getJson('/api/attendance/sessions')->assertUnauthorized();
        $this->postJson('/api/attendance/check-in', ['token' => 'x'])->assertUnauthorized();
        $this->getJson('/api/kelas')->assertUnauthorized();
        $this->getJson('/api/sesi-riwayat')->assertUnauthorized();
    }
}
