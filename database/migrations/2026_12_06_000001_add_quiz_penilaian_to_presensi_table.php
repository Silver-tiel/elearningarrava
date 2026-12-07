<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $isSqlite = DB::getDriverName() === 'sqlite';
        if ($isSqlite) {
            DB::statement('DROP VIEW IF EXISTS v_rekap_presensi_harian');
        }

        Schema::table('sesi_presensi', function (Blueprint $table) {
            $table->string('kode_kuis', 25)->nullable()->after('kode_mapel');
            $table->unsignedTinyInteger('bobot_kuis')->nullable()->after('kode_kuis');

            $table->foreign('kode_kuis', 'fk_sesi_presensi_kode_kuis')
                ->references('kode_kuis')->on('kuis')->nullOnDelete();
        });

        Schema::table('presensi', function (Blueprint $table) {
            $table->string('kode_kuis', 25)->nullable()->after('catatan_penilaian');
            $table->unsignedTinyInteger('bobot_kuis')->nullable()->after('kode_kuis');
            $table->decimal('nilai_kuis', 5, 2)->nullable()->after('bobot_kuis');
            $table->decimal('nilai_harian_final', 5, 2)->nullable()->after('nilai_kuis');

            $table->foreign('kode_kuis', 'fk_presensi_kode_kuis')
                ->references('kode_kuis')->on('kuis')->nullOnDelete();
        });

        if ($isSqlite) {
            $this->recreateRekapView();
        }
    }

    public function down(): void
    {
        $isSqlite = DB::getDriverName() === 'sqlite';
        if ($isSqlite) {
            DB::statement('DROP VIEW IF EXISTS v_rekap_presensi_harian');
        }

        Schema::table('presensi', function (Blueprint $table) {
            $table->dropForeign('fk_presensi_kode_kuis');
            $table->dropColumn(['kode_kuis', 'bobot_kuis', 'nilai_kuis', 'nilai_harian_final']);
        });

        Schema::table('sesi_presensi', function (Blueprint $table) {
            $table->dropForeign('fk_sesi_presensi_kode_kuis');
            $table->dropColumn(['kode_kuis', 'bobot_kuis']);
        });

        if ($isSqlite) {
            $this->recreateRekapView();
        }
    }

    private function recreateRekapView(): void
    {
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
};
