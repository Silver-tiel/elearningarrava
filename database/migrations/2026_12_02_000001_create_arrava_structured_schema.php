<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. MASTER REFERENSI
        Schema::create('master_referensi', function (Blueprint $table) {
            $table->string('kode_referensi', 20)->primary();
            $table->enum('grup_referensi', ['jenjang', 'tipe_pengguna', 'tipe_modul', 'tipe_kuis', 'tingkat_kuis', 'jenis_soal']);
            $table->string('nama_referensi', 50);
            $table->unsignedTinyInteger('urutan')->default(1);
            $table->boolean('status_aktif')->default(true);
            $table->timestamps();

            $table->unique(['grup_referensi', 'nama_referensi'], 'uk_master_referensi_grup_nama');
            $table->index(['grup_referensi', 'urutan'], 'idx_master_referensi_grup_urutan');
        });

        // 2. TINGKAT KELAS
        Schema::create('tingkat_kelas', function (Blueprint $table) {
            $table->string('kode_tingkat_kelas', 10)->primary();
            $table->string('kode_jenjang', 20);
            $table->string('nama_tingkat_kelas', 50);
            $table->unsignedTinyInteger('urutan_tingkat')->default(1);
            $table->boolean('status_aktif')->default(true);
            $table->timestamps();

            $table->index('kode_jenjang', 'idx_tingkat_kelas_kode_jenjang');
            $table->foreign('kode_jenjang', 'fk_tingkat_kelas_kode_jenjang')
                ->references('kode_referensi')->on('master_referensi')->onDelete('cascade');
        });

        // 3. MAPEL
        Schema::create('mapel', function (Blueprint $table) {
            $table->string('kode_mapel', 10)->primary();
            $table->string('nama_mapel', 50);
            $table->string('kode_jenjang', 20)->nullable();
            $table->text('deskripsi_mapel')->nullable();
            $table->string('ikon_mapel', 50)->nullable();
            $table->timestamps();

            $table->index('kode_jenjang', 'idx_mapel_kode_jenjang');
            $table->foreign('kode_jenjang', 'fk_mapel_kode_jenjang')
                ->references('kode_referensi')->on('master_referensi')->onDelete('set null');
        });

        // 4. PENGGUNA
        Schema::create('pengguna', function (Blueprint $table) {
            $table->string('id_pengguna', 20)->primary();
            $table->string('nama_pengguna', 50);
            $table->string('email', 150)->unique('uk_pengguna_email');
            $table->string('nama_akun', 50)->nullable()->unique('uk_pengguna_nama_akun');
            $table->string('password', 255);
            $table->char('nisn', 10)->nullable()->unique('uk_pengguna_nisn');
            $table->char('nik', 16)->nullable()->unique('uk_pengguna_nik');
            $table->string('kode_identitas_lain', 20)->nullable()->unique('uk_pengguna_kode_identitas_lain');
            $table->string('nomor_hp', 20)->nullable();
            $table->string('kode_tipe_pengguna', 20)->default('PERAN-SISWA');
            $table->string('kode_jenjang', 20)->nullable();
            $table->string('kode_tingkat_kelas', 10)->nullable();
            $table->string('asal_sekolah', 100)->nullable();
            $table->string('foto_profil', 150)->nullable();
            $table->enum('tema_tampilan', ['samudra', 'galaksi', 'hutan', 'senja'])->default('samudra');
            $table->enum('status_akun', ['Aktif', 'Nonaktif'])->default('Aktif');
            $table->char('token_qr', 36)->nullable()->unique('uk_pengguna_token_qr');
            $table->timestamp('waktu_buat_qr')->nullable();
            $table->rememberToken();
            $table->timestamps();

            $table->index('kode_tipe_pengguna', 'idx_pengguna_kode_tipe_pengguna');
            $table->index('kode_jenjang', 'idx_pengguna_kode_jenjang');
            $table->index('kode_tingkat_kelas', 'idx_pengguna_kode_tingkat_kelas');
            $table->foreign('kode_tipe_pengguna', 'fk_pengguna_kode_tipe_pengguna')
                ->references('kode_referensi')->on('master_referensi');
            $table->foreign('kode_jenjang', 'fk_pengguna_kode_jenjang')
                ->references('kode_referensi')->on('master_referensi')->onDelete('set null');
            $table->foreign('kode_tingkat_kelas', 'fk_pengguna_kode_tingkat_kelas')
                ->references('kode_tingkat_kelas')->on('tingkat_kelas')->onDelete('set null');
        });

        // 5. ORANGTUA - SISWA
        Schema::create('orangtua_siswa', function (Blueprint $table) {
            $table->string('id_orangtua', 20);
            $table->string('id_siswa', 20);
            $table->timestamps();

            $table->primary(['id_orangtua', 'id_siswa']);
            $table->index('id_siswa', 'idx_orangtua_siswa_id_siswa');
            $table->foreign('id_orangtua', 'fk_orangtua_siswa_id_orangtua')
                ->references('id_pengguna')->on('pengguna')->onDelete('cascade');
            $table->foreign('id_siswa', 'fk_orangtua_siswa_id_siswa')
                ->references('id_pengguna')->on('pengguna')->onDelete('cascade');
        });

        // 6. PENGHARGAAN & PENCAPAIAN PENGGUNA
        Schema::create('penghargaan', function (Blueprint $table) {
            $table->string('kode_penghargaan', 20)->primary();
            $table->string('nama_penghargaan', 50);
            $table->unsignedInteger('minimal_poin_penghargaan')->default(0);
            $table->string('gambar_penghargaan', 150)->nullable();
            $table->text('deskripsi_penghargaan')->nullable();
            $table->boolean('status_aktif')->default(true);
            $table->timestamps();
        });

        Schema::create('pencapaian_pengguna', function (Blueprint $table) {
            $table->string('id_pengguna', 20);
            $table->string('kode_penghargaan', 20);
            $table->dateTime('waktu_pencapaian');
            $table->timestamps();

            $table->primary(['id_pengguna', 'kode_penghargaan']);
            $table->index('kode_penghargaan', 'idx_pencapaian_pengguna_kode_penghargaan');
            $table->foreign('id_pengguna', 'fk_pencapaian_pengguna_id_pengguna')
                ->references('id_pengguna')->on('pengguna')->onDelete('cascade');
            $table->foreign('kode_penghargaan', 'fk_pencapaian_pengguna_kode_penghargaan')
                ->references('kode_penghargaan')->on('penghargaan')->onDelete('cascade');
        });

        // 7. KELAS, KELAS_GURU, KELAS_SISWA
        Schema::create('kelas', function (Blueprint $table) {
            $table->string('kode_kelas', 20)->primary();
            $table->string('nama_kelas', 50);
            $table->string('kode_jenjang', 20)->nullable();
            $table->string('kode_tingkat_kelas', 10)->nullable();
            $table->string('tahun_ajaran', 10)->nullable();
            $table->string('hari_jadwal', 10)->nullable();
            $table->date('berlaku_dari')->nullable();
            $table->date('berlaku_sampai')->nullable();
            $table->time('jam_batas')->nullable();
            $table->time('jam_tutup_presensi')->nullable();
            $table->boolean('status_aktif')->default(true);
            $table->text('deskripsi_kelas')->nullable();
            $table->timestamps();

            $table->index('kode_jenjang', 'idx_kelas_kode_jenjang');
            $table->index('kode_tingkat_kelas', 'idx_kelas_kode_tingkat_kelas');
            $table->foreign('kode_jenjang', 'fk_kelas_kode_jenjang')
                ->references('kode_referensi')->on('master_referensi')->onDelete('set null');
            $table->foreign('kode_tingkat_kelas', 'fk_kelas_kode_tingkat_kelas')
                ->references('kode_tingkat_kelas')->on('tingkat_kelas')->onDelete('set null');
        });

        Schema::create('kelas_guru', function (Blueprint $table) {
            $table->string('kode_kelas', 20);
            $table->string('id_guru', 20);
            $table->timestamps();

            $table->primary(['kode_kelas', 'id_guru']);
            $table->index('id_guru', 'idx_kelas_guru_id_guru');
            $table->foreign('kode_kelas', 'fk_kelas_guru_kode_kelas')
                ->references('kode_kelas')->on('kelas')->onDelete('cascade');
            $table->foreign('id_guru', 'fk_kelas_guru_id_guru')
                ->references('id_pengguna')->on('pengguna')->onDelete('cascade');
        });

        Schema::create('kelas_siswa', function (Blueprint $table) {
            $table->string('kode_kelas', 20);
            $table->string('id_siswa', 20);
            $table->timestamps();

            $table->primary(['kode_kelas', 'id_siswa']);
            $table->index('id_siswa', 'idx_kelas_siswa_id_siswa');
            $table->foreign('kode_kelas', 'fk_kelas_siswa_kode_kelas')
                ->references('kode_kelas')->on('kelas')->onDelete('cascade');
            $table->foreign('id_siswa', 'fk_kelas_siswa_id_siswa')
                ->references('id_pengguna')->on('pengguna')->onDelete('cascade');
        });

        // 8. KUIS, MODUL, CATATAN MODUL, PROGRES MODUL SISWA
        Schema::create('kuis', function (Blueprint $table) {
            $table->string('kode_kuis', 25)->primary();
            $table->string('judul_kuis', 150);
            $table->text('deskripsi_kuis')->nullable();
            $table->string('kode_tipe_kuis', 20);
            $table->string('kode_tingkat_kuis', 20);
            $table->string('kode_jenjang', 20);
            $table->string('kode_tingkat_kelas', 10)->nullable();
            $table->string('kode_mapel', 10)->nullable();
            $table->dateTime('waktu_mulai')->nullable();
            $table->dateTime('waktu_kadaluarsa')->nullable();
            $table->enum('status_kuis', ['Tersedia', 'Draf', 'Arsip'])->default('Tersedia');
            $table->string('foto_kuis', 150)->nullable();
            $table->enum('mode_pengerjaan', ['wayground', 'biasa'])->default('wayground');
            $table->enum('opsi_pratinjau', ['lengkap', 'ringkas', 'sembunyikan'])->default('lengkap');
            $table->boolean('acak_soal')->default(false);
            $table->unsignedSmallInteger('batas_percobaan')->nullable();
            $table->boolean('tampilkan_hasil_ujian')->default(true);
            $table->unsignedSmallInteger('durasi_total_menit')->nullable();
            $table->string('token_kuis', 16)->nullable();
            $table->string('id_pembuat', 20)->nullable();
            $table->timestamps();

            $table->index('kode_tipe_kuis', 'idx_kuis_kode_tipe_kuis');
            $table->index('kode_tingkat_kuis', 'idx_kuis_kode_tingkat_kuis');
            $table->index('kode_jenjang', 'idx_kuis_kode_jenjang');
            $table->index('kode_tingkat_kelas', 'idx_kuis_kode_tingkat_kelas');
            $table->index('kode_mapel', 'idx_kuis_kode_mapel');
            $table->index('id_pembuat', 'idx_kuis_id_pembuat');
            $table->foreign('kode_tipe_kuis', 'fk_kuis_kode_tipe_kuis')
                ->references('kode_referensi')->on('master_referensi');
            $table->foreign('kode_tingkat_kuis', 'fk_kuis_kode_tingkat_kuis')
                ->references('kode_referensi')->on('master_referensi');
            $table->foreign('kode_jenjang', 'fk_kuis_kode_jenjang')
                ->references('kode_referensi')->on('master_referensi');
            $table->foreign('kode_tingkat_kelas', 'fk_kuis_kode_tingkat_kelas')
                ->references('kode_tingkat_kelas')->on('tingkat_kelas')->onDelete('set null');
            $table->foreign('kode_mapel', 'fk_kuis_kode_mapel')
                ->references('kode_mapel')->on('mapel')->onDelete('set null');
            $table->foreign('id_pembuat', 'fk_kuis_id_pembuat')
                ->references('id_pengguna')->on('pengguna')->onDelete('set null');
        });

        Schema::create('modul', function (Blueprint $table) {
            $table->string('kode_modul', 20)->primary();
            $table->string('judul_modul', 150);
            $table->string('berkas_materi', 255)->nullable();
            $table->enum('tipe_berkas', ['tautan', 'pdf', 'video'])->nullable();
            $table->string('kode_tipe_modul', 20);
            $table->string('kode_jenjang', 20);
            $table->string('kode_tingkat_kelas', 10)->nullable();
            $table->string('kode_mapel', 10)->nullable();
            $table->string('kode_kuis', 25)->nullable();
            $table->enum('status_modul', ['Tersedia', 'Draf', 'Arsip'])->default('Tersedia');
            $table->unsignedTinyInteger('kkm_kuis')->default(70);
            $table->unsignedSmallInteger('poin_modul')->default(50);
            $table->string('foto_modul', 150)->nullable();
            $table->string('id_pembuat', 20)->nullable();
            $table->timestamps();

            $table->index('kode_tipe_modul', 'idx_modul_kode_tipe_modul');
            $table->index('kode_jenjang', 'idx_modul_kode_jenjang');
            $table->index('kode_tingkat_kelas', 'idx_modul_kode_tingkat_kelas');
            $table->index('kode_mapel', 'idx_modul_kode_mapel');
            $table->index('kode_kuis', 'idx_modul_kode_kuis');
            $table->index('id_pembuat', 'idx_modul_id_pembuat');
            $table->foreign('kode_tipe_modul', 'fk_modul_kode_tipe_modul')
                ->references('kode_referensi')->on('master_referensi');
            $table->foreign('kode_jenjang', 'fk_modul_kode_jenjang')
                ->references('kode_referensi')->on('master_referensi');
            $table->foreign('kode_tingkat_kelas', 'fk_modul_kode_tingkat_kelas')
                ->references('kode_tingkat_kelas')->on('tingkat_kelas')->onDelete('set null');
            $table->foreign('kode_mapel', 'fk_modul_kode_mapel')
                ->references('kode_mapel')->on('mapel')->onDelete('set null');
            $table->foreign('kode_kuis', 'fk_modul_kode_kuis')
                ->references('kode_kuis')->on('kuis')->onDelete('set null');
            $table->foreign('id_pembuat', 'fk_modul_id_pembuat')
                ->references('id_pengguna')->on('pengguna')->onDelete('set null');
        });

        Schema::create('catatan_modul', function (Blueprint $table) {
            $table->string('kode_catatan', 20)->primary();
            $table->string('kode_modul', 20);
            $table->string('judul_catatan', 150);
            $table->text('isi_catatan');
            $table->unsignedSmallInteger('urutan_catatan')->default(1);
            $table->timestamps();

            $table->index('kode_modul', 'idx_catatan_modul_kode_modul');
            $table->foreign('kode_modul', 'fk_catatan_modul_kode_modul')
                ->references('kode_modul')->on('modul')->onDelete('cascade');
        });

        Schema::create('progres_modul_siswa', function (Blueprint $table) {
            $table->string('id_siswa', 20);
            $table->string('kode_modul', 20);
            $table->boolean('materi_selesai')->default(false);
            $table->boolean('kuis_selesai')->default(false);
            $table->boolean('kuis_lulus')->default(false);
            $table->unsignedTinyInteger('nilai_kuis')->default(0);
            $table->boolean('status_tuntas')->default(false);
            $table->unsignedSmallInteger('poin_didapat')->default(0);
            $table->dateTime('waktu_materi_selesai')->nullable();
            $table->dateTime('waktu_kuis_selesai')->nullable();
            $table->dateTime('waktu_tuntas')->nullable();
            $table->timestamps();

            $table->primary(['id_siswa', 'kode_modul']);
            $table->index('kode_modul', 'idx_progres_modul_kode_modul');
            $table->foreign('id_siswa', 'fk_progres_modul_id_siswa')
                ->references('id_pengguna')->on('pengguna')->onDelete('cascade');
            $table->foreign('kode_modul', 'fk_progres_modul_kode_modul')
                ->references('kode_modul')->on('modul')->onDelete('cascade');
        });

        // 9. BANK SOAL & PILIHAN SOAL & HASIL KUIS
        Schema::create('soal', function (Blueprint $table) {
            $table->string('kode_soal', 30)->primary();
            $table->string('kode_kuis', 25)->nullable();
            $table->string('kode_modul', 20)->nullable();
            $table->string('kode_mapel', 10)->nullable();
            $table->string('kode_jenjang', 20);
            $table->string('kode_jenis_soal', 20)->nullable();
            $table->enum('tingkat_soal', ['mudah', 'sedang', 'sulit'])->nullable();
            $table->enum('kategori_bank', ['umum', 'ujian', 'modul', 'dungeon'])->default('umum');
            $table->unsignedSmallInteger('urutan_soal')->default(1);
            $table->string('id_penulis', 20)->nullable();
            $table->string('kode_soal_induk', 30)->nullable();
            $table->boolean('status_aktif')->default(true);
            $table->text('alasan_nonaktif')->nullable();
            $table->text('teks_pertanyaan')->nullable();
            $table->text('jawaban_benar');
            $table->string('foto_soal', 150)->nullable();
            $table->unsignedSmallInteger('poin_soal')->default(10);
            $table->unsignedSmallInteger('durasi_detik')->default(20);
            $table->timestamps();

            $table->index('kode_kuis', 'idx_soal_kode_kuis');
            $table->index('kode_modul', 'idx_soal_kode_modul');
            $table->index('kode_mapel', 'idx_soal_kode_mapel');
            $table->index('kode_jenjang', 'idx_soal_kode_jenjang');
            $table->index('kode_jenis_soal', 'idx_soal_kode_jenis_soal');
            $table->index('id_penulis', 'idx_soal_id_penulis');
            $table->index('kode_soal_induk', 'idx_soal_kode_soal_induk');
            $table->foreign('kode_kuis', 'fk_soal_kode_kuis')
                ->references('kode_kuis')->on('kuis')->onDelete('cascade');
            $table->foreign('kode_modul', 'fk_soal_kode_modul')
                ->references('kode_modul')->on('modul')->onDelete('cascade');
            $table->foreign('kode_mapel', 'fk_soal_kode_mapel')
                ->references('kode_mapel')->on('mapel')->onDelete('set null');
            $table->foreign('kode_jenjang', 'fk_soal_kode_jenjang')
                ->references('kode_referensi')->on('master_referensi');
            $table->foreign('kode_jenis_soal', 'fk_soal_kode_jenis_soal')
                ->references('kode_referensi')->on('master_referensi')->onDelete('set null');
            $table->foreign('id_penulis', 'fk_soal_id_penulis')
                ->references('id_pengguna')->on('pengguna')->onDelete('set null');
            $table->foreign('kode_soal_induk', 'fk_soal_kode_soal_induk')
                ->references('kode_soal')->on('soal')->onDelete('set null');
        });

        Schema::create('pilihan_soal', function (Blueprint $table) {
            $table->increments('id_pilihan');
            $table->string('kode_soal', 30);
            $table->char('label_pilihan', 1);
            $table->text('teks_pilihan');
            $table->boolean('status_benar')->default(false);
            $table->boolean('tetap_di_bawah')->default(false);
            $table->timestamps();

            $table->index('kode_soal', 'idx_pilihan_soal_kode_soal');
            $table->foreign('kode_soal', 'fk_pilihan_soal_kode_soal')
                ->references('kode_soal')->on('soal')->onDelete('cascade');
        });

        Schema::create('hasil_kuis', function (Blueprint $table) {
            $table->bigIncrements('id_hasil');
            $table->string('id_pengguna', 20);
            $table->string('kode_kuis', 25);
            $table->unsignedSmallInteger('total_poin')->default(0);
            $table->unsignedSmallInteger('poin_didapat')->default(0);
            $table->unsignedSmallInteger('poin_profil_diberikan')->default(0);
            $table->boolean('status_lulus')->default(false);
            $table->dateTime('waktu_pengerjaan');
            $table->timestamps();

            $table->index('id_pengguna', 'idx_hasil_kuis_id_pengguna');
            $table->index('kode_kuis', 'idx_hasil_kuis_kode_kuis');
            $table->foreign('id_pengguna', 'fk_hasil_kuis_id_pengguna')
                ->references('id_pengguna')->on('pengguna')->onDelete('cascade');
            $table->foreign('kode_kuis', 'fk_hasil_kuis_kode_kuis')
                ->references('kode_kuis')->on('kuis')->onDelete('cascade');
        });

        // 10. PRESENSI TERPADU
        Schema::create('sesi_presensi', function (Blueprint $table) {
            $table->string('kode_sesi', 25)->primary();
            $table->string('kode_kelas', 20)->nullable();
            $table->string('kode_jenjang', 20)->nullable();
            $table->string('kode_tingkat_kelas', 10)->nullable();
            $table->string('kode_mapel', 10)->nullable();
            $table->string('id_guru', 20);
            $table->string('judul_sesi', 100);
            $table->unsignedSmallInteger('pertemuan_ke')->nullable();
            $table->date('tanggal_sesi');
            $table->time('waktu_mulai')->nullable();
            $table->time('waktu_selesai')->nullable();
            $table->dateTime('batas_tepat_waktu')->nullable();
            $table->dateTime('batas_kadaluarsa')->nullable();
            $table->unsignedSmallInteger('toleransi_telat_menit')->nullable();
            $table->string('token_sesi', 64)->nullable()->unique('uk_sesi_presensi_token_sesi');
            $table->enum('status_sesi', ['buka', 'tutup', 'kadaluarsa'])->default('buka');
            $table->string('kunci_otomatis', 40)->nullable()->unique('uk_sesi_presensi_kunci_otomatis');
            $table->timestamps();

            $table->index(['tanggal_sesi', 'id_guru'], 'idx_sesi_presensi_tanggal_guru');
            $table->index('kode_kelas', 'idx_sesi_presensi_kode_kelas');
            $table->index('kode_jenjang', 'idx_sesi_presensi_kode_jenjang');
            $table->index('kode_tingkat_kelas', 'idx_sesi_presensi_kode_tingkat_kelas');
            $table->index('kode_mapel', 'idx_sesi_presensi_kode_mapel');
            $table->index('id_guru', 'idx_sesi_presensi_id_guru');
            $table->foreign('kode_kelas', 'fk_sesi_presensi_kode_kelas')
                ->references('kode_kelas')->on('kelas')->onDelete('cascade');
            $table->foreign('kode_jenjang', 'fk_sesi_presensi_kode_jenjang')
                ->references('kode_referensi')->on('master_referensi')->onDelete('set null');
            $table->foreign('kode_tingkat_kelas', 'fk_sesi_presensi_kode_tingkat_kelas')
                ->references('kode_tingkat_kelas')->on('tingkat_kelas')->onDelete('set null');
            $table->foreign('kode_mapel', 'fk_sesi_presensi_kode_mapel')
                ->references('kode_mapel')->on('mapel')->onDelete('set null');
            $table->foreign('id_guru', 'fk_sesi_presensi_id_guru')
                ->references('id_pengguna')->on('pengguna')->onDelete('cascade');
        });

        Schema::create('presensi', function (Blueprint $table) {
            $table->bigIncrements('id_presensi');
            $table->string('kode_sesi', 25);
            $table->string('id_siswa', 20);
            $table->string('id_guru_pemindai', 20)->nullable();
            $table->enum('status_kehadiran', ['belum_absen', 'hadir', 'terlambat', 'izin', 'sakit', 'alpha'])->default('belum_absen');
            $table->dateTime('waktu_scan')->nullable();
            $table->text('keterangan_presensi')->nullable();
            $table->decimal('nilai_presensi', 5, 2)->nullable();
            $table->boolean('status_bintang')->default(false);
            $table->string('alamat_ip', 45)->nullable();
            $table->string('info_perangkat', 255)->nullable();
            $table->timestamps();

            $table->unique(['kode_sesi', 'id_siswa'], 'uk_presensi_sesi_siswa');
            $table->index(['id_siswa', 'status_kehadiran'], 'idx_presensi_siswa_status');
            $table->index('id_guru_pemindai', 'idx_presensi_id_guru_pemindai');
            $table->foreign('kode_sesi', 'fk_presensi_kode_sesi')
                ->references('kode_sesi')->on('sesi_presensi')->onDelete('cascade');
            $table->foreign('id_siswa', 'fk_presensi_id_siswa')
                ->references('id_pengguna')->on('pengguna')->onDelete('cascade');
            $table->foreign('id_guru_pemindai', 'fk_presensi_id_guru_pemindai')
                ->references('id_pengguna')->on('pengguna')->onDelete('set null');
        });

        Schema::create('log_pemindaian', function (Blueprint $table) {
            $table->bigIncrements('id_log_pemindaian');
            $table->string('kode_sesi', 25)->nullable();
            $table->string('id_guru', 20);
            $table->string('id_siswa', 20)->nullable();
            $table->char('hash_token', 64)->nullable();
            $table->string('hasil_pemindaian', 20);
            $table->string('alamat_ip', 45)->nullable();
            $table->string('info_perangkat', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['kode_sesi', 'created_at'], 'idx_log_pemindaian_sesi_created');
            $table->index('id_guru', 'idx_log_pemindaian_id_guru');
            $table->index('id_siswa', 'idx_log_pemindaian_id_siswa');
            $table->foreign('kode_sesi', 'fk_log_pemindaian_kode_sesi')
                ->references('kode_sesi')->on('sesi_presensi')->onDelete('set null');
            $table->foreign('id_guru', 'fk_log_pemindaian_id_guru')
                ->references('id_pengguna')->on('pengguna')->onDelete('cascade');
            $table->foreign('id_siswa', 'fk_log_pemindaian_id_siswa')
                ->references('id_pengguna')->on('pengguna')->onDelete('set null');
        });

        // 11. DUNGEON
        Schema::create('dungeon_pengaturan', function (Blueprint $table) {
            $table->string('kunci_pengaturan', 50)->primary();
            $table->string('nilai_pengaturan', 100);
            $table->timestamps();
        });

        Schema::create('dungeon_sesi', function (Blueprint $table) {
            $table->bigIncrements('id_sesi_dungeon');
            $table->string('id_pengguna', 20);
            $table->string('kode_jenjang', 20);
            $table->string('kode_mapel', 10);
            $table->unsignedSmallInteger('ronde_ke')->default(1);
            $table->timestamp('waktu_mulai')->useCurrent();
            $table->timestamp('waktu_selesai')->nullable();
            $table->enum('alasan_selesai', ['nyawa_habis', 'keluar', 'waktu_habis', 'tuntas'])->nullable();
            $table->unsignedSmallInteger('jumlah_benar')->default(0);
            $table->unsignedSmallInteger('jumlah_salah')->default(0);
            $table->unsignedTinyInteger('sisa_nyawa')->default(3);
            $table->unsignedSmallInteger('lantai_tertinggi')->default(1);
            $table->unsignedInteger('skor_dungeon')->default(0);
            $table->decimal('pengali_akhir', 4, 2)->default(1.00);
            $table->unsignedInteger('poin_profil_didapat')->default(0);
            $table->boolean('poin_sudah_diberikan')->default(false);
            $table->unsignedInteger('kunci_aktif')->nullable()->unique('uk_dungeon_sesi_kunci_aktif');
            $table->boolean('status_uji_coba')->default(false);
            $table->timestamps();

            $table->index(['id_pengguna', 'kode_mapel'], 'idx_dungeon_sesi_pengguna_mapel');
            $table->index(['kode_mapel', 'kode_jenjang', 'skor_dungeon'], 'idx_dungeon_sesi_mapel_jenjang_skor');
            $table->index('kode_jenjang', 'idx_dungeon_sesi_kode_jenjang');
            $table->foreign('id_pengguna', 'fk_dungeon_sesi_id_pengguna')
                ->references('id_pengguna')->on('pengguna')->onDelete('cascade');
            $table->foreign('kode_jenjang', 'fk_dungeon_sesi_kode_jenjang')
                ->references('kode_referensi')->on('master_referensi');
            $table->foreign('kode_mapel', 'fk_dungeon_sesi_kode_mapel')
                ->references('kode_mapel')->on('mapel');
        });

        Schema::create('dungeon_sesi_soal', function (Blueprint $table) {
            $table->unsignedBigInteger('id_sesi_dungeon');
            $table->string('kode_soal', 30);
            $table->unsignedSmallInteger('urutan_soal')->default(1);
            $table->string('urutan_pilihan', 255)->nullable();
            $table->timestamp('waktu_tampil')->useCurrent();
            $table->timestamp('batas_waktu')->useCurrent();
            $table->text('jawaban_pengguna')->nullable();
            $table->boolean('status_benar')->nullable();
            $table->unsignedSmallInteger('poin_didapat')->default(0);
            $table->timestamps();

            $table->primary(['id_sesi_dungeon', 'kode_soal']);
            $table->index('kode_soal', 'idx_dungeon_sesi_soal_kode_soal');
            $table->foreign('id_sesi_dungeon', 'fk_dungeon_sesi_soal_id_sesi')
                ->references('id_sesi_dungeon')->on('dungeon_sesi')->onDelete('cascade');
            $table->foreign('kode_soal', 'fk_dungeon_sesi_soal_kode_soal')
                ->references('kode_soal')->on('soal')->onDelete('cascade');
        });

        Schema::create('dungeon_riwayat_soal', function (Blueprint $table) {
            $table->string('id_pengguna', 20);
            $table->string('kode_soal', 30);
            $table->unsignedSmallInteger('ronde_terakhir')->default(1);
            $table->unsignedSmallInteger('jumlah_dilihat')->default(0);
            $table->unsignedSmallInteger('jumlah_benar')->default(0);
            $table->timestamps();

            $table->primary(['id_pengguna', 'kode_soal']);
            $table->index('kode_soal', 'idx_dungeon_riwayat_soal_kode_soal');
            $table->foreign('id_pengguna', 'fk_dungeon_riwayat_soal_id_pengguna')
                ->references('id_pengguna')->on('pengguna')->onDelete('cascade');
            $table->foreign('kode_soal', 'fk_dungeon_riwayat_soal_kode_soal')
                ->references('kode_soal')->on('soal')->onDelete('cascade');
        });

        Schema::create('dungeon_laporan_soal', function (Blueprint $table) {
            $table->string('kode_soal', 30);
            $table->string('id_pengguna', 20);
            $table->text('alasan_laporan');
            $table->enum('status_laporan', ['menunggu', 'diproses', 'selesai', 'ditolak'])->default('menunggu');
            $table->timestamps();

            $table->primary(['kode_soal', 'id_pengguna']);
            $table->index('id_pengguna', 'idx_dungeon_laporan_soal_id_pengguna');
            $table->foreign('kode_soal', 'fk_dungeon_laporan_soal_kode_soal')
                ->references('kode_soal')->on('soal')->onDelete('cascade');
            $table->foreign('id_pengguna', 'fk_dungeon_laporan_soal_id_pengguna')
                ->references('id_pengguna')->on('pengguna')->onDelete('cascade');
        });

        // 12. LOG AKTIVITAS UMUM
        Schema::create('log_aktivitas', function (Blueprint $table) {
            $table->bigIncrements('id_log_aktivitas');
            $table->dateTime('waktu_kegiatan');
            $table->string('id_pengguna', 20);
            $table->text('deskripsi_kegiatan');
            $table->timestamps();

            $table->index('id_pengguna', 'idx_log_aktivitas_id_pengguna');
            $table->foreign('id_pengguna', 'fk_log_aktivitas_id_pengguna')
                ->references('id_pengguna')->on('pengguna')->onDelete('cascade');
        });

        // 13. TABEL BAWAAN FRAMEWORK LARAVEL
        Schema::create('cache', function (Blueprint $table) {
            $table->string('key', 255)->primary();
            $table->mediumText('value');
            $table->bigInteger('expiration')->index('idx_cache_expiration');
        });

        Schema::create('cache_locks', function (Blueprint $table) {
            $table->string('key', 255)->primary();
            $table->string('owner', 255);
            $table->bigInteger('expiration')->index('idx_cache_locks_expiration');
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email', 255)->primary();
            $table->string('token', 255);
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('tokenable_type', 255);
            $table->string('tokenable_id', 64);
            $table->text('name');
            $table->string('token', 64)->unique('uk_personal_access_tokens_token');
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index('idx_pat_expires_at');
            $table->timestamps();

            $table->index(['tokenable_type', 'tokenable_id'], 'idx_pat_tokenable');
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id', 255)->primary();
            $table->string('user_id', 20)->nullable()->index('idx_sessions_user_id');
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index('idx_sessions_last_activity');
        });

        // 14. SQL VIEWS (DROP + CREATE kompatibel MySQL/MariaDB & SQLite)
        DB::statement('DROP VIEW IF EXISTS v_total_poin_pengguna');
        DB::statement("
            CREATE VIEW v_total_poin_pengguna AS
            SELECT
                p.id_pengguna,
                p.nama_pengguna,
                COALESCE(d.poin_dungeon, 0) + COALESCE(m.poin_modul, 0) + COALESCE(k.poin_kuis, 0) AS total_poin
            FROM pengguna p
            LEFT JOIN (
                SELECT id_pengguna, SUM(poin_profil_didapat) AS poin_dungeon
                FROM dungeon_sesi
                WHERE poin_sudah_diberikan = 1 AND status_uji_coba = 0
                GROUP BY id_pengguna
            ) d ON d.id_pengguna = p.id_pengguna
            LEFT JOIN (
                SELECT id_siswa, SUM(poin_didapat) AS poin_modul
                FROM progres_modul_siswa
                GROUP BY id_siswa
            ) m ON m.id_siswa = p.id_pengguna
            LEFT JOIN (
                SELECT id_pengguna, SUM(poin_profil_diberikan) AS poin_kuis
                FROM hasil_kuis
                GROUP BY id_pengguna
            ) k ON k.id_pengguna = p.id_pengguna
        ");

        DB::statement('DROP VIEW IF EXISTS v_rekap_presensi_harian');
        DB::statement("
            CREATE VIEW v_rekap_presensi_harian AS
            SELECT
                sp.kode_sesi,
                sp.tanggal_sesi,
                sp.id_guru,
                sp.kode_kelas,
                sp.kode_mapel,
                sp.waktu_mulai,
                sp.waktu_selesai,
                COUNT(pr.id_presensi) AS total_peserta,
                SUM(CASE WHEN pr.status_kehadiran = 'hadir' THEN 1 ELSE 0 END) AS jumlah_hadir,
                SUM(CASE WHEN pr.status_kehadiran = 'terlambat' THEN 1 ELSE 0 END) AS jumlah_terlambat,
                SUM(CASE WHEN pr.status_kehadiran IN ('izin', 'sakit', 'alpha') THEN 1 ELSE 0 END) AS jumlah_tidak_hadir
            FROM sesi_presensi sp
            LEFT JOIN presensi pr ON pr.kode_sesi = sp.kode_sesi
            GROUP BY
                sp.kode_sesi,
                sp.tanggal_sesi,
                sp.id_guru,
                sp.kode_kelas,
                sp.kode_mapel,
                sp.waktu_mulai,
                sp.waktu_selesai
        ");
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS v_rekap_presensi_harian');
        DB::statement('DROP VIEW IF EXISTS v_total_poin_pengguna');

        foreach ([
            'sessions',
            'personal_access_tokens',
            'password_reset_tokens',
            'cache_locks',
            'cache',
            'log_aktivitas',
            'dungeon_laporan_soal',
            'dungeon_riwayat_soal',
            'dungeon_sesi_soal',
            'dungeon_sesi',
            'dungeon_pengaturan',
            'log_pemindaian',
            'presensi',
            'sesi_presensi',
            'hasil_kuis',
            'pilihan_soal',
            'soal',
            'progres_modul_siswa',
            'catatan_modul',
            'modul',
            'kuis',
            'kelas_siswa',
            'kelas_guru',
            'kelas',
            'pencapaian_pengguna',
            'penghargaan',
            'orangtua_siswa',
            'pengguna',
            'mapel',
            'tingkat_kelas',
            'master_referensi',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
