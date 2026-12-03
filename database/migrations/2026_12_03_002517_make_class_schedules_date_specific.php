<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kelas', function (Blueprint $table) {
            $table->unique(['kode_tingkat_kelas', 'tahun_ajaran'], 'uk_kelas_tingkat_tahun');
        });

        Schema::table('jadwal_guru', function (Blueprint $table) {
            $table->date('tanggal_sesi')->nullable();
            $table->unsignedTinyInteger('nomor_sesi')->nullable();
            $table->string('kode_tingkat_kelas', 10)->nullable();
            $table->string('slot_tingkat_aktif', 100)->nullable();
            $table->string('slot_guru_aktif', 100)->nullable();
            $table->foreign('kode_tingkat_kelas', 'fk_jadwal_guru_tingkat')
                ->references('kode_tingkat_kelas')->on('tingkat_kelas')->nullOnDelete();
            $table->unique('slot_tingkat_aktif', 'uk_jadwal_tingkat_aktif');
            $table->unique('slot_guru_aktif', 'uk_jadwal_guru_aktif');
        });

        DB::table('jadwal_guru')
            ->whereNull('tanggal_sesi')
            ->update(['status_aktif' => false]);

        Schema::table('sesi_presensi', function (Blueprint $table) {
            $table->unsignedTinyInteger('nomor_sesi')->nullable();
            $table->boolean('dibatalkan')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('sesi_presensi', function (Blueprint $table) {
            $table->dropColumn(['nomor_sesi', 'dibatalkan']);
        });

        Schema::table('jadwal_guru', function (Blueprint $table) {
            $table->dropUnique('uk_jadwal_tingkat_aktif');
            $table->dropUnique('uk_jadwal_guru_aktif');
            $table->dropForeign('fk_jadwal_guru_tingkat');
            $table->dropColumn([
                'tanggal_sesi',
                'nomor_sesi',
                'kode_tingkat_kelas',
                'slot_tingkat_aktif',
                'slot_guru_aktif',
            ]);
        });

        Schema::table('kelas', function (Blueprint $table) {
            $table->dropUnique('uk_kelas_tingkat_tahun');
        });
    }
};
