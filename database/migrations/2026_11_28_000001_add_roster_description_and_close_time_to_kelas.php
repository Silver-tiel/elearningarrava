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
            $table->text('deskripsi')->nullable();
            $table->time('jam_tutup_presensi')->nullable();
            $table->unique('id_tingkat_kelas');
        });

        DB::table('kelas')
            ->whereNotNull('id_jenjang')
            ->orderBy('id_kelas')
            ->chunkById(100, function ($kelasList) {
                foreach ($kelasList as $kelas) {
                    $siswaQuery = DB::table('user')->where('id_tipeuser', 3);
                    if ($kelas->id_tingkat_kelas) {
                        $siswaQuery->where('id_tingkat_kelas', $kelas->id_tingkat_kelas);
                    } else {
                        $siswaQuery->where('id_jenjang', $kelas->id_jenjang);
                    }

                    $siswaQuery
                        ->where(function ($query) {
                            $query->whereNull('status_akun')
                                ->orWhere('status_akun', '!=', 'Nonaktif');
                        })
                        ->orderBy('id_user')
                        ->chunkById(500, function ($siswaList) use ($kelas) {
                            $now = now();
                            $rows = $siswaList->map(fn ($siswa) => [
                                'id_kelas' => $kelas->id_kelas,
                                'id_siswa' => $siswa->id_user,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ])->all();

                            DB::table('kelas_siswa')->insertOrIgnore($rows);
                        }, 'id_user');
                }
            }, 'id_kelas');
    }

    public function down(): void
    {
        Schema::table('kelas', function (Blueprint $table) {
            $table->dropUnique(['id_tingkat_kelas']);
            $table->dropColumn(['deskripsi', 'jam_tutup_presensi']);
        });
    }
};
