<?php

namespace Database\Seeders;

use App\Models\Achievement;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

class AchievementSeeder extends Seeder
{
    public function run(): void
    {
        $sourceDirectory = database_path('assets/foto_achivement');

        $achievements = [
            [
                'kode_penghargaan' => 'PHG-01',
                'nama_penghargaan' => 'Lower Beginner',
                'minimal_poin_penghargaan' => 20,
                'source_filenames' => ['beginner .png', 'beginner.png', 'lower_beginner.png'],
                'target_filename' => 'lower_beginner.png',
                'deskripsi_penghargaan' => 'Tanda penghargaan tingkat awal untuk siswa yang memulai langkah pertama dalam belajar dan menyelesaikan kuis.',
            ],
            [
                'kode_penghargaan' => 'PHG-02',
                'nama_penghargaan' => 'Upper Beginner',
                'minimal_poin_penghargaan' => 100,
                'source_filenames' => ['upper_beginner.png', 'upper beginner.png'],
                'target_filename' => 'upper_beginner.png',
                'deskripsi_penghargaan' => 'Tanda penghargaan untuk siswa yang telah menguasai materi-materi dasar dan konsisten mengumpulkan poin kuis.',
            ],
            [
                'kode_penghargaan' => 'PHG-03',
                'nama_penghargaan' => 'Lower Intermediate',
                'minimal_poin_penghargaan' => 250,
                'source_filenames' => ['lower_Intermediate.png', 'lower_intermediate.png'],
                'target_filename' => 'lower_intermediate.png',
                'deskripsi_penghargaan' => 'Tanda penghargaan tingkat menengah awal atas dedikasi dan pemahaman belajar yang terus berkembang.',
            ],
            [
                'kode_penghargaan' => 'PHG-04',
                'nama_penghargaan' => 'Upper Intermediate',
                'minimal_poin_penghargaan' => 450,
                'source_filenames' => ['upper_Intermediate.png', 'upper_intermediate.png'],
                'target_filename' => 'upper_intermediate.png',
                'deskripsi_penghargaan' => 'Tanda penghargaan bagi siswa yang menunjukkan performa belajar yang solid dan nilai kuis yang memuaskan.',
            ],
            [
                'kode_penghargaan' => 'PHG-05',
                'nama_penghargaan' => 'Lower Advance',
                'minimal_poin_penghargaan' => 700,
                'source_filenames' => ['lower_advance.png', 'lower advance.png'],
                'target_filename' => 'lower_advance.png',
                'deskripsi_penghargaan' => 'Tanda penghargaan prestisius yang mendekati tingkat kemahiran lanjutan dalam penguasaan modul dan materi.',
            ],
            [
                'kode_penghargaan' => 'PHG-06',
                'nama_penghargaan' => 'Advance',
                'minimal_poin_penghargaan' => 1000,
                'source_filenames' => ['advance.png', 'advance .png'],
                'target_filename' => 'advance.png',
                'deskripsi_penghargaan' => 'Tanda penghargaan tingkat tertinggi atas dedikasi, keunggulan akademik, dan penguasaan materi yang luar biasa.',
            ],
        ];

        if (!Storage::disk('public')->exists('achievements')) {
            Storage::disk('public')->makeDirectory('achievements');
        }

        foreach ($achievements as $data) {
            $storedPath = null;

            foreach ($data['source_filenames'] as $candidate) {
                $fullSourcePath = $sourceDirectory . DIRECTORY_SEPARATOR . $candidate;
                if (File::exists($fullSourcePath)) {
                    $targetPath = 'achievements/' . $data['target_filename'];
                    Storage::disk('public')->put($targetPath, File::get($fullSourcePath));
                    $storedPath = $targetPath;
                    break;
                }
            }

            $achievement = Achievement::updateOrCreate(
                ['kode_penghargaan' => $data['kode_penghargaan']],
                [
                    'nama_penghargaan' => $data['nama_penghargaan'],
                    'minimal_poin_penghargaan' => $data['minimal_poin_penghargaan'],
                    'gambar_penghargaan' => $storedPath,
                    'deskripsi_penghargaan' => $data['deskripsi_penghargaan'],
                    'status_aktif' => true,
                ]
            );

            $jumlahPenerima = $achievement->syncToEligibleUsers();
            $this->command?->info("Penghargaan '{$achievement->nama_penghargaan}' ({$achievement->minimal_poin_penghargaan} poin) berhasil disimpan. Terdistribusi ke {$jumlahPenerima} siswa.");
        }
    }
}
