<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Jenjang;
use App\Models\Kelas;
use App\Models\SesiPresensi;
use App\Models\TingkatKelas;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * API aplikasi mobile untuk kelas berjadwal (padanan halaman admin "Kelas" di web).
 * Peserta kelas = siswa aktif pada tingkat kelas; sesi presensi dibuat otomatis pada hari aktif.
 * Hanya admin.
 */
class KelasApiController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::authorize('kelola-sistem');

        $data = Kelas::with(['jenjang', 'tingkatKelas', 'guru:id_user,nama'])
            ->orderByDesc('aktif')
            ->orderBy('nama')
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
                'jenjang' => Jenjang::orderBy('id_jenjang')->get()->map(fn ($j) => [
                    'id_jenjang' => (int) $j->id_jenjang,
                    'nama' => $j->nama_tipe,
                ])->values(),
                'tingkat_kelas' => TingkatKelas::with('jenjang')
                    ->where('aktif', true)
                    ->whereDoesntHave('kelas')
                    ->orderBy('urutan')
                    ->get()
                    ->map(fn (TingkatKelas $tingkat) => [
                        'id_tingkat' => (int) $tingkat->id_tingkat,
                        'id_jenjang' => (int) $tingkat->id_jenjang,
                        'nama' => $tingkat->nama,
                        'jenjang' => $tingkat->jenjang?->nama_tipe,
                    ])->values(),
                'guru' => User::where('id_tipeuser', 2)->orderBy('nama')->get(['id_user', 'nama'])->map(fn ($g) => [
                    'id_user' => (int) $g->id_user,
                    'nama' => $g->nama,
                ])->values(),
                'hari' => collect(Kelas::HARI)->map(fn ($nama, $angka) => ['angka' => (int) $angka, 'nama' => $nama])->values(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('kelola-sistem');

        $data = $this->validasi($request);
        $idGuru = (int) $data['id_guru'];
        unset($data['id_guru']);

        $kelas = DB::transaction(function () use ($data, $idGuru) {
            $kelas = Kelas::create($data + ['aktif' => true]);
            $kelas->guru()->sync([$idGuru]);

            return $kelas;
        });

        // Sesi presensi hari ini dibuat otomatis bila kelas aktif hari ini.
        $sesi = SesiPresensi::pastikanUntuk($kelas, now(), $request->user()->id_user);

        return response()->json([
            'success' => true,
            'message' => 'Kelas berhasil dibuat. ' . ($sesi
                ? 'Sesi presensi hari ini sudah siap dipindai.'
                : 'Sesi presensi dibuat otomatis pada hari aktif kelas.'),
            'data' => $this->format($kelas->load(['jenjang', 'tingkatKelas', 'guru:id_user,nama']), $kelas->anggota()->count()),
        ], 201);
    }

    public function update(Request $request, $id): JsonResponse
    {
        Gate::authorize('kelola-sistem');

        $kelas = Kelas::findOrFail($id);
        $data = $this->validasi($request, $kelas);
        $data['aktif'] = $request->boolean('aktif', (bool) $kelas->aktif);
        $kelas->update($data);
        $kelas->refresh();

        // Samakan dengan web: pastikan sesi hari ini ada & sinkronkan jam batas sesi otomatis hari ini.
        $sesi = SesiPresensi::pastikanUntuk($kelas, now(), $request->user()->id_user);
        if ($sesi && $sesi->kunci_otomatis) {
            $sesi->update(['batas_tepat_waktu' => $kelas->batasPada(now())]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Data kelas diperbarui.',
            'data' => $this->format($kelas->load(['jenjang', 'tingkatKelas', 'guru:id_user,nama']), $kelas->anggota()->count()),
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
                    'integer',
                    Rule::exists('user', 'id_user')->where(fn ($query) => $query->where('id_tipeuser', 2)),
                ],
            ],
            ['id_guru.required' => 'Pilih guru terlebih dahulu.']
        );

        $guru = User::where('id_tipeuser', 2)->find($request->input('id_guru'));
        $kelas->guru()->syncWithoutDetaching([$guru->id_user]);

        return response()->json([
            'success' => true,
            'message' => $guru->nama . ' ditugaskan ke kelas ini.',
            'data' => $this->format($kelas->load(['jenjang', 'tingkatKelas', 'guru:id_user,nama']), $kelas->anggota()->count()),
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

        $kelas->guru()->detach((int) $guru);

        return response()->json([
            'success' => true,
            'message' => 'Penugasan guru dicabut.',
            'data' => $this->format($kelas->load(['jenjang', 'tingkatKelas', 'guru:id_user,nama']), $kelas->anggota()->count()),
        ]);
    }

    private function validasi(Request $request, ?Kelas $kelas = null): array
    {
        $rules = [
            'nama' => ['required', 'string', 'max:255'],
            'id_jenjang' => ['required', 'integer', 'exists:jenjang,id_jenjang'],
            'id_tingkat_kelas' => [
                'required',
                'integer',
                Rule::exists('tingkat_kelas', 'id_tingkat')->where(function ($query) use ($request, $kelas) {
                    $query->where('id_jenjang', $request->input('id_jenjang'))
                        ->where(function ($aktif) use ($kelas) {
                            $aktif->where('aktif', true);
                            if ($kelas && $kelas->id_tingkat_kelas) {
                                $aktif->orWhere('id_tingkat', $kelas->id_tingkat_kelas);
                            }
                        });
                }),
            ],
            'tahun_ajaran' => ['nullable', 'string', 'max:20'],
            'deskripsi' => ['nullable', 'string', 'max:5000'],
            'hari' => ['nullable', 'array'],
            'hari.*' => ['integer', 'between:1,7'],
            'berlaku_dari' => ['nullable', 'date'],
            'berlaku_sampai' => ['nullable', 'date', 'after_or_equal:berlaku_dari'],
            'jam_batas' => ['nullable', 'date_format:H:i'],
            'jam_tutup_presensi' => ['nullable', 'date_format:H:i'],
        ];

        $uniqueTingkat = Rule::unique('kelas', 'id_tingkat_kelas');
        if ($kelas) {
            $uniqueTingkat->ignore($kelas->id_kelas, 'id_kelas');
        }
        $rules['id_tingkat_kelas'][] = $uniqueTingkat;

        if (!$kelas) {
            $rules['id_guru'] = [
                'required',
                'integer',
                Rule::exists('user', 'id_user')->where(fn ($query) => $query->where('id_tipeuser', 2)),
            ];
        }

        $today = now()->toDateString();
        $isExistingDari = $kelas && $kelas->berlaku_dari
            && $kelas->berlaku_dari->toDateString() === $request->input('berlaku_dari');
        if (!$isExistingDari && $request->filled('berlaku_dari')) {
            $rules['berlaku_dari'][] = 'after_or_equal:' . $today;
        }

        $isExistingSampai = $kelas && $kelas->berlaku_sampai
            && $kelas->berlaku_sampai->toDateString() === $request->input('berlaku_sampai');
        if (!$isExistingSampai && $request->filled('berlaku_sampai')) {
            $rules['berlaku_sampai'][] = 'after_or_equal:' . $today;
        }

        $data = $request->validate($rules, [
            'nama.required' => 'Nama kelas wajib diisi.',
            'nama.max' => 'Nama kelas maksimal 255 karakter.',
            'id_jenjang.required' => 'Jenjang wajib dipilih sebagai acuan tingkat kelas.',
            'id_jenjang.exists' => 'Jenjang tidak valid.',
            'id_tingkat_kelas.required' => 'Tingkat kelas wajib dipilih.',
            'id_tingkat_kelas.exists' => 'Pilih tingkat kelas aktif yang sesuai dengan jenjang.',
            'id_tingkat_kelas.unique' => 'Kelas untuk tingkat ini sudah dibuat.',
            'id_guru.required' => 'Guru pengampu wajib dipilih.',
            'id_guru.exists' => 'Guru pengampu tidak ditemukan.',
            'hari.*.between' => 'Hari tidak valid.',
            'berlaku_dari.after_or_equal' => 'Tanggal mulai berlaku tidak boleh tanggal yang sudah lewat.',
            'berlaku_sampai.after_or_equal' => 'Tanggal akhir berlaku tidak boleh tanggal yang sudah lewat atau sebelum tanggal mulai berlaku.',
            'jam_batas.date_format' => 'Format batas tepat waktu harus JJ:MM, misalnya 08:15.',
            'jam_tutup_presensi.date_format' => 'Format jam tutup presensi harus JJ:MM, misalnya 15:30.',
        ]);

        // Hari disimpan sebagai CSV terurut; kosong = setiap hari (sama dengan versi web).
        $hari = collect($data['hari'] ?? [])->map(fn ($h) => (int) $h)->unique()->sort()->values();
        $data['hari'] = $hari->isEmpty() ? null : $hari->implode(',');
        $data['berlaku_dari'] = $data['berlaku_dari'] ?? null;
        $data['berlaku_sampai'] = $data['berlaku_sampai'] ?? null;
        $data['jam_batas'] = $data['jam_batas'] ?? null;
        $data['jam_tutup_presensi'] = $data['jam_tutup_presensi'] ?? null;
        $data['deskripsi'] = filled($data['deskripsi'] ?? null) ? trim($data['deskripsi']) : null;
        $data['nama'] = trim($data['nama']);
        $tingkatKelas = TingkatKelas::findOrFail((int) $data['id_tingkat_kelas']);
        $data['id_jenjang'] = (int) $tingkatKelas->id_jenjang;

        return $data;
    }

    private function format(Kelas $k, ?int $peserta = null): array
    {
        return [
            'id_kelas' => (int) $k->id_kelas,
            'nama' => $k->nama,
            'id_jenjang' => $k->id_jenjang !== null ? (int) $k->id_jenjang : null,
            'id_tingkat_kelas' => $k->id_tingkat_kelas !== null ? (int) $k->id_tingkat_kelas : null,
            'jenjang' => $k->jenjang?->nama_tipe,
            'tingkat_kelas' => $k->tingkatKelas?->nama,
            'tahun_ajaran' => $k->tahun_ajaran,
            'deskripsi' => $k->deskripsi,
            'aktif' => (bool) $k->aktif,
            'hari' => $k->hariAktif(),
            'berlaku_dari' => $k->berlaku_dari?->toDateString(),
            'berlaku_sampai' => $k->berlaku_sampai?->toDateString(),
            'jam_batas' => $k->jam_batas ? substr((string) $k->jam_batas, 0, 5) : null,
            'jam_tutup_presensi' => $k->jam_tutup_presensi ? substr((string) $k->jam_tutup_presensi, 0, 5) : null,
            'jadwal' => $k->ringkasJadwal(),
            'aktif_hari_ini' => $k->aktifHariIni(),
            'peserta' => $peserta,
            'guru' => $k->relationLoaded('guru')
                ? $k->guru->map(fn ($g) => ['id_user' => (int) $g->id_user, 'nama' => $g->nama])->values()
                : [],
        ];
    }
}
