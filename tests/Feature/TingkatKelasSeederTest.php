<?php

namespace Tests\Feature;

use App\Models\Kelas;
use App\Models\MasterReferensi;
use App\Models\SesiPresensi;
use App\Models\TingkatKelas;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\MasterDataSeeder;
use Database\Seeders\TingkatKelasSeeder;
use Database\Seeders\UserAwalSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TingkatKelasSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_seeds_all_twelve_canonical_grade_levels_idempotently(): void
    {
        $this->seed(MasterDataSeeder::class);
        $this->seed(TingkatKelasSeeder::class);
        $this->seed(TingkatKelasSeeder::class);

        $expected = [
            'SD' => range(1, 6),
            'SMP' => range(7, 9),
            'SMA' => range(10, 12),
        ];

        foreach ($expected as $namaJenjang => $urutanKelas) {
            $jenjang = MasterReferensi::jenjang()->where('nama_referensi', $namaJenjang)->firstOrFail();
            $tingkatKelas = TingkatKelas::where('kode_jenjang', $jenjang->kode_referensi)
                ->orderBy('urutan_tingkat')
                ->get();

            $this->assertSame(
                array_map(fn (int $urutan) => "Kelas {$urutan}", $urutanKelas),
                $tingkatKelas->pluck('nama_tingkat_kelas')->all()
            );
            $this->assertSame($urutanKelas, $tingkatKelas->pluck('urutan_tingkat')->all());
            $this->assertTrue($tingkatKelas->every(fn (TingkatKelas $tingkat) => $tingkat->status_aktif));
        }

        $kelasPertama = TingkatKelas::where('nama_tingkat_kelas', 'Kelas 1')->firstOrFail();
        $kelasPertama->update(['urutan_tingkat' => 99, 'status_aktif' => false]);

        $this->seed(TingkatKelasSeeder::class);

        $kelasPertama->refresh();
        $this->assertSame(1, $kelasPertama->urutan_tingkat);
        $this->assertTrue($kelasPertama->status_aktif);
        $this->assertSame(12, TingkatKelas::count());
    }

    public function test_sample_student_accounts_use_a_grade_from_their_jenjang(): void
    {
        $this->seed(MasterDataSeeder::class);
        $this->seed(TingkatKelasSeeder::class);
        $this->seed(UserAwalSeeder::class);

        $students = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)->get()->keyBy('nisn');

        $expected = [
            '1234567891' => ['SD', 1],
            '1234567892' => ['SD', 2],
            '1234567893' => ['SMP', 7],
            '1234567894' => ['SMA', 10],
        ];

        foreach ($expected as $nisn => [$namaJenjang, $urutanKelas]) {
            $student = $students->get($nisn);
            $jenjang = MasterReferensi::jenjang()->where('nama_referensi', $namaJenjang)->firstOrFail();
            $tingkatKelas = TingkatKelas::where('kode_jenjang', $jenjang->kode_referensi)
                ->where('urutan_tingkat', $urutanKelas)
                ->firstOrFail();

            $this->assertNotNull($student);
            $this->assertSame($jenjang->kode_referensi, $student->kode_jenjang);
            $this->assertSame($tingkatKelas->kode_tingkat_kelas, $student->kode_tingkat_kelas);
        }
    }

    public function test_default_seeder_does_not_create_legacy_classes_or_attendance_sessions(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(12, TingkatKelas::count());
        $this->assertSame(0, Kelas::count());
        $this->assertSame(0, SesiPresensi::count());
    }
}
