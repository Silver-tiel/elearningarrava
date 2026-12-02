<?php

namespace App\Http\Controllers;

use App\Models\LogAktivitas;
use App\Models\MasterReferensi;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class GuruController extends Controller
{
    public function profil()
    {
        $user = Auth::user();

        return view('admin.guru.profil', compact('user'));
    }

    public function index()
    {
        $gurus = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_GURU)
            ->withCount(['modulsDibuat', 'quizzesDibuat'])
            ->latest()
            ->get();

        $userIds = $gurus->pluck('id_pengguna')->filter()->values();
        $kelasMonitoring = collect();
        $aktivitasKonten = collect();

        if ($userIds->isNotEmpty() && Schema::hasTable('kelas_guru') && Schema::hasTable('kelas')) {
            $kelasMonitoring = DB::table('kelas_guru')
                ->join('kelas', 'kelas_guru.kode_kelas', '=', 'kelas.kode_kelas')
                ->leftJoin('pengguna as siswa', 'siswa.kode_jenjang', '=', 'kelas.kode_jenjang')
                ->whereIn('kelas_guru.id_guru', $userIds)
                ->where('kelas.status_aktif', true)
                ->groupBy('kelas_guru.id_guru')
                ->select('kelas_guru.id_guru')
                ->selectRaw('COUNT(DISTINCT kelas.kode_kelas) as kelas_count')
                ->selectRaw(
                    "COUNT(DISTINCT CASE WHEN siswa.kode_tipe_pengguna = ? AND (siswa.status_akun IS NULL OR siswa.status_akun != ?) THEN siswa.id_pengguna END) as siswa_diajar_count",
                    [MasterReferensi::PERAN_SISWA, 'Nonaktif']
                )
                ->get()
                ->keyBy('id_guru');
        }

        if ($userIds->isNotEmpty()) {
            foreach ([
                ['table' => 'modul', 'label' => 'modul'],
                ['table' => 'kuis', 'label' => 'kuis'],
            ] as $content) {
                if (!Schema::hasTable($content['table'])) {
                    continue;
                }

                $latest = DB::table($content['table'])
                    ->whereIn('id_pembuat', $userIds)
                    ->select('id_pembuat')
                    ->selectRaw('MAX(updated_at) as waktu_aktivitas')
                    ->groupBy('id_pembuat')
                    ->get();

                foreach ($latest as $activity) {
                    $current = $aktivitasKonten->get($activity->id_pembuat);
                    if (!$current || $activity->waktu_aktivitas > $current['waktu']) {
                        $aktivitasKonten->put($activity->id_pembuat, [
                            'waktu' => $activity->waktu_aktivitas,
                            'jenis' => $content['label'],
                        ]);
                    }
                }
            }
        }

        foreach ($gurus as $guru) {
            $monitoring = $kelasMonitoring->get($guru->id_pengguna);
            $guru->setAttribute('kelas_aktif_count', (int) ($monitoring->kelas_count ?? 0));
            $guru->setAttribute('siswa_diajar_count', (int) ($monitoring->siswa_diajar_count ?? 0));
            $guru->setAttribute('aktivitas_konten_terakhir', $aktivitasKonten->get($guru->id_pengguna));
        }

        return view('admin.guru.index', compact('gurus'));
    }

    public function create()
    {
        return view('admin.guru.create');
    }

    public function store(Request $request)
    {
        if (!$request->has('nama_pengguna') && $request->has('nama')) {
            $request->merge(['nama_pengguna' => $request->input('nama')]);
        }
        if (!$request->has('nomor_hp') && $request->has('no_telepon')) {
            $request->merge(['nomor_hp' => $request->input('no_telepon')]);
        }

        $validated = $request->validate([
            'nama_pengguna' => ['required', 'string', 'max:50', 'regex:/^[a-zA-Z\s.,]+$/'],
            'nik' => ['required', 'digits:16', 'unique:pengguna,nik'],
            'nomor_hp' => ['required', 'digits_between:10,13'],
            'email' => ['required', 'email', 'max:150', 'unique:pengguna,email'],
            'password' => ['required', 'string', 'min:6'],
            'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'nama_pengguna.required' => 'Nama guru wajib diisi.',
            'nama_pengguna.regex' => 'Nama hanya boleh berisi huruf, spasi, titik, dan koma.',
            'nama_pengguna.max' => 'Nama guru maksimal 50 karakter.',
            'nik.required' => 'NIK wajib diisi.',
            'nik.digits' => 'NIK harus terdiri dari 16 digit angka.',
            'nik.unique' => 'NIK tersebut sudah terdaftar.',
            'nomor_hp.required' => 'No. telepon wajib diisi.',
            'nomor_hp.digits_between' => 'No. telepon harus berupa angka 10 sampai 13 digit.',
            'email.required' => 'Email login guru wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email ini sudah digunakan oleh akun lain.',
            'password.required' => 'Password wajib diisi.',
            'password.min' => 'Password minimal 6 karakter.',
            'foto.image' => 'File foto harus berupa gambar.',
            'foto.mimes' => 'Format foto harus berupa JPG, PNG, atau WEBP.',
            'foto.max' => 'Ukuran foto maksimal 2MB.',
        ]);

        $fotoPath = $request->hasFile('foto') ? $request->file('foto')->store('foto-guru', 'public') : null;

        User::create([
            'nama_pengguna' => $validated['nama_pengguna'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'nik' => $validated['nik'],
            'nomor_hp' => $validated['nomor_hp'],
            'foto_profil' => $fotoPath,
            'kode_tipe_pengguna' => MasterReferensi::PERAN_GURU,
            'status_akun' => 'Aktif',
        ]);

        LogAktivitas::catat(Auth::user(), "Menambahkan guru {$validated['nama_pengguna']}.");

        return redirect()
            ->route('admin.guru')
            ->with('success', 'Data guru, foto profil, dan akun login berhasil ditambahkan.');
    }

    public function edit($id)
    {
        $guru = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_GURU)->findOrFail($id);

        return view('admin.guru.edit', compact('guru'));
    }

    public function update(Request $request, $id)
    {
        $guru = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_GURU)->findOrFail($id);

        if (!$request->has('nama_pengguna') && $request->has('nama')) {
            $request->merge(['nama_pengguna' => $request->input('nama')]);
        }
        if (!$request->has('nomor_hp') && $request->has('no_telepon')) {
            $request->merge(['nomor_hp' => $request->input('no_telepon')]);
        }

        $validated = $request->validate([
            'nama_pengguna' => ['required', 'string', 'max:50', 'regex:/^[a-zA-Z\s.,]+$/'],
            'nik' => ['required', 'digits:16', Rule::unique('pengguna', 'nik')->ignore($guru->id_pengguna, 'id_pengguna')],
            'nomor_hp' => ['required', 'digits_between:10,13'],
            'email' => ['required', 'email', 'max:150', Rule::unique('pengguna', 'email')->ignore($guru->id_pengguna, 'id_pengguna')],
            'password' => ['nullable', 'string', 'min:6'],
            'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'nama_pengguna.required' => 'Nama guru wajib diisi.',
            'nama_pengguna.regex' => 'Nama hanya boleh berisi huruf, spasi, titik, dan koma.',
            'nama_pengguna.max' => 'Nama guru maksimal 50 karakter.',
            'nik.required' => 'NIK wajib diisi.',
            'nik.digits' => 'NIK harus terdiri dari 16 digit angka.',
            'nik.unique' => 'NIK tersebut sudah terdaftar.',
            'nomor_hp.required' => 'No. telepon wajib diisi.',
            'nomor_hp.digits_between' => 'No. telepon harus berupa angka 10 sampai 13 digit.',
            'email.required' => 'Email login guru wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email ini sudah digunakan oleh akun lain.',
            'password.min' => 'Password baru minimal 6 karakter.',
            'foto.image' => 'File foto harus berupa gambar.',
            'foto.mimes' => 'Format foto harus berupa JPG, PNG, atau WEBP.',
            'foto.max' => 'Ukuran foto maksimal 2MB.',
        ]);

        $fotoPath = $guru->foto_profil;
        if ($request->hasFile('foto')) {
            if ($fotoPath && Storage::disk('public')->exists($fotoPath)) {
                Storage::disk('public')->delete($fotoPath);
            }
            $fotoPath = $request->file('foto')->store('foto-guru', 'public');
        }

        $updateData = [
            'nama_pengguna' => $validated['nama_pengguna'],
            'email' => $validated['email'],
            'nik' => $validated['nik'],
            'nomor_hp' => $validated['nomor_hp'],
            'foto_profil' => $fotoPath,
        ];
        if (!empty($validated['password'])) {
            $updateData['password'] = Hash::make($validated['password']);
        }

        $guru->update($updateData);

        LogAktivitas::catat(Auth::user(), "Memperbarui data guru {$validated['nama_pengguna']}.");

        return redirect()
            ->route('admin.guru')
            ->with('success', 'Data guru, foto, dan akun login berhasil diperbarui.');
    }

    public function destroy($id)
    {
        $guru = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_GURU)->findOrFail($id);
        $namaGuru = $guru->nama_pengguna;

        if ($guru->foto_profil && Storage::disk('public')->exists($guru->foto_profil)) {
            Storage::disk('public')->delete($guru->foto_profil);
        }

        $guru->delete();

        LogAktivitas::catat(Auth::user(), "Menghapus data guru {$namaGuru}.");

        return redirect()
            ->route('admin.guru')
            ->with('success', 'Data guru dan akun login berhasil dihapus.');
    }
}
