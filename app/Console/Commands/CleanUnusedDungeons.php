<?php

namespace App\Console\Commands;

use App\Models\MasterReferensi;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CleanUnusedDungeons extends Command
{
    protected $signature = 'app:clean-unused-dungeons';
    protected $description = 'Bersihkan Dungeon, Kuis, dan Mapel yang tidak digunakan';

    public function handle(): int
    {
        $this->info('Memulai pembersihan data dungeon dan kuis tidak terpakai...');

        $activeMapelCodes = ['MTK', 'BIN', 'BIG', 'IPA', 'IPS', 'FIS', 'KIM', 'BIO'];
        $keywords = [
            '%Pendidikan Agama%',
            '%Pendidikan Pancasila%',
            '%PJOK%',
            '%Sejarah Indonesia%',
        ];

        DB::transaction(function () use ($activeMapelCodes, $keywords) {
            $quizQuery = DB::table('kuis')->where(function ($q) use ($activeMapelCodes, $keywords) {
                $q->whereNull('kode_mapel')
                    ->orWhereNotIn('kode_mapel', $activeMapelCodes)
                    ->orWhere(function ($sma) {
                        $sma->where('kode_jenjang', MasterReferensi::JENJANG_SMA)
                            ->whereIn('kode_mapel', ['IPA', 'IPS']);
                    });

                foreach ($keywords as $kw) {
                    $q->orWhere('judul_kuis', 'like', $kw);
                }
            });

            $unusedQuizzes = $quizQuery->select('kode_kuis', 'judul_kuis')->get();
            $unusedQuizCodes = $unusedQuizzes->pluck('kode_kuis')->toArray();

            $this->line('Ditemukan <comment>' . count($unusedQuizCodes) . '</comment> kuis/dungeon tidak terpakai.');
            foreach ($unusedQuizzes as $uq) {
                $this->line(" - [{$uq->kode_kuis}] {$uq->judul_kuis}");
            }

            $soalQuery = DB::table('soal')->where(function ($q) use ($unusedQuizCodes, $activeMapelCodes) {
                if (!empty($unusedQuizCodes)) {
                    $q->whereIn('kode_kuis', $unusedQuizCodes);
                }
                $q->orWhere(function ($bank) use ($activeMapelCodes) {
                    $bank->whereNull('kode_kuis')
                        ->whereNull('kode_modul')
                        ->where(function ($sub) use ($activeMapelCodes) {
                            $sub->whereNull('kode_mapel')
                                ->orWhereNotIn('kode_mapel', $activeMapelCodes)
                                ->orWhere(function ($sma) {
                                    $sma->where('kode_jenjang', MasterReferensi::JENJANG_SMA)
                                        ->whereIn('kode_mapel', ['IPA', 'IPS']);
                                });
                        });
                });
            });

            $unusedSoalCodes = $soalQuery->pluck('kode_soal')->toArray();
            $this->line('Ditemukan <comment>' . count($unusedSoalCodes) . '</comment> butir soal terkait.');

            if (!empty($unusedSoalCodes)) {
                foreach (['dungeon_sesi_soal', 'dungeon_riwayat_soal', 'dungeon_laporan_soal', 'pilihan_soal'] as $table) {
                    if (Schema::hasTable($table)) {
                        foreach (array_chunk($unusedSoalCodes, 500) as $chunk) {
                            DB::table($table)->whereIn('kode_soal', $chunk)->delete();
                        }
                    }
                }

                foreach (array_chunk($unusedSoalCodes, 500) as $chunk) {
                    DB::table('soal')->whereIn('kode_soal_induk', $chunk)->update(['kode_soal_induk' => null]);
                    DB::table('soal')->whereIn('kode_soal', $chunk)->delete();
                }
            }

            if (Schema::hasTable('dungeon_sesi')) {
                $sesiIds = DB::table('dungeon_sesi')->where(function ($q) use ($activeMapelCodes) {
                    $q->whereNotIn('kode_mapel', $activeMapelCodes)
                        ->orWhere(function ($sma) {
                            $sma->where('kode_jenjang', MasterReferensi::JENJANG_SMA)
                                ->whereIn('kode_mapel', ['IPA', 'IPS']);
                        });
                })->pluck('id_sesi_dungeon')->toArray();

                if (!empty($sesiIds)) {
                    DB::table('dungeon_sesi_soal')->whereIn('id_sesi_dungeon', $sesiIds)->delete();
                    DB::table('dungeon_sesi')->whereIn('id_sesi_dungeon', $sesiIds)->delete();
                }
            }

            if (!empty($unusedQuizCodes)) {
                foreach (array_chunk($unusedQuizCodes, 500) as $chunk) {
                    DB::table('hasil_kuis')->whereIn('kode_kuis', $chunk)->delete();
                    DB::table('modul')->whereIn('kode_kuis', $chunk)->update(['kode_kuis' => null]);
                    DB::table('kuis')->whereIn('kode_kuis', $chunk)->delete();
                }
            }

            if (Schema::hasTable('mapel')) {
                $deletedMapel = DB::table('mapel')->whereNotIn('kode_mapel', $activeMapelCodes)->delete();
                if ($deletedMapel > 0) {
                    $this->line("Dihapus <comment>{$deletedMapel}</comment> mapel lama dari tabel mapel.");
                }
            }

            $this->info('Pembersihan selesai! Semua dungeon dan soal terkait telah dihapus.');
        });

        return Command::SUCCESS;
    }
}
