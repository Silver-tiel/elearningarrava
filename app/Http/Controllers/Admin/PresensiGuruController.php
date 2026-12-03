<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PresensiGuru;
use App\Models\User;
use App\Services\PresensiGuruService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class PresensiGuruController extends Controller
{
    public function index(PresensiGuruService $service)
    {
        Gate::authorize('kelola-sistem');

        $today = now();
        $service->generateForDate($today);
        $service->finalizePastOccurrences($today);

        $presensiHariIni = PresensiGuru::with([
            'guru:id_pengguna,nama_pengguna',
            'dikorektor:id_pengguna,nama_pengguna',
            'jadwalGuru.kelas:kode_kelas,nama_kelas,kode_tingkat_kelas',
            'jadwalGuru.mapel:kode_mapel,nama_mapel',
        ])
            ->whereDate('tanggal_sesi', $today->toDateString())
            ->orderBy('waktu_mulai_rencana')
            ->paginate(30)
            ->withQueryString();

        return view('admin.attendance.scheduled', [
            'presensiHariIni' => $presensiHariIni,
            'tanggal' => $today,
        ]);
    }

    public function qr(PresensiGuru $presensiGuru, PresensiGuruService $service)
    {
        Gate::authorize('kelola-sistem');

        $presensiGuru->load(['guru', 'jadwalGuru.kelas', 'jadwalGuru.mapel']);

        return response()
            ->view('admin.attendance.scheduled-qr', [
                'presensi' => $presensiGuru,
                'svg' => $service->qrSvg($presensiGuru),
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    public function monthly(Request $request)
    {
        Gate::authorize('kelola-sistem');

        $filters = $request->validate([
            'bulan' => ['nullable', 'date_format:Y-m'],
            'id_guru' => [
                'nullable',
                'string',
                Rule::exists('pengguna', 'id_pengguna')->where('kode_tipe_pengguna', 'PERAN-GURU'),
            ],
        ]);

        $awalBulan = isset($filters['bulan'])
            ? Carbon::createFromFormat('!Y-m', $filters['bulan'])
            : now()->startOfMonth();
        $akhirBulan = $awalBulan->copy()->endOfMonth();

        $records = PresensiGuru::with([
            'guru:id_pengguna,nama_pengguna',
            'dikorektor:id_pengguna,nama_pengguna',
            'jadwalGuru.kelas:kode_kelas,nama_kelas,kode_tingkat_kelas',
            'jadwalGuru.mapel:kode_mapel,nama_mapel',
        ])
            ->whereBetween('tanggal_sesi', [$awalBulan->toDateString(), $akhirBulan->toDateString()])
            ->when(isset($filters['id_guru']), fn ($query) => $query->where('id_guru', $filters['id_guru']))
            ->orderBy('id_guru')
            ->orderBy('tanggal_sesi')
            ->orderBy('waktu_mulai_rencana')
            ->get();

        $rekap = $records->groupBy('id_guru')->map(function ($items) {
            return [
                'guru' => $items->first()->guru,
                'jumlah_sesi_diakui' => $items->sum(fn (PresensiGuru $item) => (float) ($item->jumlah_sesi_diakui ?? 0)),
                'selesai' => $items->where('status_presensi', PresensiGuru::STATUS_SELESAI)->count(),
                'perlu_verifikasi' => $items->where('status_presensi', PresensiGuru::STATUS_PERLU_VERIFIKASI)->count(),
                'tidak_hadir' => $items->where('status_presensi', PresensiGuru::STATUS_TIDAK_HADIR)->count(),
                'dibatalkan' => $items->where('status_presensi', PresensiGuru::STATUS_DIBATALKAN)->count(),
                'records' => $items,
            ];
        })->values();

        return view('admin.attendance.monthly', [
            'bulan' => $awalBulan,
            'guruList' => User::where('kode_tipe_pengguna', 'PERAN-GURU')->orderBy('nama_pengguna')->get(['id_pengguna', 'nama_pengguna']),
            'guruTerpilih' => $filters['id_guru'] ?? null,
            'rekap' => $rekap,
        ]);
    }

    public function correctCheckOut(Request $request, PresensiGuru $presensiGuru, PresensiGuruService $service)
    {
        Gate::authorize('kelola-sistem');

        $data = $request->validate([
            'waktu_check_out' => ['required', 'date'],
            'alasan_koreksi' => ['required', 'string', 'max:1000'],
        ]);
        if ($presensiGuru->status_presensi !== PresensiGuru::STATUS_PERLU_VERIFIKASI
            || $presensiGuru->waktu_check_out !== null) {
            return back()->withInput()->withErrors([
                'waktu_check_out' => 'Hanya presensi yang menunggu verifikasi yang dapat dikoreksi.',
            ]);
        }

        $waktuPulang = Carbon::parse($data['waktu_check_out']);

        if ($presensiGuru->waktu_check_in === null || $waktuPulang->lt($presensiGuru->waktu_check_in) || $waktuPulang->gt(now())) {
            return back()->withInput()->withErrors([
                'waktu_check_out' => 'Waktu pulang harus setelah check-in dan tidak boleh melewati waktu sekarang.',
            ]);
        }

        $service->correctCheckOut(
            $presensiGuru,
            $request->user(),
            $waktuPulang,
            $data['alasan_koreksi']
        );

        return back()->with('success', 'Waktu check-out dikoreksi dan perubahan tercatat.');
    }
}
