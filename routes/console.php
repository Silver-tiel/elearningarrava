<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Jadwal otomatis menutup sesi dungeon yang basi setiap menit
Schedule::command('dungeon:close-stale')->everyMinute();
Schedule::command('presensi-guru:generate')->dailyAt('00:05');
