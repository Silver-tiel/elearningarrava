<?php

namespace App\Http\Controllers;

use App\Models\MasterReferensi;
use App\Models\TingkatKelas;
use App\Support\KodeGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class TingkatKelasController extends Controller
{
    public function index()
    {
        Gate::authorize('kelola-sistem');

        $jenjangList = MasterReferensi::jenjang()->with(['tingkatKelas' => function ($q) {
            $q->orderBy('urutan_tingkat');
        }])->get();

        return view('admin.tingkat-kelas.index', compact('jenjangList'));
    }

    public function store(Request $request)
    {
        Gate::authorize('kelola-sistem');

        if (!$request->has('kode_jenjang') && $request->has('id_jenjang')) {
            $request->merge(['kode_jenjang' => $request->input('id_jenjang')]);
        }
        if (!$request->has('nama_tingkat_kelas') && $request->has('nama')) {
            $request->merge(['nama_tingkat_kelas' => $request->input('nama')]);
        }
        if (!$request->has('urutan_tingkat') && $request->has('urutan')) {
            $request->merge(['urutan_tingkat' => $request->input('urutan')]);
        }

        $validated = $request->validate([
            'kode_jenjang' => ['required', 'string', Rule::exists('master_referensi', 'kode_referensi')->where('grup_referensi', MasterReferensi::GRUP_JENJANG)],
            'nama_tingkat_kelas' => ['required', 'string', 'max:50'],
            'urutan_tingkat' => ['nullable', 'integer', 'min:1'],
        ]);

        if (empty($validated['urutan_tingkat'])) {
            $max = TingkatKelas::where('kode_jenjang', $validated['kode_jenjang'])->max('urutan_tingkat') ?? 0;
            $validated['urutan_tingkat'] = $max + 1;
        }

        $validated['kode_tingkat_kelas'] = KodeGenerator::berikutnya('tingkat_kelas', 'kode_tingkat_kelas', 'KLS-', 2);
        $validated['status_aktif'] = true;

        TingkatKelas::create($validated);

        return redirect()->route('admin.tingkat-kelas')->with('success', 'Tingkat kelas berhasil ditambahkan.');
    }

    public function update(Request $request, $id)
    {
        Gate::authorize('kelola-sistem');

        $tingkat = TingkatKelas::findOrFail($id);

        if (!$request->has('kode_jenjang') && $request->has('id_jenjang')) {
            $request->merge(['kode_jenjang' => $request->input('id_jenjang')]);
        }
        if (!$request->has('nama_tingkat_kelas') && $request->has('nama')) {
            $request->merge(['nama_tingkat_kelas' => $request->input('nama')]);
        }
        if (!$request->has('urutan_tingkat') && $request->has('urutan')) {
            $request->merge(['urutan_tingkat' => $request->input('urutan')]);
        }

        $validated = $request->validate([
            'kode_jenjang' => ['required', 'string', Rule::exists('master_referensi', 'kode_referensi')->where('grup_referensi', MasterReferensi::GRUP_JENJANG)],
            'nama_tingkat_kelas' => ['required', 'string', 'max:50'],
            'urutan_tingkat' => ['required', 'integer', 'min:1'],
            'status_aktif' => ['nullable', 'boolean'],
        ]);

        $validated['status_aktif'] = $request->boolean('status_aktif', $request->boolean('aktif', true));

        $tingkat->update($validated);

        return redirect()->route('admin.tingkat-kelas')->with('success', 'Tingkat kelas berhasil diperbarui.');
    }

    public function destroy($id)
    {
        Gate::authorize('kelola-sistem');

        $tingkat = TingkatKelas::withCount(['users', 'quizzes', 'moduls'])->findOrFail($id);

        if ($tingkat->users_count > 0 || $tingkat->quizzes_count > 0 || $tingkat->moduls_count > 0) {
            return back()->with('error', 'Tidak dapat menghapus tingkat kelas ini karena sedang digunakan oleh siswa, kuis, atau modul.');
        }

        $tingkat->delete();

        return redirect()->route('admin.tingkat-kelas')->with('success', 'Tingkat kelas berhasil dihapus.');
    }

    public function byJenjang(Request $request, $idJenjang = null)
    {
        $kodeJenjang = $idJenjang ?? $request->query('jenjang') ?? $request->query('kode_jenjang') ?? $request->query('id_jenjang');

        $query = TingkatKelas::with('jenjang')
            ->where('status_aktif', true)
            ->orderBy('urutan_tingkat');

        if (!empty($kodeJenjang)) {
            $query->where('kode_jenjang', $kodeJenjang);
        }

        $list = $query->get()->map(function ($t) {
            return [
                'kode_tingkat_kelas' => $t->kode_tingkat_kelas,
                'kode_jenjang' => $t->kode_jenjang,
                'nama_tingkat_kelas' => $t->nama_tingkat_kelas,
                'urutan_tingkat' => (int) $t->urutan_tingkat,
                'nama_jenjang' => $t->jenjang->nama_referensi ?? null,
            ];
        });

        return response()->json([
            'status' => 'success',
            'success' => true,
            'data' => $list,
        ]);
    }
}
