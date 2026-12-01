<?php

namespace Database\Seeders;

use App\Models\Guru;
use App\Models\TingkatKelas;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserAwalSeeder extends Seeder
{
    public function run(): void
    {
        $kelasSd1 = TingkatKelas::where('id_jenjang', 1)->where('urutan', 1)->firstOrFail()->id_tingkat;
        $kelasSd2 = TingkatKelas::where('id_jenjang', 1)->where('urutan', 2)->firstOrFail()->id_tingkat;
        $kelasSmp7 = TingkatKelas::where('id_jenjang', 2)->where('urutan', 7)->firstOrFail()->id_tingkat;
        $kelasSma10 = TingkatKelas::where('id_jenjang', 3)->where('urutan', 10)->firstOrFail()->id_tingkat;

        // ADMIN 1
        User::updateOrCreate(
            ['nisn' => '1234567890'],
            [
                'nama' => 'amru',
                'username' => 'amru',
                'email' => 'a@gmail.com',
                'password' => Hash::make('password123'),
                'id_tipeuser' => 1,
                'nomor_hp' => '08123456789',
                'id_jenjang' => null,
                'total_poin' => 0,
                'status_akun' => 'Aktif',
                'id_modul' => null,
                'foto_profil' => null,
            ]
        );

        // ADMIN 2 (Pak Rofi)
        User::updateOrCreate(
            ['email' => 'pakrofi@gmail.com'],
            [
                'nama' => 'pakrofi',
                'username' => 'pakrofi',
                'email' => 'pakrofi@gmail.com',
                'password' => Hash::make('admin123'),
                'nisn' => '1000000002',
                'id_tipeuser' => 1,
                'nomor_hp' => null,
                'id_jenjang' => null,
                'total_poin' => 0,
                'status_akun' => 'Aktif',
                'id_modul' => null,
                'foto_profil' => null,
            ]
        );

        // SISWA 1
        User::updateOrCreate(
            ['nisn' => '1234567891'],
            [
                'nama' => 'dd',
                'email' => 'dd@gmail.com',
                'password' => Hash::make('password123'),
                'id_tipeuser' => 3,
                'id_jenjang' => 1,
                'id_tingkat_kelas' => $kelasSd1,
                'nomor_hp' => '081212121212',
                'total_poin' => 0,
                'status_akun' => 'Aktif',
                'id_modul' => null,
                'foto_profil' => null,
            ]
        );

        // SISWA 2
        User::updateOrCreate(
            ['nisn' => '1234567892'],
            [
                'nama' => 'rolan',
                'email' => 'rolan@gmail.com',
                'password' => Hash::make('password123'),
                'id_tipeuser' => 3,
                'id_jenjang' => 1,
                'id_tingkat_kelas' => $kelasSd2,
                'nomor_hp' => '081212121213',
                'total_poin' => 150,
                'status_akun' => 'Aktif',
                'id_modul' => null,
                'foto_profil' => null,
            ]
        );

        // SISWA 3
        User::updateOrCreate(
            ['nisn' => '1234567893'],
            [
                'nama' => 'alip',
                'email' => 'alip@gmail.com',
                'password' => Hash::make('password123'),
                'id_tipeuser' => 3,
                'id_jenjang' => 2,
                'id_tingkat_kelas' => $kelasSmp7,
                'nomor_hp' => '081212121214',
                'total_poin' => 120,
                'status_akun' => 'Aktif',
                'id_modul' => null,
                'foto_profil' => null,
            ]
        );

        // SISWA 4
        User::updateOrCreate(
            ['nisn' => '1234567894'],
            [
                'nama' => 'alim',
                'email' => 'alim@gmail.com',
                'password' => Hash::make('password123'),
                'id_tipeuser' => 3,
                'id_jenjang' => 3,
                'id_tingkat_kelas' => $kelasSma10,
                'nomor_hp' => '081212121215',
                'total_poin' => 100,
                'status_akun' => 'Nonaktif',
                'id_modul' => null,
                'foto_profil' => null,
            ]
        );

        // GURU
        User::updateOrCreate(
            ['nisn' => '3201010101900001'],
            [
                'nama' => 'abim',
                'email' => 'abim@gmail.com',
                'password' => Hash::make('password123'),
                'id_tipeuser' => 2,
                'id_jenjang' => 1,
                'nomor_hp' => '081212121216',
                'total_poin' => 100,
                'status_akun' => 'Aktif',
                'id_modul' => null,
                'foto_profil' => null,
            ]
        );

        // DATA TABEL GURU
        Guru::updateOrCreate(
            ['nik' => '3201010101900001'],
            [
                'nama' => 'abim',
                'no_telepon' => '081212121216',
            ]
        );
    }
}
