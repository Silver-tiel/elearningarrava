<?php

namespace App\Policies;

use App\Models\Quiz;
use App\Models\Soal;
use App\Models\User;

class DungeonBankPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isGuru();
    }

    public function addSoal(User $user, Quiz $quiz): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->isGuru() && $quiz->isDungeon();
    }

    public function update(User $user, Soal $soal): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if (!$user->isGuru()) {
            return false;
        }

        $quiz = $soal->relationLoaded('quiz') ? $soal->quiz : Quiz::find($soal->kode_kuis);
        if ($quiz instanceof Quiz && $quiz->isDungeon()) {
            return $soal->id_penulis !== null && (string) $soal->id_penulis === (string) $user->id_pengguna;
        }

        return false;
    }

    public function delete(User $user, Soal $soal): bool
    {
        return $this->update($user, $soal);
    }

    public function toggleAktif(User $user, Soal $soal): bool
    {
        return $this->update($user, $soal);
    }
}
