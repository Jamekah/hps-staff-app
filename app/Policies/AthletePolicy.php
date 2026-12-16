<?php

namespace App\Policies;

use App\Models\Athlete;
use App\Models\User;

/**
 * Athletes are the people being tested — never staff. Any tester may add and correct them.
 */
class AthletePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canUseTesting();
    }

    public function view(User $user, Athlete $athlete): bool
    {
        return $user->canUseTesting();
    }

    public function create(User $user): bool
    {
        return $user->canUseTesting();
    }

    public function update(User $user, Athlete $athlete): bool
    {
        return $user->canUseTesting() && ! $athlete->trashed();
    }

    /** Nothing in Testing is ever hard-deleted. */
    public function forceDelete(User $user, Athlete $athlete): bool
    {
        return false;
    }
}
