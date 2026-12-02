<?php

namespace Database\Seeders;

use App\Models\MasterReferensi;
use App\Models\TingkatKelas;
use Illuminate\Database\Seeder;
use RuntimeException;

class TingkatKelasSeeder extends Seeder
{
    public function run(): void
    {
        $rentangJenjang = [
            'SD' => range(1, 6),
            'SMP' => range(7, 9),
            'SMA' => range(10, 12),
        ];

        foreach ($rentangJenjang as $namaJenjang => $urutanKelas) {
            $jenjang = MasterReferensi::jenjang()->where('nama_referensi', $namaJenjang)->first();
            if (!$jenjang) {
                throw new RuntimeException("Jenjang {$namaJenjang} belum tersedia. Jalankan MasterDataSeeder terlebih dahulu.");
            }

            foreach ($urutanKelas as $urutan) {
                $kode = 'KLS-' . str_pad((string) $urutan, 2, '0', STR_PAD_LEFT);
                $namaKelas = "Kelas {$urutan}";

                $tingkat = TingkatKelas::where('kode_tingkat_kelas', $kode)->first()
                    ?? TingkatKelas::where('kode_jenjang', $jenjang->kode_referensi)
                        ->where('nama_tingkat_kelas', $namaKelas)
                        ->first();

                if ($tingkat) {
                    $tingkat->update([
                        'kode_jenjang' => $jenjang->kode_referensi,
                        'nama_tingkat_kelas' => $namaKelas,
                        'urutan_tingkat' => $urutan,
                        'status_aktif' => true,
                    ]);
                } else {
                    TingkatKelas::create([
                        'kode_tingkat_kelas' => $kode,
                        'kode_jenjang' => $jenjang->kode_referensi,
                        'nama_tingkat_kelas' => $namaKelas,
                        'urutan_tingkat' => $urutan,
                        'status_aktif' => true,
                    ]);
                }
            }
        }
    }
}
