<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MasterDataSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        DB::table('master_referensi')->insertOrIgnore([
            ['kode_referensi' => 'JNJ-SD', 'grup_referensi' => 'jenjang', 'nama_referensi' => 'SD', 'urutan' => 1, 'status_aktif' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['kode_referensi' => 'JNJ-SMP', 'grup_referensi' => 'jenjang', 'nama_referensi' => 'SMP', 'urutan' => 2, 'status_aktif' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['kode_referensi' => 'JNJ-SMA', 'grup_referensi' => 'jenjang', 'nama_referensi' => 'SMA', 'urutan' => 3, 'status_aktif' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['kode_referensi' => 'PERAN-ADMIN', 'grup_referensi' => 'tipe_pengguna', 'nama_referensi' => 'admin', 'urutan' => 1, 'status_aktif' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['kode_referensi' => 'PERAN-GURU', 'grup_referensi' => 'tipe_pengguna', 'nama_referensi' => 'guru', 'urutan' => 2, 'status_aktif' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['kode_referensi' => 'PERAN-SISWA', 'grup_referensi' => 'tipe_pengguna', 'nama_referensi' => 'siswa', 'urutan' => 3, 'status_aktif' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['kode_referensi' => 'PERAN-ORTU', 'grup_referensi' => 'tipe_pengguna', 'nama_referensi' => 'orangtua', 'urutan' => 4, 'status_aktif' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['kode_referensi' => 'MDL-VIDEO', 'grup_referensi' => 'tipe_modul', 'nama_referensi' => 'Video', 'urutan' => 1, 'status_aktif' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['kode_referensi' => 'MDL-PDF', 'grup_referensi' => 'tipe_modul', 'nama_referensi' => 'PDF', 'urutan' => 2, 'status_aktif' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['kode_referensi' => 'KUIS-HARIAN', 'grup_referensi' => 'tipe_kuis', 'nama_referensi' => 'Harian', 'urutan' => 1, 'status_aktif' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['kode_referensi' => 'KUIS-ULANGAN', 'grup_referensi' => 'tipe_kuis', 'nama_referensi' => 'Ulangan', 'urutan' => 2, 'status_aktif' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['kode_referensi' => 'KUIS-DUNGEON', 'grup_referensi' => 'tipe_kuis', 'nama_referensi' => 'Dungeon', 'urutan' => 3, 'status_aktif' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['kode_referensi' => 'TKT-MUDAH', 'grup_referensi' => 'tingkat_kuis', 'nama_referensi' => 'Mudah', 'urutan' => 1, 'status_aktif' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['kode_referensi' => 'TKT-SEDANG', 'grup_referensi' => 'tingkat_kuis', 'nama_referensi' => 'Sedang', 'urutan' => 2, 'status_aktif' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['kode_referensi' => 'TKT-SULIT', 'grup_referensi' => 'tingkat_kuis', 'nama_referensi' => 'Sulit', 'urutan' => 3, 'status_aktif' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['kode_referensi' => 'SOAL-PG', 'grup_referensi' => 'jenis_soal', 'nama_referensi' => 'Pilihan Ganda', 'urutan' => 1, 'status_aktif' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['kode_referensi' => 'SOAL-ESAI', 'grup_referensi' => 'jenis_soal', 'nama_referensi' => 'Essay', 'urutan' => 2, 'status_aktif' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['kode_referensi' => 'SOAL-BS', 'grup_referensi' => 'jenis_soal', 'nama_referensi' => 'Benar/Salah', 'urutan' => 3, 'status_aktif' => 1, 'created_at' => $now, 'updated_at' => $now],
        ]);

        if (Schema::hasTable('mapel')) {
            $this->call(MapelSeeder::class);
        }
    }
}
