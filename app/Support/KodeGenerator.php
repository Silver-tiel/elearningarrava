<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class KodeGenerator
{
    /**
     * Hasilkan kode unik berurutan (mis. PGN-0001, MDL-0001) yang aman untuk SQLite maupun MySQL/MariaDB.
     */
    public static function berikutnya(string $table, string $column, string $prefix, int $pad = 4): string
    {
        $existing = DB::table($table)
            ->where($column, 'LIKE', $prefix . '%')
            ->pluck($column);

        $max = 0;
        $prefixLen = strlen($prefix);

        foreach ($existing as $value) {
            $suffix = substr((string) $value, $prefixLen);
            if ($suffix !== '' && ctype_digit($suffix)) {
                $num = (int) $suffix;
                if ($num > $max) {
                    $max = $num;
                }
            }
        }

        $next = $max + 1;
        do {
            $kode = $prefix . str_pad((string) $next, $pad, '0', STR_PAD_LEFT);
            $next++;
        } while (DB::table($table)->where($column, $kode)->exists());

        return $kode;
    }

    public static function acakDenganTanggal(string $table, string $column, string $prefix, int $randomLen = 6): string
    {
        $tgl = date('Ymd');
        do {
            $kode = $prefix . $tgl . '-' . strtoupper(Str::random($randomLen));
        } while (DB::table($table)->where($column, $kode)->exists());

        return $kode;
    }
}
