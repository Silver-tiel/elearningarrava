<?php

namespace App\Console\Commands;

use App\Models\DungeonLaporanSoal;
use App\Models\DungeonSesi;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Symfony\Component\Console\Command\Command as SymfonyCommand;

class DungeonWeeklyReport extends Command
{
    protected $signature = 'dungeon:weekly-report';
    protected $description = 'Menghasilkan dan menampilkan laporan mingguan aktivitas Dungeon Soal.';

    public function handle(): int
    {
        $startOfWeek = Carbon::now()->subDays(7);

        $this->info('==================================================');
        $this->info('       LAPORAN MINGGUAN DUNGEON SOAL (7 HARI)     ');
        $this->info('==================================================');

        $totalSesi = DungeonSesi::where('waktu_mulai', '>=', $startOfWeek)->count();
        $totalSesiSelesai = DungeonSesi::where('waktu_mulai', '>=', $startOfWeek)->whereNotNull('waktu_selesai')->count();
        $totalPoin = DungeonSesi::where('waktu_mulai', '>=', $startOfWeek)->sum('poin_profil_didapat');
        $avgSkor = DungeonSesi::where('waktu_mulai', '>=', $startOfWeek)->avg('skor_dungeon') ?? 0;

        $this->line("Total Sesi Dimulai : {$totalSesi}");
        $this->line("Total Sesi Selesai : {$totalSesiSelesai}");
        $this->line('Rata-rata Skor     : ' . number_format($avgSkor, 1));
        $this->line('Total Poin Profil  : ' . number_format($totalPoin));
        $this->newLine();

        $this->info('--- Aktivitas Berdasarkan Mata Pelajaran ---');
        $mapelStats = DungeonSesi::join('mapel', 'dungeon_sesi.kode_mapel', '=', 'mapel.kode_mapel')
            ->where('dungeon_sesi.waktu_mulai', '>=', $startOfWeek)
            ->selectRaw('mapel.nama_mapel, COUNT(dungeon_sesi.id_sesi_dungeon) as total_sesi, AVG(dungeon_sesi.skor_dungeon) as avg_skor, MAX(dungeon_sesi.lantai_tertinggi) as max_lantai')
            ->groupBy('mapel.kode_mapel', 'mapel.nama_mapel')
            ->orderByDesc('total_sesi')
            ->get();

        $this->table(
            ['Mata Pelajaran', 'Total Sesi', 'Rata-rata Skor', 'Lantai Max'],
            $mapelStats->map(fn ($row) => [
                $row->nama_mapel,
                $row->total_sesi,
                number_format($row->avg_skor, 1),
                'Lt. ' . $row->max_lantai,
            ])->toArray()
        );

        $this->newLine();
        $this->info('--- Soal Paling Sering Dilaporkan ---');
        $laporanStats = DungeonLaporanSoal::join('soal', 'dungeon_laporan_soal.kode_soal', '=', 'soal.kode_soal')
            ->where('dungeon_laporan_soal.created_at', '>=', $startOfWeek)
            ->selectRaw('soal.kode_soal, soal.teks_pertanyaan, soal.status_aktif, COUNT(*) as total_laporan')
            ->groupBy('soal.kode_soal', 'soal.teks_pertanyaan', 'soal.status_aktif')
            ->orderByDesc('total_laporan')
            ->take(5)
            ->get();

        $this->table(
            ['Kode Soal', 'Pertanyaan', 'Status Aktif', 'Jumlah Laporan'],
            $laporanStats->map(fn ($row) => [
                $row->kode_soal,
                Str::limit($row->teks_pertanyaan, 40),
                $row->status_aktif ? 'Aktif' : 'Nonaktif',
                $row->total_laporan,
            ])->toArray()
        );

        $this->info('==================================================');
        return SymfonyCommand::SUCCESS;
    }
}
