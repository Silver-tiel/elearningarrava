<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Kelas;
use App\Models\MasterReferensi;
use App\Models\SesiPresensi;
use App\Models\TingkatKelas;
use App\Models\User;
use App\Services\PresensiSiswaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * API aplikasi mobile untuk kelas berjadwal (padanan halaman admin "Kelas" di web).
 * Peserta kelas = siswa aktif pada tingkat kelas.
 * Hanya admin.
 */
class KelasApiController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::authorize('kelola-sistem');

        $data = Kelas::with(['jenjang', 'tingkatKelas', 'guru:id_pengguna,nama_pengguna'])
            ->orderByDesc('status_aktif')
            ->orderBy('nama_kelas')
            ->get()
            ->map(fn (Kelas $k) => $this->format($k, $k->anggota()->count()));

        return response()->json(['success' => true, 'data' => $data]);
    }

    /** Pilihan untuk formulir: jenjang dan daftar guru. */
    public function options(): JsonResponse
    {
        Gate::authorize('kelola-sistem');

        return response()->json([
            'success' => true,
            'data' => [
                'jenjang' => MasterReferensi::jenjang()->get()->map(fn ($j) => [
                    'kode_jenjang' => $j->kode_referensi,
                    'nama' => $j->nama_referensi,
                ])->values(),
                'tingkat_kelas' => TingkatKelas::with('jenjang')
                    ->where('status_aktif', true)
                    ->whereDoesntHave('kelas')
                    ->orderBy('urutan_tingkat')
                    ->get()
                    ->map(fn (TingkatKelas $tingkat) => [
                        'kode_tingkat_kelas' => $tingkat->kode_tingkat_kelas,
                        'kode_jenjang' => $tingkat->kode_jenjang,
                        'nama_tingkat_kelas' => $tingkat->nama_tingkat_kelas,
                        'jenjang' => $tingkat->jenjang?->nama_referensi,
                    ])->values(),
                'guru' => User::where('kode_tipe_pengguna', MasterReferensi::PERAN_GURU)
                    ->orderBy('nama_pengguna')
                    ->get(['id_pengguna', 'nama_pengguna'])
                    ->map(fn ($g) => [
                        'id_pengguna' => $g->id_pengguna,
                        'nama_pengguna' => $g->nama_pengguna,
                    ])->values(),
                'hari' => collect(Kelas::HARI)->map(fn ($nama, $angka) => ['angka' => (int) $angka, 'nama' => $nama])->values(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('kelola-sistem');

        $data = $this->validasi($request);
        $idGuru = (string) $data['id_guru'];
        unset($data['id_guru']);

        $kelas = DB::transaction(function () use ($data, $idGuru) {
            $kelas = Kelas::create($data + ['status_aktif' => true]);
            $kelas->guru()->sync([$idGuru]);

            if ($kelas->aktifHariIni()) {
                $sesi = SesiPresensi::create([
                    'kode_kelas' => $kelas->kode_kelas,
                    'kode_jenjang' => $kelas->kode_jenjang,
                    'kode_tingkat_kelas' => $kelas->kode_tingkat_kelas,
                    'kode_mapel' => null,
                    'id_guru' => $idGuru,
                    'judul_sesi' => $kelas->nama_kelas,
                    'tanggal_sesi' => now()->toDateString(),
                    'batas_tepat_waktu' => $kelas->batasPada(now()),
                    'status_sesi' => SesiPresensi::STATUS_BUKA,
                ]);
                if ($sesi->kode_jenjang && $sesi->kode_tingkat_kelas) {
                    app(PresensiSiswaService::class)->sinkronkan($sesi);
                }
            }

            return $kelas;
        });

        return response()->json([
            'success' => true,
            'message' => 'Kelas berhasil dibuat.',
            'data' => $this->format($kelas->load(['jenjang', 'tingkatKelas', 'guru:id_pengguna,nama_pengguna']), $kelas->anggota()->count()),
        ], 201);
    }

    public function update(Request $request, $id): JsonResponse
    {
        Gate::authorize('kelola-sistem');

        $kelas = Kelas::findOrFail($id);
        $data = $this->validasi($request, $kelas);
        $data['status_aktif'] = $request->boolean('status_aktif', $request->boolean('aktif', (bool) $kelas->status_aktif));
        $kelas->update($data);
        $kelas->refresh();

        return response()->json([
            'success' => true,
            'message' => 'Data kelas diperbarui.',
            'data' => $this->format($kelas->load(['jenjang', 'tingkatKelas', 'guru:id_pengguna,nama_pengguna']), $kelas->anggota()->count()),
        ]);
    }

    public function tambahGuru(Request $request, $id): JsonResponse
    {
        Gate::authorize('kelola-sistem');

        $kelas = Kelas::findOrFail($id);
        $request->validate(
            [
                'id_guru' => [
                    'required',
                    'string',
                    Rule::exists('pengguna', 'id_pengguna')->where(fn ($query) => $query->where('kode_tipe_pengguna', MasterReferensi::PERAN_GURU)),
                ],
            ],
            ['id_guru.required' => 'Pilih guru terlebih dahulu.']
        );

        $guru = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_GURU)->findOrFail($request->input('id_guru'));
        $kelas->guru()->syncWithoutDetaching([$guru->id_pengguna]);

        return response()->json([
            'success' => true,
            'message' => $guru->nama_pengguna . ' ditugaskan ke kelas ini.',
            'data' => $this->format($kelas->load(['jenjang', 'tingkatKelas', 'guru:id_pengguna,nama_pengguna']), $kelas->anggota()->count()),
        ]);
    }

    public function hapusGuru($id, $guru): JsonResponse
    {
        Gate::authorize('kelola-sistem');

        $kelas = Kelas::findOrFail($id);
        if ($kelas->guru()->count() <= 1) {
            return response()->json([
                'success' => false,
                'message' => 'Kelas harus memiliki minimal satu guru pengampu.',
            ], 422);
        }

        $kelas->guru()->detach((string) $guru);

        return response()->json([
            'success' => true,
            'message' => 'Penugasan guru dicabut.',
            'data' => $this->format($kelas->load(['jenjang', 'tingkatKelas', 'guru:id_pengguna,nama_pengguna']), $kelas->anggota()->count()),
        ]);
    }

    private function validasi(Request $request, ?Kelas $kelas = null): array
    {
        $request->merge([
            'nama_kelas' => $request->input('nama_kelas') ?? $request->input('nama'),
            'kode_jenjang' => $request->input('kode_jenjang') ?? $request->input('id_jenjang'),
            'kode_tingkat_kelas' => $request->input('kode_tingkat_kelas') ?? $request->input('id_tingkat_kelas'),
            'deskripsi_kelas' => $request->input('deskripsi_kelas') ?? $request->input('deskripsi'),
            'hari_jadwal' => $request->input('hari_jadwal') ?? $request->input('hari'),
        ]);

        $rules = [
            'nama_kelas' => ['required', 'string', 'max:50'],
            'kode_jenjang' => ['required', 'string', Rule::exists('master_referensi', 'kode_referensi')->where('grup_referensi', 'jenjang')],
            'kode_tingkat_kelas' => [
                'required',
                'string',
                Rule::exists('tingkat_kelas', 'kode_tingkat_kelas')->where(function ($query) use ($request, $kelas) {
                    $query->where('kode_jenjang', $request->input('kode_jenjang'))
                        ->where(function ($aktif) use ($kelas) {
                            $aktif->where('status_aktif', true);
                            if ($kelas && $kelas->kode_tingkat_kelas) {
                                $aktif->orWhere('kode_tingkat_kelas', $kelas->kode_tingkat_kelas);
                            }
                        });
                }),
            ],
            'tahun_ajaran' => ['nullable', 'string', 'max:20'],
            'deskripsi_kelas' => ['nullable', 'string', 'max:5000'],
            'hari_jadwal' => ['nullable', 'array'],
            'hari_jadwal.*' => ['integer', 'between:1,7'],
            'berlaku_dari' => ['nullable', 'date'],
            'berlaku_sampai' => ['nullable', 'date', 'after_or_equal:berlaku_dari'],
            'jam_batas' => ['nullable', 'date_format:H:i'],
            'jam_tutup_presensi' => ['nullable', 'date_format:H:i'],
        ];

        $uniqueTingkat = Rule::unique('kelas', 'kode_tingkat_kelas');
        if ($kelas) {
            $uniqueTingkat->ignore($kelas->kode_kelas, 'kode_kelas');
        }
        $rules['kode_tingkat_kelas'][] = $uniqueTingkat;

        if (! $kelas) {
            $rules['id_guru'] = [
                'required',
                'string',
                Rule::exists('pengguna', 'id_pengguna')->where(fn ($query) => $query->where('kode_tipe_pengguna', MasterReferensi::PERAN_GURU)),
            ];
        }

        $today = now()->toDateString();
        $isExistingDari = $kelas && $kelas->berlaku_dari
            && $kelas->berlaku_dari->toDateString() === $request->input('berlaku_dari');
        if (! $isExistingDari && $request->filled('berlaku_dari')) {
            $rules['berlaku_dari'][] = 'after_or_equal:' . $today;
        }

        $isExistingSampai = $kelas && $kelas->berlaku_sampai
            && $kelas->berlaku_sampai->toDateString() === $request->input('berlaku_sampai');
        if (! $isExistingSampai && $request->filled('berlaku_sampai')) {
            $rules['berlaku_sampai'][] = 'after_or_equal:' . $today;
        }

        $data = $request->validate($rules, [
            'nama_kelas.required' => 'Nama kelas wajib diisi.',
            'nama_kelas.max' => 'Nama kelas maksimal 50 karakter.',
            'kode_jenjang.required' => 'Jenjang wajib dipilih sebagai acuan tingkat kelas.',
            'kode_jenjang.exists' => 'Jenjang tidak valid.',
            'kode_tingkat_kelas.required' => 'Tingkat kelas wajib dipilih.',
            'kode_tingkat_kelas.exists' => 'Pilih tingkat kelas aktif yang sesuai dengan jenjang.',
            'kode_tingkat_kelas.unique' => 'Kelas untuk tingkat ini sudah dibuat.',
            'id_guru.required' => 'Guru pengampu wajib dipilih.',
            'id_guru.exists' => 'Guru pengampu tidak ditemukan.',
            'hari_jadwal.*.between' => 'Hari tidak valid.',
            'berlaku_dari.after_or_equal' => 'Tanggal mulai berlaku tidak boleh tanggal yang sudah lewat.',
            'berlaku_sampai.after_or_equal' => 'Tanggal akhir berlaku tidak boleh tanggal yang sudah lewat atau sebelum tanggal mulai berlaku.',
            'jam_batas.date_format' => 'Format batas tepat waktu harus JJ:MM, misalnya 08:15.',
            'jam_tutup_presensi.date_format' => 'Format jam tutup presensi harus JJ:MM, misalnya 15:30.',
        ]);

        $hari = collect($data['hari_jadwal'] ?? [])->map(fn ($h) => (int) $h)->unique()->sort()->values();
        $data['hari_jadwal'] = $hari->isEmpty() ? null : $hari->implode(',');
        $data['berlaku_dari'] = $data['berlaku_dari'] ?? null;
        $data['berlaku_sampai'] = $data['berlaku_sampai'] ?? null;
        $data['jam_batas'] = $data['jam_batas'] ?? null;
        $data['jam_tutup_presensi'] = $data['jam_tutup_presensi'] ?? null;
        $data['deskripsi_kelas'] = filled($data['deskripsi_kelas'] ?? null) ? trim($data['deskripsi_kelas']) : null;
        $data['nama_kelas'] = trim($data['nama_kelas']);
        $tingkatKelas = TingkatKelas::findOrFail((string) $data['kode_tingkat_kelas']);
        $data['kode_jenjang'] = (string) $tingkatKelas->kode_jenjang;

        return $data;
    }

    private function format(Kelas $k, ?int $peserta = null): array
    {
        return [
            'kode_kelas' => $k->kode_kelas,
            'nama_kelas' => $k->nama_kelas,
            'kode_jenjang' => $k->kode_jenjang,
            'kode_tingkat_kelas' => $k->kode_tingkat_kelas,
            'jenjang' => $k->jenjang?->nama_referensi,
            'tingkat_kelas' => $k->tingkatKelas?->nama_tingkat_kelas,
            'tahun_ajaran' => $k->tahun_ajaran,
            'deskripsi_kelas' => $k->deskripsi_kelas,
            'status_aktif' => (bool) $k->status_aktif,
            'hari_jadwal' => $k->hariAktif(),
            'berlaku_dari' => $k->berlaku_dari?->toDateString(),
            'berlaku_sampai' => $k->berlaku_sampai?->toDateString(),
            'jam_batas' => $k->jam_batas ? substr((string) $k->jam_batas, 0, 5) : null,
            'jam_tutup_presensi' => $k->jam_tutup_presensi ? substr((string) $k->jam_tutup_presensi, 0, 5) : null,
            'jadwal' => $k->ringkasJadwal(),
            'aktif_hari_ini' => $k->aktifHariIni(),
            'peserta' => $peserta,
            'guru' => $k->relationLoaded('guru')
                ? $k->guru->map(fn ($g) => ['id_pengguna' => $g->id_pengguna, 'nama_pengguna' => $g->nama_pengguna])->values()
                : [],
        ];
    }
}
