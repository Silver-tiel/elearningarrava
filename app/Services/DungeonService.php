<?php

namespace App\Services;

use App\Models\Achievement;
use App\Models\DungeonLaporanSoal;
use App\Models\DungeonPengaturan;
use App\Models\DungeonRiwayatSoal;
use App\Models\DungeonSesi;
use App\Models\DungeonSesiSoal;
use App\Models\Mapel;
use App\Models\MasterReferensi;
use App\Models\PilihanSoal;
use App\Models\Quiz;
use App\Models\Soal;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DungeonService
{
    public static function normalisasiIsian(?string $teks): string
    {
        if ($teks === null) {
            return '';
        }

        $str = mb_strtolower(trim($teks));
        $str = preg_replace('/[[:punct:]]/u', ' ', $str);
        $str = preg_replace('/\s+/', ' ', $str);

        return trim($str);
    }

    public static function kunciAktifUntukUser(User $user): int
    {
        $hash = (int) sprintf('%u', crc32($user->id_pengguna));

        return $hash > 0 ? $hash : 1;
    }

    public function ensureDungeonQuiz(string $kodeMapel, string $kodeJenjang): ?Quiz
    {
        $admin = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_ADMIN)->first();
        $mapel = Mapel::find($kodeMapel);
        $jenjang = MasterReferensi::find($kodeJenjang);
        $namaJenjang = $jenjang ? $jenjang->nama_referensi : $kodeJenjang;
        $namaMapel = $mapel ? $mapel->nama_mapel : $kodeMapel;

        return Quiz::firstOrCreate(
            [
                'kode_mapel' => $kodeMapel,
                'kode_jenjang' => $kodeJenjang,
                'kode_tipe_kuis' => MasterReferensi::KUIS_DUNGEON,
            ],
            [
                'judul_kuis' => "Dungeon {$namaMapel} ({$namaJenjang})",
                'deskripsi_kuis' => "Dungeon Soal tanpa batas untuk mata pelajaran {$namaMapel} jenjang {$namaJenjang}.",
                'kode_tingkat_kuis' => MasterReferensi::TINGKAT_MUDAH,
                'id_pembuat' => $admin?->id_pengguna,
                'durasi_total_menit' => 0,
                'token_kuis' => null,
                'status_kuis' => 'Tersedia',
            ]
        );
    }

    public function cekStatusDungeon(string $kodeMapel, string $kodeJenjang): array
    {
        $dungeonQuiz = Quiz::where('kode_mapel', $kodeMapel)
            ->where('kode_jenjang', $kodeJenjang)
            ->where('kode_tipe_kuis', MasterReferensi::KUIS_DUNGEON)
            ->first();

        if (!$dungeonQuiz) {
            return [
                'quiz' => null,
                'terbuka' => false,
                'alasan' => 'Dungeon untuk mata pelajaran dan jenjang ini belum tersedia.',
                'total_soal' => 0,
                'mudah' => 0,
                'sedang' => 0,
                'sulit' => 0,
            ];
        }

        $soalAktif = Soal::where('kode_kuis', $dungeonQuiz->kode_kuis)
            ->where('status_aktif', true)
            ->get(['kode_soal', 'tingkat_soal']);

        $total = $soalAktif->count();
        $mudah = $soalAktif->where('tingkat_soal', 'mudah')->count();
        $sedang = $soalAktif->where('tingkat_soal', 'sedang')->count();
        $sulit = $soalAktif->where('tingkat_soal', 'sulit')->count();

        $minTotal = (int) DungeonPengaturan::getNilai('syarat_total_soal_aktif', 30);
        $minPerTingkat = (int) DungeonPengaturan::getNilai('syarat_soal_per_tingkat', 8);

        $terbuka = ($total >= $minTotal && $mudah >= $minPerTingkat && $sedang >= $minPerTingkat && $sulit >= $minPerTingkat);

        return [
            'quiz' => $dungeonQuiz,
            'terbuka' => $terbuka,
            'alasan' => $terbuka ? null : "Dungeon belum terbuka (membutuhkan minimal {$minTotal} soal aktif dan minimal {$minPerTingkat} soal per tingkat).",
            'total_soal' => $total,
            'mudah' => $mudah,
            'sedang' => $sedang,
            'sulit' => $sulit,
            'syarat' => [
                'min_total' => $minTotal,
                'min_per_tingkat' => $minPerTingkat,
            ],
        ];
    }

    public function mulaiSesi(User $user, string $kodeMapel, bool $isUjiCoba = false, ?string $kodeJenjangOverride = null): array
    {
        $kodeJenjang = $kodeJenjangOverride ?? $user->kode_jenjang ?? MasterReferensi::JENJANG_SD;

        $statusDungeon = $this->cekStatusDungeon($kodeMapel, $kodeJenjang);
        if (!$statusDungeon['terbuka'] && !$isUjiCoba) {
            throw ValidationException::withMessages([
                'dungeon' => $statusDungeon['alasan'] ?? 'Dungeon belum memenuhi syarat untuk dimainkan.',
            ]);
        }

        return DB::transaction(function () use ($user, $kodeMapel, $kodeJenjang, $isUjiCoba) {
            $this->tutupSesiBasi($user);

            $kunciAktif = self::kunciAktifUntukUser($user);
            $sesiAktif = DungeonSesi::where('kunci_aktif', $kunciAktif)
                ->where('id_pengguna', $user->id_pengguna)
                ->first();

            if ($sesiAktif) {
                if ((string) $sesiAktif->kode_mapel === (string) $kodeMapel) {
                    $soalBerjalan = $this->ambilSoalAktif($sesiAktif);
                    if ($soalBerjalan) {
                        return [
                            'sesi' => $sesiAktif,
                            'soal' => $soalBerjalan,
                            'is_resume' => true,
                        ];
                    }
                }
                $this->tutupSesi($sesiAktif, 'keluar');
            }

            $rondeKe = 1;
            if (!$isUjiCoba) {
                $rondeKe = DungeonSesi::where('id_pengguna', $user->id_pengguna)
                    ->where('kode_mapel', $kodeMapel)
                    ->where('status_uji_coba', false)
                    ->count() + 1;
            }

            $nyawaAwal = (int) DungeonPengaturan::getNilai('nyawa_awal', 3);

            $sesi = DungeonSesi::create([
                'id_pengguna' => $user->id_pengguna,
                'kode_jenjang' => $kodeJenjang,
                'kode_mapel' => $kodeMapel,
                'ronde_ke' => $rondeKe,
                'waktu_mulai' => now(),
                'jumlah_benar' => 0,
                'jumlah_salah' => 0,
                'sisa_nyawa' => $nyawaAwal,
                'lantai_tertinggi' => 1,
                'skor_dungeon' => 0,
                'pengali_akhir' => 1.0,
                'poin_profil_didapat' => 0,
                'poin_sudah_diberikan' => false,
                'kunci_aktif' => $kunciAktif,
                'status_uji_coba' => $isUjiCoba,
            ]);

            $soalPertama = $this->pilihSoalBerikutnya($sesi);
            if (!$soalPertama) {
                $this->tutupSesi($sesi, 'tuntas');
                return [
                    'sesi' => $sesi,
                    'soal' => null,
                    'is_resume' => false,
                ];
            }

            $soalPayload = $this->siapkanSoalUntukPemain($sesi, $soalPertama);

            return [
                'sesi' => $sesi,
                'soal' => $soalPayload,
                'is_resume' => false,
            ];
        });
    }

    public function pilihSoalBerikutnya(DungeonSesi $sesi): ?Soal
    {
        $dungeonQuiz = Quiz::where('kode_mapel', $sesi->kode_mapel)
            ->where('kode_jenjang', $sesi->kode_jenjang)
            ->where('kode_tipe_kuis', MasterReferensi::KUIS_DUNGEON)
            ->first();

        if (!$dungeonQuiz) {
            return null;
        }

        $soalSudahTampil = DungeonSesiSoal::where('id_sesi_dungeon', $sesi->id_sesi_dungeon)
            ->pluck('kode_soal')
            ->toArray();

        $targetTingkat = $this->tentukanTingkatTarget($sesi->jumlah_benar);

        $urutanTingkat = match ($targetTingkat) {
            'sulit' => ['sulit', 'sedang', 'mudah'],
            'sedang' => ['sedang', 'mudah', 'sulit'],
            default => ['mudah', 'sedang', 'sulit'],
        };

        $kandidatList = collect();
        foreach ($urutanTingkat as $tingkat) {
            $query = Soal::where('kode_kuis', $dungeonQuiz->kode_kuis)
                ->where('status_aktif', true)
                ->where('tingkat_soal', $tingkat);

            if (!empty($soalSudahTampil)) {
                $query->whereNotIn('kode_soal', $soalSudahTampil);
            }

            $list = $query->get();
            if ($list->isNotEmpty()) {
                $kandidatList = $list;
                break;
            }
        }

        if ($kandidatList->isEmpty()) {
            return null;
        }

        $riwayatUser = DungeonRiwayatSoal::where('id_pengguna', $sesi->id_pengguna)
            ->whereIn('kode_soal', $kandidatList->pluck('kode_soal'))
            ->get()
            ->keyBy('kode_soal');

        $rondeSekarang = (int) $sesi->ronde_ke;
        $weightedCandidates = [];
        $totalBobot = 0.0;

        foreach ($kandidatList as $soal) {
            $riwayat = $riwayatUser->get($soal->kode_soal);
            if (!$riwayat) {
                $bobot = 1.0;
            } else {
                $selisih = $rondeSekarang - (int) $riwayat->ronde_terakhir;
                if ($selisih <= 1) {
                    $bobot = 0.1;
                } elseif ($selisih === 2) {
                    $bobot = 0.3;
                } elseif ($selisih === 3) {
                    $bobot = 0.6;
                } else {
                    $bobot = 1.0;
                }
            }

            $weightedCandidates[] = [
                'soal' => $soal,
                'bobot' => $bobot,
            ];
            $totalBobot += $bobot;
        }

        $rand = (float) (mt_rand(1, 10000) / 10000.0) * $totalBobot;
        $runningSum = 0.0;
        foreach ($weightedCandidates as $item) {
            $runningSum += $item['bobot'];
            if ($rand <= $runningSum) {
                return $item['soal'];
            }
        }

        return $weightedCandidates[array_key_last($weightedCandidates)]['soal'] ?? null;
    }

    protected function tentukanTingkatTarget(int $jumlahBenar): string
    {
        $roll = mt_rand(1, 100);

        if ($jumlahBenar < 10) {
            return $roll <= 70 ? 'mudah' : 'sedang';
        } elseif ($jumlahBenar < 20) {
            if ($roll <= 30) return 'mudah';
            if ($roll <= 80) return 'sedang';
            return 'sulit';
        } elseif ($jumlahBenar < 30) {
            if ($roll <= 10) return 'mudah';
            if ($roll <= 60) return 'sedang';
            return 'sulit';
        }

        return $roll <= 40 ? 'sedang' : 'sulit';
    }

    public function siapkanSoalUntukPemain(DungeonSesi $sesi, Soal $soal): array
    {
        $soal->loadMissing(['pilihanSoal', 'jenisSoal']);

        $durasi = $soal->durasi_detik;
        if (!$durasi || $durasi <= 0) {
            $durasi = match ($soal->tingkat_soal) {
                'sulit' => (int) DungeonPengaturan::getNilai('waktu_sulit', 60),
                'sedang' => (int) DungeonPengaturan::getNilai('waktu_sedang', 30),
                default => (int) DungeonPengaturan::getNilai('waktu_mudah', 20),
            };
        }

        $waktuTampil = now();
        $batasWaktu = $waktuTampil->copy()->addSeconds($durasi);

        $isBenarSalah = $soal->kode_jenis_soal === MasterReferensi::SOAL_BS;
        $pilihanOriginal = $soal->pilihanSoal;

        if ($isBenarSalah) {
            $sorted = $pilihanOriginal->sortBy('label_pilihan')->values();
            $urutanPilihanIds = $sorted->pluck('id_pilihan')->toArray();
        } else {
            $acak = $pilihanOriginal->where('tetap_di_bawah', false)->shuffle()->values();
            $tetapBawah = $pilihanOriginal->where('tetap_di_bawah', true)->sortBy('id_pilihan')->values();
            $merged = $acak->concat($tetapBawah);
            $urutanPilihanIds = $merged->pluck('id_pilihan')->toArray();
        }

        $urutanKe = DungeonSesiSoal::where('id_sesi_dungeon', $sesi->id_sesi_dungeon)->count() + 1;

        DungeonSesiSoal::create([
            'id_sesi_dungeon' => $sesi->id_sesi_dungeon,
            'kode_soal' => $soal->kode_soal,
            'urutan_soal' => $urutanKe,
            'urutan_pilihan' => $urutanPilihanIds,
            'waktu_tampil' => $waktuTampil,
            'batas_waktu' => $batasWaktu,
        ]);

        DungeonRiwayatSoal::updateOrCreate(
            ['id_pengguna' => $sesi->id_pengguna, 'kode_soal' => $soal->kode_soal],
            ['ronde_terakhir' => $sesi->ronde_ke]
        )->increment('jumlah_dilihat');

        $pilihanMap = $pilihanOriginal->keyBy('id_pilihan');
        $pilihanPayload = [];
        $huruf = ['A', 'B', 'C', 'D', 'E'];
        foreach ($urutanPilihanIds as $pos => $pId) {
            $pModel = $pilihanMap->get($pId);
            if ($pModel) {
                $pilihanPayload[] = [
                    'id_pilihan' => $pModel->id_pilihan,
                    'label_pilihan' => $huruf[$pos] ?? chr(65 + $pos),
                    'teks_pilihan' => $pModel->teks_pilihan,
                    'tetap_di_bawah' => (bool) $pModel->tetap_di_bawah,
                ];
            }
        }

        $multiplierSekarang = $this->hitungMultiplier((int) ($sesi->jumlah_benar ?? 0));

        return [
            'id_sesi_dungeon' => $sesi->id_sesi_dungeon,
            'kode_soal' => $soal->kode_soal,
            'urutan_soal' => $urutanKe,
            'teks_pertanyaan' => $soal->teks_pertanyaan,
            'foto_soal' => $soal->foto_soal ? asset('storage/' . $soal->foto_soal) : null,
            'kode_jenis_soal' => $soal->kode_jenis_soal,
            'tingkat_soal' => $soal->tingkat_soal ?? 'mudah',
            'durasi_detik' => $durasi,
            'batas_waktu' => $batasWaktu->toIso8601String(),
            'pilihan' => $pilihanPayload,
            'multiplier' => $multiplierSekarang,
            'sisa_nyawa' => $sesi->sisa_nyawa,
            'lantai' => $sesi->lantai_tertinggi,
            'skor_dungeon' => $sesi->skor_dungeon,
        ];
    }

    public function ambilSoalAktif(DungeonSesi $sesi): ?array
    {
        $sesiSoal = DungeonSesiSoal::where('id_sesi_dungeon', $sesi->id_sesi_dungeon)
            ->whereNull('jawaban_pengguna')
            ->orderByDesc('urutan_soal')
            ->first();

        if (!$sesiSoal) {
            return null;
        }

        $soal = Soal::with(['pilihanSoal', 'jenisSoal'])->find($sesiSoal->kode_soal);
        if (!$soal) {
            return null;
        }

        $urutanPilihanIds = $sesiSoal->urutan_pilihan ?? [];
        $pilihanOriginal = $soal->pilihanSoal->keyBy('id_pilihan');
        $pilihanPayload = [];
        $huruf = ['A', 'B', 'C', 'D', 'E'];

        foreach ($urutanPilihanIds as $pos => $pId) {
            $pModel = $pilihanOriginal->get($pId);
            if ($pModel) {
                $pilihanPayload[] = [
                    'id_pilihan' => $pModel->id_pilihan,
                    'label_pilihan' => $huruf[$pos] ?? chr(65 + $pos),
                    'teks_pilihan' => $pModel->teks_pilihan,
                    'tetap_di_bawah' => (bool) $pModel->tetap_di_bawah,
                ];
            }
        }

        $sisaWaktu = max(0, Carbon::now()->diffInSeconds(Carbon::parse($sesiSoal->batas_waktu), false));

        return [
            'id_sesi_dungeon' => $sesi->id_sesi_dungeon,
            'kode_soal' => $soal->kode_soal,
            'urutan_soal' => $sesiSoal->urutan_soal,
            'teks_pertanyaan' => $soal->teks_pertanyaan,
            'foto_soal' => $soal->foto_soal ? asset('storage/' . $soal->foto_soal) : null,
            'kode_jenis_soal' => $soal->kode_jenis_soal,
            'tingkat_soal' => $soal->tingkat_soal ?? 'mudah',
            'durasi_detik' => (int) $sisaWaktu,
            'batas_waktu' => Carbon::parse($sesiSoal->batas_waktu)->toIso8601String(),
            'pilihan' => $pilihanPayload,
            'multiplier' => $this->hitungMultiplier($sesi->jumlah_benar),
            'sisa_nyawa' => $sesi->sisa_nyawa,
            'lantai' => $sesi->lantai_tertinggi,
            'skor_dungeon' => $sesi->skor_dungeon,
        ];
    }

    public function jawabSoal(DungeonSesi $sesi, string $kodeSoal, mixed $jawabanInput): array
    {
        return DB::transaction(function () use ($sesi, $kodeSoal, $jawabanInput) {
            $sesi = DungeonSesi::where('id_sesi_dungeon', $sesi->id_sesi_dungeon)->lockForUpdate()->firstOrFail();

            if ($sesi->waktu_selesai !== null) {
                return [
                    'status' => 'selesai',
                    'pesan' => 'Petualangan sudah berakhir.',
                    'sesi' => $sesi,
                    'soal_berikutnya' => null,
                ];
            }

            $sesiSoal = DungeonSesiSoal::where('id_sesi_dungeon', $sesi->id_sesi_dungeon)
                ->where('kode_soal', $kodeSoal)
                ->whereNull('jawaban_pengguna')
                ->firstOrFail();

            $soal = Soal::with(['pilihanSoal', 'jenisSoal'])->findOrFail($kodeSoal);

            $toleransi = (int) DungeonPengaturan::getNilai('toleransi_jaringan', 2);
            $batasDenganToleransi = Carbon::parse($sesiSoal->batas_waktu)->addSeconds($toleransi);
            $isTimeout = now()->greaterThan($batasDenganToleransi);

            $isBenar = false;
            $kunciJawabanTeks = '';

            if ($isTimeout) {
                $isBenar = false;
                $sesiSoal->jawaban_pengguna = '[waktu_habis]';
            } else {
                $sesiSoal->jawaban_pengguna = is_scalar($jawabanInput) ? (string) $jawabanInput : json_encode($jawabanInput);

                if ($soal->kode_jenis_soal === MasterReferensi::SOAL_ESAI) {
                    $cleanUser = self::normalisasiIsian((string) $jawabanInput);
                    $cleanKunci = self::normalisasiIsian((string) $soal->jawaban_benar);
                    $isBenar = ($cleanUser !== '' && $cleanUser === $cleanKunci);
                    $kunciJawabanTeks = (string) $soal->jawaban_benar;
                } else {
                    $pilihanTerpilih = PilihanSoal::where('kode_soal', $kodeSoal)
                        ->where('id_pilihan', (int) $jawabanInput)
                        ->first();

                    $pilihanBenar = PilihanSoal::where('kode_soal', $kodeSoal)
                        ->where('status_benar', true)
                        ->first();

                    $isBenar = $pilihanTerpilih ? (bool) $pilihanTerpilih->status_benar : false;
                    $kunciJawabanTeks = $pilihanBenar ? $pilihanBenar->teks_pilihan : '';
                }
            }

            $poinDidapat = 0;
            $multiplierSaatIni = $this->hitungMultiplier($sesi->jumlah_benar);

            if ($isBenar) {
                $poinDasar = match ($soal->tingkat_soal) {
                    'sulit' => (int) DungeonPengaturan::getNilai('poin_dasar_sulit', 30),
                    'sedang' => (int) DungeonPengaturan::getNilai('poin_dasar_sedang', 20),
                    default => (int) DungeonPengaturan::getNilai('poin_dasar_mudah', 10),
                };

                $poinDidapat = (int) round($poinDasar * $multiplierSaatIni);
                $sesi->skor_dungeon += $poinDidapat;
                $sesi->jumlah_benar += 1;

                $lantaiBaru = (int) floor($sesi->jumlah_benar / 5) + 1;
                $sesi->lantai_tertinggi = max($sesi->lantai_tertinggi, $lantaiBaru);

                DungeonRiwayatSoal::where('id_pengguna', $sesi->id_pengguna)
                    ->where('kode_soal', $kodeSoal)
                    ->increment('jumlah_benar');
            } else {
                $sesi->jumlah_salah += 1;
                $sesi->sisa_nyawa = max(0, $sesi->sisa_nyawa - 1);
            }

            $sesiSoal->status_benar = $isBenar;
            $sesiSoal->poin_didapat = $poinDidapat;
            $sesiSoal->save();

            $sesi->save();

            $petualanganBerakhir = false;
            $alasanSelesai = null;

            if ($sesi->sisa_nyawa <= 0) {
                $petualanganBerakhir = true;
                $alasanSelesai = 'nyawa_habis';
            }

            $soalBerikutnyaPayload = null;
            if (!$petualanganBerakhir) {
                $soalBerikutnya = $this->pilihSoalBerikutnya($sesi);
                if ($soalBerikutnya) {
                    $soalBerikutnyaPayload = $this->siapkanSoalUntukPemain($sesi, $soalBerikutnya);
                } else {
                    $petualanganBerakhir = true;
                    $alasanSelesai = 'tuntas';
                }
            }

            if ($petualanganBerakhir) {
                $sesi = $this->tutupSesi($sesi, $alasanSelesai);
            } else {
                $sesi->pengali_akhir = $this->hitungMultiplier($sesi->jumlah_benar);
                $sesi->save();
            }

            return [
                'status_benar' => $isBenar,
                'is_timeout' => $isTimeout,
                'kunci_jawaban' => $kunciJawabanTeks,
                'poin_didapat' => $poinDidapat,
                'status_sesi' => [
                    'sisa_nyawa' => $sesi->sisa_nyawa,
                    'lantai' => $sesi->lantai_tertinggi,
                    'skor_dungeon' => $sesi->skor_dungeon,
                    'multiplier' => $this->hitungMultiplier($sesi->jumlah_benar),
                    'jumlah_benar' => $sesi->jumlah_benar,
                    'jumlah_salah' => $sesi->jumlah_salah,
                    'selesai' => (bool) $sesi->waktu_selesai,
                    'alasan_selesai' => $sesi->alasan_selesai,
                    'poin_profil_didapat' => (int) ($sesi->poin_profil_didapat ?? 0),
                ],
                'soal_berikutnya' => $soalBerikutnyaPayload,
            ];
        });
    }

    public function tutupSesi(DungeonSesi $sesi, string $alasan = 'keluar'): DungeonSesi
    {
        return DB::transaction(function () use ($sesi, $alasan) {
            $sesi = DungeonSesi::where('id_sesi_dungeon', $sesi->id_sesi_dungeon)->lockForUpdate()->firstOrFail();

            if ($sesi->waktu_selesai !== null) {
                return $sesi;
            }

            $soalAktif = DungeonSesiSoal::where('id_sesi_dungeon', $sesi->id_sesi_dungeon)
                ->whereNull('jawaban_pengguna')
                ->first();

            if ($soalAktif) {
                $soalAktif->update([
                    'jawaban_pengguna' => '[dibatalkan]',
                    'status_benar' => false,
                    'poin_didapat' => 0,
                ]);
            }

            $multiplierAkhir = $this->hitungMultiplier($sesi->jumlah_benar);

            $sesi->waktu_selesai = now();
            $sesi->alasan_selesai = in_array($alasan, ['nyawa_habis', 'keluar', 'waktu_habis', 'tuntas'], true) ? $alasan : 'keluar';
            $sesi->pengali_akhir = $multiplierAkhir;
            $sesi->kunci_aktif = null;

            $totalTerjawab = $sesi->jumlah_benar + $sesi->jumlah_salah;
            $minSoalPoin = (int) DungeonPengaturan::getNilai('min_soal_poin_profil', 5);
            $poinProfil = 0;

            if (!$sesi->status_uji_coba && !$sesi->poin_sudah_diberikan && $totalTerjawab >= $minSoalPoin) {
                $rasioPoin = (float) DungeonPengaturan::getNilai('rasio_poin_profil', 0.05);
                $poinMinRonde = (int) DungeonPengaturan::getNilai('poin_minimal_ronde', 5);
                $maksPoinRonde = (int) DungeonPengaturan::getNilai('maks_poin_profil_ronde', 100);

                $dasar = max($poinMinRonde, (int) floor($sesi->skor_dungeon * $rasioPoin));

                if ($alasan === 'tuntas') {
                    $bonusTuntasPersen = (float) DungeonPengaturan::getNilai('bonus_dungeon_tuntas_persen', 0.20);
                    $dasar += (int) floor($dasar * $bonusTuntasPersen);
                }

                $rekorLama = DungeonSesi::where('id_pengguna', $sesi->id_pengguna)
                    ->where('kode_mapel', $sesi->kode_mapel)
                    ->where('id_sesi_dungeon', '!=', $sesi->id_sesi_dungeon)
                    ->where('status_uji_coba', false)
                    ->whereNotNull('waktu_selesai')
                    ->max('skor_dungeon') ?? 0;

                if ($sesi->skor_dungeon > $rekorLama) {
                    $bonusRekor = (int) DungeonPengaturan::getNilai('bonus_rekor_pribadi', 10);
                    $dasar += $bonusRekor;
                }

                $poinProfil = min($maksPoinRonde, $dasar);

                $batasHarian = DungeonPengaturan::getNilai('batas_harian', null);
                if ($batasHarian !== null && is_numeric($batasHarian)) {
                    $poinHariIni = DungeonSesi::where('id_pengguna', $sesi->id_pengguna)
                        ->where('id_sesi_dungeon', '!=', $sesi->id_sesi_dungeon)
                        ->where('status_uji_coba', false)
                        ->whereDate('waktu_selesai', today())
                        ->sum('poin_profil_didapat');

                    $sisaJatah = max(0, (int) $batasHarian - (int) $poinHariIni);
                    $poinProfil = min($poinProfil, $sisaJatah);
                }

                $sesi->poin_profil_didapat = $poinProfil;
                $sesi->poin_sudah_diberikan = true;
            }

            $sesi->save();

            if ($poinProfil > 0) {
                $user = User::find($sesi->id_pengguna);
                if ($user) {
                    Achievement::syncForUser($user);
                    $user->refreshRankTier();
                }
            }

            return $sesi;
        });
    }

    public function hitungMultiplier(?int $jumlahBenar = 0): float
    {
        $benar = (int) ($jumlahBenar ?? 0);
        return (float) min(3.0, 1.0 + (0.25 * floor($benar / 5)));
    }

    public function tutupSesiBasi(User $user): void
    {
        $sesiAktif = DungeonSesi::where('kunci_aktif', self::kunciAktifUntukUser($user))
            ->where('id_pengguna', $user->id_pengguna)
            ->first();
        if (!$sesiAktif) {
            return;
        }

        $soalAktif = DungeonSesiSoal::where('id_sesi_dungeon', $sesiAktif->id_sesi_dungeon)
            ->whereNull('jawaban_pengguna')
            ->orderByDesc('urutan_soal')
            ->first();

        $toleransi = (int) DungeonPengaturan::getNilai('toleransi_jaringan', 2);
        $waktuSekarang = now();

        $isBasi = false;
        if ($soalAktif) {
            $expiredAt = Carbon::parse($soalAktif->batas_waktu)->addSeconds($toleransi + 30);
            if ($waktuSekarang->greaterThan($expiredAt)) {
                $isBasi = true;
            }
        } elseif ($waktuSekarang->diffInHours(Carbon::parse($sesiAktif->waktu_mulai)) >= 1) {
            $isBasi = true;
        }

        if ($isBasi) {
            $this->tutupSesi($sesiAktif, 'waktu_habis');
        }
    }

    public function autoCloseAllStaleSessions(): int
    {
        $sesiBasiList = DungeonSesi::whereNotNull('kunci_aktif')
            ->whereNull('waktu_selesai')
            ->get();

        $closedCount = 0;
        foreach ($sesiBasiList as $sesi) {
            $soalAktif = DungeonSesiSoal::where('id_sesi_dungeon', $sesi->id_sesi_dungeon)
                ->whereNull('jawaban_pengguna')
                ->orderByDesc('urutan_soal')
                ->first();

            $toleransi = (int) DungeonPengaturan::getNilai('toleransi_jaringan', 2);
            $waktuSekarang = now();
            $isBasi = false;

            if ($soalAktif) {
                $expiredAt = Carbon::parse($soalAktif->batas_waktu)->addSeconds($toleransi + 30);
                if ($waktuSekarang->greaterThan($expiredAt)) {
                    $isBasi = true;
                }
            } elseif ($waktuSekarang->diffInHours(Carbon::parse($sesi->waktu_mulai)) >= 1) {
                $isBasi = true;
            }

            if ($isBasi) {
                $this->tutupSesi($sesi, 'waktu_habis');
                $closedCount++;
            }
        }

        return $closedCount;
    }

    public function laporkanSoal(string $kodeSoal, User $user, string $alasan): array
    {
        $laporan = DungeonLaporanSoal::updateOrCreate(
            ['kode_soal' => $kodeSoal, 'id_pengguna' => $user->id_pengguna],
            ['alasan_laporan' => $alasan, 'status_laporan' => 'menunggu']
        );

        $ambang = (int) DungeonPengaturan::getNilai('ambang_soal_dinonaktifkan', 3);
        $totalLaporan = DungeonLaporanSoal::where('kode_soal', $kodeSoal)->distinct('id_pengguna')->count('id_pengguna');

        $dinonaktifkan = false;
        if ($totalLaporan >= $ambang) {
            Soal::where('kode_soal', $kodeSoal)->update([
                'status_aktif' => false,
                'alasan_nonaktif' => "Dinonaktifkan otomatis: menerima {$totalLaporan} laporan dari pemain berbeda.",
            ]);
            $dinonaktifkan = true;
        }

        return [
            'laporan' => $laporan,
            'total_laporan' => $totalLaporan,
            'dinonaktifkan' => $dinonaktifkan,
        ];
    }
}
