<?php

namespace App\Policies;

use App\Models\Team;
use App\Models\User;

/**
 * Testing teams. Every tester — anyone holding `use-testing` — works on every team: HPS has
 * no organisations and no officers, so there is no per-team assignment to check.
 */
class TeamPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canUseTesting();
    }

    public function view(User $user, Team $team): bool
    {
        return $user->canUseTesting();
    }

    public function create(User $user): bool
    {
        return $user->canUseTesting();
    }

    /** Renaming, and changing who is on the team. An archived team is read-only. */
    public function update(User $user, Team $team): bool
    {
        return $user->canUseTesting() && ! $team->trashed();
    }

    /** Archiving. Teams are soft-deleted so past results keep their name. */
    public function delete(User $user, Team $team): bool
    {
        return $user->canUseTesting() && ! $team->trashed();
    }

    public function restore(User $user, Team $team): bool
    {
        return $user->canUseTesting() && $team->trashed();
    }

    /** Nothing in Testing is ever hard-deleted. */
    public function forceDelete(User $user, Team $team): bool
    {
        return false;
    }
}
