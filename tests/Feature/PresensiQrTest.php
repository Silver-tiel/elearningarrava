<?php

namespace Tests\Feature;

use App\Models\AttendanceSession;
use App\Models\Kelas;
use App\Models\Modul;
use App\Models\Quiz;
use App\Models\SesiPresensi;
use App\Models\User;
use App\Support\QrToken;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PresensiQrTest extends TestCase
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
            $table->char('qr_token', 36)->nullable()->unique();
            $table->timestamp('qr_dibuat_pada')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('jenjang', function (Blueprint $table) {
            $table->increments('id_jenjang');
            $table->string('nama_tipe');
        });
        DB::table('jenjang')->insert([
            ['id_jenjang' => 1, 'nama_tipe' => 'SD'],
            ['id_jenjang' => 2, 'nama_tipe' => 'SMP'],
            ['id_jenjang' => 3, 'nama_tipe' => 'SMA'],
        ]);
        Schema::create('tingkat_kelas', function (Blueprint $table) {
            $table->increments('id_tingkat');
            $table->unsignedInteger('id_jenjang');
            $table->string('nama', 50);
            $table->unsignedTinyInteger('urutan')->default(1);
            $table->boolean('aktif')->default(true);
            $table->timestamps();
        });
        DB::table('tingkat_kelas')->insert([
            ['id_tingkat' => 1, 'id_jenjang' => 1, 'nama' => 'Kelas 1', 'urutan' => 1, 'aktif' => true],
            ['id_tingkat' => 2, 'id_jenjang' => 1, 'nama' => 'Kelas 2', 'urutan' => 2, 'aktif' => true],
            ['id_tingkat' => 7, 'id_jenjang' => 2, 'nama' => 'Kelas 7', 'urutan' => 7, 'aktif' => true],
            ['id_tingkat' => 10, 'id_jenjang' => 3, 'nama' => 'Kelas 10', 'urutan' => 10, 'aktif' => true],
            ['id_tingkat' => 11, 'id_jenjang' => 3, 'nama' => 'Kelas 11', 'urutan' => 11, 'aktif' => true],
            ['id_tingkat' => 12, 'id_jenjang' => 3, 'nama' => 'Kelas 12', 'urutan' => 12, 'aktif' => true],
        ]);

        Schema::create('kelas', function (Blueprint $table) {
            $table->increments('id_kelas');
            $table->string('nama');
            $table->unsignedInteger('id_jenjang')->nullable();
            $table->unsignedInteger('id_tingkat_kelas')->nullable();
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
        Schema::create('kelas_siswa', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('id_kelas');
            $table->unsignedInteger('id_siswa');
            $table->timestamps();
            $table->unique(['id_kelas', 'id_siswa']);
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
            $table->unique(['id_sesi', 'id_siswa']);
        });
        Schema::create('mapel', function (Blueprint $table) {
            $table->increments('id_mapel');
            $table->string('nama_mapel');
            $table->unsignedInteger('id_jenjang')->nullable();
            $table->timestamps();
        });
        Schema::create('laporan_harian', function (Blueprint $table) {
            $table->increments('id_laporan');
            $table->unsignedInteger('id_sesi')->unique();
            $table->unsignedInteger('id_guru');
            $table->unsignedInteger('id_mapel');
            $table->time('waktu_mulai');
            $table->time('waktu_selesai');
            $table->date('kelas_berlaku_dari')->nullable();
            $table->date('kelas_berlaku_sampai')->nullable();
            $table->timestamps();
        });
        Schema::create('log_pemindaian', function (Blueprint $table) {
            $table->increments('id_log');
            $table->unsignedInteger('id_sesi')->nullable();
            $table->unsignedInteger('id_guru');
            $table->unsignedInteger('id_siswa')->nullable();
            $table->char('token_hash', 64)->nullable();
            $table->string('hasil');
            $table->string('ip')->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('created_at')->nullable();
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
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ---------- helper ----------

    private function user(int $tipe, string $nama, ?int $jenjang = null, ?int $idTingkatKelas = null): User
    {
        $idTingkatKelas ??= match ($jenjang) {
            1 => 1,
            2 => 7,
            3 => 10,
            default => null,
        };

        return User::create([
            'nama' => $nama,
            'email' => strtolower(str_replace(' ', '', $nama)) . '@example.com',
            'password' => bcrypt('password123'),
            'id_tipeuser' => $tipe,
            'id_jenjang' => $jenjang,
            'id_tingkat_kelas' => $idTingkatKelas,
        ]);
    }

    private function skenario(): array
    {
        $guru = $this->user(2, 'Guru A');
        $siswa = $this->user(3, 'Siswa Satu', 1); // jenjang 1
        $kelas = Kelas::create(['nama' => 'Kelas 1', 'id_jenjang' => 1, 'id_tingkat_kelas' => 1, 'aktif' => true]);
        $kelas->guru()->attach($guru->id_user);
        $kelas->siswa()->attach($siswa->id_user);
        $sesi = SesiPresensi::create([
            'id_kelas' => $kelas->id_kelas,
            'id_guru' => $guru->id_user,
            'judul' => 'Pertemuan 3',
            'tanggal' => now()->toDateString(),
            'status' => 'buka',
        ]);

        return compact('guru', 'siswa', 'kelas', 'sesi');
    }

    private function scan(User $guru, SesiPresensi $sesi, string $token)
    {
        return $this->actingAs($guru)->postJson(route('guru.presensi.proses', $sesi->id_sesi), ['token' => $token]);
    }

    // ---------- QR token ----------

    public function test_siswa_baru_otomatis_punya_token_dan_isi_qr_tanpa_data_pribadi(): void
    {
        $siswa = $this->user(3, 'Budi Santoso');

        $this->assertNotEmpty($siswa->qr_token);
        $payload = $siswa->qrPayload();

        $this->assertStringStartsWith('ARV1.', $payload);
        $this->assertStringNotContainsString('Budi', $payload);
        $this->assertStringNotContainsString('example.com', $payload);
        $this->assertSame($siswa->qr_token, QrToken::uuidDariPayload($payload));
        $this->assertArrayNotHasKey('qr_token', $siswa->toArray());
    }

    public function test_guru_dan_admin_tidak_diberi_token(): void
    {
        $this->assertNull($this->user(2, 'Guru Z')->qr_token);
        $this->assertNull($this->user(1, 'Admin Z')->qr_token);
    }

    public function test_payload_yang_diubah_atau_palsu_ditolak(): void
    {
        $siswa = $this->user(3, 'Siswa Dua');
        $payload = $siswa->qrPayload();

        $this->assertNull(QrToken::uuidDariPayload(substr($payload, 0, -1) . (substr($payload, -1) === 'a' ? 'b' : 'a')));
        $this->assertNull(QrToken::uuidDariPayload('ARV1.' . $siswa->qr_token . '.0000000000000000'));
        $this->assertNull(QrToken::uuidDariPayload('sembarang-teks'));
        $this->assertNull(QrToken::uuidDariPayload(''));
    }

    // ---------- scan ----------

    public function test_scan_valid_mencatat_hadir_dan_log(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-29 08:00:00'));
        ['guru' => $guru, 'siswa' => $siswa, 'sesi' => $sesi] = $this->skenario();
        $sesi->update(['batas_tepat_waktu' => '2026-10-29 08:15:00']);

        $this->scan($guru, $sesi, $siswa->qrPayload())
            ->assertOk()
            ->assertJsonPath('status', 'hadir')
            ->assertJsonPath('siswa.nama', 'Siswa Satu');

        $this->assertDatabaseHas('presensi', ['id_sesi' => $sesi->id_sesi, 'id_siswa' => $siswa->id_user, 'status' => 'hadir']);
        $this->assertDatabaseHas('log_pemindaian', ['id_sesi' => $sesi->id_sesi, 'id_guru' => $guru->id_user, 'hasil' => 'hadir']);
    }

    public function test_scan_setelah_batas_dicatat_terlambat(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-29 09:00:00'));
        ['guru' => $guru, 'siswa' => $siswa, 'sesi' => $sesi] = $this->skenario();
        $sesi->update(['batas_tepat_waktu' => '2026-10-29 08:15:00']);

        $this->scan($guru, $sesi, $siswa->qrPayload())->assertOk()->assertJsonPath('status', 'terlambat');
    }

    public function test_scan_kedua_tidak_menduplikasi(): void
    {
        ['guru' => $guru, 'siswa' => $siswa, 'sesi' => $sesi] = $this->skenario();

        $this->scan($guru, $sesi, $siswa->qrPayload())->assertJsonPath('status', 'hadir');
        $this->scan($guru, $sesi, $siswa->qrPayload())
            ->assertOk()
            ->assertJsonPath('status', 'duplikat');

        $this->assertSame(1, DB::table('presensi')->count());
    }

    public function test_token_palsu_ditolak_dan_log_hanya_menyimpan_hash(): void
    {
        ['guru' => $guru, 'sesi' => $sesi] = $this->skenario();
        $palsu = 'ARV1.' . \Illuminate\Support\Str::uuid() . '.0000000000000000';

        $this->scan($guru, $sesi, $palsu)->assertStatus(422)->assertJsonPath('status', 'tidak_valid');

        $log = DB::table('log_pemindaian')->first();
        $this->assertSame('tidak_valid', $log->hasil);
        $this->assertSame(QrToken::hash($palsu), $log->token_hash);
        $this->assertStringNotContainsString($palsu, json_encode($log));
        $this->assertSame(0, DB::table('presensi')->count());
    }

    public function test_siswa_bukan_anggota_kelas_ditolak(): void
    {
        ['guru' => $guru, 'sesi' => $sesi] = $this->skenario();
        $orangLuar = $this->user(3, 'Siswa Luar', 2); // jenjang berbeda

        $this->scan($guru, $sesi, $orangLuar->qrPayload())
            ->assertStatus(422)
            ->assertJsonPath('status', 'bukan_anggota');
        $this->assertSame(0, DB::table('presensi')->count());
    }

    public function test_guru_kelas_lain_tidak_bisa_memindai_idor(): void
    {
        ['siswa' => $siswa, 'sesi' => $sesi] = $this->skenario();
        $guruLain = $this->user(2, 'Guru B');

        $this->scan($guruLain, $sesi, $siswa->qrPayload())->assertStatus(403);
        $this->assertSame(0, DB::table('presensi')->count());
    }

    public function test_sesi_ditutup_menolak_scan(): void
    {
        ['guru' => $guru, 'siswa' => $siswa, 'sesi' => $sesi] = $this->skenario();
        $sesi->update(['status' => 'tutup']);

        $this->scan($guru, $sesi, $siswa->qrPayload())->assertStatus(422)->assertJsonPath('status', 'sesi_ditutup');
    }

    public function test_siswa_nonaktif_ditolak(): void
    {
        ['guru' => $guru, 'siswa' => $siswa, 'sesi' => $sesi] = $this->skenario();
        $siswa->forceFill(['status_akun' => 'Nonaktif'])->save();

        $this->scan($guru, $sesi, $siswa->qrPayload())->assertStatus(422)->assertJsonPath('status', 'tidak_aktif');
    }

    public function test_siswa_tidak_boleh_memanggil_endpoint_scan(): void
    {
        ['siswa' => $siswa, 'sesi' => $sesi] = $this->skenario();

        $this->actingAs($siswa)
            ->postJson(route('guru.presensi.proses', $sesi->id_sesi), ['token' => $siswa->qrPayload()])
            ->assertStatus(403);
    }

    public function test_kegagalan_berulang_dibatasi_rate_limit(): void
    {
        ['guru' => $guru, 'sesi' => $sesi] = $this->skenario();

        for ($i = 0; $i < 10; $i++) {
            $this->scan($guru, $sesi, 'acak-' . $i)->assertStatus(422);
        }

        $this->scan($guru, $sesi, 'acak-lagi')->assertStatus(429)->assertJsonPath('status', 'dibatasi');
    }

    public function test_semua_siswa_aktif_pada_tingkat_kelas_otomatis_bisa_scan(): void
    {
        ['guru' => $guru, 'kelas' => $kelas, 'sesi' => $sesi] = $this->skenario();
        $baru = $this->user(3, 'Siswa Baru Tingkat Sama', 1);

        $this->scan($guru, $sesi, $baru->qrPayload())->assertOk()->assertJsonPath('status', 'hadir');
    }

    public function test_keanggotaan_otomatis_mengikuti_tingkat_kelas_bukan_hanya_jenjang(): void
    {
        ['guru' => $guru, 'siswa' => $siswa, 'kelas' => $kelas, 'sesi' => $sesi] = $this->skenario();
        $kelas->update(['id_jenjang' => null]);

        $this->scan($guru, $sesi, $siswa->qrPayload())->assertOk()->assertJsonPath('status', 'hadir');
    }

    public function test_roster_kelas_hanya_mengembalikan_siswa_aktif_pada_tingkat_tersebut(): void
    {
        ['kelas' => $kelas] = $this->skenario(); // Siswa Satu (tingkat 1, aktif)
        $siswaBedaJenjang = $this->user(3, 'Siswa Beda', 2);
        $nonaktif = $this->user(3, 'Siswa Nonaktif', 1);
        $nonaktif->forceFill(['status_akun' => 'Nonaktif'])->save();
        $this->user(2, 'Guru Sejenjang', 1);

        $this->assertSame(['Siswa Satu'], $kelas->anggota()->orderBy('nama')->pluck('nama')->all());
    }

    public function test_migrasi_memindahkan_roster_lama_ke_tingkat_kelas_yang_sesuai(): void
    {
        $kelasA = Kelas::create(['nama' => 'Kelas Lama A', 'id_jenjang' => 1, 'id_tingkat_kelas' => 1, 'aktif' => true]);
        $kelasB = Kelas::create(['nama' => 'Kelas Lama B', 'id_jenjang' => 1, 'id_tingkat_kelas' => 2, 'aktif' => true]);
        $kelasBedaJenjang = Kelas::create(['nama' => 'Kelas Lama SMP', 'id_jenjang' => 2, 'id_tingkat_kelas' => 7, 'aktif' => true]);
        $siswaAktif = $this->user(3, 'Siswa Lama Aktif', 1);
        $siswaNonaktif = $this->user(3, 'Siswa Lama Nonaktif', 1);
        $siswaNonaktif->forceFill(['status_akun' => 'Nonaktif'])->save();
        $siswaTingkatDua = $this->user(3, 'Siswa Tingkat Dua', 1, 2);
        $siswaSmp = $this->user(3, 'Siswa SMP', 2);
        $siswaManual = $this->user(3, 'Siswa Pivot Lama', 2);
        $kelasA->siswa()->attach($siswaManual->id_user);

        Schema::table('kelas', function (Blueprint $table) {
            $table->dropColumn(['deskripsi', 'jam_tutup_presensi']);
        });

        $migration = require database_path('migrations/2026_11_28_000001_add_roster_description_and_close_time_to_kelas.php');
        $migration->up();

        $this->assertDatabaseHas('kelas_siswa', ['id_kelas' => $kelasA->id_kelas, 'id_siswa' => $siswaAktif->id_user]);
        $this->assertDatabaseHas('kelas_siswa', ['id_kelas' => $kelasB->id_kelas, 'id_siswa' => $siswaTingkatDua->id_user]);
        $this->assertDatabaseHas('kelas_siswa', ['id_kelas' => $kelasBedaJenjang->id_kelas, 'id_siswa' => $siswaSmp->id_user]);
        $this->assertDatabaseHas('kelas_siswa', ['id_kelas' => $kelasA->id_kelas, 'id_siswa' => $siswaManual->id_user]);
        $this->assertDatabaseMissing('kelas_siswa', ['id_kelas' => $kelasA->id_kelas, 'id_siswa' => $siswaNonaktif->id_user]);
        $this->assertDatabaseMissing('kelas_siswa', ['id_kelas' => $kelasB->id_kelas, 'id_siswa' => $siswaAktif->id_user]);
    }

    // ---------- kedaluwarsa per hari ----------

    public function test_sesi_kemarin_kedaluwarsa_scan_ditolak_dan_data_tetap_ada(): void
    {
        ['guru' => $guru, 'siswa' => $siswa, 'sesi' => $sesi] = $this->skenario();

        // Siswa sudah tercatat saat sesi masih berlaku (hari ini).
        $this->scan($guru, $sesi, $siswa->qrPayload())->assertJsonPath('status', 'hadir');

        // Besoknya: tanggal sesi menjadi "kemarin".
        $sesi->update(['tanggal' => now()->subDay()->toDateString()]);
        $sesi = $sesi->fresh();

        $this->assertTrue($sesi->kedaluwarsa());
        $this->assertFalse($sesi->bisaDipindai());
        $this->assertSame('kedaluwarsa', $sesi->statusTampil());

        $lain = $this->user(3, 'Siswa Terlambat Datang', 1);
        $this->scan($guru, $sesi, $lain->qrPayload())
            ->assertStatus(422)
            ->assertJsonPath('status', 'kedaluwarsa');

        // Data lama tidak hilang, dan percobaan tercatat di log.
        $this->assertDatabaseHas('presensi', ['id_sesi' => $sesi->id_sesi, 'id_siswa' => $siswa->id_user]);
        $this->assertSame(1, DB::table('presensi')->count());
        $this->assertDatabaseHas('log_pemindaian', ['id_sesi' => $sesi->id_sesi, 'hasil' => 'kedaluwarsa']);
    }

    public function test_halaman_scan_sesi_kedaluwarsa_dialihkan_ke_rekap(): void
    {
        ['guru' => $guru, 'sesi' => $sesi] = $this->skenario();
        $sesi->update(['tanggal' => now()->subDay()->toDateString()]);

        $this->actingAs($guru)
            ->get(route('guru.presensi.scan', $sesi->id_sesi))
            ->assertRedirect(route('guru.presensi.rekap', $sesi->id_sesi));
    }

    public function test_sesi_hari_ini_masih_bisa_dipindai_dan_berlaku_sampai_akhir_hari(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-29 23:59:00'));
        ['guru' => $guru, 'siswa' => $siswa, 'sesi' => $sesi] = $this->skenario();

        $this->assertTrue($sesi->fresh()->bisaDipindai());
        $this->scan($guru, $sesi, $siswa->qrPayload())->assertOk();

        // Lewat tengah malam: otomatis kedaluwarsa tanpa perlu ditutup manual.
        Carbon::setTestNow(Carbon::parse('2026-10-30 00:01:00'));
        $lain = $this->user(3, 'Siswa Lewat Tengah Malam', 1);
        $this->scan($guru, $sesi->fresh(), $lain->qrPayload())->assertStatus(422)->assertJsonPath('status', 'kedaluwarsa');
    }

    public function test_scan_otomatis_ditolak_setelah_jam_tutup_presensi(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-29 17:59:00'));
        ['guru' => $guru, 'siswa' => $siswa, 'kelas' => $kelas, 'sesi' => $sesi] = $this->skenario();
        $kelas->update(['jam_tutup_presensi' => '18:00']);

        $this->assertTrue($sesi->fresh()->bisaDipindai());
        $this->scan($guru, $sesi, $siswa->qrPayload())->assertOk();

        Carbon::setTestNow(Carbon::parse('2026-10-29 18:00:00'));
        $this->assertFalse($sesi->fresh()->bisaDipindai());
        $this->assertSame('ditutup', $sesi->fresh()->statusTampil());
        $this->scan($guru, $sesi->fresh(), $siswa->qrPayload())
            ->assertStatus(422)
            ->assertJsonPath('status', 'sesi_ditutup');

        $this->actingAs($guru)
            ->get(route('guru.presensi.scan', $sesi->id_sesi))
            ->assertRedirect(route('guru.presensi.rekap', $sesi->id_sesi));

        $this->assertSame(1, DB::table('presensi')->count());
        $this->assertDatabaseHas('log_pemindaian', [
            'id_sesi' => $sesi->id_sesi,
            'hasil' => 'sesi_ditutup',
        ]);
    }

    // ---------- kelas aktif hari ini (jadwal & masa berlaku) ----------

    public function test_aturan_aktif_pada_tanggal(): void
    {
        $kelas = new Kelas(['aktif' => true]);
        $this->assertTrue($kelas->aktifPadaTanggal(now()), 'tanpa jadwal = setiap hari');

        $kelas = new Kelas(['aktif' => true, 'hari' => '1,3', 'berlaku_dari' => '2026-11-01', 'berlaku_sampai' => '2026-11-30']);
        $this->assertTrue($kelas->aktifPadaTanggal(Carbon::parse('2026-11-02')), 'Senin dalam masa berlaku');
        $this->assertFalse($kelas->aktifPadaTanggal(Carbon::parse('2026-11-03')), 'Selasa bukan jadwal');
        $this->assertFalse($kelas->aktifPadaTanggal(Carbon::parse('2026-12-07')), 'Senin tetapi di luar masa berlaku');
        $this->assertTrue($kelas->aktifPadaTanggal(Carbon::parse('2026-11-30 23:59')), 'hari terakhir masa berlaku (Senin) masih termasuk');
    }

    // ---------- sesi presensi otomatis ----------

    public function test_admin_membuat_kelas_sesi_hari_ini_langsung_dibuat_otomatis(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-04 07:00:00')); // Rabu
        $admin = $this->user(1, 'Admin Kelas');
        $guru = $this->user(2, 'Guru Kelas Baru');
        $siswaTerpilih = $this->user(3, 'Siswa Kelas Sepuluh', 3, 10);
        $siswaTingkatLain = $this->user(3, 'Siswa Kelas Sebelas', 3, 11);

        $this->actingAs($admin)->post(route('admin.kelas.store'), [
            'nama' => '5 SD – Tematik & Berhitung',
            'id_jenjang' => 3,
            'id_tingkat_kelas' => 10,
            'id_guru' => $guru->id_user,
            'deskripsi' => 'Belajar matematika tingkat lanjut.',
            'jam_batas' => '08:15',
            'jam_tutup_presensi' => '18:00',
        ])->assertSessionHasNoErrors()->assertRedirect(route('guru.presensi.index', ['tab' => 'siswa']));

        $kelas = Kelas::where('id_tingkat_kelas', 10)->firstOrFail();
        $sesi = SesiPresensi::where('id_kelas', $kelas->id_kelas)->firstOrFail();

        $this->assertSame('5 SD – Tematik & Berhitung', $kelas->nama);
        $this->assertSame('Kelas 5 SD – Tematik & Berhitung', $kelas->nama_tampilan);
        $this->assertSame(3, $kelas->id_jenjang);
        $this->assertSame([$siswaTerpilih->id_user], $kelas->anggota()->pluck('id_user')->all());
        $this->assertNotContains($siswaTingkatLain->id_user, $kelas->anggota()->pluck('id_user')->all());
        $this->assertSame($guru->id_user, $kelas->guru()->first()->id_user);
        $this->assertSame('Belajar matematika tingkat lanjut.', $kelas->deskripsi);
        $this->assertSame('18:00', $kelas->jam_tutup_presensi);
        $this->assertSame('2026-11-04', $sesi->tanggal->toDateString());
        $this->assertSame('buka', $sesi->status);
        $this->assertSame('2026-11-04 08:15:00', $sesi->batas_tepat_waktu->format('Y-m-d H:i:s'));
        $this->assertNotNull($sesi->kunci_otomatis);
        $this->assertTrue($sesi->bisaDipindai());
    }

    public function test_kelas_baru_di_luar_jadwal_hari_ini_tidak_langsung_punya_sesi(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-04 07:00:00')); // Rabu = 3
        $admin = $this->user(1, 'Admin Jadwal Lain');
        $guru = $this->user(2, 'Guru Jadwal Lain');

        $this->actingAs($admin)->post(route('admin.kelas.store'), [
            'nama' => 'Kelas Kamis',
            'id_jenjang' => 1,
            'id_tingkat_kelas' => 1,
            'id_guru' => $guru->id_user,
            'hari' => [4], // Kamis saja
        ])->assertSessionHasNoErrors();

        $kelas = Kelas::where('id_tingkat_kelas', 1)->firstOrFail();
        $this->assertSame(0, SesiPresensi::where('id_kelas', $kelas->id_kelas)->count());

        // Hari Kamis berikutnya: sesi dibuat otomatis.
        $sesi = SesiPresensi::pastikanUntuk($kelas, Carbon::parse('2026-11-05'), $admin->id_user);
        $this->assertNotNull($sesi);
        $this->assertSame('2026-11-05', $sesi->tanggal->toDateString());
    }

    public function test_pembuatan_kelas_presensi_menolak_tanggal_yang_sudah_lewat(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-04 07:00:00'));
        $admin = $this->user(1, 'Admin Pengaman');
        $guru = $this->user(2, 'Guru Pengaman');

        // 1. Berlaku dari di masa lalu (kemarin)
        $this->actingAs($admin)->post(route('admin.kelas.store'), [
            'nama' => '1 SD',
            'id_jenjang' => 1,
            'id_tingkat_kelas' => 1,
            'id_guru' => $guru->id_user,
            'berlaku_dari' => '2026-11-03',
        ])->assertSessionHasErrors(['berlaku_dari']);

        // 2. Berlaku sampai di masa lalu (kemarin)
        $this->actingAs($admin)->post(route('admin.kelas.store'), [
            'nama' => '1 SD',
            'id_jenjang' => 1,
            'id_tingkat_kelas' => 1,
            'id_guru' => $guru->id_user,
            'berlaku_sampai' => '2026-11-03',
        ])->assertSessionHasErrors(['berlaku_sampai']);

        // 3. Berlaku sampai lebih awal daripada berlaku dari
        $this->actingAs($admin)->post(route('admin.kelas.store'), [
            'nama' => '1 SD',
            'id_jenjang' => 1,
            'id_tingkat_kelas' => 1,
            'id_guru' => $guru->id_user,
            'berlaku_dari' => '2026-11-10',
            'berlaku_sampai' => '2026-11-05',
        ])->assertSessionHasErrors(['berlaku_sampai']);
    }

    public function test_pembuatan_kelas_presensi_menerima_tanggal_valid(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-04 07:00:00'));
        $admin = $this->user(1, 'Admin Tanggal Valid');
        $guru = $this->user(2, 'Guru Tanggal Valid');

        $this->actingAs($admin)->post(route('admin.kelas.store'), [
            'nama' => '1 SD',
            'id_jenjang' => 1,
            'id_tingkat_kelas' => 1,
            'id_guru' => $guru->id_user,
            'berlaku_dari' => '2026-11-04',
            'berlaku_sampai' => '2026-11-30',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $kelas = Kelas::where('id_tingkat_kelas', 1)->firstOrFail();
        $this->assertSame('2026-11-04', $kelas->berlaku_dari->toDateString());
        $this->assertSame('2026-11-30', $kelas->berlaku_sampai->toDateString());
    }

    public function test_pembuatan_kelas_mewajibkan_guru_pengampu(): void
    {
        $admin = $this->user(1, 'Admin Guru Wajib');

        $this->actingAs($admin)->post(route('admin.kelas.store'), [
            'nama' => '1 SD',
            'id_jenjang' => 1,
            'id_tingkat_kelas' => 1,
        ])->assertSessionHasErrors(['id_guru']);

        $this->assertDatabaseCount('kelas', 0);
    }

    public function test_pembuatan_kelas_mewajibkan_nama_kelas(): void
    {
        $admin = $this->user(1, 'Admin Nama Wajib');
        $guru = $this->user(2, 'Guru Nama Wajib');

        $this->actingAs($admin)->post(route('admin.kelas.store'), [
            'id_jenjang' => 1,
            'id_tingkat_kelas' => 1,
            'id_guru' => $guru->id_user,
        ])->assertSessionHasErrors(['nama']);

        $this->assertDatabaseCount('kelas', 0);
    }

    public function test_satu_tingkat_kelas_hanya_bisa_dibuat_satu_kali(): void
    {
        $admin = $this->user(1, 'Admin Kelas Unik');
        $guruPertama = $this->user(2, 'Guru Kelas Unik A');
        $guruKedua = $this->user(2, 'Guru Kelas Unik B');
        $dataKelas = [
            'nama' => '1 SD',
            'id_jenjang' => 1,
            'id_tingkat_kelas' => 1,
        ];

        $this->actingAs($admin)->post(route('admin.kelas.store'), $dataKelas + [
            'id_guru' => $guruPertama->id_user,
        ])->assertSessionHasNoErrors();

        $this->actingAs($admin)->post(route('admin.kelas.store'), $dataKelas + [
            'id_guru' => $guruKedua->id_user,
        ])->assertSessionHasErrors(['id_tingkat_kelas']);

        $this->assertDatabaseCount('kelas', 1);
    }

    public function test_pastikan_sesi_idempoten_dan_tidak_menggandakan_sesi_manual(): void
    {
        ['guru' => $guru, 'kelas' => $kelas, 'sesi' => $manual] = $this->skenario(); // sesi hari ini (manual)

        $a = SesiPresensi::pastikanUntuk($kelas, now(), $guru->id_user);
        $b = SesiPresensi::pastikanUntuk($kelas, now(), $guru->id_user);

        $this->assertSame($manual->id_sesi, $a->id_sesi);
        $this->assertSame($manual->id_sesi, $b->id_sesi);
        $this->assertSame(1, SesiPresensi::where('id_kelas', $kelas->id_kelas)->count());

        $lain = Kelas::create(['nama' => 'Kelas Lain', 'id_jenjang' => 1, 'aktif' => true]);
        $c = SesiPresensi::pastikanUntuk($lain, now(), $guru->id_user);
        $d = SesiPresensi::pastikanUntuk($lain, now(), $guru->id_user);
        $this->assertSame($c->id_sesi, $d->id_sesi);
        $this->assertSame(1, SesiPresensi::where('id_kelas', $lain->id_kelas)->count());
    }

    public function test_sesi_otomatis_tidak_dibuat_untuk_kelas_yang_tidak_aktif_hari_ini(): void
    {
        ['guru' => $guru] = $this->skenario();
        $besokHari = now()->dayOfWeekIso % 7 + 1;

        $kasus = [
            'bukan hari jadwal' => ['hari' => (string) $besokHari],
            'masa berlaku habis' => ['berlaku_sampai' => now()->subDay()->toDateString()],
            'belum mulai berlaku' => ['berlaku_dari' => now()->addDay()->toDateString()],
            'nonaktif' => ['aktif' => false],
        ];

        foreach ($kasus as $nama => $atribut) {
            $kelas = Kelas::create(array_merge(['nama' => 'Kelas ' . $nama, 'id_jenjang' => 1, 'aktif' => true], $atribut));
            $this->assertNull(SesiPresensi::pastikanUntuk($kelas, now(), $guru->id_user), $nama);
            $this->assertSame(0, SesiPresensi::where('id_kelas', $kelas->id_kelas)->count(), $nama);
        }
    }

    public function test_scan_ditolak_jika_kelas_tidak_lagi_aktif_walau_sesi_hari_ini_ada(): void
    {
        ['guru' => $guru, 'siswa' => $siswa, 'kelas' => $kelas, 'sesi' => $sesi] = $this->skenario();
        $kelas->update(['berlaku_sampai' => now()->subDay()->toDateString()]);

        $this->assertFalse($sesi->fresh()->bisaDipindai());
        $this->scan($guru, $sesi, $siswa->qrPayload())
            ->assertStatus(422)
            ->assertJsonPath('status', 'kelas_nonaktif');
        $this->assertSame(0, DB::table('presensi')->count());
    }

    public function test_pembuatan_sesi_manual_sudah_dihapus(): void
    {
        ['guru' => $guru, 'kelas' => $kelas] = $this->skenario();

        $this->actingAs($guru)
            ->post('/guru/presensi/sesi', ['id_kelas' => $kelas->id_kelas, 'judul' => 'Manual'])
            ->assertNotFound();
    }

    // ---------- halaman Presensi: kelas hari ini + riwayat berfilter ----------

    private function sesiLama(Kelas $kelas, User $guru, string $judul, string $tanggal): SesiPresensi
    {
        return SesiPresensi::create([
            'id_kelas' => $kelas->id_kelas,
            'id_guru' => $guru->id_user,
            'judul' => $judul,
            'tanggal' => $tanggal,
            'status' => 'buka',
        ]);
    }

    public function test_halaman_presensi_siswa_menampilkan_kelas_hari_ini_dan_riwayat_minggu_ini(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-04 10:00:00')); // Rabu; minggu ini mulai Senin 2 Nov
        ['guru' => $guru, 'kelas' => $kelas] = $this->skenario();

        $this->sesiLama($kelas, $guru, 'Sesi Senin Ini', '2026-11-02');
        $this->sesiLama($kelas, $guru, 'Sesi Selasa Lalu', '2026-10-27');
        $this->sesiLama($kelas, $guru, 'Sesi Dua Minggu Lalu', '2026-10-15');
        $this->sesiLama($kelas, $guru, 'Sesi Terlalu Lama', '2026-09-20');

        $this->actingAs($guru)->get(route('guru.presensi.index', ['tab' => 'presensi']))
            ->assertOk()
            ->assertSee('Kelas hari ini')
            ->assertSee('Kelas 1')
            ->assertSee('Sesi Senin Ini')
            ->assertDontSee('Sesi Selasa Lalu')
            ->assertDontSee('Sesi Dua Minggu Lalu')
            ->assertDontSee('Sesi Terlalu Lama')
            ->assertDontSee('Buat Sesi');
    }

    public function test_halaman_presensi_guru_menggabungkan_presensi_pelaporan_dan_absen_mentor(): void
    {
        ['guru' => $guru, 'kelas' => $kelas] = $this->skenario();

        $this->actingAs($guru)->get(route('guru.presensi.index'))
            ->assertOk()
            ->assertSee('data-presensi-tab="presensi"', false)
            ->assertSee('data-presensi-tab="pelaporan"', false)
            ->assertSee('data-presensi-tab="mentor"', false)
            ->assertSee('fixed inset-x-0 top-20 z-20 px-4 sm:top-24 sm:px-8 lg:left-64', false)
            ->assertSee('h-[68px]', false)
            ->assertSee('min-w-[160px] shrink-0 rounded-xl border px-4 py-3 text-center', false)
            ->assertSee('[overflow-anchor:none]', false)
            ->assertSee('tabBaseClasses', false)
            ->assertDontSee('flex-1 rounded-xl border px-4 py-3 transition sm:flex-none', false)
            ->assertSee('data-presensi-panel="presensi"', false)
            ->assertSee('data-presensi-panel="pelaporan"', false)
            ->assertSee('data-presensi-panel="mentor"', false)
            ->assertSee('id="attendance-app"', false)
            ->assertSee('name="return_to" value="presensi"', false)
            ->assertSee('aria-current="page"', false)
            ->assertDontSee('Overview')
            ->assertSee('Pelaporan Harian Guru')
            ->assertSee('data-no-page-loader', false);

        $this->actingAs($guru)->get(route('guru.presensi.index', ['tab' => 'presensi']))
            ->assertOk()
            ->assertSee('Presensi Kelas')
            ->assertSee($kelas->nama);

        $this->actingAs($guru)->get(route('guru.presensi.index', ['tab' => 'pelaporan']))
            ->assertOk()
            ->assertSee('Pelaporan Harian Guru')
            ->assertSee('Belum dilaporkan');

        $this->actingAs($guru)->get(route('guru.presensi.index', ['tab' => 'mentor']))
            ->assertOk()
            ->assertSee('data-presensi-tab="mentor"', false)
            ->assertSee('Absen Mentor')
            ->assertSee('id="attendance-app"', false);

        $this->actingAs($guru)->get(route('guru.presensi.index', ['tab' => 'guru']))
            ->assertOk()
            ->assertSee('data-presensi-tab="pelaporan"', false)
            ->assertSee('aria-current="page"', false);
    }

    public function test_riwayat_satu_bulan_dan_filter_hari(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-04 10:00:00'));
        ['guru' => $guru, 'kelas' => $kelas] = $this->skenario();

        $this->sesiLama($kelas, $guru, 'Sesi Senin Ini', '2026-11-02');      // Senin
        $this->sesiLama($kelas, $guru, 'Sesi Selasa Lalu', '2026-10-27');    // Selasa
        $this->sesiLama($kelas, $guru, 'Sesi Kamis Lama', '2026-10-15');     // Kamis
        $this->sesiLama($kelas, $guru, 'Sesi Terlalu Lama', '2026-09-20');   // > 30 hari

        $this->actingAs($guru)->get(route('guru.presensi.index', ['rentang' => 'bulan', 'tab' => 'presensi']))
            ->assertOk()
            ->assertSee('Sesi Senin Ini')
            ->assertSee('Sesi Selasa Lalu')
            ->assertSee('Sesi Kamis Lama')
            ->assertDontSee('Sesi Terlalu Lama');

        $this->actingAs($guru)->get(route('guru.presensi.index', ['rentang' => 'bulan', 'hari' => 4, 'tab' => 'presensi']))
            ->assertOk()
            ->assertSee('Sesi Kamis Lama')
            ->assertDontSee('Sesi Senin Ini')
            ->assertDontSee('Sesi Selasa Lalu');

        // Filter hari pada tampilan minggu ini.
        $this->actingAs($guru)->get(route('guru.presensi.index', ['hari' => 2, 'tab' => 'presensi']))
            ->assertOk()
            ->assertDontSee('Sesi Senin Ini')
            ->assertSee('Tidak ada riwayat');
    }

    public function test_guru_tidak_melihat_kelas_lain_di_halaman_presensi(): void
    {
        ['guru' => $guru] = $this->skenario();
        Kelas::create(['nama' => 'Kelas Rahasia Lain', 'id_jenjang' => 1, 'aktif' => true]);

        $this->actingAs($guru)->get(route('guru.presensi.index', ['tab' => 'presensi']))
            ->assertOk()
            ->assertDontSee('Kelas Rahasia Lain');
    }

    public function test_membuka_halaman_presensi_membuat_sesi_hari_ini_untuk_kelas_yang_diampu(): void
    {
        $guru = $this->user(2, 'Guru Otomatis');
        $kelas = Kelas::create(['nama' => 'Kelas Otomatis', 'id_jenjang' => 1, 'aktif' => true]);
        $kelas->guru()->attach($guru->id_user);
        $this->assertSame(0, SesiPresensi::count());

        $this->actingAs($guru)->get(route('guru.presensi.index', ['tab' => 'presensi']))->assertOk()->assertSee('Kelas Otomatis');

        $this->assertSame(1, SesiPresensi::where('id_kelas', $kelas->id_kelas)->count());
    }

    // ---------- regenerate ----------

    public function test_regenerate_mencabut_token_lama(): void
    {
        ['guru' => $guru, 'siswa' => $siswa, 'sesi' => $sesi] = $this->skenario();
        $admin = $this->user(1, 'Admin Satu');
        $lama = $siswa->qrPayload();

        $this->actingAs($admin)->post(route('admin.qr.regenerate', $siswa->id_user))->assertRedirect();

        $this->scan($guru, $sesi, $lama)->assertStatus(422)->assertJsonPath('status', 'tidak_valid');
        $this->scan($guru, $sesi, $siswa->fresh()->qrPayload())->assertOk()->assertJsonPath('status', 'hadir');
    }

    public function test_guru_dan_siswa_tidak_bisa_regenerate(): void
    {
        ['guru' => $guru, 'siswa' => $siswa] = $this->skenario();
        $tokenAwal = $siswa->qr_token;

        $this->actingAs($guru)->post(route('admin.qr.regenerate', $siswa->id_user))->assertStatus(403);
        $this->actingAs($siswa)->post(route('admin.qr.regenerate', $siswa->id_user))->assertStatus(403);

        $this->assertSame($tokenAwal, $siswa->fresh()->qr_token);
    }

    // ---------- role ----------

    public function test_guru_tidak_bisa_masuk_area_admin_saja(): void
    {
        ['guru' => $guru] = $this->skenario();

        foreach (['/admin/guru', '/admin/data', '/admin/achievement', '/admin/kelas', '/admin/qr'] as $url) {
            $this->actingAs($guru)->get($url)->assertStatus(403);
        }
    }

    public function test_orangtua_dan_siswa_tidak_bisa_membuka_dasbor_admin(): void
    {
        $this->actingAs($this->user(4, 'Orang Tua'))->get('/admin')->assertStatus(403);
        $this->actingAs($this->user(3, 'Siswa Tiga'))->get('/admin')->assertStatus(403);
    }

    public function test_siswa_tidak_bisa_membuka_halaman_presensi_guru(): void
    {
        ['siswa' => $siswa, 'sesi' => $sesi] = $this->skenario();

        $this->actingAs($siswa)->get(route('guru.presensi.index'))->assertStatus(403);
        $this->actingAs($siswa)->get(route('guru.presensi.rekap', $sesi->id_sesi))->assertStatus(403);
    }

    public function test_halaman_presensi_admin_menggabungkan_tab_siswa_dan_guru(): void
    {
        $admin = $this->user(1, 'Admin Presensi');
        AttendanceSession::create([
            'title' => 'Sesi Presensi Guru Terpadu',
            'token' => str_repeat('a', 64),
            'created_by' => $admin->id_user,
            'starts_at' => now(),
            'expires_at' => now()->addHour(),
            'status' => AttendanceSession::STATUS_ACTIVE,
        ]);

        $this->actingAs($admin)->get(route('guru.presensi.index'))
            ->assertOk()
            ->assertSee('Presensi')
            ->assertSee('Pelaporan Harian')
            ->assertSee('data-presensi-admin-tab="siswa"', false)
            ->assertSee('data-presensi-admin-tab="guru"', false)
            ->assertSee('mx-auto w-full max-w-7xl px-4 pt-4 sm:px-8 sm:pt-8', false)
            ->assertSee('mb-6 flex w-full flex-wrap gap-2', false)
            ->assertSee(route('guru.presensi.index', ['tab' => 'siswa']))
            ->assertSee(route('guru.presensi.index', ['tab' => 'guru']))
            ->assertDontSee('Overview')
            ->assertDontSee('Ringkasan Presensi')
            ->assertDontSee('Kelas Presensi')
            ->assertDontSee('Absensi Mentor');

        $this->actingAs($admin)->get(route('guru.presensi.index', ['tab' => 'overview']))
            ->assertOk()
            ->assertSee(route('guru.presensi.index', ['tab' => 'siswa']))
            ->assertDontSee('Overview');

        $this->actingAs($admin)->get(route('guru.presensi.index', ['tab' => 'siswa']))
            ->assertOk()
            ->assertSee('Anda belum ditugaskan ke kelas mana pun')
            ->assertSee('Buat Kelas Baru')
            ->assertSee('Nama kelas')
            ->assertSee('5 SD – Tematik')
            ->assertDontSee('Daftar Kelas');

        $this->actingAs($admin)->get(route('guru.presensi.index', ['tab' => 'guru']))
            ->assertOk()
            ->assertSee('Sesi Presensi Guru Terpadu')
            ->assertSee('Buat Sesi Baru');
    }

    public function test_tombol_kelola_kelas_admin_muncul_setelah_rekap_di_kartu_presensi(): void
    {
        ['kelas' => $kelas, 'sesi' => $sesi] = $this->skenario();
        $admin = $this->user(1, 'Admin Kelola Kelas');

        $response = $this->actingAs($admin)
            ->get(route('guru.presensi.index', ['tab' => 'siswa']))
            ->assertOk()
            ->assertSee('Kelas 1')
            ->assertSee(route('admin.kelas.show', $kelas->id_kelas));

        $html = $response->getContent();
        $rekapPosition = strpos($html, route('guru.presensi.rekap', $sesi->id_sesi));
        $kelolaPosition = strpos($html, route('admin.kelas.show', $kelas->id_kelas));

        $this->assertNotFalse($rekapPosition);
        $this->assertNotFalse($kelolaPosition);
        $this->assertGreaterThan($rekapPosition, $kelolaPosition);
    }

    public function test_tombol_kembali_dari_kelola_kelas_mengarah_ke_tab_siswa_presensi(): void
    {
        ['kelas' => $kelas] = $this->skenario();
        $admin = $this->user(1, 'Admin Kembali Presensi');

        $this->actingAs($admin)
            ->get(route('admin.kelas.show', $kelas->id_kelas))
            ->assertOk()
            ->assertSee('Kembali ke Presensi')
            ->assertSee('Nama kelas')
            ->assertSee(route('guru.presensi.index', ['tab' => 'siswa']));
    }

    public function test_kelas_tidak_dapat_kehilangan_satu_satunya_guru_pengampu(): void
    {
        ['guru' => $guru, 'kelas' => $kelas] = $this->skenario();
        $admin = $this->user(1, 'Admin Guru Utama');

        $this->actingAs($admin)
            ->delete(route('admin.kelas.guru.hapus', [$kelas->id_kelas, $guru->id_user]))
            ->assertSessionHasErrors(['id_guru']);

        $this->assertDatabaseHas('kelas_guru', [
            'id_kelas' => $kelas->id_kelas,
            'id_guru' => $guru->id_user,
        ]);
    }

    public function test_deskripsi_kelas_ditampilkan_pada_formulir_laporan_guru(): void
    {
        ['guru' => $guru, 'kelas' => $kelas, 'sesi' => $sesi] = $this->skenario();
        $kelas->update(['deskripsi' => 'Fokus pada latihan pemecahan masalah.']);

        $this->actingAs($guru)
            ->get(route('guru.laporan-harian.edit', $sesi->id_sesi))
            ->assertOk()
            ->assertSee('Deskripsi kelas')
            ->assertSee('Fokus pada latihan pemecahan masalah.');
    }

    public function test_deskripsi_kelas_kosong_diberi_pesan_pada_formulir_laporan_guru(): void
    {
        ['guru' => $guru, 'kelas' => $kelas, 'sesi' => $sesi] = $this->skenario();
        $kelas->update(['deskripsi' => null]);

        $this->actingAs($guru)
            ->get(route('guru.laporan-harian.edit', $sesi->id_sesi))
            ->assertOk()
            ->assertSee('Deskripsi kelas')
            ->assertSee('Tambahkan deskripsi atau informasi khusus untuk kelas ini.');
    }

    public function test_guru_dapat_mengisi_dan_mengubah_deskripsi_kelas_yang_diampunya(): void
    {
        ['guru' => $guru, 'kelas' => $kelas, 'sesi' => $sesi] = $this->skenario();

        $this->actingAs($guru)
            ->patch(route('guru.laporan-harian.deskripsi.update', $sesi->id_sesi), [
                'deskripsi' => 'Fokus pada membaca dan diskusi kelompok.',
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Deskripsi kelas berhasil diperbarui.');

        $this->assertSame(
            'Fokus pada membaca dan diskusi kelompok.',
            $kelas->fresh()->deskripsi
        );

        $this->actingAs($guru)
            ->patch(route('guru.laporan-harian.deskripsi.update', $sesi->id_sesi), [
                'deskripsi' => 'Diubah menjadi latihan pemecahan masalah.',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(
            'Diubah menjadi latihan pemecahan masalah.',
            $kelas->fresh()->deskripsi
        );
    }

    public function test_guru_tidak_dapat_mengubah_deskripsi_kelas_yang_tidak_diampunya(): void
    {
        ['guru' => $guru, 'kelas' => $kelas, 'sesi' => $sesi] = $this->skenario();
        $guruLain = $this->user(2, 'Guru Lain');

        $this->actingAs($guruLain)
            ->patch(route('guru.laporan-harian.deskripsi.update', $sesi->id_sesi), [
                'deskripsi' => 'Tidak boleh disimpan.',
            ])
            ->assertForbidden();

        $this->assertNotSame('Tidak boleh disimpan.', $kelas->fresh()->deskripsi);
    }

    // ---------- Policy konten ----------

    public function test_policy_modul_dan_quiz_membatasi_guru_ke_konten_sendiri(): void
    {
        $guruA = $this->user(2, 'Guru A');
        $guruB = $this->user(2, 'Guru B');
        $admin = $this->user(1, 'Admin Satu');

        $modul = new Modul();
        $modul->id_pembuat = $guruA->id_user;
        $quiz = new Quiz();
        $quiz->id_pembuat = $guruA->id_user;

        foreach ([$modul, $quiz] as $konten) {
            $this->assertTrue(Gate::forUser($guruA)->allows('update', $konten));
            $this->assertTrue(Gate::forUser($guruA)->allows('delete', $konten));
            $this->assertFalse(Gate::forUser($guruB)->allows('update', $konten));
            $this->assertFalse(Gate::forUser($guruB)->allows('delete', $konten));
            $this->assertTrue(Gate::forUser($admin)->allows('update', $konten));
        }

        // Konten lama tanpa pemilik: hanya admin.
        $lama = new Modul();
        $this->assertFalse(Gate::forUser($guruA)->allows('update', $lama));
        $this->assertTrue(Gate::forUser($admin)->allows('update', $lama));

        // Siswa tidak boleh membuat/mengubah apa pun.
        $siswa = $this->user(3, 'Siswa Empat');
        $this->assertFalse(Gate::forUser($siswa)->allows('create', Modul::class));
        $this->assertFalse(Gate::forUser($siswa)->allows('update', $modul));
    }
}
