<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DungeonPengaturan extends Model
{
    protected $table = 'dungeon_pengaturan';
    protected $primaryKey = 'kunci_pengaturan';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = true;

    protected $fillable = [
        'kunci_pengaturan',
        'nilai_pengaturan',
    ];

    public static function getNilai(string $kunci, mixed $default = null): mixed
    {
        $setting = static::where('kunci_pengaturan', $kunci)->first();
        if (!$setting) {
            return $default;
        }

        $raw = (string) $setting->nilai_pengaturan;
        $decoded = json_decode($raw, true);

        return json_last_error() === JSON_ERROR_NONE ? $decoded : $raw;
    }

    public static function setNilai(string $kunci, mixed $nilai): void
    {
        $encoded = is_string($nilai) ? $nilai : json_encode($nilai);
        static::updateOrCreate(
            ['kunci_pengaturan' => $kunci],
            ['nilai_pengaturan' => (string) $encoded]
        );
    }
}
