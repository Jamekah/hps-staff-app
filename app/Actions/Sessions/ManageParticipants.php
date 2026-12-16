<?php

namespace App\Actions\Sessions;

use App\Enums\AgeGroup;
use App\Enums\MembershipStatus;
use App\Models\Athlete;
use App\Models\Cohort;
use App\Models\Membership;
use App\Models\SessionParticipant;
use App\Models\TestingSession;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * A session's participants: add athletes of the campaign's team and archive (never delete)
 * them. Each session has its own set.
 *
 * Ported from the Hub with the age group fixed: HPS tests adults only, so every participant is
 * graded as Open and there is no setAgeGroup(), no date-of-birth suggestion and no under-15 flag.
 * An athlete whose gender matches no benchmark cohort is flagged — their results stay ungraded
 * until that is resolved.
 */
class ManageParticipants
{
    /**
     * Add athletes (or bring back archived ones). They must be ACTIVE members of the campaign's
     * team. Already-active participants are left as they are.
     *
     * @param  array<array-key, mixed>  $athleteIds
     * @return list<SessionParticipant> the participants added or restored
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function add(User $user, TestingSession $session, array $athleteIds): array
    {
        Gate::forUser($user)->authorize('update', $session);
        $this->ensureOpen($session);

        $ids = array_values(array_unique(array_map('intval', array_filter($athleteIds, 'is_numeric'))));

        if ($ids === []) {
            throw ValidationException::withMessages(['athletes' => __('Choose at least one athlete.')]);
        }

        $team = $session->campaign->team;
        $members = Membership::query()
            ->where('team_id', $team->id)
            ->where('status', MembershipStatus::Active)
            ->whereIn('athlete_id', $ids)
            ->pluck('athlete_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (($refused = array_diff($ids, $members)) !== []) {
            $names = Athlete::query()->whereIn('id', $refused)->orderBy('full_name')->pluck('full_name')->all();

            throw ValidationException::withMessages(['athletes' => $names === []
                ? __('Only athletes of :team can take part.', ['team' => $team->name])
                : __('Only active members of :team can take part. Not a member: :names.', ['team' => $team->name, 'names' => implode(', ', $names)])]);
        }

        return DB::transaction(function () use ($user, $session, $ids): array {
            $athletes = Athlete::query()->whereIn('id', $ids)->get()->keyBy('id');
            $existing = SessionParticipant::query()->where('testing_session_id', $session->id)->whereIn('athlete_id', $ids)->get()->keyBy('athlete_id');
            $changed = [];

            foreach ($ids as $id) {
                $participant = $existing->get($id);

                if ($participant !== null && ! $participant->isArchived()) {
                    continue;
                }

                $participant ??= (new SessionParticipant)->forceFill([
                    'testing_session_id' => $session->id,
                    'athlete_id' => $id,
                ]);

                $participant->forceFill([...$this->defaultsFor($athletes->get($id)), 'archived_at' => null, 'added_by' => $user->id])->save();
                $changed[] = $participant;
            }

            return $changed;
        });
    }

    /**
     * Remove a participant from the session by archiving the row. Whatever they recorded is
     * kept; adding them back reuses the same row.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function archive(User $user, SessionParticipant $participant): SessionParticipant
    {
        Gate::forUser($user)->authorize('update', $participant->session);
        $this->ensureOpen($participant->session);

        if (! $participant->isArchived()) {
            $participant->forceFill(['archived_at' => now()])->save();
        }

        return $participant;
    }

    /**
     * A finalised session's participants (and results) are read-only.
     *
     * @throws ValidationException
     */
    private function ensureOpen(TestingSession $session): void
    {
        if ($session->isFinalised()) {
            throw ValidationException::withMessages(['participants' => __('This session is finalised: its participants and results are read-only.')]);
        }
    }

    /**
     * The add-time defaults: always Open, and whether the gender maps to a benchmark cohort.
     *
     * @return array{age_group: AgeGroup, gender_unmapped: bool}
     */
    public function defaultsFor(Athlete $athlete): array
    {
        return [
            'age_group' => AgeGroup::Open,
            'gender_unmapped' => Cohort::genderFor((string) $athlete->getRawOriginal('gender')) === null,
        ];
    }
}
