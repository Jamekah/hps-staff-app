<?php

namespace App\Actions\Athletes;

use App\Enums\MembershipStatus;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

/**
 * Removes an athlete from a team: the membership is ARCHIVED (status + date), never deleted.
 * The athlete, and everything they have done with the team, is kept.
 */
class DropMembership
{
    /**
     * @throws AuthorizationException
     */
    public function handle(User $tester, Membership $membership): void
    {
        Gate::forUser($tester)->authorize('archive', $membership);

        if ($membership->status === MembershipStatus::Archived) {
            return;
        }

        $membership->forceFill([
            'status' => MembershipStatus::Archived,
            'archived_at' => today(),
        ])->save();
    }
}
