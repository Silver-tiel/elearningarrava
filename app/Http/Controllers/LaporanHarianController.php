<?php

namespace App\Http\Controllers;

use App\Models\LaporanHarian;
use App\Models\PresensiSiswa;
use App\Models\SesiPresensi;
use App\Models\User;
use App\Services\PresensiSiswaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class LaporanHarianController extends Controller
{
    public function index()
    {
        return redirect()->route('guru.presensi.index', ['tab' => 'pelaporan']);
    }

    public function edit(Request $request, int $id, PresensiSiswaService $presensiSiswaService)
    {
        $sesi = $this->sesiGuru($request, $id);
        $sesi->load(['jenjang', 'tingkatKelas', 'mapel', 'presensiSiswa.siswa']);
        $hadir = $sesi->presensiSiswa
            ->where('status', 'hadir')
            ->sortBy(fn (PresensiSiswa $presensi) => $presensi->siswa?->nama);
        $laporan = $sesi->laporanHarian()->with('mapel')->first();
        $ringkasan = $presensiSiswaService->ringkasan($sesi);

        return view('guru.laporan-harian.edit', compact('sesi', 'hadir', 'laporan', 'ringkasan'));
    }

    public function update(Request $request, int $id)
    {
        $sesi = $this->sesiGuru($request, $id);
        abort_if(! $sesi->id_mapel, 404);

        $data = $request->validate([
            'waktu_mulai' => ['required', 'date_format:H:i'],
            'waktu_selesai' => ['required', 'date_format:H:i', 'after:waktu_mulai'],
            'id_siswa_bintang' => [
                'nullable',
                'integer',
                Rule::exists('presensi_siswa', 'id_siswa')->where(fn ($query) => $query
                    ->where('id_sesi_presensi', $sesi->id_sesi)
                    ->where('status', 'hadir')),
            ],
        ], [
            'waktu_mulai.required' => 'Jam mulai wajib diisi.',
            'waktu_selesai.required' => 'Jam selesai wajib diisi.',
            'waktu_selesai.after' => 'Jam selesai harus setelah jam mulai.',
            'id_siswa_bintang.exists' => 'Siswa bintang harus merupakan siswa yang hadir pada sesi ini.',
        ]);

        DB::transaction(function () use ($data, $request, $sesi) {
            LaporanHarian::updateOrCreate(
                ['id_sesi_presensi' => $sesi->id_sesi],
                [
                    'id_sesi' => $sesi->id_sesi,
                    'id_guru' => $request->user()->id_user,
                    'id_mapel' => $sesi->id_mapel,
                    'waktu_mulai' => $data['waktu_mulai'],
                    'waktu_selesai' => $data['waktu_selesai'],
                    'kelas_berlaku_dari' => null,
                    'kelas_berlaku_sampai' => null,
                ]
            );

            PresensiSiswa::where('id_sesi_presensi', $sesi->id_sesi)->update(['is_bintang' => false]);
            if (! empty($data['id_siswa_bintang'])) {
                PresensiSiswa::where('id_sesi_presensi', $sesi->id_sesi)
                    ->where('id_siswa', $data['id_siswa_bintang'])
                    ->where('status', 'hadir')
                    ->update(['is_bintang' => true]);
            }
        });

        return redirect()->route('guru.presensi.index', ['tab' => 'pelaporan'])
            ->with('success', 'Laporan harian dan rekap presensi berhasil disimpan.');
    }

    public function adminIndex(Request $request)
    {
        $request->validate([
            'tanggal' => ['nullable', 'date'],
            'id_guru' => ['nullable', 'integer', Rule::exists('user', 'id_user')->where('id_tipeuser', 2)],
        ]);

        $laporanQuery = LaporanHarian::with([
            'guru',
            'mapel',
            'sesi.jenjang',
            'sesi.tingkatKelas',
            'sesi.presensiSiswa.siswa',
        ])->orderByDesc('created_at');

        if ($request->filled('tanggal')) {
            $laporanQuery->whereHas('sesi', fn ($query) => $query->whereDate('tanggal', $request->query('tanggal')));
        }
        if ($request->filled('id_guru')) {
            $laporanQuery->where('id_guru', $request->query('id_guru'));
        }

        $laporan = $laporanQuery->paginate(25)->withQueryString();
        $guruList = User::where('id_tipeuser', 2)->orderBy('nama')->get(['id_user', 'nama']);

        return view('admin.laporan-harian.index', compact('laporan', 'guruList'));
    }

    private function sesiGuru(Request $request, int $id): SesiPresensi
    {
        $sesi = SesiPresensi::with(['jenjang', 'tingkatKelas', 'mapel'])->findOrFail($id);
        $guru = $request->user();

        abort_unless($guru->isGuru() && (int) $guru->id_user === (int) $sesi->id_guru, 403);
        abort_if(! $sesi->id_jenjang || ! $sesi->id_tingkat_kelas || ! $sesi->id_mapel, 404);

        return $sesi;
    }
}
