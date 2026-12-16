<?php

namespace App\Actions\Teams;

use App\Models\Team;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

/**
 * Brings an archived team back. Archived teams keep their name reserved (EnsureUniqueTeamName),
 * so restoring can never produce two teams with the same name.
 */
class RestoreTeam
{
    /**
     * @throws AuthorizationException unless the user may use Testing and the team is archived
     */
    public function handle(User $tester, Team $team): void
    {
        Gate::forUser($tester)->authorize('restore', $team);

        $team->restore();
    }
}
