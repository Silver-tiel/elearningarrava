<?php

namespace App\Http\Controllers;

use App\Models\MasterReferensi;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class QrAdminController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('regenerate-qr');

        $cari = trim((string) $request->query('q', ''));

        $siswa = User::with('jenjang')
            ->where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)
            ->when($cari !== '', fn ($q) => $q->where('nama_pengguna', 'like', '%' . $cari . '%'))
            ->orderBy('nama_pengguna')
            ->paginate(20, ['id_pengguna', 'nama_pengguna', 'email', 'nisn', 'foto_profil', 'kode_jenjang', 'status_akun', 'waktu_buat_qr'])
            ->withQueryString();

        return view('admin.qr.index', ['siswa' => $siswa, 'cari' => $cari]);
    }

    public function regenerate($siswa)
    {
        Gate::authorize('regenerate-qr');

        $user = User::where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA)->findOrFail($siswa);
        $user->regenerasiQr();

        return back()->with('success', 'QR milik ' . $user->nama_pengguna . ' berhasil dibuat ulang. QR lama tidak berlaku lagi.');
    }
}
