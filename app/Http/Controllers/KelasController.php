<?php

namespace App\Http\Controllers;

use App\Models\Kelas;
use App\Models\Mapel;
use App\Models\MasterReferensi;
use App\Models\TingkatKelas;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class KelasController extends Controller
{
    public function index()
    {
        Gate::authorize('kelola-sistem');

        return redirect()->route('guru.presensi.index', ['tab' => 'kelas']);
    }

    public function create()
    {
        Gate::authorize('kelola-sistem');

        return view('admin.kelas.create', [
            'jenjangList' => MasterReferensi::jenjang()->get(),
            'tingkatKelasList' => TingkatKelas::with('jenjang')
                ->where('status_aktif', true)
                ->orderBy('urutan_tingkat')
                ->get(),
            'guruList' => User::where('kode_tipe_pengguna', MasterReferensi::PERAN_GURU)
                ->orderBy('nama_pengguna')
                ->get(['id_pengguna', 'nama_pengguna']),
        ]);
    }

    public function store(Request $request)
    {
        Gate::authorize('kelola-sistem');

        $data = $this->validasiKelas($request);
        $idGuru = $data['id_guru'];
        unset($data['id_guru']);

        $kelas = DB::transaction(function () use ($data, $idGuru) {
            $kelas = Kelas::create($data + ['status_aktif' => true]);
            $kelas->guru()->sync([$idGuru]);

            return $kelas;
        });

        return redirect()
            ->route('admin.kelas.show', $kelas->kode_kelas)
            ->with('success', 'Kelas berhasil dibuat. Tambahkan jadwal mengajar guru agar presensi dibuat otomatis.');
    }

    public function show($id)
    {
        Gate::authorize('kelola-sistem');

        $kelas = Kelas::with([
            'jenjang',
            'tingkatKelas',
            'guru',
            'jadwalGuru.guru',
            'jadwalGuru.mapel',
        ])->findOrFail($id);

        $peserta = $kelas->anggota()->orderBy('nama_pengguna')->get(['id_pengguna', 'nama_pengguna']);

        $guruTersedia = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_GURU)
            ->whereNotIn('id_pengguna', $kelas->guru->pluck('id_pengguna'))
            ->orderBy('nama_pengguna')
            ->get(['id_pengguna', 'nama_pengguna']);

        return view('admin.kelas.show', [
            'kelas' => $kelas,
            'peserta' => $peserta,
            'guruTersedia' => $guruTersedia,
            'mapelList' => Mapel::forJenjang($kelas->kode_jenjang)->orderBy('nama_mapel')->get(),
            'jenjangList' => MasterReferensi::jenjang()->get(),
            'tingkatKelasList' => TingkatKelas::with('jenjang')
                ->where(function ($query) use ($kelas) {
                    $query->where('status_aktif', true);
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

        return redirect()->route('guru.presensi.index', ['tab' => 'kelas'])->with('success', 'Kelas dihapus.');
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
            'tahun_ajaran' => ['required', 'string', 'max:10'],
            'deskripsi_kelas' => ['nullable', 'string', 'max:5000'],
        ];

        $uniqueTingkat = Rule::unique('kelas', 'kode_tingkat_kelas')
            ->where(fn ($query) => $query->where('tahun_ajaran', $request->input('tahun_ajaran')));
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

        $data = $request->validate($rules, [
            'nama_kelas.required' => 'Nama kelas wajib diisi.',
            'nama_kelas.max' => 'Nama kelas maksimal 50 karakter.',
            'kode_jenjang.required' => 'Jenjang wajib dipilih sebagai acuan mata pelajaran kelas.',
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
        $tingkatKelas = TingkatKelas::findOrFail($data['kode_tingkat_kelas']);
        $data['kode_jenjang'] = $tingkatKelas->kode_jenjang;

        return $data;
    }
}
