<?php

namespace Database\Seeders;

use App\Models\MasterReferensi;
use App\Models\OrangtuaSiswa;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class OrangtuaSeeder extends Seeder
{
    public function run(): void
    {
        $orangtua = User::updateOrCreate(
            ['email' => 'orangtua@gmail.com'],
            [
                'nama_pengguna' => 'Budi Santoso',
                'password' => Hash::make('password'),
                'kode_tipe_pengguna' => MasterReferensi::PERAN_ORTU,
                'kode_jenjang' => MasterReferensi::JENJANG_SD,
                'status_akun' => 'Aktif',
                'kode_identitas_lain' => 'OT-BUDI01',
                'nomor_hp' => '08000000000',
            ]
        );

        $siswas = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)->get();

        foreach ($siswas as $siswa) {
            OrangtuaSiswa::firstOrCreate([
                'id_orangtua' => $orangtua->id_pengguna,
                'id_siswa' => $siswa->id_pengguna,
            ]);
        }

        $this->command?->info('Akun orang tua dibuat: orangtua@gmail.com / password');
        $this->command?->info("Ditautkan ke {$siswas->count()} siswa.");
    }
}
