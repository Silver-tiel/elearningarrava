<?php

namespace App\Http\Controllers;

use App\Models\Jenjang;
use App\Models\Kelas;
use App\Models\SesiPresensi;
use App\Models\TingkatKelas;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Manajemen kelas berdasarkan tingkat kelas dan penugasan guru. Khusus admin. */
class KelasController extends Controller
{
    public function index()
    {
        Gate::authorize('kelola-sistem');

        $kelasList = Kelas::with(['jenjang', 'tingkatKelas'])
            ->withCount('guru')
            ->orderByDesc('aktif')
            ->orderBy('nama')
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
        $idGuru = (int) $data['id_guru'];
        unset($data['id_guru']);

        $kelas = DB::transaction(function () use ($data, $idGuru) {
            $kelas = Kelas::create($data + ['aktif' => true]);
            $kelas->guru()->sync([$idGuru]);

            return $kelas;
        });

        // Sesi presensi hari ini dibuat otomatis jika kelas aktif hari ini; hari berikutnya
        // dibuat otomatis pada setiap hari aktif kelas.
        $sesi = SesiPresensi::pastikanUntuk($kelas, now(), $request->user()->id_user);

        $pesan = 'Kelas berhasil dibuat. Siswa aktif pada tingkat kelas ini otomatis menjadi peserta. '
            . ($sesi
                ? 'Sesi presensi hari ini sudah siap dipindai.'
                : 'Sesi presensi dibuat otomatis pada hari aktif kelas (' . $kelas->ringkasJadwal() . ').');

        return redirect()->route('guru.presensi.index', ['tab' => 'siswa'])->with('success', $pesan);
    }

    public function show($id)
    {
        Gate::authorize('kelola-sistem');

        $kelas = Kelas::with(['jenjang', 'tingkatKelas', 'guru'])->findOrFail($id);

        $peserta = $kelas->anggota()->orderBy('nama')->get(['id_user', 'nama']);

        $guruTersedia = User::where('id_tipeuser', 2)
            ->whereNotIn('id_user', $kelas->guru->pluck('id_user'))
            ->orderBy('nama')
            ->get(['id_user', 'nama']);

        return view('admin.kelas.show', [
            'kelas' => $kelas,
            'peserta' => $peserta,
            'guruTersedia' => $guruTersedia,
            'jenjangList' => Jenjang::orderBy('id_jenjang')->get(),
            'tingkatKelasList' => TingkatKelas::with('jenjang')
                ->where(function ($query) use ($kelas) {
                    $query->where(function ($available) {
                        $available->where('aktif', true)->whereDoesntHave('kelas');
                    });
                    if ($kelas->id_tingkat_kelas) {
                        $query->orWhere('id_tingkat', $kelas->id_tingkat_kelas);
                    }
                })
                ->orderBy('urutan')
                ->get(),
        ]);
    }

    public function update(Request $request, $id)
    {
        Gate::authorize('kelola-sistem');

        $kelas = Kelas::findOrFail($id);
        $data = $this->validasiKelas($request, $kelas);
        $data['aktif'] = $request->boolean('aktif');
        $kelas->update($data);
        $kelas->refresh();

        // Jadwal berubah: pastikan sesi hari ini ada (jika kelas aktif hari ini) dan
        // samakan batas tepat waktu sesi otomatis hari ini dengan pengaturan terbaru.
        $sesi = SesiPresensi::pastikanUntuk($kelas, now(), $request->user()->id_user);
        if ($sesi && $sesi->kunci_otomatis) {
            $sesi->update(['batas_tepat_waktu' => $kelas->batasPada(now())]);
        }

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
            ['id_guru' => ['required', 'integer']],
            ['id_guru.required' => 'Pilih guru terlebih dahulu.']
        );

        $guru = User::where('id_tipeuser', 2)->find($request->input('id_guru'));
        if (!$guru) {
            return back()->withErrors(['id_guru' => 'Guru tidak ditemukan.']);
        }

        $kelas->guru()->syncWithoutDetaching([$guru->id_user]);

        return back()->with('success', $guru->nama . ' ditugaskan ke kelas ini.');
    }

    public function hapusGuru($id, $guru)
    {
        Gate::authorize('kelola-sistem');

        $kelas = Kelas::findOrFail($id);
        if ($kelas->guru()->count() <= 1) {
            return back()->withErrors(['id_guru' => 'Kelas harus memiliki minimal satu guru pengampu.']);
        }

        $kelas->guru()->detach((int) $guru);

        return back()->with('success', 'Penugasan guru dicabut.');
    }

    private function validasiKelas(Request $request, ?Kelas $kelas = null): array
    {
        $today = now()->toDateString();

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

        // Pengaman: tanggal yang sudah lewat tidak boleh dipilih saat pembuatan baru.
        // Saat update, tanggal lama yang sudah berjalan diizinkan tetap, namun jika diubah
        // maka tanggal baru tidak boleh tanggal yang sudah lewat.
        $isExistingDari = $kelas && $kelas->berlaku_dari && $kelas->berlaku_dari->toDateString() === $request->input('berlaku_dari');
        if (!$isExistingDari && $request->filled('berlaku_dari')) {
            $rules['berlaku_dari'][] = 'after_or_equal:' . $today;
        }

        $isExistingSampai = $kelas && $kelas->berlaku_sampai && $kelas->berlaku_sampai->toDateString() === $request->input('berlaku_sampai');
        if (!$isExistingSampai && $request->filled('berlaku_sampai')) {
            $rules['berlaku_sampai'][] = 'after_or_equal:' . $today;
        }

        $data = $request->validate($rules, [
            'nama.required' => 'Nama kelas wajib diisi.',
            'nama.max' => 'Nama kelas maksimal 255 karakter.',
            'id_jenjang.required' => 'Jenjang wajib dipilih sebagai acuan mata pelajaran kelas.',
            'id_jenjang.exists' => 'Jenjang tidak valid.',
            'id_tingkat_kelas.required' => 'Tingkat kelas wajib dipilih.',
            'id_tingkat_kelas.exists' => 'Pilih tingkat kelas aktif yang sesuai dengan jenjang.',
            'id_tingkat_kelas.unique' => 'Kelas untuk tingkat ini sudah dibuat. Setiap tingkat hanya memiliki satu kelas.',
            'id_guru.required' => 'Guru pengampu wajib dipilih.',
            'id_guru.exists' => 'Guru pengampu tidak ditemukan.',
            'hari.*.between' => 'Hari tidak valid.',
            'berlaku_dari.date' => 'Tanggal mulai berlaku tidak valid.',
            'berlaku_dari.after_or_equal' => 'Tanggal mulai berlaku tidak boleh tanggal yang sudah lewat.',
            'berlaku_sampai.date' => 'Tanggal akhir berlaku tidak valid.',
            'berlaku_sampai.after_or_equal' => 'Tanggal akhir berlaku tidak boleh tanggal yang sudah lewat atau sebelum tanggal mulai berlaku.',
            'jam_batas.date_format' => 'Format batas tepat waktu harus JJ:MM, misalnya 08:15.',
        ]);

        // Hari disimpan sebagai CSV terurut; kosong = setiap hari.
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
}
