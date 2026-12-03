<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Kelas;
use App\Models\MasterReferensi;
use App\Models\TingkatKelas;
use App\Models\User;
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

            return $kelas;
        });

        return response()->json([
            'success' => true,
            'message' => 'Kelas berhasil dibuat. Tambahkan jadwal mengajar agar presensi dibuat otomatis.',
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
            'tahun_ajaran' => ['required', 'string', 'max:10'],
            'deskripsi_kelas' => ['nullable', 'string', 'max:5000'],
        ];

        $uniqueTingkat = Rule::unique('kelas', 'kode_tingkat_kelas')
            ->where(fn ($query) => $query->where('tahun_ajaran', $request->input('tahun_ajaran')));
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

        $data = $request->validate($rules, [
            'nama_kelas.required' => 'Nama kelas wajib diisi.',
            'nama_kelas.max' => 'Nama kelas maksimal 50 karakter.',
            'kode_jenjang.required' => 'Jenjang wajib dipilih sebagai acuan tingkat kelas.',
            'kode_jenjang.exists' => 'Jenjang tidak valid.',
            'kode_tingkat_kelas.required' => 'Tingkat kelas wajib dipilih.',
            'kode_tingkat_kelas.exists' => 'Pilih tingkat kelas aktif yang sesuai dengan jenjang.',
            'kode_tingkat_kelas.unique' => 'Kelas untuk tingkat dan tahun ajaran ini sudah dibuat.',
            'tahun_ajaran.required' => 'Tahun ajaran wajib dipilih.',
            'id_guru.required' => 'Guru pengampu wajib dipilih.',
            'id_guru.exists' => 'Guru pengampu tidak ditemukan.',
        ]);

        $data['deskripsi_kelas'] = filled($data['deskripsi_kelas'] ?? null) ? trim($data['deskripsi_kelas']) : null;
        $data['nama_kelas'] = trim($data['nama_kelas']);
        $data['tahun_ajaran'] = trim($data['tahun_ajaran']);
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
            'peserta' => $peserta,
            'guru' => $k->relationLoaded('guru')
                ? $k->guru->map(fn ($g) => ['id_pengguna' => $g->id_pengguna, 'nama_pengguna' => $g->nama_pengguna])->values()
                : [],
        ];
    }
}
