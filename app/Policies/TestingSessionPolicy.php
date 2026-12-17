<?php

namespace App\Policies;

use App\Models\Campaign;
use App\Models\TestingSession;
use App\Models\User;

/**
 * Testing sessions. Any tester may create sessions, add participants, enter results and
 * finalise. Reopening a finalised session is for admins only (locked decision 8).
 */
class TestingSessionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canUseTesting();
    }

    public function view(User $user, TestingSession $session): bool
    {
        return $user->canUseTesting();
    }

    public function create(User $user, Campaign $campaign): bool
    {
        return $user->canUseTesting() && ! $campaign->team->trashed();
    }

    /** Participants, results and finalising. Finalised-ness is checked by the actions. */
    public function update(User $user, TestingSession $session): bool
    {
        return $user->canUseTesting() && ! $session->campaign->team->trashed();
    }

    public function reopen(User $user, TestingSession $session): bool
    {
        return $user->isAdmin() && ! $session->campaign->team->trashed();
    }

    /** Sessions are never deleted. */
    public function delete(User $user, TestingSession $session): bool
    {
        return false;
    }
}
