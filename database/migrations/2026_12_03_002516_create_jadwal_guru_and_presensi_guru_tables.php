<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jadwal_guru', function (Blueprint $table) {
            $table->string('kode_jadwal_guru', 25)->primary();
            $table->string('kode_kelas', 20);
            $table->string('id_guru', 20);
            $table->string('kode_mapel', 10);
            $table->unsignedTinyInteger('hari');
            $table->time('waktu_mulai');
            $table->time('waktu_selesai');
            $table->date('berlaku_dari')->nullable();
            $table->date('berlaku_sampai')->nullable();
            $table->decimal('bobot_sesi', 2, 1)->default(1.0);
            $table->unsignedTinyInteger('toleransi_telat_menit')->default(5);
            $table->boolean('status_aktif')->default(true);
            $table->timestamps();

            $table->index(['kode_kelas', 'hari', 'status_aktif'], 'idx_jadwal_guru_kelas_hari');
            $table->index(['id_guru', 'hari', 'status_aktif'], 'idx_jadwal_guru_guru_hari');
            $table->foreign('kode_kelas', 'fk_jadwal_guru_kelas')
                ->references('kode_kelas')->on('kelas')->restrictOnDelete();
            $table->foreign('id_guru', 'fk_jadwal_guru_guru')
                ->references('id_pengguna')->on('pengguna')->restrictOnDelete();
            $table->foreign('kode_mapel', 'fk_jadwal_guru_mapel')
                ->references('kode_mapel')->on('mapel')->restrictOnDelete();
        });

        Schema::create('presensi_guru', function (Blueprint $table) {
            $table->string('kode_presensi_guru', 25)->primary();
            $table->string('kode_jadwal_guru', 25);
            $table->string('id_guru', 20);
            $table->date('tanggal_sesi');
            $table->time('waktu_mulai_rencana');
            $table->time('waktu_selesai_rencana');
            $table->decimal('bobot_sesi', 2, 1);
            $table->unsignedTinyInteger('toleransi_telat_menit');
            $table->char('token_qr', 64)->unique('uk_presensi_guru_token_qr');
            $table->dateTime('waktu_check_in')->nullable();
            $table->dateTime('waktu_check_out')->nullable();
            $table->unsignedSmallInteger('terlambat_menit')->default(0);
            $table->boolean('pulang_cepat')->default(false);
            $table->string('status_presensi', 24)->default('terjadwal');
            $table->decimal('jumlah_sesi_diakui', 2, 1)->nullable();
            $table->string('alamat_ip', 45)->nullable();
            $table->string('info_perangkat', 255)->nullable();
            $table->string('dikoreksi_oleh', 20)->nullable();
            $table->dateTime('waktu_koreksi')->nullable();
            $table->text('alasan_koreksi')->nullable();
            $table->timestamps();

            $table->unique(['kode_jadwal_guru', 'tanggal_sesi'], 'uk_presensi_guru_jadwal_tanggal');
            $table->index(['tanggal_sesi', 'id_guru'], 'idx_presensi_guru_tanggal_guru');
            $table->index(['status_presensi', 'tanggal_sesi'], 'idx_presensi_guru_status_tanggal');
            $table->foreign('kode_jadwal_guru', 'fk_presensi_guru_jadwal')
                ->references('kode_jadwal_guru')->on('jadwal_guru')->restrictOnDelete();
            $table->foreign('id_guru', 'fk_presensi_guru_guru')
                ->references('id_pengguna')->on('pengguna')->restrictOnDelete();
            $table->foreign('dikoreksi_oleh', 'fk_presensi_guru_korektor')
                ->references('id_pengguna')->on('pengguna')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('presensi_guru');
        Schema::dropIfExists('jadwal_guru');
    }
};
