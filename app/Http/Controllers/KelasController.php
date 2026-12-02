<?php

namespace App\Http\Controllers;

use App\Models\Kelas;
use App\Models\MasterReferensi;
use App\Models\SesiPresensi;
use App\Models\TingkatKelas;
use App\Models\User;
use App\Services\PresensiSiswaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class KelasController extends Controller
{
    public function index()
    {
        Gate::authorize('kelola-sistem');

        $kelasList = Kelas::with(['jenjang', 'tingkatKelas'])
            ->withCount('guru')
            ->orderByDesc('status_aktif')
            ->orderBy('nama_kelas')
            ->get();
        $kelasList->each(fn (Kelas $kelas) => $kelas->setAttribute('peserta_count', $kelas->anggota()->count()));

        return view('admin.kelas.index', [
            'kelasList' => $kelasList,
        ]);
    }

    public function store(Request $request)
    {
        Gate::authorize('kelola-sistem');

        $data = $this->validasiKelas($request);
        $idGuru = $data['id_guru'];
        unset($data['id_guru']);

        DB::transaction(function () use ($data, $idGuru) {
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
        });

        return redirect()->route('admin.kelas')->with('success', 'Kelas berhasil dibuat.');
    }

    public function show($id)
    {
        Gate::authorize('kelola-sistem');

        $kelas = Kelas::with(['jenjang', 'tingkatKelas', 'guru'])->findOrFail($id);

        $peserta = $kelas->anggota()->orderBy('nama_pengguna')->get(['id_pengguna', 'nama_pengguna']);

        $guruTersedia = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_GURU)
            ->whereNotIn('id_pengguna', $kelas->guru->pluck('id_pengguna'))
            ->orderBy('nama_pengguna')
            ->get(['id_pengguna', 'nama_pengguna']);

        return view('admin.kelas.show', [
            'kelas' => $kelas,
            'peserta' => $peserta,
            'guruTersedia' => $guruTersedia,
            'jenjangList' => MasterReferensi::jenjang()->get(),
            'tingkatKelasList' => TingkatKelas::with('jenjang')
                ->where(function ($query) use ($kelas) {
                    $query->where(function ($available) {
                        $available->where('status_aktif', true)->whereDoesntHave('kelas');
                    });
                    if ($kelas->kode_tingkat_kelas) {
                        $query->orWhere('kode_tingkat_kelas', $kelas->kode_tingkat_kelas);
                    }
                })
                ->orderBy('urutan_tingkat')
                ->get(),
        ]);
    }

    public function update(Request $request, $id)
    {
        Gate::authorize('kelola-sistem');

        $kelas = Kelas::findOrFail($id);
        $data = $this->validasiKelas($request, $kelas);
        $data['status_aktif'] = $request->boolean('status_aktif', $request->boolean('aktif', true));
        $kelas->update($data);
        $kelas->refresh();

        return back()->with('success', 'Data kelas diperbarui.');
    }

    public function destroy($id)
    {
        Gate::authorize('kelola-sistem');

        Kelas::findOrFail($id)->delete();

        return redirect()->route('admin.kelas')->with('success', 'Kelas dihapus.');
    }

    public function tambahGuru(Request $request, $id)
    {
        Gate::authorize('kelola-sistem');

        $kelas = Kelas::findOrFail($id);
        $request->validate(
            ['id_guru' => ['required', 'string']],
            ['id_guru.required' => 'Pilih guru terlebih dahulu.']
        );

        $guru = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_GURU)->find($request->input('id_guru'));
        if (!$guru) {
            return back()->withErrors(['id_guru' => 'Guru tidak ditemukan.']);
        }

        $kelas->guru()->syncWithoutDetaching([$guru->id_pengguna]);

        return back()->with('success', $guru->nama_pengguna . ' ditugaskan ke kelas ini.');
    }

    public function hapusGuru($id, $guru)
    {
        Gate::authorize('kelola-sistem');

        $kelas = Kelas::findOrFail($id);
        if ($kelas->guru()->count() <= 1) {
            return back()->withErrors(['id_guru' => 'Kelas harus memiliki minimal satu guru pengampu.']);
        }

        $kelas->guru()->detach((string) $guru);

        return back()->with('success', 'Penugasan guru dicabut.');
    }

    private function validasiKelas(Request $request, ?Kelas $kelas = null): array
    {
        $today = now()->toDateString();

        if (!$request->has('nama_kelas') && $request->has('nama')) {
            $request->merge(['nama_kelas' => $request->input('nama')]);
        }
        if (!$request->has('kode_jenjang') && $request->has('id_jenjang')) {
            $request->merge(['kode_jenjang' => $request->input('id_jenjang')]);
        }
        if (!$request->has('kode_tingkat_kelas') && $request->has('id_tingkat_kelas')) {
            $request->merge(['kode_tingkat_kelas' => $request->input('id_tingkat_kelas')]);
        }
        if (!$request->has('deskripsi_kelas') && $request->has('deskripsi')) {
            $request->merge(['deskripsi_kelas' => $request->input('deskripsi')]);
        }
        if (!$request->has('hari_jadwal') && $request->has('hari')) {
            $request->merge(['hari_jadwal' => $request->input('hari')]);
        }

        $rules = [
            'nama_kelas' => ['required', 'string', 'max:50'],
            'kode_jenjang' => ['required', 'string', Rule::exists('master_referensi', 'kode_referensi')->where('grup_referensi', MasterReferensi::GRUP_JENJANG)],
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
            'tahun_ajaran' => ['nullable', 'string', 'max:10'],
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

        if (!$kelas) {
            $rules['id_guru'] = [
                'required',
                'string',
                Rule::exists('pengguna', 'id_pengguna')->where(fn ($query) => $query->where('kode_tipe_pengguna', MasterReferensi::PERAN_GURU)),
            ];
        }

        $isExistingDari = $kelas && $kelas->berlaku_dari && $kelas->berlaku_dari->toDateString() === $request->input('berlaku_dari');
        if (!$isExistingDari && $request->filled('berlaku_dari')) {
            $rules['berlaku_dari'][] = 'after_or_equal:' . $today;
        }

        $isExistingSampai = $kelas && $kelas->berlaku_sampai && $kelas->berlaku_sampai->toDateString() === $request->input('berlaku_sampai');
        if (!$isExistingSampai && $request->filled('berlaku_sampai')) {
            $rules['berlaku_sampai'][] = 'after_or_equal:' . $today;
        }

        $data = $request->validate($rules, [
            'nama_kelas.required' => 'Nama kelas wajib diisi.',
            'nama_kelas.max' => 'Nama kelas maksimal 50 karakter.',
            'kode_jenjang.required' => 'Jenjang wajib dipilih sebagai acuan mata pelajaran kelas.',
            'kode_jenjang.exists' => 'Jenjang tidak valid.',
            'kode_tingkat_kelas.required' => 'Tingkat kelas wajib dipilih.',
            'kode_tingkat_kelas.exists' => 'Pilih tingkat kelas aktif yang sesuai dengan jenjang.',
            'kode_tingkat_kelas.unique' => 'Kelas untuk tingkat ini sudah dibuat. Setiap tingkat hanya memiliki satu kelas.',
            'id_guru.required' => 'Guru pengampu wajib dipilih.',
            'id_guru.exists' => 'Guru pengampu tidak ditemukan.',
            'hari_jadwal.*.between' => 'Hari tidak valid.',
            'berlaku_dari.date' => 'Tanggal mulai berlaku tidak valid.',
            'berlaku_dari.after_or_equal' => 'Tanggal mulai berlaku tidak boleh tanggal yang sudah lewat.',
            'berlaku_sampai.date' => 'Tanggal akhir berlaku tidak valid.',
            'berlaku_sampai.after_or_equal' => 'Tanggal akhir berlaku tidak boleh tanggal yang sudah lewat atau sebelum tanggal mulai berlaku.',
            'jam_batas.date_format' => 'Format batas tepat waktu harus JJ:MM, misalnya 08:15.',
        ]);

        $hari = collect($data['hari_jadwal'] ?? [])->map(fn ($h) => (int) $h)->unique()->sort()->values();
        $data['hari_jadwal'] = $hari->isEmpty() ? null : $hari->implode(',');
        $data['berlaku_dari'] = $data['berlaku_dari'] ?? null;
        $data['berlaku_sampai'] = $data['berlaku_sampai'] ?? null;
        $data['jam_batas'] = $data['jam_batas'] ?? null;
        $data['jam_tutup_presensi'] = $data['jam_tutup_presensi'] ?? null;
        $data['deskripsi_kelas'] = filled($data['deskripsi_kelas'] ?? null) ? trim($data['deskripsi_kelas']) : null;
        $data['nama_kelas'] = trim($data['nama_kelas']);
        $tingkatKelas = TingkatKelas::findOrFail($data['kode_tingkat_kelas']);
        $data['kode_jenjang'] = $tingkatKelas->kode_jenjang;

        return $data;
    }
}
