<?php

namespace App\Policies;

use App\Models\Modul;
use App\Models\User;

class ModulPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isGuru();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin() || $user->isGuru();
    }

    public function update(User $user, Modul $modul): bool
    {
        return $user->isAdmin() || $this->milikGuru($user, $modul);
    }

    public function delete(User $user, Modul $modul): bool
    {
        return $this->update($user, $modul);
    }

    private function milikGuru(User $user, Modul $modul): bool
    {
        return $user->isGuru()
            && $modul->id_pembuat !== null
            && (string) $modul->id_pembuat === (string) $user->id_pengguna;
    }
}
