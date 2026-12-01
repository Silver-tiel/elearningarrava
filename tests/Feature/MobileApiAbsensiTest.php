<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Kelas;
use App\Models\SesiPresensi;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** API aplikasi mobile: absensi mentor (QR), riwayat presensi, dan kelas berjadwal. */
class MobileApiAbsensiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('user', function (Blueprint $table) {
            $table->increments('id_user');
            $table->string('nama');
            $table->string('email')->unique();
            $table->string('password');
            $table->unsignedInteger('id_tipeuser');
            $table->unsignedInteger('id_jenjang')->nullable();
            $table->unsignedInteger('id_tingkat_kelas')->nullable();
            $table->string('status_akun')->default('Aktif');
            $table->rememberToken();
            $table->timestamps();
        });
        Schema::create('jenjang', function (Blueprint $table) {
            $table->increments('id_jenjang');
            $table->string('nama_tipe');
            $table->timestamps();
        });
        DB::table('jenjang')->insert(['nama_tipe' => 'SD']);
        Schema::create('tingkat_kelas', function (Blueprint $table) {
            $table->increments('id_tingkat');
            $table->unsignedInteger('id_jenjang');
            $table->string('nama', 50);
            $table->unsignedTinyInteger('urutan')->default(1);
            $table->boolean('aktif')->default(true);
            $table->timestamps();
        });

        Schema::create('kelas', function (Blueprint $table) {
            $table->increments('id_kelas');
            $table->string('nama');
            $table->unsignedInteger('id_jenjang')->nullable();
            $table->unsignedInteger('id_tingkat_kelas')->nullable()->unique();
            $table->string('tahun_ajaran')->nullable();
            $table->text('deskripsi')->nullable();
            $table->string('hari', 20)->nullable();
            $table->date('berlaku_dari')->nullable();
            $table->date('berlaku_sampai')->nullable();
            $table->time('jam_batas')->nullable();
            $table->time('jam_tutup_presensi')->nullable();
            $table->boolean('aktif')->default(true);
            $table->timestamps();
        });
        Schema::create('kelas_guru', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('id_kelas');
            $table->unsignedInteger('id_guru');
            $table->timestamps();
            $table->unique(['id_kelas', 'id_guru']);
        });
        Schema::create('sesi_presensi', function (Blueprint $table) {
            $table->increments('id_sesi');
            $table->unsignedInteger('id_kelas');
            $table->unsignedInteger('id_guru');
            $table->string('judul');
            $table->unsignedSmallInteger('pertemuan_ke')->nullable();
            $table->date('tanggal');
            $table->dateTime('batas_tepat_waktu')->nullable();
            $table->string('status')->default('buka');
            $table->string('kunci_otomatis', 40)->nullable()->unique();
            $table->timestamps();
        });
        Schema::create('presensi', function (Blueprint $table) {
            $table->increments('id_presensi');
            $table->unsignedInteger('id_sesi');
            $table->unsignedInteger('id_siswa');
            $table->unsignedInteger('id_guru_pemindai');
            $table->string('status');
            $table->dateTime('waktu_scan');
            $table->timestamps();
        });
        Schema::create('attendance_sessions', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('token', 64)->unique();
            $table->unsignedInteger('created_by');
            $table->dateTime('starts_at');
            $table->dateTime('expires_at');
            $table->unsignedSmallInteger('late_after_minutes')->nullable();
            $table->enum('status', ['active', 'closed', 'expired'])->default('active');
            $table->timestamps();
        });
        Schema::create('attendance_records', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('attendance_session_id');
            $table->unsignedInteger('user_id');
            $table->dateTime('checked_in_at');
            $table->enum('status', ['hadir', 'terlambat']);
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();
            $table->unique(['attendance_session_id', 'user_id']);
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ---------- helper ----------

    private function user(int $tipe, string $nama, ?int $jenjang = null): User
    {
        return User::create([
            'nama' => $nama,
            'email' => strtolower(str_replace(' ', '', $nama)) . '@example.com',
            'password' => bcrypt('password123'),
            'id_tipeuser' => $tipe,
            'id_jenjang' => $jenjang,
        ]);
    }

    private function masuk(User $user): User
    {
        Sanctum::actingAs($user, ['*']);

        return $user;
    }

    private function tingkatKelas(string $nama = 'Kelas 1', int $jenjang = 1): int
    {
        return (int) DB::table('tingkat_kelas')->insertGetId([
            'id_jenjang' => $jenjang,
            'nama' => $nama,
            'urutan' => 1,
            'aktif' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'id_tingkat');
    }

    private function sesiMentor(array $ubah = []): AttendanceSession
    {
        return AttendanceSession::create(array_merge([
            'title' => 'Absensi Mentor',
            'token' => Str::random(64),
            'created_by' => 1,
            'starts_at' => now()->subMinutes(5),
            'expires_at' => now()->addHour(),
            'late_after_minutes' => null,
            'status' => 'active',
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
        $this->masuk($this->user(1, 'Admin Api'));

        $res = $this->postJson('/api/attendance/sessions', $this->dataSesi())->assertCreated();

        $token = $res->json('data.token');
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{64}$/', $token);
        $this->assertStringContainsString($token, $res->json('data.check_in_url'));
        $this->assertSame('active', $res->json('data.status'));
        $this->assertDatabaseHas('attendance_sessions', ['title' => 'Absensi Mentor Pagi', 'token' => $token]);
    }

    public function test_validasi_pembuatan_sesi_via_api(): void
    {
        $this->masuk($this->user(1, 'Admin Api'));

        $this->postJson('/api/attendance/sessions', $this->dataSesi(['title' => '']))->assertStatus(422)->assertJsonValidationErrors('title');
        $this->postJson('/api/attendance/sessions', $this->dataSesi([
            'starts_at' => now()->addHour()->format('Y-m-d H:i'),
            'expires_at' => now()->format('Y-m-d H:i'),
        ]))->assertStatus(422)->assertJsonValidationErrors('expires_at');

        $this->assertSame(0, AttendanceSession::count());
    }

    public function test_daftar_sesi_tidak_membocorkan_token_tetapi_detail_admin_berisi_token(): void
    {
        $this->masuk($this->user(1, 'Admin Api'));
        $sesi = $this->sesiMentor();

        $daftar = $this->getJson('/api/attendance/sessions')->assertOk();
        $daftar->assertJsonPath('data.0.title', 'Absensi Mentor');
        $this->assertStringNotContainsString($sesi->token, $daftar->getContent());

        $this->getJson('/api/attendance/sessions/' . $sesi->id)
            ->assertOk()
            ->assertJsonPath('data.token', $sesi->token);
    }

    public function test_guru_siswa_dan_orangtua_tidak_bisa_mengelola_sesi_lewat_api(): void
    {
        $sesi = $this->sesiMentor();

        foreach ([$this->user(2, 'Guru X'), $this->user(3, 'Siswa X'), $this->user(4, 'Ortu X')] as $u) {
            $this->masuk($u);
            $this->getJson('/api/attendance/sessions')->assertForbidden();
            $this->postJson('/api/attendance/sessions', $this->dataSesi())->assertForbidden();
            $this->getJson('/api/attendance/sessions/' . $sesi->id)->assertForbidden();
            $this->getJson('/api/attendance/sessions/' . $sesi->id . '/report')->assertForbidden();
            $this->patchJson('/api/attendance/sessions/' . $sesi->id . '/close')->assertForbidden();
        }

        $this->assertSame('active', $sesi->fresh()->status);
    }

    public function test_admin_melihat_rekap_dan_menutup_sesi(): void
    {
        $sesi = $this->sesiMentor(['late_after_minutes' => 0, 'starts_at' => now()->subMinutes(30)]);
        $hadir = $this->user(2, 'Guru Hadir');
        $this->user(2, 'Guru Belum');

        $this->masuk($hadir);
        $this->postJson('/api/attendance/check-in', ['token' => $sesi->token])->assertOk();

        $this->masuk($this->user(1, 'Admin Api'));
        $rekap = $this->getJson('/api/attendance/sessions/' . $sesi->id . '/report')->assertOk();
        $rekap->assertJsonPath('data.ringkasan.terlambat', 1)
            ->assertJsonPath('data.ringkasan.belum', 1)
            ->assertJsonPath('data.records.0.nama', 'Guru Hadir')
            ->assertJsonPath('data.belum.0.nama', 'Guru Belum');

        $this->patchJson('/api/attendance/sessions/' . $sesi->id . '/close')->assertOk()->assertJsonPath('data.status', 'closed');
        $this->assertSame('closed', $sesi->fresh()->status);
    }

    // ================= Absensi mentor: guru =================

    public function test_guru_check_in_via_api(): void
    {
        $guru = $this->masuk($this->user(2, 'Guru Api'));
        $sesi = $this->sesiMentor();

        $this->postJson('/api/attendance/check-in', ['token' => $sesi->token])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('status', 'hadir');

        $this->assertSame($guru->id_user, (int) AttendanceRecord::firstOrFail()->user_id);
    }

    public function test_check_in_menerima_tautan_penuh_dari_qr(): void
    {
        $this->masuk($this->user(2, 'Guru Api'));
        $sesi = $this->sesiMentor();

        $this->postJson('/api/attendance/check-in', ['token' => $sesi->checkInUrl()])->assertOk()->assertJsonPath('success', true);
    }

    public function test_check_in_api_gagal_dengan_alasan_yang_jelas(): void
    {
        $this->masuk($this->user(2, 'Guru Api'));
        $sesi = $this->sesiMentor();
        $tutup = $this->sesiMentor(['token' => Str::random(64), 'status' => 'closed']);

        $this->postJson('/api/attendance/check-in', ['token' => Str::random(64)])->assertStatus(422)->assertJsonPath('reason', 'token_invalid');
        $this->postJson('/api/attendance/check-in', ['token' => $tutup->token])->assertStatus(422)->assertJsonPath('reason', 'session_closed');

        $this->postJson('/api/attendance/check-in', ['token' => $sesi->token])->assertOk();
        $this->postJson('/api/attendance/check-in', ['token' => $sesi->token])->assertStatus(409)->assertJsonPath('reason', 'already_checked_in');
    }

    public function test_user_id_dari_klien_diabaikan_pada_check_in_api(): void
    {
        $korban = $this->user(2, 'Guru Korban');
        $pelaku = $this->masuk($this->user(2, 'Guru Pelaku'));
        $sesi = $this->sesiMentor();

        $this->postJson('/api/attendance/check-in', ['token' => $sesi->token, 'user_id' => $korban->id_user])->assertOk();

        $this->assertSame($pelaku->id_user, (int) AttendanceRecord::firstOrFail()->user_id);
    }

    public function test_siswa_orangtua_dan_admin_tidak_bisa_check_in_lewat_api(): void
    {
        $sesi = $this->sesiMentor();

        foreach ([$this->user(1, 'Admin Api'), $this->user(3, 'Siswa Api'), $this->user(4, 'Ortu Api')] as $u) {
            $this->masuk($u);
            $this->postJson('/api/attendance/check-in', ['token' => $sesi->token])->assertForbidden();
            $this->getJson('/api/attendance/my-records')->assertForbidden();
        }

        $this->assertSame(0, AttendanceRecord::count());
    }

    public function test_guru_melihat_riwayat_check_in_miliknya_saja(): void
    {
        $saya = $this->user(2, 'Guru Saya');
        $lain = $this->user(2, 'Guru Lain');
        $sesi = $this->sesiMentor(['title' => 'Sesi Riwayat']);

        $this->masuk($lain);
        $this->postJson('/api/attendance/check-in', ['token' => $sesi->token])->assertOk();
        $this->masuk($saya);
        $this->postJson('/api/attendance/check-in', ['token' => $sesi->token])->assertOk();

        $res = $this->getJson('/api/attendance/my-records')->assertOk();
        $this->assertCount(1, $res->json('data'));
        $res->assertJsonPath('data.0.title', 'Sesi Riwayat');
    }

    // ================= Kelas berjadwal (admin) =================

    public function test_admin_membuat_kelas_dan_sesi_presensi_hari_ini_otomatis_dibuat(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-04 07:00:00')); // Rabu
        $this->masuk($this->user(1, 'Admin Api'));
        $idTingkat = $this->tingkatKelas();
        $guru = $this->user(2, 'Guru Kelas API');

        $res = $this->postJson('/api/kelas', [
            'nama' => 'Kelas API',
            'id_jenjang' => 1,
            'id_tingkat_kelas' => $idTingkat,
            'id_guru' => $guru->id_user,
            'deskripsi' => 'Kelas fokus literasi.',
            'jam_batas' => '08:15',
            'jam_tutup_presensi' => '15:30',
        ])->assertCreated();

        $res->assertJsonPath('data.aktif_hari_ini', true)
            ->assertJsonPath('data.id_tingkat_kelas', $idTingkat)
            ->assertJsonPath('data.deskripsi', 'Kelas fokus literasi.')
            ->assertJsonPath('data.jam_batas', '08:15')
            ->assertJsonPath('data.jam_tutup_presensi', '15:30')
            ->assertJsonPath('data.guru.0.nama', 'Guru Kelas API');

        $kelas = Kelas::where('nama', 'Kelas API')->firstOrFail();
        $this->assertDatabaseHas('kelas_guru', [
            'id_kelas' => $kelas->id_kelas,
            'id_guru' => $guru->id_user,
        ]);
        $sesi = SesiPresensi::where('id_kelas', $kelas->id_kelas)->firstOrFail();
        $this->assertSame('2026-11-04', $sesi->tanggal->toDateString());
        $this->assertSame('2026-11-04 08:15:00', $sesi->batas_tepat_waktu->format('Y-m-d H:i:s'));
    }

    public function test_kelas_di_luar_jadwal_tidak_langsung_punya_sesi_dan_tampil_tidak_aktif_hari_ini(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-04 07:00:00')); // Rabu (3)
        $this->masuk($this->user(1, 'Admin Api'));
        $idTingkat = $this->tingkatKelas('Kelas Kamis');
        $guru = $this->user(2, 'Guru Kamis');

        $this->postJson('/api/kelas', [
            'nama' => 'Kelas Kamis',
            'id_jenjang' => 1,
            'id_tingkat_kelas' => $idTingkat,
            'id_guru' => $guru->id_user,
            'hari' => [4],
        ])->assertCreated();

        $this->assertSame(0, SesiPresensi::count());
        $this->getJson('/api/kelas')->assertOk()
            ->assertJsonPath('data.0.nama', 'Kelas Kamis')
            ->assertJsonPath('data.0.aktif_hari_ini', false)
            ->assertJsonPath('data.0.hari', [4]);
    }

    public function test_admin_mengubah_jadwal_kelas_dan_validasi(): void
    {
        $this->masuk($this->user(1, 'Admin Api'));
        $idTingkat = $this->tingkatKelas('Kelas Ubah');
        $kelas = Kelas::create([
            'nama' => 'Kelas Ubah',
            'id_jenjang' => 1,
            'id_tingkat_kelas' => $idTingkat,
            'aktif' => true,
        ]);

        $this->putJson('/api/kelas/' . $kelas->id_kelas, [
            'nama' => 'Kelas Ubah 2',
            'id_jenjang' => 1,
            'id_tingkat_kelas' => $idTingkat,
            'tahun_ajaran' => '2026/2027',
            'deskripsi' => 'Deskripsi hasil edit.',
            'hari' => [1, 3],
            'aktif' => false,
        ])->assertOk()->assertJsonPath('data.nama', 'Kelas Ubah 2')->assertJsonPath('data.aktif', false);

        $this->assertSame('1,3', $kelas->fresh()->hari);
        $this->assertSame('Deskripsi hasil edit.', $kelas->fresh()->deskripsi);

        // jenjang wajib; akhir tidak boleh sebelum mulai
        $this->postJson('/api/kelas', ['nama' => 'Tanpa Jenjang'])->assertStatus(422)->assertJsonValidationErrors('id_jenjang');
        $this->postJson('/api/kelas', [
            'nama' => 'Salah Tanggal', 'id_jenjang' => 1, 'berlaku_dari' => '2026-12-10', 'berlaku_sampai' => '2026-12-01',
        ])->assertStatus(422)->assertJsonValidationErrors('berlaku_sampai');
    }

    public function test_admin_menugaskan_dan_mencabut_guru(): void
    {
        $this->masuk($this->user(1, 'Admin Api'));
        $kelas = Kelas::create([
            'nama' => 'Kelas Guru',
            'id_jenjang' => 1,
            'id_tingkat_kelas' => $this->tingkatKelas('Kelas Guru'),
            'aktif' => true,
        ]);
        $guru = $this->user(2, 'Guru Ditugaskan');
        $guruUtama = $this->user(2, 'Guru Utama');
        $kelas->guru()->attach($guruUtama->id_user);
        $siswa = $this->user(3, 'Siswa Bukan Guru');

        $this->postJson("/api/kelas/{$kelas->id_kelas}/guru", ['id_guru' => $guru->id_user])
            ->assertOk()->assertJsonPath('data.guru.0.nama', 'Guru Ditugaskan');
        $this->postJson("/api/kelas/{$kelas->id_kelas}/guru", ['id_guru' => $siswa->id_user])->assertStatus(422);

        $this->deleteJson("/api/kelas/{$kelas->id_kelas}/guru/{$guru->id_user}")
            ->assertOk()->assertJsonPath('data.guru.0.nama', 'Guru Utama');
    }

    public function test_opsi_formulir_kelas_berisi_jenjang_guru_dan_hari(): void
    {
        $this->masuk($this->user(1, 'Admin Api'));
        $this->user(2, 'Guru Opsi');
        $this->tingkatKelas();

        $this->getJson('/api/kelas/options')->assertOk()
            ->assertJsonPath('data.jenjang.0.nama', 'SD')
            ->assertJsonPath('data.guru.0.nama', 'Guru Opsi')
            ->assertJsonPath('data.tingkat_kelas.0.nama', 'Kelas 1')
            ->assertJsonPath('data.hari.0.nama', 'Senin')
            ->assertJsonCount(7, 'data.hari');
    }

    public function test_guru_siswa_dan_orangtua_tidak_bisa_mengelola_kelas(): void
    {
        $kelas = Kelas::create(['nama' => 'Kelas Terlarang', 'id_jenjang' => 1, 'aktif' => true]);

        foreach ([$this->user(2, 'Guru K'), $this->user(3, 'Siswa K'), $this->user(4, 'Ortu K')] as $u) {
            $this->masuk($u);
            $this->getJson('/api/kelas')->assertForbidden();
            $this->postJson('/api/kelas', ['nama' => 'X', 'id_jenjang' => 1])->assertForbidden();
            $this->putJson('/api/kelas/' . $kelas->id_kelas, ['nama' => 'X', 'id_jenjang' => 1])->assertForbidden();
            $this->postJson("/api/kelas/{$kelas->id_kelas}/guru", ['id_guru' => 1])->assertForbidden();
        }

        $this->assertSame('Kelas Terlarang', $kelas->fresh()->nama);
    }

    // ================= Riwayat presensi siswa =================

    private function sesiRiwayat(Kelas $kelas, User $pembuat, string $judul, string $tanggal): void
    {
        SesiPresensi::create([
            'id_kelas' => $kelas->id_kelas,
            'id_guru' => $pembuat->id_user,
            'judul' => $judul,
            'tanggal' => $tanggal,
            'status' => 'buka',
        ]);
    }

    private function judulRiwayat($response): array
    {
        return collect($response->json('data.groups'))->flatMap(fn ($g) => collect($g['sesi'])->pluck('judul'))->all();
    }

    public function test_riwayat_default_minggu_ini_bulan_dan_filter_hari(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-04 10:00:00')); // Rabu; minggu ini mulai Senin 2 Nov
        $guru = $this->user(2, 'Guru Riwayat');
        $kelasA = Kelas::create(['nama' => 'Kelas A', 'id_jenjang' => 1, 'aktif' => true]);
        $kelasB = Kelas::create(['nama' => 'Kelas B', 'id_jenjang' => 1, 'aktif' => true]);
        $kelasA->guru()->attach($guru->id_user);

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
        $admin = $this->user(1, 'Admin Riwayat');
        $kelasB = Kelas::create(['nama' => 'Kelas B', 'id_jenjang' => 1, 'aktif' => true]);
        $this->sesiRiwayat($kelasB, $admin, 'B Senin Ini', '2026-11-02');

        $this->masuk($admin);
        $this->assertSame(['B Senin Ini'], $this->judulRiwayat($this->getJson('/api/sesi-riwayat')->assertOk()));

        $this->masuk($this->user(3, 'Siswa Riwayat'));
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
