<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sesi_presensi', function (Blueprint $table) {
            $table->unsignedInteger('id_jenjang')->nullable()->after('id_kelas');
            $table->unsignedInteger('id_tingkat_kelas')->nullable()->after('id_jenjang');
            $table->unsignedInteger('id_mapel')->nullable()->after('id_tingkat_kelas');
            $table->foreign('id_jenjang')->references('id_jenjang')->on('jenjang')->nullOnDelete();
            $table->foreign('id_tingkat_kelas')->references('id_tingkat')->on('tingkat_kelas')->nullOnDelete();
            $table->foreign('id_mapel')->references('id_mapel')->on('mapel')->nullOnDelete();
            $table->index(['tanggal', 'id_guru'], 'sesi_presensi_tanggal_guru_index');
        });

        Schema::table('sesi_presensi', function (Blueprint $table) {
            $table->unsignedInteger('id_kelas')->nullable()->change();
        });

        $this->mapLegacySessions();

        Schema::table('sesi_presensi', function (Blueprint $table) {
            $table->unique(
                ['tanggal', 'id_jenjang', 'id_tingkat_kelas', 'id_mapel', 'id_guru'],
                'sesi_presensi_scope_unique'
            );
        });

        Schema::create('presensi_siswa', function (Blueprint $table) {
            $table->increments('id_presensi_siswa');
            $table->unsignedInteger('id_sesi_presensi');
            $table->unsignedInteger('id_siswa');
            $table->string('status', 20)->default('belum_absen');
            $table->dateTime('waktu_scan')->nullable();
            $table->text('keterangan')->nullable();
            $table->decimal('nilai', 5, 2)->nullable();
            $table->boolean('is_bintang')->default(false);
            $table->timestamps();

            $table->unique(['id_sesi_presensi', 'id_siswa'], 'presensi_siswa_sesi_siswa_unique');
            $table->index(['id_siswa', 'status'], 'presensi_siswa_siswa_status_index');
            $table->foreign('id_sesi_presensi')->references('id_sesi')->on('sesi_presensi')->cascadeOnDelete();
            $table->foreign('id_siswa')->references('id_user')->on('user')->cascadeOnDelete();
        });

        $this->copyLegacyAttendance();

        Schema::table('laporan_harian', function (Blueprint $table) {
            $table->unsignedInteger('id_sesi_presensi')->nullable()->after('id_sesi');
            $table->unique('id_sesi_presensi', 'laporan_harian_sesi_presensi_unique');
            $table->foreign('id_sesi_presensi')->references('id_sesi')->on('sesi_presensi')->nullOnDelete();
        });

        DB::table('laporan_harian')->whereNotNull('id_sesi')->update([
            'id_sesi_presensi' => DB::raw('id_sesi'),
        ]);

        Schema::table('laporan_harian', function (Blueprint $table) {
            $table->dropForeign(['id_sesi']);
            $table->unsignedInteger('id_sesi')->nullable()->change();
            $table->foreign('id_sesi')->references('id_sesi')->on('sesi_presensi')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('laporan_harian', function (Blueprint $table) {
            $table->dropForeign(['id_sesi_presensi']);
            $table->dropUnique('laporan_harian_sesi_presensi_unique');
            $table->dropColumn('id_sesi_presensi');
            $table->dropForeign(['id_sesi']);
            $table->foreign('id_sesi')->references('id_sesi')->on('sesi_presensi')->cascadeOnDelete();
        });

        Schema::dropIfExists('presensi_siswa');

        Schema::table('sesi_presensi', function (Blueprint $table) {
            $table->dropUnique('sesi_presensi_scope_unique');
            $table->dropIndex('sesi_presensi_tanggal_guru_index');
            $table->dropForeign(['id_jenjang']);
            $table->dropForeign(['id_tingkat_kelas']);
            $table->dropForeign(['id_mapel']);
            $table->dropColumn(['id_jenjang', 'id_tingkat_kelas', 'id_mapel']);
        });
    }

    private function mapLegacySessions(): void
    {
        $rows = DB::table('sesi_presensi as sesi')
            ->leftJoin('kelas', 'kelas.id_kelas', '=', 'sesi.id_kelas')
            ->leftJoin('laporan_harian', 'laporan_harian.id_sesi', '=', 'sesi.id_sesi')
            ->select([
                'sesi.id_sesi',
                'sesi.tanggal',
                'sesi.id_guru',
                'kelas.id_jenjang',
                'kelas.id_tingkat_kelas',
                'laporan_harian.id_mapel',
            ])
            ->get();

        $mappable = $rows->filter(fn ($row) => $row->id_jenjang
            && $row->id_tingkat_kelas
            && $row->id_mapel);
        $uniqueScopes = $mappable
            ->groupBy(fn ($row) => $this->scopeKey($row))
            ->filter(fn (Collection $group) => $group->count() === 1)
            ->flatten(1);

        foreach ($uniqueScopes as $row) {
            DB::table('sesi_presensi')
                ->where('id_sesi', $row->id_sesi)
                ->update([
                    'id_jenjang' => $row->id_jenjang,
                    'id_tingkat_kelas' => $row->id_tingkat_kelas,
                    'id_mapel' => $row->id_mapel,
                ]);
        }
    }

    private function copyLegacyAttendance(): void
    {
        DB::table('presensi')->orderBy('id_presensi')->chunkById(500, function (Collection $rows): void {
            $now = now();
            $details = $rows->map(fn ($row) => [
                'id_sesi_presensi' => $row->id_sesi,
                'id_siswa' => $row->id_siswa,
                'status' => in_array(strtolower((string) $row->status), ['izin', 'sakit', 'alpa', 'belum_absen'], true)
                    ? strtolower((string) $row->status)
                    : 'hadir',
                'waktu_scan' => $row->waktu_scan,
                'keterangan' => null,
                'nilai' => $row->nilai,
                'is_bintang' => $row->is_bintang,
                'created_at' => $row->created_at ?? $now,
                'updated_at' => $row->updated_at ?? $now,
            ])->all();

            DB::table('presensi_siswa')->insertOrIgnore($details);
        }, 'id_presensi');
    }

    private function scopeKey(object $row): string
    {
        return implode(':', [
            $row->tanggal,
            $row->id_jenjang,
            $row->id_tingkat_kelas,
            $row->id_mapel,
            $row->id_guru,
        ]);
    }
};
