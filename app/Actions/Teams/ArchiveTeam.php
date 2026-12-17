<?php

namespace App\Actions\Teams;

use App\Models\Team;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

/**
 * Archiving soft-deletes the team. Its memberships, campaigns and results stay exactly as
 * they are, and it can be restored.
 */
class ArchiveTeam
{
    /**
     * @throws AuthorizationException unless the user may use Testing
     */
    public function handle(User $tester, Team $team): void
    {
        Gate::forUser($tester)->authorize('delete', $team);

        $team->delete();
    }
}
