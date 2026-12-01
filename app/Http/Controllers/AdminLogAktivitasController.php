<?php

namespace App\Http\Controllers;

use App\Models\Jenjang;
use App\Models\LogAktivitas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class AdminLogAktivitasController extends Controller
{
    public function index(Request $request)
    {
        $jenjangs = Schema::hasTable('jenjang')
            ? Jenjang::query()->orderBy('nama_tipe')->get(['id_jenjang', 'nama_tipe'])
            : collect();

        $validJenjangFilters = array_merge(
            ['all', 'umum'],
            $jenjangs->pluck('id_jenjang')->map(fn ($id) => (string) $id)->all()
        );

        $filters = $request->validate([
            'tipe' => ['nullable', Rule::in(['overview', 'siswa', 'guru'])],
            'jenjang' => ['nullable', Rule::in($validJenjangFilters)],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $tipe = $filters['tipe'] ?? 'overview';
        $jenjang = $filters['jenjang'] ?? 'all';
        $search = trim($filters['q'] ?? '');
        $logTersedia = Schema::hasTable('logaktivitas');
        $logs = collect();
        $filteredCount = 0;

        if ($logTersedia) {
            $query = LogAktivitas::query()
                ->with(['user.jenjang'])
                ->whereHas('user', function ($users) use ($tipe, $jenjang) {
                    if ($tipe === 'siswa') {
                        $users->where('id_tipeuser', 3);
                    } elseif ($tipe === 'guru') {
                        $users->where('id_tipeuser', 2);
                    }

                    if ($jenjang === 'umum') {
                        $users->where(function ($query) {
                            $query->whereNull('id_jenjang')
                                ->orWhereHas('jenjang', fn ($level) => $level->whereRaw('LOWER(nama_tipe) = ?', ['umum']));
                        });
                    } elseif ($jenjang !== 'all') {
                        $users->where('id_jenjang', (int) $jenjang);
                    }
                });

            if ($search !== '') {
                $query->where(function ($activities) use ($search) {
                    $activities->where('kegiatan', 'like', '%' . $search . '%')
                        ->orWhereHas('user', function ($users) use ($search) {
                            $users->where('nama', 'like', '%' . $search . '%')
                                ->orWhere('email', 'like', '%' . $search . '%')
                                ->orWhereHas('jenjang', fn ($level) => $level->where('nama_tipe', 'like', '%' . $search . '%'));
                        });
                });
            }

            $filteredCount = (clone $query)->count();
            $logs = $query->orderByDesc('waktu_kegiataan')
                ->orderByDesc('id_logaktivitas')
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
