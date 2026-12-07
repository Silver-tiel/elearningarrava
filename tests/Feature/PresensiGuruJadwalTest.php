<?php

namespace Tests\Feature;

use App\Models\JadwalGuru;
use App\Models\Kelas;
use App\Models\Mapel;
use App\Models\MasterReferensi;
use App\Models\PresensiGuru;
use App\Models\SesiPresensi;
use App\Models\TingkatKelas;
use App\Models\User;
use App\Services\PresensiGuruService;
use App\Services\PresensiSiswaService;
use Database\Seeders\MasterDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PresensiGuruJadwalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterDataSeeder::class);
        Carbon::setTestNow(Carbon::parse('2026-11-23 08:10:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }


    private function user(string $role, string $name): User
    {
        return User::create([
            'nama_pengguna' => $name,
            'email' => strtolower(Str::random(12)).'@example.com',
            'password' => bcrypt('password123'),
            'kode_tipe_pengguna' => $role,
            'status_akun' => 'Aktif',
        ]);
    }

    private function tingkatKelas(): TingkatKelas
    {
        return TingkatKelas::firstOrCreate(
            ['kode_tingkat_kelas' => 'KLS-AUTO'],
            [
                'kode_jenjang' => MasterReferensi::JENJANG_SD,
                'nama_tingkat_kelas' => 'Kelas Otomatis',
                'urutan_tingkat' => 1,
                'status_aktif' => true,
            ]
        );
    }

    private function mapel(): Mapel
    {
        return Mapel::where('kode_jenjang', MasterReferensi::JENJANG_SD)->first()
            ?? Mapel::create([
                'kode_mapel' => 'UJI',
                'nama_mapel' => 'Mapel Uji',
                'kode_jenjang' => MasterReferensi::JENJANG_SD,
            ]);
    }

    private function jadwal(User $guru, array $overrides = []): JadwalGuru
    {
        $tingkat = $this->tingkatKelas();
        $kelas = Kelas::create([
            'nama_kelas' => 'Kelas Uji',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => $tingkat->kode_tingkat_kelas,
            'status_aktif' => true,
        ]);
        $kelas->guru()->attach($guru->id_pengguna);
        $mapel = $this->mapel();

        $attributes = array_merge([
            'kode_kelas' => $kelas->kode_kelas,
            'kode_tingkat_kelas' => $tingkat->kode_tingkat_kelas,
            'id_guru' => $guru->id_pengguna,
            'kode_mapel' => $mapel->kode_mapel,
            'tanggal_sesi' => now()->toDateString(),
            'nomor_sesi' => 1,
            'hari' => now()->dayOfWeekIso,
            'waktu_mulai' => '08:00:00',
            'waktu_selesai' => '09:00:00',
            'bobot_sesi' => 1,
            'toleransi_telat_menit' => 5,
            'status_aktif' => true,
        ], $overrides);
        $tanggal = Carbon::parse($attributes['tanggal_sesi'])->toDateString();
        $attributes['slot_tingkat_aktif'] = $attributes['status_aktif']
            ? JadwalGuru::slotTingkatAktifKey($tanggal, (int) $attributes['nomor_sesi'], $attributes['kode_tingkat_kelas'])
            : null;
        $attributes['slot_guru_aktif'] = $attributes['status_aktif']
            ? JadwalGuru::slotGuruAktifKey($tanggal, (int) $attributes['nomor_sesi'], $attributes['id_guru'])
            : null;

        return JadwalGuru::create($attributes);
    }

    public function test_jadwal_membuat_sesi_presensi_siswa_otomatis_dan_idempoten(): void
    {
        $guru = $this->user(MasterReferensi::PERAN_GURU, 'Guru Otomatis');
        $jadwal = $this->jadwal($guru);
        $siswa = $this->user(MasterReferensi::PERAN_SISWA, 'Siswa Otomatis');
        $siswa->forceFill([
            'kode_jenjang' => $jadwal->kelas->kode_jenjang,
            'kode_tingkat_kelas' => $jadwal->kelas->kode_tingkat_kelas,
        ])->save();
        $service = app(PresensiSiswaService::class);

        $this->assertSame(1, $service->generateFromJadwal(now(), $guru->id_pengguna));
        $this->assertSame(0, $service->generateFromJadwal(now(), $guru->id_pengguna));

        $sesi = SesiPresensi::where('kode_kelas', $jadwal->kode_kelas)->firstOrFail();
        $siswaTambahan = $this->user(MasterReferensi::PERAN_SISWA, 'Siswa Setelah Snapshot');
        $siswaTambahan->forceFill([
            'kode_jenjang' => $jadwal->kelas->kode_jenjang,
            'kode_tingkat_kelas' => $jadwal->kode_tingkat_kelas,
        ])->save();
        $this->assertSame(0, $service->generateFromJadwal(now(), $guru->id_pengguna));

        $this->assertSame($jadwal->kode_mapel, $sesi->kode_mapel);
        $this->assertSame($guru->id_pengguna, $sesi->id_guru);
        $this->assertSame('08:00:00', $sesi->waktu_mulai);
        $this->assertSame('09:00:00', $sesi->waktu_selesai);
        $this->assertDatabaseHas('presensi', [
            'kode_sesi' => $sesi->kode_sesi,
            'id_siswa' => $siswa->id_pengguna,
            'status_kehadiran' => 'belum_absen',
        ]);
        $this->assertDatabaseMissing('presensi', [
            'kode_sesi' => $sesi->kode_sesi,
            'id_siswa' => $siswaTambahan->id_pengguna,
        ]);
    }

    public function test_generator_idempoten_dan_scan_qr_yang_sama_mencatat_datang_pulang(): void
    {
        $guru = $this->user(MasterReferensi::PERAN_GURU, 'Guru Terjadwal');
        $this->jadwal($guru);
        $service = app(PresensiGuruService::class);

        $this->assertSame(1, $service->generateForDate(now()));
        $this->assertSame(0, $service->generateForDate(now()));

        $presensi = PresensiGuru::firstOrFail();
        $admin = $this->user(MasterReferensi::PERAN_ADMIN, 'Admin QR');
        $this->actingAs($admin)
            ->get(route('admin.attendance.scheduled.qr', $presensi))
            ->assertOk()
            ->assertSee('<svg', false);

        $this->actingAs($guru)
            ->get($presensi->checkInUrl())
            ->assertOk()
            ->assertSee('Check-in sekarang');

        $this->actingAs($guru)
            ->postJson(route('attendance.check-in'), ['token' => $presensi->token_qr])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('action', 'check_in');

        $this->get($presensi->checkInUrl())
            ->assertOk()
            ->assertSee('Check-out sekarang');

        Carbon::setTestNow(Carbon::parse('2026-11-23 08:45:00'));
        $this->postJson(route('attendance.check-in'), ['token' => $presensi->token_qr])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('action', 'check_out')
            ->assertJsonPath('early_departure', true);

        $this->assertSame(PresensiGuru::STATUS_SELESAI, $presensi->fresh()->status_presensi);
        $this->assertSame('1.0', $presensi->fresh()->jumlah_sesi_diakui);
        $this->assertTrue($presensi->fresh()->pulang_cepat);
    }

    public function test_qr_hanya_berlaku_bagi_guru_yang_ditugaskan(): void
    {
        $guruTerjadwal = $this->user(MasterReferensi::PERAN_GURU, 'Guru Terjadwal');
        $guruLain = $this->user(MasterReferensi::PERAN_GURU, 'Guru Lain');
        $this->jadwal($guruTerjadwal);
        app(PresensiGuruService::class)->generateForDate(now());
        $presensi = PresensiGuru::firstOrFail();

        $this->actingAs($guruLain)
            ->postJson(route('attendance.check-in'), ['token' => $presensi->token_qr])
            ->assertForbidden();

        $this->assertNull($presensi->fresh()->waktu_check_in);
    }

    public function test_qr_jadwal_mencatat_check_in_dan_check_out_melalui_api(): void
    {
        $guru = $this->user(MasterReferensi::PERAN_GURU, 'Guru API Jadwal');
        $this->jadwal($guru);
        app(PresensiGuruService::class)->generateForDate(now());
        $presensi = PresensiGuru::firstOrFail();
        Sanctum::actingAs($guru, ['*']);

        $this->postJson('/api/attendance/check-in', ['token' => $presensi->token_qr])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('action', 'check_in')
            ->assertJsonPath('status_kehadiran', 'terlambat');

        Carbon::setTestNow(Carbon::parse('2026-11-23 08:45:00'));
        $this->postJson('/api/attendance/check-in', ['token' => $presensi->token_qr])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('action', 'check_out')
            ->assertJsonPath('early_departure', true);
    }

    public function test_admin_dapat_menambahkan_jadwal_dan_jadwal_guru_tidak_boleh_bentrok(): void
    {
        $admin = $this->user(MasterReferensi::PERAN_ADMIN, 'Admin Jadwal');
        $guru = $this->user(MasterReferensi::PERAN_GURU, 'Guru Jadwal');
        $kelas = Kelas::create([
            'nama_kelas' => 'Kelas Jadwal',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => $this->tingkatKelas()->kode_tingkat_kelas,
            'status_aktif' => true,
        ]);
        $kelas->guru()->attach($guru->id_pengguna);
        $mapel = $this->mapel();
        $route = route('admin.jadwal-guru.store');
        $jadwal = [
            'kode_kelas' => $kelas->kode_kelas,
            'id_guru' => $guru->id_pengguna,
            'kode_mapel' => $mapel->kode_mapel,
            'tanggal_sesi' => now()->toDateString(),
            'nomor_sesi' => 1,
            'bobot_sesi' => 1,
            'toleransi_telat_menit' => 5,
        ];

        $this->actingAs($admin)->post($route, $jadwal)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertTrue(JadwalGuru::where('kode_kelas', $kelas->kode_kelas)
            ->whereDate('tanggal_sesi', now()->toDateString())
            ->where('nomor_sesi', 1)
            ->where('waktu_mulai', JadwalGuru::SESI[1]['mulai'])
            ->where('waktu_selesai', JadwalGuru::SESI[1]['selesai'])
            ->where('id_guru', $guru->id_pengguna)
            ->where('kode_mapel', $mapel->kode_mapel)
            ->exists());
        $this->assertTrue(PresensiGuru::where('id_guru', $guru->id_pengguna)
            ->whereDate('tanggal_sesi', now()->toDateString())
            ->exists());
        $this->assertTrue(SesiPresensi::where('kode_kelas', $kelas->kode_kelas)
            ->whereDate('tanggal_sesi', now()->toDateString())
            ->exists());

        $this->post($route, $jadwal)->assertSessionHasErrors('kode_kelas');

        $tanggalBerikutnya = now()->addDay()->toDateString();
        $this->post($route, array_merge($jadwal, ['tanggal_sesi' => $tanggalBerikutnya]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(2, JadwalGuru::count());
    }

    public function test_guru_hanya_dapat_mengajar_satu_kelas_pada_tanggal_dan_sesi_yang_sama(): void
    {
        $admin = $this->user(MasterReferensi::PERAN_ADMIN, 'Admin Bentrok Guru');
        $guru = $this->user(MasterReferensi::PERAN_GURU, 'Guru Bentrok');
        $mapel = $this->mapel();
        $kelasPertama = Kelas::create([
            'nama_kelas' => 'Kelas Sesi Dua A',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => $this->tingkatKelas()->kode_tingkat_kelas,
            'status_aktif' => true,
        ]);
        $kelasPertama->guru()->attach($guru->id_pengguna);

        $tingkatLain = TingkatKelas::firstOrCreate(
            ['kode_tingkat_kelas' => 'KLS-BENTROK'],
            [
                'kode_jenjang' => MasterReferensi::JENJANG_SD,
                'nama_tingkat_kelas' => 'Kelas Bentrok',
                'urutan_tingkat' => 99,
                'status_aktif' => true,
            ]
        );
        $kelasKedua = Kelas::create([
            'nama_kelas' => 'Kelas Sesi Dua B',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => $tingkatLain->kode_tingkat_kelas,
            'status_aktif' => true,
        ]);
        $kelasKedua->guru()->attach($guru->id_pengguna);

        $route = route('admin.jadwal-guru.store');
        $jadwal = [
            'kode_kelas' => $kelasPertama->kode_kelas,
            'id_guru' => $guru->id_pengguna,
            'kode_mapel' => $mapel->kode_mapel,
            'tanggal_sesi' => now()->toDateString(),
            'nomor_sesi' => 2,
            'bobot_sesi' => 1,
            'toleransi_telat_menit' => 5,
        ];

        $this->actingAs($admin)->post($route, $jadwal)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->post($route, array_merge($jadwal, ['kode_kelas' => $kelasKedua->kode_kelas]))
            ->assertSessionHasErrors('id_guru');

        $jadwalSesiDua = JadwalGuru::where('kode_kelas', $kelasPertama->kode_kelas)->firstOrFail();
        $this->assertSame('18:00:00', $jadwalSesiDua->waktu_mulai);
        $this->assertSame('20:00:00', $jadwalSesiDua->waktu_selesai);
        $this->assertSame('18.00–18.30 & 19.00–20.00', $jadwalSesiDua->waktuSesi());
        $this->assertSame($jadwalSesiDua->waktuSesi(), SesiPresensi::firstOrFail()->waktuSesi());
    }

    public function test_jadwal_batal_tidak_dihitung_dan_slot_dapat_dijadwalkan_ulang_di_tanggal_lain(): void
    {
        $admin = $this->user(MasterReferensi::PERAN_ADMIN, 'Admin Pembatalan');
        $guru = $this->user(MasterReferensi::PERAN_GURU, 'Guru Pembatalan');
        $kelas = Kelas::create([
            'nama_kelas' => 'Kelas Pembatalan',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => $this->tingkatKelas()->kode_tingkat_kelas,
            'tahun_ajaran' => '2026/2027',
            'status_aktif' => true,
        ]);
        $kelas->guru()->attach($guru->id_pengguna);
        $mapel = $this->mapel();

        $this->actingAs($admin)->post(route('admin.jadwal-guru.store'), [
            'kode_kelas' => $kelas->kode_kelas,
            'id_guru' => $guru->id_pengguna,
            'kode_mapel' => $mapel->kode_mapel,
            'tanggal_sesi' => now()->toDateString(),
            'nomor_sesi' => 1,
            'bobot_sesi' => 1,
            'toleransi_telat_menit' => 5,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $jadwal = JadwalGuru::firstOrFail();
        $presensiGuru = PresensiGuru::firstOrFail();
        $sesiSiswa = SesiPresensi::where('kode_kelas', $kelas->kode_kelas)->firstOrFail();

        $this->patch(route('admin.jadwal-guru.cancel', $jadwal->kode_jadwal_guru))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertFalse($jadwal->fresh()->status_aktif);
        $this->assertNull($jadwal->fresh()->slot_guru_aktif);
        $this->assertSame(PresensiGuru::STATUS_DIBATALKAN, $presensiGuru->fresh()->status_presensi);
        $this->assertSame('0.0', $presensiGuru->fresh()->jumlah_sesi_diakui);
        $this->assertTrue($sesiSiswa->fresh()->dibatalkan);
        $this->assertFalse(SesiPresensi::siswaSessions()->whereKey($sesiSiswa->kode_sesi)->exists());

        $this->actingAs($guru)->postJson(route('attendance.check-in'), ['token' => $presensiGuru->token_qr])
            ->assertUnprocessable()
            ->assertJsonPath('reason', 'session_expired');

        $this->actingAs($admin)->post(route('admin.jadwal-guru.store'), [
            'kode_kelas' => $kelas->kode_kelas,
            'id_guru' => $guru->id_pengguna,
            'kode_mapel' => $mapel->kode_mapel,
            'tanggal_sesi' => now()->addDay()->toDateString(),
            'nomor_sesi' => 1,
            'bobot_sesi' => 1,
            'toleransi_telat_menit' => 5,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(2, JadwalGuru::count());
    }

    public function test_jadwal_dapat_diedit_sebelum_sesi_dan_dikunci_setelah_dimulai(): void
    {
        $admin = $this->user(MasterReferensi::PERAN_ADMIN, 'Admin Edit Jadwal');
        $guru = $this->user(MasterReferensi::PERAN_GURU, 'Guru Edit Jadwal');
        $kelas = Kelas::create([
            'nama_kelas' => 'Kelas Edit Jadwal',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => $this->tingkatKelas()->kode_tingkat_kelas,
            'status_aktif' => true,
        ]);
        $kelas->guru()->attach($guru->id_pengguna);
        $mapel = $this->mapel();
        $tanggal = now()->addDay();
        $data = [
            'kode_kelas' => $kelas->kode_kelas,
            'id_guru' => $guru->id_pengguna,
            'kode_mapel' => $mapel->kode_mapel,
            'tanggal_sesi' => $tanggal->toDateString(),
            'nomor_sesi' => 1,
            'bobot_sesi' => 1,
            'toleransi_telat_menit' => 5,
        ];

        $this->actingAs($admin)->post(route('admin.jadwal-guru.store'), $data)
            ->assertRedirect()->assertSessionHasNoErrors();
        $jadwal = JadwalGuru::firstOrFail();

        $this->put(route('admin.jadwal-guru.update', $jadwal->kode_jadwal_guru), array_merge($data, [
            'tanggal_sesi' => $tanggal->copy()->addDay()->toDateString(),
            'nomor_sesi' => 2,
        ]))->assertRedirect()->assertSessionHasNoErrors();

        $jadwal->refresh();
        $this->assertSame(2, $jadwal->nomor_sesi);
        $this->assertSame('18:00:00', $jadwal->waktu_mulai);
        $this->assertSame('20:00:00', $jadwal->waktu_selesai);
        $this->assertSame(1, PresensiGuru::where('kode_jadwal_guru', $jadwal->kode_jadwal_guru)->count());

        Carbon::setTestNow($jadwal->startsAt());
        $this->put(route('admin.jadwal-guru.update', $jadwal->kode_jadwal_guru), array_merge($data, [
            'tanggal_sesi' => $tanggal->copy()->addDay()->toDateString(),
            'nomor_sesi' => 1,
        ]))->assertRedirect()->assertSessionHasErrors('jadwal');

        $this->assertSame(2, $jadwal->fresh()->nomor_sesi);
    }

    public function test_kelas_dapat_dibuat_ulang_untuk_tingkat_yang_sama_pada_tahun_ajaran_berbeda(): void
    {
        $admin = $this->user(MasterReferensi::PERAN_ADMIN, 'Admin Tahun Ajaran');
        $guru = $this->user(MasterReferensi::PERAN_GURU, 'Guru Tahun Ajaran');
        $payload = [
            'nama_kelas' => 'Kelas Tahun Ajaran',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => $this->tingkatKelas()->kode_tingkat_kelas,
            'id_guru' => $guru->id_pengguna,
            'tahun_ajaran' => '2026/2027',
        ];

        $this->actingAs($admin)->post(route('admin.kelas.store'), $payload)
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('admin.kelas.store'), $payload)
            ->assertSessionHasErrors('kode_tingkat_kelas');
        $this->post(route('admin.kelas.store'), array_merge($payload, ['tahun_ajaran' => '2027/2028']))
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(2, Kelas::where('kode_tingkat_kelas', $payload['kode_tingkat_kelas'])->count());
    }

    public function test_admin_dapat_membuat_kelas_lalu_mengatur_jadwal_dari_detail_kelas(): void
    {
        $admin = $this->user(MasterReferensi::PERAN_ADMIN, 'Admin Kelas Baru');
        $guru = $this->user(MasterReferensi::PERAN_GURU, 'Guru Kelas Baru');
        $tingkat = $this->tingkatKelas();

        $this->actingAs($admin)
            ->get(route('admin.kelas'))
            ->assertRedirect(route('guru.presensi.index', ['tab' => 'kelas']));

        $this->get(route('guru.presensi.index', ['tab' => 'kelas']))
            ->assertOk()
            ->assertSee(route('admin.kelas.create'), false)
            ->assertSee('Manajemen Kelas')
            ->assertSee('Tambah Jadwal')
            ->assertSee('Tahun ajaran');

        $this->get(route('admin.kelas.create'))
            ->assertOk()
            ->assertSee('Buat Kelas')
            ->assertSee('Jadwal mata pelajaran diatur setelah kelas dibuat.');

        $response = $this->post(route('admin.kelas.store'), [
            'nama_kelas' => 'Kelas Baru',
            'kode_jenjang' => MasterReferensi::JENJANG_SD,
            'kode_tingkat_kelas' => $tingkat->kode_tingkat_kelas,
            'id_guru' => $guru->id_pengguna,
            'tahun_ajaran' => '2026/2027',
        ])->assertSessionHasNoErrors();

        $kelas = Kelas::where('nama_kelas', 'Kelas Baru')->firstOrFail();
        $response->assertRedirect(route('admin.kelas.show', $kelas->kode_kelas));
        $this->assertDatabaseHas('kelas_guru', [
            'kode_kelas' => $kelas->kode_kelas,
            'id_guru' => $guru->id_pengguna,
        ]);
        $this->assertSame(0, SesiPresensi::where('kode_kelas', $kelas->kode_kelas)->count());

        $this->get(route('admin.kelas.show', $kelas->kode_kelas))
            ->assertOk()
            ->assertSee('Atur Jadwal')
            ->assertDontSee('Berlaku dari');
    }

    public function test_check_out_setelah_jadwal_berakhir_menunggu_verifikasi_admin(): void
    {
        $guru = $this->user(MasterReferensi::PERAN_GURU, 'Guru Verifikasi');
        $this->jadwal($guru);
        app(PresensiGuruService::class)->generateForDate(now());
        $presensi = PresensiGuru::firstOrFail();

        $this->actingAs($guru)
            ->postJson(route('attendance.check-in'), ['token' => $presensi->token_qr])
            ->assertOk();

        Carbon::setTestNow(Carbon::parse('2026-11-23 09:01:00'));
        $this->postJson(route('attendance.check-in'), ['token' => $presensi->token_qr])
            ->assertUnprocessable()
            ->assertJsonPath('reason', 'session_expired');

        $this->assertSame(PresensiGuru::STATUS_PERLU_VERIFIKASI, $presensi->fresh()->status_presensi);
        $this->assertNull($presensi->fresh()->waktu_check_out);
        $this->assertNull($presensi->fresh()->jumlah_sesi_diakui);
    }

    public function test_admin_dapat_memverifikasi_check_out_dan_bobot_sesi_diakui(): void
    {
        $guru = $this->user(MasterReferensi::PERAN_GURU, 'Guru Koreksi');
        $this->jadwal($guru);
        app(PresensiGuruService::class)->generateForDate(now());
        $presensi = PresensiGuru::firstOrFail();

        $this->actingAs($guru)
            ->postJson(route('attendance.check-in'), ['token' => $presensi->token_qr])
            ->assertOk();
        Carbon::setTestNow(Carbon::parse('2026-11-23 09:01:00'));
        app(PresensiGuruService::class)->finalizePastOccurrences(now());

        $admin = $this->user(MasterReferensi::PERAN_ADMIN, 'Admin Koreksi');
        $this->actingAs($admin)
            ->patch(route('admin.attendance.scheduled.correct-check-out', $presensi), [
                'waktu_check_out' => '2026-11-23T08:55',
                'alasan_koreksi' => 'Guru lupa memindai QR pulang.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $presensi->refresh();
        $this->assertSame(PresensiGuru::STATUS_SELESAI, $presensi->status_presensi);
        $this->assertSame('1.0', $presensi->jumlah_sesi_diakui);
        $this->assertSame($admin->id_pengguna, $presensi->dikoreksi_oleh);
        $this->assertSame('Guru lupa memindai QR pulang.', $presensi->alasan_koreksi);

        $this->get(route('admin.attendance.monthly'))
            ->assertOk()
            ->assertSee('Guru lupa memindai QR pulang.')
            ->assertSee('Admin Koreksi');
    }

    public function test_admin_melihat_presensi_jadwal_dan_rekap_bulanan(): void
    {
        $guru = $this->user(MasterReferensi::PERAN_GURU, 'Guru Rekap');
        $this->jadwal($guru);
        $admin = $this->user(MasterReferensi::PERAN_ADMIN, 'Admin Rekap');

        $dashboard = $this->actingAs($admin)
            ->get(route('guru.presensi.index'))
            ->assertOk()
            ->assertSee('Sesi Presensi Hari Ini')
            ->assertSee('Kelas Uji')
            ->assertSee('Guru Rekap')
            ->assertDontSee('Mulai Presensi di Luar Jadwal');
        $dashboardContent = $dashboard->getContent();
        $this->assertLessThan(
            strpos($dashboardContent, 'Pembelajaran'),
            strpos($dashboardContent, '<span class="truncate">Presensi</span>')
        );
        $dashboard->assertDontSee('<span class="truncate">Manajemen Kelas</span>', false);

        $kelasTab = $this->get(route('guru.presensi.index', ['tab' => 'kelas']))
            ->assertOk()
            ->assertSee('Manajemen Kelas')
            ->assertSee('Tambah Kelas');
        $content = $kelasTab->getContent();
        $this->assertLessThan(
            strpos($content, 'data-presensi-admin-tab="siswa"'),
            strpos($content, 'data-presensi-admin-tab="kelas"')
        );

        $this->get(route('guru.presensi.index', ['tab' => 'guru']))
            ->assertOk()
            ->assertSee('Presensi Guru Hari Ini')
            ->assertSee('Guru Rekap')
            ->assertSee('Lihat QR');

        $this->get(route('admin.attendance.monthly'))
            ->assertOk()
            ->assertSee('Rekap Presensi Bulanan')
            ->assertSee('Guru Rekap');
    }
}
