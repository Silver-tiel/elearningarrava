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

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, SesiPresensi $sesi): bool
    {
        return $user->isAdmin() || ($user->isGuru() && (string) $sesi->id_guru === (string) $user->id_pengguna);
    }

    public function report(User $user, SesiPresensi $sesi): bool
    {
        return $user->isAdmin();
    }

    public function close(User $user, SesiPresensi $sesi): bool
    {
        return $user->isAdmin();
    }

    public function checkIn(User $user): bool
    {
        return $user->isGuru();
    }

    public function scan(User $user, SesiPresensi $sesi): bool
    {
        return $this->view($user, $sesi);
    }

    public function tutup(User $user, SesiPresensi $sesi): bool
    {
        return $user->isAdmin() || ($user->isGuru() && (string) $sesi->id_guru === (string) $user->id_pengguna);
    }

    public function update(User $user, SesiPresensi $sesi): bool
    {
        return $this->tutup($user, $sesi);
    }

    public function reopen(User $user, SesiPresensi $sesi): bool
    {
        return $user->isGuru() && (string) $sesi->id_guru === (string) $user->id_pengguna;
    }
}
