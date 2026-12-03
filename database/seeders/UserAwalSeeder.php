<?php

namespace Database\Seeders;

use App\Models\MasterReferensi;
use App\Models\TingkatKelas;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserAwalSeeder extends Seeder
{
    public function run(): void
    {
        $jenjangSd = MasterReferensi::jenjang()->where('nama_referensi', 'SD')->firstOrFail();
        $jenjangSmp = MasterReferensi::jenjang()->where('nama_referensi', 'SMP')->firstOrFail();
        $jenjangSma = MasterReferensi::jenjang()->where('nama_referensi', 'SMA')->firstOrFail();

        $kelasSd1 = TingkatKelas::where('kode_jenjang', $jenjangSd->kode_referensi)->where('urutan_tingkat', 1)->firstOrFail();
        $kelasSd2 = TingkatKelas::where('kode_jenjang', $jenjangSd->kode_referensi)->where('urutan_tingkat', 2)->firstOrFail();
        $kelasSmp7 = TingkatKelas::where('kode_jenjang', $jenjangSmp->kode_referensi)->where('urutan_tingkat', 7)->firstOrFail();
        $kelasSma10 = TingkatKelas::where('kode_jenjang', $jenjangSma->kode_referensi)->where('urutan_tingkat', 10)->firstOrFail();

        // ADMIN 1
        User::updateOrCreate(
            ['email' => 'a@gmail.com'],
            [
                'nama_pengguna' => 'amru',
                'nama_akun' => 'amru',
                'nisn' => null,
                'kode_identitas_lain' => 'ADM-0001',
                'password' => Hash::make('password123'),
                'kode_tipe_pengguna' => MasterReferensi::PERAN_ADMIN,
                'nomor_hp' => '08123456789',
                'kode_jenjang' => null,
                'status_akun' => 'Aktif',
                'foto_profil' => null,
            ]
        );

        // ADMIN 2 (Pak Rofi)
        User::updateOrCreate(
            ['email' => 'pakrofi@gmail.com'],
            [
                'nama_pengguna' => 'pakrofi',
                'nama_akun' => 'pakrofi',
                'nisn' => null,
                'kode_identitas_lain' => 'ADM-0002',
                'password' => Hash::make('admin123'),
                'kode_tipe_pengguna' => MasterReferensi::PERAN_ADMIN,
                'nomor_hp' => null,
                'kode_jenjang' => null,
                'status_akun' => 'Aktif',
                'foto_profil' => null,
            ]
        );

        //my akun gwa
        User::updateOrCreate(
            ['email' => 'e41252166@student.polije.ac.id'],
            [
                'nama_pengguna' => 'Atmint',
                'nama_akun' => 'Atmint',
                'nisn' => null,
                'kode_identitas_lain' => 'ADM-4444',
                'password' => Hash::make('password123'),
                'kode_tipe_pengguna' => MasterReferensi::PERAN_ADMIN,
                'nomor_hp' => '085157117232',
                'kode_jenjang' => null,
                'status_akun' => 'Aktif',
                'foto_profil' => null,
            ]
        );

        // SISWA 1
        User::updateOrCreate(
            ['nisn' => '1234567891'],
            [
                'nama_pengguna' => 'dd',
                'email' => 'dd@gmail.com',
                'password' => Hash::make('password123'),
                'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
                'kode_jenjang' => $jenjangSd->kode_referensi,
                'kode_tingkat_kelas' => $kelasSd1->kode_tingkat_kelas,
                'nomor_hp' => '081212121212',
                'status_akun' => 'Aktif',
                'foto_profil' => null,
            ]
        );

        // SISWA 2
        User::updateOrCreate(
            ['nisn' => '1234567892'],
            [
                'nama_pengguna' => 'rolan',
                'email' => 'rolan@gmail.com',
                'password' => Hash::make('password123'),
                'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
                'kode_jenjang' => $jenjangSd->kode_referensi,
                'kode_tingkat_kelas' => $kelasSd2->kode_tingkat_kelas,
                'nomor_hp' => '081212121213',
                'status_akun' => 'Aktif',
                'foto_profil' => null,
            ]
        );

        // SISWA 3
        User::updateOrCreate(
            ['nisn' => '1234567893'],
            [
                'nama_pengguna' => 'alip',
                'email' => 'alip@gmail.com',
                'password' => Hash::make('password123'),
                'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
                'kode_jenjang' => $jenjangSmp->kode_referensi,
                'kode_tingkat_kelas' => $kelasSmp7->kode_tingkat_kelas,
                'nomor_hp' => '081212121214',
                'status_akun' => 'Aktif',
                'foto_profil' => null,
            ]
        );

        // SISWA 4
        User::updateOrCreate(
            ['nisn' => '1234567894'],
            [
                'nama_pengguna' => 'alim',
                'email' => 'alim@gmail.com',
                'password' => Hash::make('password123'),
                'kode_tipe_pengguna' => MasterReferensi::PERAN_SISWA,
                'kode_jenjang' => $jenjangSma->kode_referensi,
                'kode_tingkat_kelas' => $kelasSma10->kode_tingkat_kelas,
                'nomor_hp' => '081212121215',
                'status_akun' => 'Nonaktif',
                'foto_profil' => null,
            ]
        );

        // GURU (Digabung ke tabel pengguna)
        User::updateOrCreate(
            ['nik' => '3201010101900001'],
            [
                'nama_pengguna' => 'abim',
                'email' => 'abim@gmail.com',
                'password' => Hash::make('password123'),
                'kode_tipe_pengguna' => MasterReferensi::PERAN_GURU,
                'kode_jenjang' => MasterReferensi::JENJANG_SD,
                'nomor_hp' => '081212121216',
                'status_akun' => 'Aktif',
                'foto_profil' => null,
            ]
        );

        User::updateOrCreate(
            ['email' => 'bynito19@gmail.com'],
            [
                'nama_pengguna' => 'alpa',
                'nama_akun' => 'alpa',
                'nisn' => null,
                'kode_identitas_lain' => 'ADM-0003',
                'password' => Hash::make('password123'),
                'kode_tipe_pengguna' => MasterReferensi::PERAN_ADMIN,
                'nomor_hp' => '08123456789',
                'kode_jenjang' => null,
                'status_akun' => 'Aktif',
                'foto_profil' => null,
            ]
        );

        User::updateOrCreate(
            ['nik' => '3201010101900001'],
            [
                'nama_pengguna' => 'abim',
                'email' => 'ohmynitooo@gmail.com',
                'password' => Hash::make('password123'),
                'kode_tipe_pengguna' => MasterReferensi::PERAN_GURU,
                'kode_jenjang' => MasterReferensi::JENJANG_SD,
                'nomor_hp' => '081212121216',
                'status_akun' => 'Aktif',
                'foto_profil' => null,
            ]
        );
    }
}
