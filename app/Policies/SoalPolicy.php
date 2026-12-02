<?php

namespace App\Policies;

use App\Models\Quiz;
use App\Models\Soal;
use App\Models\User;

class SoalPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isGuru();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin() || $user->isGuru();
    }

    public function update(User $user, Soal $soal): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($soal->kode_kuis === null) {
            return $user->isGuru()
                && $soal->id_penulis !== null
                && (string) $soal->id_penulis === (string) $user->id_pengguna;
        }

        $quiz = $soal->relationLoaded('quiz') ? $soal->quiz : Quiz::find($soal->kode_kuis);

        if ($quiz && $quiz->isDungeon()) {
            return $user->isGuru()
                && $soal->id_penulis !== null
                && (string) $soal->id_penulis === (string) $user->id_pengguna;
        }

        return $user->isGuru()
            && $quiz !== null
            && $quiz->id_pembuat !== null
            && (string) $quiz->id_pembuat === (string) $user->id_pengguna;
    }

    public function delete(User $user, Soal $soal): bool
    {
        return $this->update($user, $soal);
    }
}
