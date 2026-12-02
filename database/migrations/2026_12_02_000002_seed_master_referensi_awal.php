<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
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

        DB::table('tingkat_kelas')->insertOrIgnore([
            ['kode_tingkat_kelas' => 'KLS-01', 'kode_jenjang' => 'JNJ-SD', 'nama_tingkat_kelas' => 'Kelas 1', 'urutan_tingkat' => 1, 'status_aktif' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['kode_tingkat_kelas' => 'KLS-02', 'kode_jenjang' => 'JNJ-SD', 'nama_tingkat_kelas' => 'Kelas 2', 'urutan_tingkat' => 2, 'status_aktif' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['kode_tingkat_kelas' => 'KLS-03', 'kode_jenjang' => 'JNJ-SD', 'nama_tingkat_kelas' => 'Kelas 3', 'urutan_tingkat' => 3, 'status_aktif' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['kode_tingkat_kelas' => 'KLS-04', 'kode_jenjang' => 'JNJ-SD', 'nama_tingkat_kelas' => 'Kelas 4', 'urutan_tingkat' => 4, 'status_aktif' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['kode_tingkat_kelas' => 'KLS-05', 'kode_jenjang' => 'JNJ-SD', 'nama_tingkat_kelas' => 'Kelas 5', 'urutan_tingkat' => 5, 'status_aktif' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['kode_tingkat_kelas' => 'KLS-06', 'kode_jenjang' => 'JNJ-SD', 'nama_tingkat_kelas' => 'Kelas 6', 'urutan_tingkat' => 6, 'status_aktif' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['kode_tingkat_kelas' => 'KLS-07', 'kode_jenjang' => 'JNJ-SMP', 'nama_tingkat_kelas' => 'Kelas 7', 'urutan_tingkat' => 7, 'status_aktif' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['kode_tingkat_kelas' => 'KLS-08', 'kode_jenjang' => 'JNJ-SMP', 'nama_tingkat_kelas' => 'Kelas 8', 'urutan_tingkat' => 8, 'status_aktif' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['kode_tingkat_kelas' => 'KLS-09', 'kode_jenjang' => 'JNJ-SMP', 'nama_tingkat_kelas' => 'Kelas 9', 'urutan_tingkat' => 9, 'status_aktif' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['kode_tingkat_kelas' => 'KLS-10', 'kode_jenjang' => 'JNJ-SMA', 'nama_tingkat_kelas' => 'Kelas 10', 'urutan_tingkat' => 10, 'status_aktif' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['kode_tingkat_kelas' => 'KLS-11', 'kode_jenjang' => 'JNJ-SMA', 'nama_tingkat_kelas' => 'Kelas 11', 'urutan_tingkat' => 11, 'status_aktif' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['kode_tingkat_kelas' => 'KLS-12', 'kode_jenjang' => 'JNJ-SMA', 'nama_tingkat_kelas' => 'Kelas 12', 'urutan_tingkat' => 12, 'status_aktif' => 1, 'created_at' => $now, 'updated_at' => $now],
        ]);

        DB::table('mapel')->insertOrIgnore([
            ['kode_mapel' => 'MTK', 'nama_mapel' => 'Matematika', 'kode_jenjang' => null, 'deskripsi_mapel' => 'Pelajaran matematika, logika berhitung, dan geometri.', 'ikon_mapel' => 'calculator', 'created_at' => $now, 'updated_at' => $now],
            ['kode_mapel' => 'BIN', 'nama_mapel' => 'Bahasa Indonesia', 'kode_jenjang' => null, 'deskripsi_mapel' => 'Tata bahasa, literasi, dan sastra Indonesia.', 'ikon_mapel' => 'book-open', 'created_at' => $now, 'updated_at' => $now],
            ['kode_mapel' => 'BIG', 'nama_mapel' => 'Bahasa Inggris', 'kode_jenjang' => null, 'deskripsi_mapel' => 'Komunikasi, tata bahasa, dan kosakata bahasa Inggris.', 'ikon_mapel' => 'globe', 'created_at' => $now, 'updated_at' => $now],
            ['kode_mapel' => 'IPA', 'nama_mapel' => 'Ilmu Pengetahuan Alam (IPA)', 'kode_jenjang' => null, 'deskripsi_mapel' => 'Sains dasar, makhluk hidup, alam, dan lingkungan sekitar.', 'ikon_mapel' => 'flask', 'created_at' => $now, 'updated_at' => $now],
            ['kode_mapel' => 'IPS', 'nama_mapel' => 'Ilmu Pengetahuan Sosial (IPS)', 'kode_jenjang' => null, 'deskripsi_mapel' => 'Masyarakat, geografi dasar, sejarah, dan ekonomi.', 'ikon_mapel' => 'users', 'created_at' => $now, 'updated_at' => $now],
            ['kode_mapel' => 'FIS', 'nama_mapel' => 'Fisika', 'kode_jenjang' => 'JNJ-SMA', 'deskripsi_mapel' => 'Hukum gerak, energi, gelombang, dan kelistrikan.', 'ikon_mapel' => 'zap', 'created_at' => $now, 'updated_at' => $now],
            ['kode_mapel' => 'KIM', 'nama_mapel' => 'Kimia', 'kode_jenjang' => 'JNJ-SMA', 'deskripsi_mapel' => 'Struktur zat, reaksi kimia, dan unsur periodik.', 'ikon_mapel' => 'droplet', 'created_at' => $now, 'updated_at' => $now],
            ['kode_mapel' => 'BIO', 'nama_mapel' => 'Biologi', 'kode_jenjang' => 'JNJ-SMA', 'deskripsi_mapel' => 'Keanekaragaman hayati, sel, genetika, dan ekosistem.', 'ikon_mapel' => 'heart', 'created_at' => $now, 'updated_at' => $now],
        ]);

        DB::table('penghargaan')->insertOrIgnore([
            ['kode_penghargaan' => 'PHG-01', 'nama_penghargaan' => 'Lower Beginner', 'minimal_poin_penghargaan' => 20, 'gambar_penghargaan' => null, 'deskripsi_penghargaan' => 'Tanda penghargaan tingkat awal untuk siswa yang memulai langkah pertama dalam belajar dan menyelesaikan kuis.', 'status_aktif' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['kode_penghargaan' => 'PHG-02', 'nama_penghargaan' => 'Upper Beginner', 'minimal_poin_penghargaan' => 100, 'gambar_penghargaan' => null, 'deskripsi_penghargaan' => 'Tanda penghargaan untuk siswa yang telah menguasai materi-materi dasar dan konsisten mengumpulkan poin kuis.', 'status_aktif' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['kode_penghargaan' => 'PHG-03', 'nama_penghargaan' => 'Lower Intermediate', 'minimal_poin_penghargaan' => 250, 'gambar_penghargaan' => null, 'deskripsi_penghargaan' => 'Tanda penghargaan tingkat menengah awal atas dedikasi dan pemahaman belajar yang terus berkembang.', 'status_aktif' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['kode_penghargaan' => 'PHG-04', 'nama_penghargaan' => 'Upper Intermediate', 'minimal_poin_penghargaan' => 450, 'gambar_penghargaan' => null, 'deskripsi_penghargaan' => 'Tanda penghargaan bagi siswa yang menunjukkan performa belajar yang solid dan nilai kuis yang memuaskan.', 'status_aktif' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['kode_penghargaan' => 'PHG-05', 'nama_penghargaan' => 'Lower Advance', 'minimal_poin_penghargaan' => 700, 'gambar_penghargaan' => null, 'deskripsi_penghargaan' => 'Tanda penghargaan prestisius yang mendekati tingkat kemahiran lanjutan dalam penguasaan modul dan materi.', 'status_aktif' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['kode_penghargaan' => 'PHG-06', 'nama_penghargaan' => 'Advance', 'minimal_poin_penghargaan' => 1000, 'gambar_penghargaan' => null, 'deskripsi_penghargaan' => 'Tanda penghargaan tingkat tertinggi atas dedikasi, keunggulan akademik, dan penguasaan materi yang luar biasa.', 'status_aktif' => 1, 'created_at' => $now, 'updated_at' => $now],
        ]);

        DB::table('dungeon_pengaturan')->insertOrIgnore([
            ['kunci_pengaturan' => 'nyawa_awal', 'nilai_pengaturan' => '3', 'created_at' => $now, 'updated_at' => $now],
            ['kunci_pengaturan' => 'toleransi_jaringan', 'nilai_pengaturan' => '2', 'created_at' => $now, 'updated_at' => $now],
            ['kunci_pengaturan' => 'rasio_poin_profil', 'nilai_pengaturan' => '0.05', 'created_at' => $now, 'updated_at' => $now],
            ['kunci_pengaturan' => 'min_soal_poin_profil', 'nilai_pengaturan' => '5', 'created_at' => $now, 'updated_at' => $now],
            ['kunci_pengaturan' => 'poin_minimal_ronde', 'nilai_pengaturan' => '5', 'created_at' => $now, 'updated_at' => $now],
            ['kunci_pengaturan' => 'maks_poin_profil_ronde', 'nilai_pengaturan' => '100', 'created_at' => $now, 'updated_at' => $now],
            ['kunci_pengaturan' => 'bonus_rekor_pribadi', 'nilai_pengaturan' => '10', 'created_at' => $now, 'updated_at' => $now],
            ['kunci_pengaturan' => 'bonus_dungeon_tuntas_persen', 'nilai_pengaturan' => '0.2', 'created_at' => $now, 'updated_at' => $now],
            ['kunci_pengaturan' => 'syarat_total_soal_aktif', 'nilai_pengaturan' => '30', 'created_at' => $now, 'updated_at' => $now],
            ['kunci_pengaturan' => 'syarat_soal_per_tingkat', 'nilai_pengaturan' => '8', 'created_at' => $now, 'updated_at' => $now],
            ['kunci_pengaturan' => 'ambang_soal_dinonaktifkan', 'nilai_pengaturan' => '3', 'created_at' => $now, 'updated_at' => $now],
            ['kunci_pengaturan' => 'poin_dasar_mudah', 'nilai_pengaturan' => '10', 'created_at' => $now, 'updated_at' => $now],
            ['kunci_pengaturan' => 'poin_dasar_sedang', 'nilai_pengaturan' => '20', 'created_at' => $now, 'updated_at' => $now],
            ['kunci_pengaturan' => 'poin_dasar_sulit', 'nilai_pengaturan' => '30', 'created_at' => $now, 'updated_at' => $now],
            ['kunci_pengaturan' => 'waktu_mudah', 'nilai_pengaturan' => '20', 'created_at' => $now, 'updated_at' => $now],
            ['kunci_pengaturan' => 'waktu_sedang', 'nilai_pengaturan' => '30', 'created_at' => $now, 'updated_at' => $now],
            ['kunci_pengaturan' => 'waktu_sulit', 'nilai_pengaturan' => '60', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        // Master data is removed by dropping schema in 000001.
    }
};
