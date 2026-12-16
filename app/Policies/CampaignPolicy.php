<?php

namespace App\Policies;

use App\Models\Campaign;
use App\Models\Team;
use App\Models\User;

/**
 * Testing campaigns. Every tester works on every team's campaigns (HPS has no officers). A
 * campaign of an archived team stays readable — its results are history — but nothing about it
 * can change until the team is restored.
 */
class CampaignPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canUseTesting();
    }

    public function view(User $user, Campaign $campaign): bool
    {
        return $user->canUseTesting();
    }

    /** Without a team: may the user open the create screen at all. */
    public function create(User $user, ?Team $team = null): bool
    {
        return $user->canUseTesting() && ($team === null || ! $team->trashed());
    }

    /** Details, battery, close and reopen. */
    public function update(User $user, Campaign $campaign): bool
    {
        return $user->canUseTesting() && ! $campaign->team->trashed();
    }

    /** Campaigns are closed, never deleted. */
    public function delete(User $user, Campaign $campaign): bool
    {
        return false;
    }
}
