<?php

namespace App\Policies;

use App\Models\SesiPresensi;
use App\Models\User;

class SesiPresensiPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isGuru();
    }

    public function view(User $user, SesiPresensi $sesi): bool
    {
        return $user->isAdmin() || ($user->isGuru() && (int) $sesi->id_guru === (int) $user->id_user);
    }

    /** Memindai siswa pada sesi ini (anti-IDOR: guru hanya pada kelas yang ia ampu). */
    public function scan(User $user, SesiPresensi $sesi): bool
    {
        return $this->view($user, $sesi);
    }

    public function tutup(User $user, SesiPresensi $sesi): bool
    {
        return $user->isAdmin() || ($user->isGuru() && (int) $sesi->id_guru === (int) $user->id_user);
    }

    public function update(User $user, SesiPresensi $sesi): bool
    {
        return $this->tutup($user, $sesi);
    }

    public function reopen(User $user, SesiPresensi $sesi): bool
    {
        return $user->isGuru() && (int) $sesi->id_guru === (int) $user->id_user;
    }
}
