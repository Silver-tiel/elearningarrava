<?php

namespace App\Http\Controllers;

use App\Exports\DailyAttendanceWorkbookExport;
use App\Models\MasterReferensi;
use App\Models\Presensi;
use App\Models\SesiPresensi;
use App\Models\User;
use App\Services\PenilaianHarianService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class LaporanHarianController extends Controller
{
    public function index()
    {
        return redirect()->route('guru.presensi.index', ['tab' => 'pelaporan']);
    }

    public function edit(Request $request, string $id)
    {
        $sesi = $this->sesiGuru($request, $id);

        return redirect()->route('guru.presensi.rekap', $sesi->kode_sesi);
    }

    public function update(Request $request, string $id, PenilaianHarianService $penilaianService)
    {
        $sesi = $this->sesiGuru($request, $id);
        abort_if(!$sesi->kode_mapel, 404);

        $data = $request->validate([
            'waktu_mulai' => ['required', 'date_format:H:i'],
            'waktu_selesai' => ['required', 'date_format:H:i', 'after:waktu_mulai'],
            'kode_kuis' => ['nullable', 'string', Rule::exists('kuis', 'kode_kuis')],
            'bobot_kuis' => ['nullable', 'integer', 'between:0,100'],
            'nilai' => ['nullable', 'array'],
            'nilai.*' => ['nullable', 'numeric', 'between:0,100'],
            'catatan_penilaian' => ['nullable', 'array'],
            'catatan_penilaian.*' => ['nullable', 'string', 'max:1000'],
            'id_siswa_bintang' => [
                'nullable',
                'string',
                Rule::exists('presensi', 'id_siswa')->where(fn ($query) => $query
                    ->where('kode_sesi', $sesi->kode_sesi)
                    ->where('status_kehadiran', 'hadir')),
            ],
        ], [
            'waktu_mulai.required' => 'Jam mulai wajib diisi.',
            'waktu_selesai.required' => 'Jam selesai wajib diisi.',
            'waktu_selesai.after' => 'Jam selesai harus setelah jam mulai.',
            'id_siswa_bintang.exists' => 'Siswa bintang harus merupakan siswa yang hadir pada sesi ini.',
        ]);

        $kodeKuis = !empty($data['kode_kuis']) ? (string) $data['kode_kuis'] : null;
        $bobotKuis = $kodeKuis !== null
            ? (int) ($data['bobot_kuis'] ?? $sesi->bobot_kuis ?? PenilaianHarianService::DEFAULT_BOBOT_KUIS)
            : null;

        $hadirIds = Presensi::where('kode_sesi', $sesi->kode_sesi)
            ->where('status_kehadiran', 'hadir')
            ->pluck('id_siswa')
            ->map(fn ($v) => (string) $v)
            ->all();
        $nilaiIds = array_map('strval', array_keys($data['nilai'] ?? []));
        if (array_diff($nilaiIds, $hadirIds)) {
            throw ValidationException::withMessages([
                'nilai' => 'Nilai hanya dapat disimpan untuk siswa yang hadir pada sesi ini.',
            ]);
        }
        $catatanIds = array_map('strval', array_keys($data['catatan_penilaian'] ?? []));
        if (array_diff($catatanIds, $hadirIds)) {
            throw ValidationException::withMessages([
                'catatan_penilaian' => 'Catatan penilaian hanya dapat disimpan untuk siswa yang hadir pada sesi ini.',
            ]);
        }

        DB::transaction(function () use ($data, $sesi, $kodeKuis, $bobotKuis, $penilaianService) {
            $sesi->update([
                'waktu_mulai' => $data['waktu_mulai'],
                'waktu_selesai' => $data['waktu_selesai'],
                'kode_kuis' => $kodeKuis,
                'bobot_kuis' => $bobotKuis,
            ]);

            $hadirRecords = Presensi::where('kode_sesi', $sesi->kode_sesi)
                ->where('status_kehadiran', 'hadir')
                ->get()
                ->keyBy('id_siswa');

            foreach ($hadirRecords as $idSiswa => $record) {
                $hasNilaiInput = array_key_exists((string) $idSiswa, $data['nilai'] ?? []);
                $nilaiRaw = $hasNilaiInput ? $data['nilai'][$idSiswa] : $record->nilai_presensi;
                $nilaiManual = ($nilaiRaw === '' || $nilaiRaw === null) ? null : (float) $nilaiRaw;

                $atribut = $penilaianService->atributPenilaian($record, $kodeKuis, $bobotKuis, $nilaiManual);
                $record->update($atribut);
            }

            foreach ($data['catatan_penilaian'] ?? [] as $idSiswa => $catatan) {
                Presensi::where('kode_sesi', $sesi->kode_sesi)
                    ->where('id_siswa', (string) $idSiswa)
                    ->where('status_kehadiran', 'hadir')
                    ->update(['catatan_penilaian' => $catatan === '' || $catatan === null ? null : $catatan]);
            }

            Presensi::where('kode_sesi', $sesi->kode_sesi)->update(['status_bintang' => false]);
            if (!empty($data['id_siswa_bintang'])) {
                Presensi::where('kode_sesi', $sesi->kode_sesi)
                    ->where('id_siswa', (string) $data['id_siswa_bintang'])
                    ->where('status_kehadiran', 'hadir')
                    ->update(['status_bintang' => true]);
            }
        });

        return redirect()->route('guru.presensi.rekap', $sesi->kode_sesi)
            ->with('success', 'Rekap presensi, nilai, bintang, dan laporan harian berhasil disimpan.');
    }

    public function adminIndex(Request $request)
    {
        $filters = $request->validate([
            'tanggal' => ['nullable', 'date'],
            'id_guru' => ['nullable', 'string', Rule::exists('pengguna', 'id_pengguna')->where('kode_tipe_pengguna', MasterReferensi::PERAN_GURU)],
        ]);
        $tanggal = $filters['tanggal'] ?? now()->toDateString();

        $sesiQuery = SesiPresensi::siswaSessions()
            ->with(['guru', 'kelas', 'jenjang', 'tingkatKelas', 'mapel', 'presensi.siswa'])
            ->whereNotNull('kode_jenjang')
            ->whereNotNull('kode_tingkat_kelas')
            ->whereNotNull('kode_mapel')
            ->orderByDesc('tanggal_sesi')
            ->orderByDesc('kode_sesi');

        $sesiQuery->whereDate('tanggal_sesi', $tanggal);
        if (!empty($filters['id_guru'])) {
            $sesiQuery->where('id_guru', $filters['id_guru']);
        }

        $sesiPresensi = $sesiQuery->paginate(25)->withQueryString();
        $guruList = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_GURU)
            ->orderBy('nama_pengguna')
            ->get(['id_pengguna', 'nama_pengguna']);

        $checkIns = Presensi::with('sesi:kode_sesi,judul_sesi')
            ->whereHas('sesi', fn ($q) => $q->whereNotNull('token_sesi'))
            ->whereDate('waktu_scan', $tanggal)
            ->orderBy('waktu_scan')
            ->get()
            ->groupBy('id_siswa');

        $mentorKehadiran = $guruList
            ->when(!empty($filters['id_guru']), fn ($gurus) => $gurus->where('id_pengguna', $filters['id_guru']))
            ->map(function (User $guru) use ($checkIns): array {
                $records = $checkIns->get($guru->id_pengguna, collect());
                $pertama = $records->first();

                return [
                    'nama' => $guru->nama_pengguna,
                    'status' => $pertama
                        ? ($records->contains(fn (Presensi $record) => $record->status_kehadiran === Presensi::STATUS_HADIR)
                            ? 'Hadir'
                            : 'Terlambat')
                        : 'Belum check-in',
                    'waktu' => $pertama?->waktu_scan?->format('H:i:s'),
                    'sesi' => $records->pluck('sesi.judul_sesi')->filter()->unique()->implode(', '),
                ];
            });

        return view('admin.laporan-harian.index', compact('sesiPresensi', 'guruList', 'mentorKehadiran', 'tanggal'));
    }

    public function adminExport(Request $request, DailyAttendanceWorkbookExport $export)
    {
        $data = $request->validate(['tanggal' => ['nullable', 'date']]);
        $tanggal = $data['tanggal'] ?? now()->toDateString();

        $mentorRows = [[
            'Tanggal',
            'Nama Mentor/Guru',
            'Email',
            'Status Kehadiran',
            'Waktu Check-in',
            'Sesi Check-in',
        ]];

        $checkIns = Presensi::with(['sesi:kode_sesi,judul_sesi', 'siswa:id_pengguna,nama_pengguna,email'])
            ->whereHas('sesi', fn ($q) => $q->whereNotNull('token_sesi'))
            ->whereDate('waktu_scan', $tanggal)
            ->orderBy('waktu_scan')
            ->get()
            ->groupBy('id_siswa');

        User::where('kode_tipe_pengguna', MasterReferensi::PERAN_GURU)
            ->orderBy('nama_pengguna')
            ->get(['id_pengguna', 'nama_pengguna', 'email'])
            ->each(function (User $guru) use ($checkIns, $tanggal, &$mentorRows): void {
                $records = $checkIns->get($guru->id_pengguna, collect());
                $pertama = $records->first();
                $sesi = $records->pluck('sesi.judul_sesi')->filter()->unique()->implode(', ');

                $mentorRows[] = [
                    $tanggal,
                    $guru->nama_pengguna,
                    $guru->email,
                    $pertama
                        ? ($records->contains(fn (Presensi $record) => $record->status_kehadiran === Presensi::STATUS_HADIR)
                            ? 'Hadir'
                            : 'Terlambat')
                        : 'Belum check-in',
                    $pertama?->waktu_scan?->format('H:i:s') ?? '',
                    $sesi,
                ];
            });

        $studentRows = [[
            'Tanggal',
            'Guru Sesi',
            'Nama Kelas',
            'Deskripsi Kelas',
            'Jenjang',
            'Tingkat Kelas',
            'Mata Pelajaran',
            'Nama Siswa',
            'NISN',
            'Status Presensi',
            'Waktu Scan',
            'Nilai',
            'Catatan Penilaian',
            'Bintang Hari Ini',
        ]];
        $statusLabels = [
            'hadir' => 'Hadir',
            'terlambat' => 'Terlambat',
            'izin' => 'Izin',
            'sakit' => 'Sakit',
            'alpha' => 'Alpha',
            'belum_absen' => 'Belum absen',
        ];

        SesiPresensi::siswaSessions()
            ->with([
                'guru:id_pengguna,nama_pengguna',
                'kelas:kode_kelas,nama_kelas,deskripsi_kelas',
                'jenjang:kode_referensi,nama_referensi',
                'tingkatKelas:kode_tingkat_kelas,nama_tingkat_kelas',
                'mapel:kode_mapel,nama_mapel',
                'presensi.siswa:id_pengguna,nama_pengguna,nisn',
            ])
            ->whereDate('tanggal_sesi', $tanggal)
            ->whereNotNull('kode_jenjang')
            ->whereNotNull('kode_tingkat_kelas')
            ->whereNotNull('kode_mapel')
            ->orderBy('id_guru')
            ->orderBy('kode_jenjang')
            ->orderBy('kode_tingkat_kelas')
            ->orderBy('kode_mapel')
            ->get()
            ->each(function (SesiPresensi $sesi) use ($tanggal, $statusLabels, &$studentRows): void {
                foreach ($sesi->presensi as $record) {
                    $studentRows[] = [
                        $tanggal,
                        $sesi->guru?->nama_pengguna ?? '',
                        $sesi->kelas?->nama_tampilan ?? '',
                        $sesi->kelas?->deskripsi_kelas ?? '',
                        $sesi->jenjang?->nama_referensi ?? '',
                        $sesi->tingkatKelas?->nama_tingkat_kelas ?? '',
                        $sesi->mapel?->nama_mapel ?? '',
                        $record->siswa?->nama_pengguna ?? '',
                        $record->siswa?->nisn ?? '',
                        $statusLabels[$record->status_kehadiran] ?? $record->status_kehadiran,
                        $record->waktu_scan?->format('H:i:s') ?? '',
                        $record->nilai_harian_final !== null
                            ? (float) $record->nilai_harian_final
                            : ($record->nilai_presensi !== null ? (float) $record->nilai_presensi : ''),
                        $record->catatan_penilaian ?? '',
                        $record->status_bintang ? 'Ya' : '',
                    ];
                }
            });

        return $export->download(
            $mentorRows,
            $studentRows,
            'rekap-presensi-harian-' . $tanggal . '.xlsx'
        );
    }

    private function sesiGuru(Request $request, string $id): SesiPresensi
    {
        $sesi = SesiPresensi::with(['kelas', 'jenjang', 'tingkatKelas', 'mapel'])->findOrFail($id);
        $guru = $request->user();

        abort_unless($guru->isGuru() && (string) $guru->id_pengguna === (string) $sesi->id_guru, 403);
        abort_if(!$sesi->kode_jenjang || !$sesi->kode_tingkat_kelas || !$sesi->kode_mapel, 404);

        return $sesi;
    }
}
