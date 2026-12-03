<?php

namespace App\Console\Commands;

use App\Services\PresensiGuruService;
use App\Services\PresensiSiswaService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class GeneratePresensiGuru extends Command
{
    protected $signature = 'presensi-guru:generate {--tanggal= : Tanggal yang akan dibuat (YYYY-MM-DD)}';

    protected $description = 'Buat catatan presensi guru dan sesi siswa dari jadwal aktif.';

    public function handle(
        PresensiGuruService $service,
        PresensiSiswaService $presensiSiswaService
    ): int {
        $tanggal = $this->option('tanggal')
            ? Carbon::parse($this->option('tanggal'))
            : now();

        $dibuat = $service->generateForDate($tanggal);
        $sesiSiswaDibuat = $presensiSiswaService->generateFromJadwal($tanggal);
        $ditutup = $service->finalizePastOccurrences(now());

        $this->info("{$dibuat} catatan guru dan {$sesiSiswaDibuat} sesi siswa dibuat; {$ditutup} catatan guru lama difinalisasi.");

        return self::SUCCESS;
    }
}
