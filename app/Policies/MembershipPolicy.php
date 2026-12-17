<?php

namespace App\Policies;

use App\Models\Athlete;
use App\Models\Membership;
use App\Models\Team;
use App\Models\User;

/**
 * Who is on which team. Removing someone archives the membership row; it is never deleted.
 */
class MembershipPolicy
{
    public function create(User $user, Team $team, Athlete $athlete): bool
    {
        return $user->canUseTesting() && ! $team->trashed() && ! $athlete->trashed();
    }

    public function archive(User $user, Membership $membership): bool
    {
        return $user->canUseTesting();
    }
}
