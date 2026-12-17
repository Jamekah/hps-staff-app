<?php

namespace App\Actions\Teams;

use App\Models\Team;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * A tester creates a team. No cap on how many (the Hub's 5-per-organisation limit is gone).
 */
class CreateTeam
{
    public function __construct(private readonly EnsureUniqueTeamName $ensureUniqueTeamName)
    {
        //
    }

    /**
     * @throws AuthorizationException unless the user may use Testing
     * @throws ValidationException when the name is taken
     */
    public function handle(User $tester, string $name, string $sport): Team
    {
        Gate::forUser($tester)->authorize('create', Team::class);

        $name = trim($name);

        $this->ensureUniqueTeamName->handle($name);

        $team = new Team(['name' => $name, 'sport' => $sport]);
        $team->created_by = $tester->id;
        $team->save();

        return $team;
    }
}
