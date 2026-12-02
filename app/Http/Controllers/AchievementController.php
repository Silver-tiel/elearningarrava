<?php

namespace App\Http\Controllers;

use App\Models\Achievement;
use App\Models\PencapaianUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class AchievementController extends Controller
{
    public function index(Request $request)
    {
        $query = Achievement::query()->withCount('pencapaianUsers');

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('nama_penghargaan', 'like', "%{$search}%")
                    ->orWhere('deskripsi_penghargaan', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            if ($request->status === 'aktif') {
                $query->where('status_aktif', true);
            } elseif ($request->status === 'nonaktif') {
                $query->where('status_aktif', false);
            }
        }

        $sort = $request->input('sort', 'terbaru');
        match ($sort) {
            'poin_terendah' => $query->orderBy('minimal_poin_penghargaan', 'asc'),
            'poin_tertinggi' => $query->orderBy('minimal_poin_penghargaan', 'desc'),
            'nama_asc' => $query->orderBy('nama_penghargaan', 'asc'),
            'terlama' => $query->oldest('kode_penghargaan'),
            default => $query->latest('kode_penghargaan'),
        };

        $achievements = $query->paginate(9)->withQueryString();

        $totalAchievement = Achievement::count();
        $totalAktif = Achievement::where('status_aktif', true)->count();
        $totalDiberikan = PencapaianUser::whereNotNull('kode_penghargaan')->count();
        $siswaPenerimaCount = PencapaianUser::distinct('id_pengguna')->count('id_pengguna');

        return view('admin.achievement.index', compact(
            'achievements',
            'totalAchievement',
            'totalAktif',
            'totalDiberikan',
            'siswaPenerimaCount'
        ));
    }

    public function create()
    {
        return view('admin.achievement.create');
    }

    public function store(Request $request)
    {
        if (!$request->has('nama_penghargaan') && $request->has('nama_achivement')) {
            $request->merge(['nama_penghargaan' => $request->input('nama_achivement')]);
        }
        if (!$request->has('minimal_poin_penghargaan') && $request->has('minimal_poin_achivement')) {
            $request->merge(['minimal_poin_penghargaan' => $request->input('minimal_poin_achivement')]);
        }
        if (!$request->hasFile('gambar_penghargaan') && $request->hasFile('gambar_achivement')) {
            $request->files->set('gambar_penghargaan', $request->file('gambar_achivement'));
        }
        if (!$request->has('deskripsi_penghargaan') && $request->has('deskripsi')) {
            $request->merge(['deskripsi_penghargaan' => $request->input('deskripsi')]);
        }

        $validated = $request->validate([
            'nama_penghargaan' => ['required', 'string', 'max:50'],
            'minimal_poin_penghargaan' => ['required', 'integer', 'min:0'],
            'gambar_penghargaan' => ['required', 'image', 'mimes:jpeg,png,jpg,webp,svg', 'max:2048'],
            'deskripsi_penghargaan' => ['nullable', 'string', 'max:1000'],
            'status_aktif' => ['nullable', 'boolean'],
        ], [
            'nama_penghargaan.required' => 'Nama penghargaan wajib diisi.',
            'nama_penghargaan.max' => 'Nama penghargaan maksimal 50 karakter.',
            'minimal_poin_penghargaan.required' => 'Minimal poin penghargaan wajib diisi.',
            'minimal_poin_penghargaan.integer' => 'Minimal poin harus berupa angka bulat.',
            'minimal_poin_penghargaan.min' => 'Minimal poin tidak boleh bernilai negatif.',
            'gambar_penghargaan.required' => 'Gambar penghargaan wajib diunggah.',
            'gambar_penghargaan.image' => 'File gambar penghargaan harus berupa gambar.',
            'gambar_penghargaan.mimes' => 'Format gambar harus JPEG, PNG, JPG, WebP, atau SVG.',
            'gambar_penghargaan.max' => 'Ukuran file gambar maksimal 2 MB.',
        ]);

        $pathGambar = $request->hasFile('gambar_penghargaan')
            ? $request->file('gambar_penghargaan')->store('achievements', 'public')
            : null;

        $achievement = Achievement::create([
            'nama_penghargaan' => $validated['nama_penghargaan'],
            'minimal_poin_penghargaan' => $validated['minimal_poin_penghargaan'],
            'gambar_penghargaan' => $pathGambar,
            'deskripsi_penghargaan' => $validated['deskripsi_penghargaan'] ?? null,
            'status_aktif' => $request->boolean('status_aktif', $request->boolean('is_active', true)),
        ]);

        $penerimaAwal = $achievement->syncToEligibleUsers();

        $pesan = "Penghargaan \"{$achievement->nama_penghargaan}\" berhasil dibuat.";
        if ($penerimaAwal > 0) {
            $pesan .= " Diberikan otomatis kepada {$penerimaAwal} siswa yang telah memenuhi poin.";
        }

        return redirect()->route('admin.achievement')->with('success', $pesan);
    }

    public function edit($id)
    {
        $achievement = Achievement::withCount('pencapaianUsers')->findOrFail($id);

        return view('admin.achievement.edit', compact('achievement'));
    }

    public function update(Request $request, $id)
    {
        $achievement = Achievement::findOrFail($id);

        if (!$request->has('nama_penghargaan') && $request->has('nama_achivement')) {
            $request->merge(['nama_penghargaan' => $request->input('nama_achivement')]);
        }
        if (!$request->has('minimal_poin_penghargaan') && $request->has('minimal_poin_achivement')) {
            $request->merge(['minimal_poin_penghargaan' => $request->input('minimal_poin_achivement')]);
        }
        if (!$request->hasFile('gambar_penghargaan') && $request->hasFile('gambar_achivement')) {
            $request->files->set('gambar_penghargaan', $request->file('gambar_achivement'));
        }
        if (!$request->has('deskripsi_penghargaan') && $request->has('deskripsi')) {
            $request->merge(['deskripsi_penghargaan' => $request->input('deskripsi')]);
        }

        $validated = $request->validate([
            'nama_penghargaan' => ['required', 'string', 'max:50'],
            'minimal_poin_penghargaan' => ['required', 'integer', 'min:0'],
            'gambar_penghargaan' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp,svg', 'max:2048'],
            'deskripsi_penghargaan' => ['nullable', 'string', 'max:1000'],
            'status_aktif' => ['nullable', 'boolean'],
        ], [
            'nama_penghargaan.required' => 'Nama penghargaan wajib diisi.',
            'nama_penghargaan.max' => 'Nama penghargaan maksimal 50 karakter.',
            'minimal_poin_penghargaan.required' => 'Minimal poin penghargaan wajib diisi.',
            'minimal_poin_penghargaan.integer' => 'Minimal poin harus berupa angka bulat.',
            'minimal_poin_penghargaan.min' => 'Minimal poin tidak boleh bernilai negatif.',
            'gambar_penghargaan.image' => 'File gambar penghargaan harus berupa gambar.',
            'gambar_penghargaan.mimes' => 'Format gambar harus JPEG, PNG, JPG, WebP, atau SVG.',
            'gambar_penghargaan.max' => 'Ukuran file gambar maksimal 2 MB.',
        ]);

        $oldImage = $achievement->gambar_penghargaan;
        if ($request->hasFile('gambar_penghargaan')) {
            $achievement->gambar_penghargaan = $request->file('gambar_penghargaan')->store('achievements', 'public');
            if ($oldImage && Storage::disk('public')->exists($oldImage)) {
                Storage::disk('public')->delete($oldImage);
            }
        }

        $achievement->nama_penghargaan = $validated['nama_penghargaan'];
        $achievement->minimal_poin_penghargaan = $validated['minimal_poin_penghargaan'];
        $achievement->deskripsi_penghargaan = $validated['deskripsi_penghargaan'] ?? null;
        $achievement->status_aktif = $request->boolean('status_aktif', $request->boolean('is_active', true));
        $achievement->save();

        $penerimaBaru = $achievement->syncToEligibleUsers();

        $pesan = "Penghargaan \"{$achievement->nama_penghargaan}\" berhasil diperbarui.";
        if ($penerimaBaru > 0) {
            $pesan .= " Terdistribusi ke {$penerimaBaru} siswa tambahan yang memenuhi syarat.";
        }

        return redirect()->route('admin.achievement')->with('success', $pesan);
    }

    public function destroy($id)
    {
        $achievement = Achievement::findOrFail($id);
        $nama = $achievement->nama_penghargaan;

        if ($achievement->gambar_penghargaan && Storage::disk('public')->exists($achievement->gambar_penghargaan)) {
            Storage::disk('public')->delete($achievement->gambar_penghargaan);
        }

        $achievement->delete();

        return redirect()->route('admin.achievement')
            ->with('success', "Penghargaan \"{$nama}\" berhasil dihapus.");
    }

    public function sync($id)
    {
        $achievement = Achievement::findOrFail($id);
        $penerimaBaru = $achievement->syncToEligibleUsers();

        return back()->with(
            'success',
            "Sinkronisasi selesai. {$penerimaBaru} siswa baru menerima penghargaan \"{$achievement->nama_penghargaan}\"."
        );
    }
}
