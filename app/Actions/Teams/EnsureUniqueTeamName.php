<?php

namespace App\Actions\Teams;

use App\Models\Team;
use Illuminate\Validation\ValidationException;

/**
 * One name per team, across HPS. Archived teams keep theirs, so a clash with an archived team
 * says to restore it rather than make a second team with the same name.
 */
class EnsureUniqueTeamName
{
    /**
     * @throws ValidationException when another team, archived or not, already uses the name
     */
    public function handle(string $name, ?int $ignoreTeamId = null, string $errorKey = 'name'): void
    {
        if (! Team::nameIsTaken($name, $ignoreTeamId)) {
            return;
        }

        $archived = Team::onlyTrashed()
            ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim($name))])
            ->when($ignoreTeamId !== null, fn ($query) => $query->whereKeyNot($ignoreTeamId))
            ->exists();

        throw ValidationException::withMessages([
            $errorKey => $archived
                ? __('An archived team is called ":name". Restore it from the archived list instead.', ['name' => trim($name)])
                : __('A team called ":name" already exists.', ['name' => trim($name)]),
        ]);
    }
}
