<?php

namespace App\Actions\Teams;

use App\Models\Team;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class UpdateTeam
{
    public function __construct(private readonly EnsureUniqueTeamName $ensureUniqueTeamName)
    {
        //
    }

    /**
     * @throws AuthorizationException unless the user may use Testing and the team is not archived
     * @throws ValidationException when another team already uses the name
     */
    public function handle(User $tester, Team $team, string $name, string $sport): Team
    {
        Gate::forUser($tester)->authorize('update', $team);

        $name = trim($name);

        $this->ensureUniqueTeamName->handle($name, $team->id);

        $team->update(['name' => $name, 'sport' => $sport]);

        return $team;
    }
}
