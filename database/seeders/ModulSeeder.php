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
                'berkas_materi' => 'https://youtu.be/P88N7DmPiX8?si=9GP0EDNTi1TXBXVu',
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
                'berkas_materi' => 'https://youtu.be/IVm9sgRVp-0?si=ABHhq7avku8nfHQj',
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
                'berkas_materi' => 'https://youtu.be/5ikiX0gv5w4?si=Uz2COASiezVgFUvh',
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

        DB::transaction(function () use ($moduls, $defaultGuruId) {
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
        });
    }
}
