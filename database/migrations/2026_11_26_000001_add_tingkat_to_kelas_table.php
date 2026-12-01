<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('kelas', 'id_tingkat_kelas')) {
            Schema::table('kelas', function (Blueprint $table) {
                $table->unsignedInteger('id_tingkat_kelas')->nullable()->after('id_jenjang');
                $table->foreign('id_tingkat_kelas')
                    ->references('id_tingkat')
                    ->on('tingkat_kelas')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('kelas', 'id_tingkat_kelas')) {
            Schema::table('kelas', function (Blueprint $table) {
                $table->dropForeign(['id_tingkat_kelas']);
                $table->dropColumn('id_tingkat_kelas');
            });
        }
    }
};
