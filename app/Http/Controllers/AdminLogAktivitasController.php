<?php

namespace App\Http\Controllers;

use App\Models\LogAktivitas;
use App\Models\MasterReferensi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class AdminLogAktivitasController extends Controller
{
    public function index(Request $request)
    {
        $jenjangs = Schema::hasTable('master_referensi')
            ? MasterReferensi::jenjang()->orderBy('urutan')->get(['kode_referensi', 'nama_referensi'])
            : collect();

        $validJenjangFilters = array_merge(
            ['all', 'umum'],
            $jenjangs->pluck('kode_referensi')->all()
        );

        $filters = $request->validate([
            'tipe' => ['nullable', Rule::in(['overview', 'siswa', 'guru'])],
            'jenjang' => ['nullable', Rule::in($validJenjangFilters)],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $tipe = $filters['tipe'] ?? 'overview';
        $jenjang = $filters['jenjang'] ?? 'all';
        $search = trim($filters['q'] ?? '');
        $logTersedia = Schema::hasTable('log_aktivitas');
        $logs = collect();
        $filteredCount = 0;

        if ($logTersedia) {
            $query = LogAktivitas::query()
                ->with(['user.jenjang'])
                ->whereHas('user', function ($users) use ($tipe, $jenjang) {
                    if ($tipe === 'siswa') {
                        $users->where('kode_tipe_pengguna', MasterReferensi::PERAN_SISWA);
                    } elseif ($tipe === 'guru') {
                        $users->where('kode_tipe_pengguna', MasterReferensi::PERAN_GURU);
                    }

                    if ($jenjang === 'umum') {
                        $users->where(function ($q) {
                            $q->whereNull('kode_jenjang')
                                ->orWhereHas('jenjang', fn ($level) => $level->whereRaw('LOWER(nama_referensi) = ?', ['umum']));
                        });
                    } elseif ($jenjang !== 'all') {
                        $users->where('kode_jenjang', $jenjang);
                    }
                });

            if ($search !== '') {
                $query->where(function ($activities) use ($search) {
                    $activities->where('deskripsi_kegiatan', 'like', '%' . $search . '%')
                        ->orWhereHas('user', function ($users) use ($search) {
                            $users->where('nama_pengguna', 'like', '%' . $search . '%')
                                ->orWhere('email', 'like', '%' . $search . '%')
                                ->orWhereHas('jenjang', fn ($level) => $level->where('nama_referensi', 'like', '%' . $search . '%'));
                        });
                });
            }

            $filteredCount = (clone $query)->count();
            $logs = $query->orderByDesc('waktu_kegiatan')
                ->orderByDesc('id_log_aktivitas')
                ->paginate(20)
                ->withQueryString();
        }

        return view('admin.log_aktivitas.index', compact(
            'jenjangs',
            'tipe',
            'jenjang',
            'search',
            'logTersedia',
            'logs',
            'filteredCount'
        ));
    }
}
