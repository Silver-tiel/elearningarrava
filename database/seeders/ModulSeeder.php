<?php

namespace Database\Seeders;

use App\Models\CatatanModul;
use App\Models\MasterReferensi;
use App\Models\Modul;
use App\Models\PilihanSoal;
use App\Models\Quiz;
use App\Models\Soal;
use App\Models\TingkatKelas;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class ModulSeeder extends Seeder
{
    public function run(): void
    {
        $tingkatKelasByJenjang = [
            MasterReferensi::JENJANG_SD => TingkatKelas::where('kode_jenjang', MasterReferensi::JENJANG_SD)->where('urutan_tingkat', 4)->where('status_aktif', true)->firstOrFail()->kode_tingkat_kelas,
            MasterReferensi::JENJANG_SMP => TingkatKelas::where('kode_jenjang', MasterReferensi::JENJANG_SMP)->where('urutan_tingkat', 7)->where('status_aktif', true)->firstOrFail()->kode_tingkat_kelas,
            MasterReferensi::JENJANG_SMA => TingkatKelas::where('kode_jenjang', MasterReferensi::JENJANG_SMA)->where('urutan_tingkat', 10)->where('status_aktif', true)->firstOrFail()->kode_tingkat_kelas,
        ];

        $defaultGuruId = Schema::hasTable('pengguna')
            ? User::where('kode_tipe_pengguna', MasterReferensi::PERAN_GURU)->value('id_pengguna')
            : null;

        $moduls = [
            [
                'judul_modul' => 'Dasar-Dasar Matematika SD',
                'kode_jenjang' => MasterReferensi::JENJANG_SD,
                'kode_tingkat_kelas' => $tingkatKelasByJenjang[MasterReferensi::JENJANG_SD],
                'kode_mapel' => 'MTK',
                'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
                'berkas_materi' => 'https://youtu.be/P88N7DmPiX8',
                'tipe_berkas' => 'tautan',
                'status_modul' => 'Tersedia',
                'catatan' => [
                    [
                        'judul_catatan' => 'Rangkuman Penjumlahan Dasar',
                        'isi_catatan' => 'Penjumlahan adalah operasi aritmatika dasar menggabungkan dua bilangan atau lebih.',
                        'urutan_catatan' => 1,
                    ],
                ],
                'soal_modul' => [
                    [
                        'teks_pertanyaan' => 'Berapakah hasil dari operasi penjumlahan 45 + 55?',
                        'poin_soal' => 10,
                        'urutan_soal' => 1,
                        'pilihan' => [
                            ['label_pilihan' => 'A', 'teks_pilihan' => '90', 'status_benar' => false],
                            ['label_pilihan' => 'B', 'teks_pilihan' => '100', 'status_benar' => true],
                            ['label_pilihan' => 'C', 'teks_pilihan' => '110', 'status_benar' => false],
                            ['label_pilihan' => 'D', 'teks_pilihan' => '80', 'status_benar' => false],
                        ],
                    ],
                    [
                        'teks_pertanyaan' => 'Berapakah hasil operasi perkalian dari 7 x 8?',
                        'poin_soal' => 10,
                        'urutan_soal' => 2,
                        'pilihan' => [
                            ['label_pilihan' => 'A', 'teks_pilihan' => '48', 'status_benar' => false],
                            ['label_pilihan' => 'B', 'teks_pilihan' => '54', 'status_benar' => false],
                            ['label_pilihan' => 'C', 'teks_pilihan' => '56', 'status_benar' => true],
                            ['label_pilihan' => 'D', 'teks_pilihan' => '64', 'status_benar' => false],
                        ],
                    ],
                    [
                        'teks_pertanyaan' => 'Bangun datar yang memiliki 4 sisi sama panjang dan 4 sudut siku-siku adalah...',
                        'poin_soal' => 10,
                        'urutan_soal' => 3,
                        'pilihan' => [
                            ['label_pilihan' => 'A', 'teks_pilihan' => 'Persegi', 'status_benar' => true],
                            ['label_pilihan' => 'B', 'teks_pilihan' => 'Segitiga', 'status_benar' => false],
                            ['label_pilihan' => 'C', 'teks_pilihan' => 'Trapesium', 'status_benar' => false],
                            ['label_pilihan' => 'D', 'teks_pilihan' => 'Jajar Genjang', 'status_benar' => false],
                        ],
                    ],
                ],
            ],
            [
                'judul_modul' => 'Ilmu Pengetahuan Alam SMP: Ekosistem',
                'kode_jenjang' => MasterReferensi::JENJANG_SMP,
                'kode_tingkat_kelas' => $tingkatKelasByJenjang[MasterReferensi::JENJANG_SMP],
                'kode_mapel' => 'IPA',
                'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
                'berkas_materi' => 'https://youtu.be/KdZWZy8YmYw',
                'tipe_berkas' => 'tautan',
                'status_modul' => 'Tersedia',
                'catatan' => [
                    [
                        'judul_catatan' => 'Poin Kunci Komponen Ekosistem',
                        'isi_catatan' => 'Komponen biotik mencakup produsen, konsumen, dan dekomposer.',
                        'urutan_catatan' => 1,
                    ],
                ],
                'soal_modul' => [
                    [
                        'teks_pertanyaan' => 'Organisme yang mampu memproduksi makanannya sendiri melalui proses fotosintesis disebut...',
                        'poin_soal' => 10,
                        'urutan_soal' => 1,
                        'pilihan' => [
                            ['label_pilihan' => 'A', 'teks_pilihan' => 'Konsumen', 'status_benar' => false],
                            ['label_pilihan' => 'B', 'teks_pilihan' => 'Produsen', 'status_benar' => true],
                            ['label_pilihan' => 'C', 'teks_pilihan' => 'Pengurai', 'status_benar' => false],
                            ['label_pilihan' => 'D', 'teks_pilihan' => 'Predator', 'status_benar' => false],
                        ],
                    ],
                    [
                        'teks_pertanyaan' => 'Hubungan timbal balik antara makhluk hidup dengan komponen lingkungannya disebut...',
                        'poin_soal' => 10,
                        'urutan_soal' => 2,
                        'pilihan' => [
                            ['label_pilihan' => 'A', 'teks_pilihan' => 'Habitat', 'status_benar' => false],
                            ['label_pilihan' => 'B', 'teks_pilihan' => 'Ekosistem', 'status_benar' => true],
                            ['label_pilihan' => 'C', 'teks_pilihan' => 'Komunitas', 'status_benar' => false],
                            ['label_pilihan' => 'D', 'teks_pilihan' => 'Bioma', 'status_benar' => false],
                        ],
                    ],
                    [
                        'teks_pertanyaan' => 'Bakteri pembusuk dan jamur dalam suatu rantai makanan berperan penting sebagai...',
                        'poin_soal' => 10,
                        'urutan_soal' => 3,
                        'pilihan' => [
                            ['label_pilihan' => 'A', 'teks_pilihan' => 'Produsen', 'status_benar' => false],
                            ['label_pilihan' => 'B', 'teks_pilihan' => 'Dekomposer (Pengurai)', 'status_benar' => true],
                            ['label_pilihan' => 'C', 'teks_pilihan' => 'Konsumen Puncak', 'status_benar' => false],
                            ['label_pilihan' => 'D', 'teks_pilihan' => 'Karnivora', 'status_benar' => false],
                        ],
                    ],
                ],
            ],
            [
                'judul_modul' => 'Fisika SMA: Kinematika Gerak Lurus',
                'kode_jenjang' => MasterReferensi::JENJANG_SMA,
                'kode_tingkat_kelas' => $tingkatKelasByJenjang[MasterReferensi::JENJANG_SMA],
                'kode_mapel' => 'FIS',
                'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
                'berkas_materi' => 'https://youtu.be/3YCRAse9irs',
                'tipe_berkas' => 'tautan',
                'status_modul' => 'Tersedia',
                'catatan' => [
                    [
                        'judul_catatan' => 'Rumus Utama GLB & GLBB',
                        'isi_catatan' => 'GLB: s = v * t. GLBB: vt = v0 + a * t, s = v0 * t + 0.5 * a * t^2.',
                        'urutan_catatan' => 1,
                    ],
                ],
                'soal_modul' => [
                    [
                        'teks_pertanyaan' => 'Pada Gerak Lurus Beraturan (GLB), besaran fisika yang bernilai konstan atau tetap adalah...',
                        'poin_soal' => 10,
                        'urutan_soal' => 1,
                        'pilihan' => [
                            ['label_pilihan' => 'A', 'teks_pilihan' => 'Percepatan', 'status_benar' => false],
                            ['label_pilihan' => 'B', 'teks_pilihan' => 'Kecepatan', 'status_benar' => true],
                            ['label_pilihan' => 'C', 'teks_pilihan' => 'Posisi', 'status_benar' => false],
                            ['label_pilihan' => 'D', 'teks_pilihan' => 'Gaya', 'status_benar' => false],
                        ],
                    ],
                    [
                        'teks_pertanyaan' => 'Sebuah mobil melaju dengan kecepatan tetap 20 m/s selama 10 detik. Jarak tempuh mobil tersebut adalah...',
                        'poin_soal' => 10,
                        'urutan_soal' => 2,
                        'pilihan' => [
                            ['label_pilihan' => 'A', 'teks_pilihan' => '100 meter', 'status_benar' => false],
                            ['label_pilihan' => 'B', 'teks_pilihan' => '200 meter', 'status_benar' => true],
                            ['label_pilihan' => 'C', 'teks_pilihan' => '300 meter', 'status_benar' => false],
                            ['label_pilihan' => 'D', 'teks_pilihan' => '400 meter', 'status_benar' => false],
                        ],
                    ],
                    [
                        'teks_pertanyaan' => 'Satuan internasional (SI) standar yang digunakan untuk menyatakan percepatan adalah...',
                        'poin_soal' => 10,
                        'urutan_soal' => 3,
                        'pilihan' => [
                            ['label_pilihan' => 'A', 'teks_pilihan' => 'm/s', 'status_benar' => false],
                            ['label_pilihan' => 'B', 'teks_pilihan' => 'm/s²', 'status_benar' => true],
                            ['label_pilihan' => 'C', 'teks_pilihan' => 'km/jam', 'status_benar' => false],
                            ['label_pilihan' => 'D', 'teks_pilihan' => 'Joule', 'status_benar' => false],
                        ],
                    ],
                ],
            ],
        ];

        $videoIdsByKelasMapel = [
            1 => ['MTK' => 'OQpxIeL8cDo', 'BIN' => 'L27ISpA8LOo', 'BIG' => 'FrwfbVEwqZg', 'IPA' => 'nfvOSNVdaM8', 'IPS' => 'sYdMkz_AzGA'],
            2 => ['MTK' => '9uq4IxAQZO4', 'BIN' => 'tUUDL8QE1Wg', 'BIG' => 'b00wRDUOOu8', 'IPA' => 'GeXQ-RSUGlY', 'IPS' => '2vaVObxhaE0'],
            3 => ['MTK' => 'B-lp4Qu2AMA', 'BIN' => 'qFnGQPTUWuA', 'BIG' => 'fD_ehcnPs2Y', 'IPA' => 'zUXMqG3_m3M', 'IPS' => 'PvTWOGzfap4'],
            4 => ['MTK' => 'LL54N3-B5w4', 'BIN' => 'K1jz7Z7v-Lg', 'BIG' => 'MLvi8oZ23AA', 'IPA' => 'r21SpxpdqIE', 'IPS' => 'EQhXYJ_FjkM'],
            5 => ['MTK' => 'AyLVtm66fTU', 'BIN' => 'c3zafF81aTQ', 'BIG' => '0y4IF4HVkKk', 'IPA' => 'uqedlhw8XeM', 'IPS' => 'IWpCNtrIn2I'],
            6 => ['MTK' => 'qb-pJRWZ1uE', 'BIN' => '11PiafGvJWg', 'BIG' => 'XV9rQ-gqrIM', 'IPA' => 'xGSbisQ6EBA', 'IPS' => 'C-oR_V6yMgU'],
            7 => ['MTK' => 'j3-vxTMQlXM', 'BIN' => 'tsxLGVJsb9Y', 'BIG' => 'uAxKbhZBnmY', 'IPA' => 'bfnRa3s-ajc', 'IPS' => 'pJYmPUr-t5Y'],
            8 => ['MTK' => '94pc0dh92dA', 'BIN' => 'mwJeFysblag', 'BIG' => 'VqIKALALuhM', 'IPA' => 'G74zf7ZBbb0', 'IPS' => 'K51Aw-gREBA'],
            9 => ['MTK' => 'JW_zoOEPYl4', 'BIN' => 'QplLtxAYplc', 'BIG' => 'o7-nAvt7HuQ', 'IPA' => 'xqNoQjBFl0Y', 'IPS' => 'yyU23XkrXZ0'],
            10 => ['MTK' => 'AlrOq3W7IZ4', 'BIN' => 'KOtM0X8oNqI', 'BIG' => 'Fdl8WLeTy3o', 'FIS' => 'cAp1gqf6fG4', 'KIM' => 'rt63X2j4Lis', 'BIO' => '8glI_X1XoBE'],
            11 => ['MTK' => 'Pp62ebjXe2c', 'BIN' => 'ItX2YM5v6TI', 'BIG' => 'WrpIKU2jzSE', 'FIS' => 'EqMYSmyeFEw', 'KIM' => 'FjNThpLAkOY', 'BIO' => 'mqwj6eqIyuA'],
            12 => ['MTK' => 'ojTWdjNKf1c', 'BIN' => 'P74_oBKx_ds', 'BIG' => 'teQcgCmpDyY', 'FIS' => 'hjbx4M7Nyx4', 'KIM' => 'tQjWYB7w4gE', 'BIO' => 'UJltOSp7eZ8'],
        ];
        $existingSeedPairs = collect($moduls)
            ->map(fn (array $modul) => $modul['kode_tingkat_kelas'] . '|' . $modul['kode_mapel']);

        foreach (TingkatKelas::where('status_aktif', true)->orderBy('urutan_tingkat')->get() as $tingkatKelas) {
            $kelas = (int) $tingkatKelas->urutan_tingkat;
            $mapels = DB::table('mapel')
                ->where(fn ($query) => $query->whereNull('kode_jenjang')->orWhere('kode_jenjang', $tingkatKelas->kode_jenjang))
                ->when($tingkatKelas->kode_jenjang === MasterReferensi::JENJANG_SMA, fn ($query) => $query->whereNotIn('kode_mapel', ['IPA', 'IPS']))
                ->orderBy('kode_mapel')
                ->get();

            foreach ($mapels as $mapel) {
                $pair = $tingkatKelas->kode_tingkat_kelas . '|' . $mapel->kode_mapel;
                if ($existingSeedPairs->contains($pair)) {
                    continue;
                }

                $videoId = $videoIdsByKelasMapel[$kelas][$mapel->kode_mapel] ?? null;
                if (!$videoId) {
                    throw new RuntimeException("Video YouTube untuk kelas {$kelas} dan mapel {$mapel->kode_mapel} belum tersedia.");
                }

                $moduls[] = [
                    'judul_modul' => "{$mapel->nama_mapel} Kelas {$kelas}",
                    'kode_jenjang' => $tingkatKelas->kode_jenjang,
                    'kode_tingkat_kelas' => $tingkatKelas->kode_tingkat_kelas,
                    'kode_mapel' => $mapel->kode_mapel,
                    'kode_tipe_modul' => MasterReferensi::MODUL_VIDEO,
                    'berkas_materi' => "https://youtu.be/{$videoId}",
                    'tipe_berkas' => 'tautan',
                    'status_modul' => 'Tersedia',
                ];
            }
        }

        $pdfAssetPaths = glob(public_path('assets/modul_pdf/*.pdf')) ?: [];
        sort($pdfAssetPaths, SORT_NATURAL | SORT_FLAG_CASE);
        $pdfModuls = [];

        foreach (TingkatKelas::where('status_aktif', true)->orderBy('urutan_tingkat')->get() as $tingkatKelas) {
            $kelas = (int) $tingkatKelas->urutan_tingkat;
            $mapels = DB::table('mapel')
                ->where(fn ($query) => $query->whereNull('kode_jenjang')->orWhere('kode_jenjang', $tingkatKelas->kode_jenjang))
                ->when($tingkatKelas->kode_jenjang === MasterReferensi::JENJANG_SMA, fn ($query) => $query->whereNotIn('kode_mapel', ['IPA', 'IPS']))
                ->orderBy('kode_mapel')
                ->get();

            foreach ($mapels as $mapel) {
                $pdfIndex = \count($pdfModuls);
                if (!isset($pdfAssetPaths[$pdfIndex]) || !is_file($pdfAssetPaths[$pdfIndex])) {
                    throw new RuntimeException('Jumlah file PDF di public/assets/modul_pdf tidak cukup untuk seluruh kombinasi kelas dan mapel.');
                }

                $pdfModuls[] = [
                    'judul_modul' => "{$mapel->nama_mapel} Kelas {$kelas} (PDF)",
                    'kode_jenjang' => $tingkatKelas->kode_jenjang,
                    'kode_tingkat_kelas' => $tingkatKelas->kode_tingkat_kelas,
                    'kode_mapel' => $mapel->kode_mapel,
                    'kode_tipe_modul' => MasterReferensi::MODUL_PDF,
                    'tipe_berkas' => 'pdf',
                    'status_modul' => 'Tersedia',
                    'source_path' => $pdfAssetPaths[$pdfIndex],
                    'storage_path' => \sprintf('modul/files/seeded-pdf/modul-%02d.pdf', $pdfIndex + 1),
                ];
            }
        }

        DB::transaction(function () use ($moduls, $pdfModuls, $defaultGuruId) {
            foreach ($moduls as $data) {
                $catatanList = $data['catatan'] ?? [];
                $soalList = $data['soal_modul'] ?? [];
                $kodeMapel = $data['kode_mapel'] ?? null;
                unset($data['catatan'], $data['soal_modul']);

                if ($kodeMapel && !DB::table('mapel')->where('kode_mapel', $kodeMapel)->exists()) {
                    unset($data['kode_mapel']);
                    $kodeMapel = null;
                }

                if ($defaultGuruId) {
                    $data['id_pembuat'] = $defaultGuruId;
                }

                $quizTerkait = Quiz::bukanDungeon()
                    ->published()
                    ->where('kode_jenjang', $data['kode_jenjang'])
                    ->where('kode_tingkat_kelas', $data['kode_tingkat_kelas'])
                    ->when($kodeMapel, fn ($query) => $query->where('kode_mapel', $kodeMapel))
                    ->orderBy('kode_kuis')
                    ->first();
                $data['kode_kuis'] = $quizTerkait?->kode_kuis;

                $modul = Modul::firstOrCreate(
                    ['judul_modul' => $data['judul_modul']],
                    $data
                );

                $backfill = [];
                if ($modul->kode_tingkat_kelas !== $data['kode_tingkat_kelas']) {
                    $backfill['kode_tingkat_kelas'] = $data['kode_tingkat_kelas'];
                }
                if ($modul->kode_kuis !== $data['kode_kuis']) {
                    $backfill['kode_kuis'] = $data['kode_kuis'];
                }
                if ($modul->berkas_materi !== $data['berkas_materi']) {
                    $backfill['berkas_materi'] = $data['berkas_materi'];
                }
                if ($modul->tipe_berkas !== $data['tipe_berkas']) {
                    $backfill['tipe_berkas'] = $data['tipe_berkas'];
                }
                if ($kodeMapel && empty($modul->kode_mapel)) {
                    $backfill['kode_mapel'] = $kodeMapel;
                }
                if ($defaultGuruId && empty($modul->id_pembuat)) {
                    $backfill['id_pembuat'] = $defaultGuruId;
                }
                if (!empty($backfill)) {
                    $modul->update($backfill);
                }

                foreach ($catatanList as $catatan) {
                    CatatanModul::firstOrCreate(
                        [
                            'kode_modul' => $modul->kode_modul,
                            'judul_catatan' => $catatan['judul_catatan'],
                        ],
                        [
                            'isi_catatan' => $catatan['isi_catatan'],
                            'urutan_catatan' => $catatan['urutan_catatan'],
                        ]
                    );
                }

                foreach ($soalList as $sData) {
                    $pilihanList = $sData['pilihan'] ?? [];
                    unset($sData['pilihan']);

                    $jawabanBenar = '';
                    foreach ($pilihanList as $pData) {
                        if (!empty($pData['status_benar'])) {
                            $jawabanBenar = $pData['label_pilihan'];
                            break;
                        }
                    }

                    $soal = Soal::firstOrCreate(
                        [
                            'kode_modul' => $modul->kode_modul,
                            'teks_pertanyaan' => $sData['teks_pertanyaan'],
                        ],
                        [
                            'kode_jenjang' => $modul->kode_jenjang,
                            'kode_mapel' => $modul->kode_mapel,
                            'kode_jenis_soal' => MasterReferensi::SOAL_PG,
                            'kategori_bank' => 'modul',
                            'urutan_soal' => $sData['urutan_soal'] ?? 1,
                            'id_penulis' => $defaultGuruId,
                            'status_aktif' => true,
                            'jawaban_benar' => $jawabanBenar,
                            'poin_soal' => $sData['poin_soal'] ?? 10,
                            'durasi_detik' => 20,
                        ]
                    );

                    foreach ($pilihanList as $pData) {
                        PilihanSoal::firstOrCreate(
                            [
                                'kode_soal' => $soal->kode_soal,
                                'label_pilihan' => $pData['label_pilihan'],
                            ],
                            [
                                'teks_pilihan' => $pData['teks_pilihan'],
                                'status_benar' => (bool) $pData['status_benar'],
                            ]
                        );
                    }
                }
            }

            foreach ($pdfModuls as $data) {
                $sourcePath = $data['source_path'];
                $storagePath = $data['storage_path'];
                unset($data['source_path'], $data['storage_path']);
                $data['berkas_materi'] = $storagePath;

                $contents = file_get_contents($sourcePath);
                if ($contents === false || !Storage::disk('public')->put($storagePath, $contents)) {
                    throw new RuntimeException("PDF modul gagal disalin ke storage: {$sourcePath}");
                }

                $kodeMapel = $data['kode_mapel'];
                if ($defaultGuruId) {
                    $data['id_pembuat'] = $defaultGuruId;
                }

                $quizTerkait = Quiz::bukanDungeon()
                    ->published()
                    ->where('kode_jenjang', $data['kode_jenjang'])
                    ->where('kode_tingkat_kelas', $data['kode_tingkat_kelas'])
                    ->where('kode_mapel', $kodeMapel)
                    ->orderBy('kode_kuis')
                    ->first();
                $data['kode_kuis'] = $quizTerkait?->kode_kuis;
                $modul = Modul::firstOrCreate(
                    ['judul_modul' => $data['judul_modul']],
                    $data
                );

                $modul->update($data);
            }
        });
    }
}
