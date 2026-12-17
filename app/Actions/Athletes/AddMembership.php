<?php

namespace App\Actions\Athletes;

use App\Enums\MembershipStatus;
use App\Models\Athlete;
use App\Models\Membership;
use App\Models\Team;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Puts an athlete on a team. One row per athlete + team, ever: re-adding someone who was
 * removed reactivates that same row, keeping the original join date. No cap on team size.
 */
class AddMembership
{
    /**
     * @throws AuthorizationException
     * @throws ValidationException when the team is archived
     */
    public function handle(User $tester, Team $team, Athlete $athlete, string $errorKey = 'roster'): Membership
    {
        if ($team->trashed()) {
            throw ValidationException::withMessages([
                $errorKey => __(':team is archived. Restore it before adding athletes.', ['team' => $team->name]),
            ]);
        }

        Gate::forUser($tester)->authorize('create', [Membership::class, $team, $athlete]);

        return DB::transaction(function () use ($team, $athlete, $errorKey): Membership {
            // Lock the team row so two testers adding the same person can't race.
            $lockedTeam = Team::withTrashed()->whereKey($team->id)->lockForUpdate()->firstOrFail();

            if ($lockedTeam->trashed()) {
                throw ValidationException::withMessages([
                    $errorKey => __(':team is archived. Restore it before adding athletes.', ['team' => $lockedTeam->name]),
                ]);
            }

            $existing = Membership::withTrashed()
                ->where('athlete_id', $athlete->id)
                ->where('team_id', $team->id)
                ->first();

            if ($existing !== null) {
                if ($existing->trashed()) {
                    $existing->restore();
                }

                if ($existing->status !== MembershipStatus::Active) {
                    $existing->forceFill(['status' => MembershipStatus::Active, 'archived_at' => null])->save();
                }

                return $existing;
            }

            $team->athletes()->attach($athlete->id, [
                'status' => MembershipStatus::Active->value,
                'joined_at' => today(),
            ]);

            return Membership::query()
                ->where('athlete_id', $athlete->id)
                ->where('team_id', $team->id)
                ->firstOrFail();
        });
    }
}
