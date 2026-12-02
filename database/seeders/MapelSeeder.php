<?php

namespace Database\Seeders;

use App\Models\MasterReferensi;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class MapelSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        $mapels = [
            ['kode_mapel' => 'MTK', 'nama_mapel' => 'Matematika', 'kode_jenjang' => null, 'deskripsi_mapel' => 'Pelajaran matematika, logika berhitung, dan geometri.', 'ikon_mapel' => 'calculator', 'created_at' => $now, 'updated_at' => $now],
            ['kode_mapel' => 'BIN', 'nama_mapel' => 'Bahasa Indonesia', 'kode_jenjang' => null, 'deskripsi_mapel' => 'Tata bahasa, literasi, dan sastra Indonesia.', 'ikon_mapel' => 'book-open', 'created_at' => $now, 'updated_at' => $now],
            ['kode_mapel' => 'BIG', 'nama_mapel' => 'Bahasa Inggris', 'kode_jenjang' => null, 'deskripsi_mapel' => 'Komunikasi, tata bahasa, dan kosakata bahasa Inggris.', 'ikon_mapel' => 'globe', 'created_at' => $now, 'updated_at' => $now],
            ['kode_mapel' => 'IPA', 'nama_mapel' => 'Ilmu Pengetahuan Alam (IPA)', 'kode_jenjang' => null, 'deskripsi_mapel' => 'Sains dasar, makhluk hidup, alam, dan lingkungan sekitar.', 'ikon_mapel' => 'flask', 'created_at' => $now, 'updated_at' => $now],
            ['kode_mapel' => 'IPS', 'nama_mapel' => 'Ilmu Pengetahuan Sosial (IPS)', 'kode_jenjang' => null, 'deskripsi_mapel' => 'Masyarakat, geografi dasar, sejarah, dan ekonomi.', 'ikon_mapel' => 'users', 'created_at' => $now, 'updated_at' => $now],
            ['kode_mapel' => 'FIS', 'nama_mapel' => 'Fisika', 'kode_jenjang' => MasterReferensi::JENJANG_SMA, 'deskripsi_mapel' => 'Hukum gerak, energi, gelombang, dan kelistrikan.', 'ikon_mapel' => 'zap', 'created_at' => $now, 'updated_at' => $now],
            ['kode_mapel' => 'KIM', 'nama_mapel' => 'Kimia', 'kode_jenjang' => MasterReferensi::JENJANG_SMA, 'deskripsi_mapel' => 'Struktur zat, reaksi kimia, dan unsur periodik.', 'ikon_mapel' => 'droplet', 'created_at' => $now, 'updated_at' => $now],
            ['kode_mapel' => 'BIO', 'nama_mapel' => 'Biologi', 'kode_jenjang' => MasterReferensi::JENJANG_SMA, 'deskripsi_mapel' => 'Keanekaragaman hayati, sel, genetika, dan ekosistem.', 'ikon_mapel' => 'heart', 'created_at' => $now, 'updated_at' => $now],
        ];

        DB::table('mapel')->insertOrIgnore($mapels);
    }
}
