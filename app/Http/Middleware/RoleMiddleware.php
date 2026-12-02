<?php

namespace App\Http\Middleware;

use App\Models\MasterReferensi;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    private const ROLE_MAP = [
        'admin' => MasterReferensi::PERAN_ADMIN,
        'guru' => MasterReferensi::PERAN_GURU,
        'siswa' => MasterReferensi::PERAN_SISWA,
        'orangtua' => MasterReferensi::PERAN_ORTU,
    ];

    public function handle(Request $request, Closure $next, ...$roles): Response
    {
        if (!auth()->check()) {
            return redirect()->route('login');
        }

        $user = auth()->user();

        $allowedCodes = array_map(
            fn ($role) => self::ROLE_MAP[$role] ?? null,
            $roles
        );

        if (!in_array((string) $user->kode_tipe_pengguna, $allowedCodes, true)) {
            abort(403, 'Anda tidak memiliki akses ke halaman ini.');
        }

        return $next($request);
    }
}
