<?php

namespace App\Policies;

use App\Models\Quiz;
use App\Models\User;

class QuizPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isGuru();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin() || $user->isGuru();
    }

    public function update(User $user, Quiz $quiz): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($user->isGuru()) {
            if ($quiz->isDungeon()) {
                return true;
            }
            return $quiz->id_pembuat !== null && (string) $quiz->id_pembuat === (string) $user->id_pengguna;
        }

        return false;
    }

    public function delete(User $user, Quiz $quiz): bool
    {
        if ($quiz->isDungeon()) {
            return false;
        }

        return $this->update($user, $quiz);
    }

    public function addSoal(User $user, Quiz $quiz): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($quiz->isDungeon()) {
            return $user->isGuru();
        }

        return $this->update($user, $quiz);
    }
}
