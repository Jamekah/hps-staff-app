<?php

namespace App\Actions\Results;

use App\Enums\SessionStatus;
use App\Grading\TrialLayout;
use App\Models\SessionParticipant;
use App\Models\TestDefinition;
use App\Models\TestingSession;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Save trials for one battery test across the session's participants (the station flow:
 * pick a test, enter it for everyone) and re-grade each participant (Phase 2, E7).
 *
 * Only while the session is open, by any tester while the team is active. Values are
 * validated per field (number, at most 3 decimal places, blank allowed) before anything is
 * written; then every affected participant is re-graded against the campaign's pins.
 */
class RecordResults
{
    public function __construct(private readonly GradeParticipant $grader) {}

    /**
     * @param  array<array-key, mixed>  $entries  participant id → side → field → value
     * @return int the participants saved
     *
     * @throws AuthorizationException
     * @throws ValidationException errors keyed "entries.{participantId}.{side}.{field}"
     */
    public function saveTest(User $user, TestingSession $session, TestDefinition $test, array $entries): int
    {
        Gate::forUser($user)->authorize('update', $session);

        return DB::transaction(function () use ($user, $session, $test, $entries): int {
            $session = TestingSession::query()->lockForUpdate()->with('campaign.tests')->findOrFail($session->id);

            if ($session->status === SessionStatus::Finalised) {
                throw ValidationException::withMessages(['results' => __('This session is finalised: its results are read-only. An admin can reopen it.')]);
            }

            if (! $session->campaign->tests->contains('id', $test->id)) {
                throw ValidationException::withMessages(['results' => __('That test is not in this campaign’s battery.')]);
            }

            $participants = SessionParticipant::query()
                ->where('testing_session_id', $session->id)
                ->whereNull('archived_at')
                ->with('athlete')
                ->get()
                ->keyBy('id');

            $layout = TrialLayout::for($test);
            $normalised = [];
            $errors = [];

            foreach ($entries as $participantId => $entry) {
                if (! $participants->has((int) $participantId)) {
                    throw ValidationException::withMessages(['results' => __('Results can only be entered for the session’s participants.')]);
                }

                try {
                    $normalised[(int) $participantId] = $layout->normalise(is_array($entry) ? $entry : [], "entries.{$participantId}");
                } catch (ValidationException $exception) {
                    $errors = [...$errors, ...$exception->errors()];
                }
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            foreach ($normalised as $participantId => $raw) {
                $participant = $participants->get($participantId);
                $all = $this->grader->storedRaw($participant);
                $all[$test->id] = $raw;

                $this->grader->handle($participant, $all, $user->id);
            }

            return count($normalised);
        });
    }

    /**
     * One battery test, from a page that may be out of date: several testers can have the same
     * test open. Only the values this tester changed ($entries against $loaded, what their page
     * was given) are written, on top of what is stored NOW, so nobody's save undoes another's.
     *
     * A value someone else changed meanwhile to something different is a conflict: it is left as
     * stored and reported, never overwritten. Everything else is still saved. Invalid values
     * refuse the whole save, as in saveTest().
     *
     * @param  array<array-key, mixed>  $entries  participant id → side → field → value, as on screen
     * @param  array<array-key, mixed>  $loaded  the same shape, as the page was given it
     * @return array{saved: int, conflicts: array<int, array<string, array<int|string, string>>>} conflicts hold the stored value that was kept
     *
     * @throws AuthorizationException
     * @throws ValidationException errors keyed "entries.{participantId}.{side}.{field}"
     */
    public function saveTestChanges(User $user, TestingSession $session, TestDefinition $test, array $entries, array $loaded): array
    {
        Gate::forUser($user)->authorize('update', $session);

        return DB::transaction(function () use ($user, $session, $test, $entries, $loaded): array {
            // The lock makes "what is stored now" true until this save commits.
            $session = TestingSession::query()->lockForUpdate()->findOrFail($session->id);
            $layout = TrialLayout::for($test);
            $participants = SessionParticipant::query()->where('testing_session_id', $session->id)->get()->keyBy('id');

            $text = fn (mixed $value): string => is_scalar($value) ? trim((string) $value) : '';
            $write = [];
            $conflicts = [];

            foreach ($loaded as $participantId => $sides) {
                $participantId = (int) $participantId;
                $changed = [];

                foreach ($layout->sides as $side) {
                    foreach ($layout->fields as $field) {
                        $before = $text($sides[$side][$field] ?? null);
                        $typed = $entries[$participantId][$side][$field] ?? '';

                        if (! is_scalar($typed) || $text($typed) !== $before) {
                            $changed[$side][$field] = [$typed, $before];
                        }
                    }
                }

                if ($changed === []) {
                    continue;
                }

                $participant = $participants->get($participantId);
                $stored = $participant === null ? [] : ($this->grader->storedRaw($participant)[$test->id] ?? []);
                $merged = array_replace_recursive($layout->blank(), $stored);
                $dirty = false;

                foreach ($changed as $side => $fields) {
                    foreach ($fields as $field => [$typed, $before]) {
                        $now = $text($stored[$side][$field] ?? null);

                        if ($now !== $before && $now !== $text($typed)) {
                            $conflicts[$participantId][$side][$field] = $now;

                            continue;
                        }

                        $merged[$side][$field] = $typed;
                        $dirty = true;
                    }
                }

                if ($dirty) {
                    $write[$participantId] = $merged;
                }
            }

            // Also refuses a finalised session, a test outside the battery and removed athletes.
            $saved = $this->saveTest($user, $session, $test, $write);

            return ['saved' => $saved, 'conflicts' => $conflicts];
        });
    }

    /**
     * A paper sheet at once: several athletes, several tests. Each athlete is re-graded once,
     * with every test they have, so tests not on the form keep their stored values.
     *
     * @param  array<array-key, mixed>  $entries  participant id → test id → side → field → value
     * @param  string  $errorPrefix  the form's property name, for the error keys
     * @return int the participants saved
     *
     * @throws AuthorizationException
     * @throws ValidationException errors keyed "{prefix}.{participantId}.{testId}.{side}.{field}"
     */
    public function saveSheet(User $user, TestingSession $session, array $entries, string $errorPrefix = 'entries'): int
    {
        Gate::forUser($user)->authorize('update', $session);

        return DB::transaction(function () use ($user, $session, $entries, $errorPrefix): int {
            $session = TestingSession::query()->lockForUpdate()->with('campaign.tests')->findOrFail($session->id);

            if ($session->status === SessionStatus::Finalised) {
                throw ValidationException::withMessages(['results' => __('This session is finalised: its results are read-only. An admin can reopen it.')]);
            }

            $battery = $session->campaign->tests->keyBy('id');

            $participants = SessionParticipant::query()
                ->where('testing_session_id', $session->id)
                ->whereNull('archived_at')
                ->with('athlete')
                ->get()
                ->keyBy('id');

            $normalised = [];
            $errors = [];

            foreach ($entries as $participantId => $tests) {
                if (! $participants->has((int) $participantId)) {
                    throw ValidationException::withMessages(['results' => __('Results can only be entered for the session’s participants.')]);
                }

                foreach (is_array($tests) ? $tests : [] as $testId => $entry) {
                    $test = $battery->get((int) $testId);

                    if ($test === null) {
                        throw ValidationException::withMessages(['results' => __('That test is not in this campaign’s battery.')]);
                    }

                    try {
                        $normalised[(int) $participantId][$test->id] = TrialLayout::for($test)
                            ->normalise(is_array($entry) ? $entry : [], "{$errorPrefix}.{$participantId}.{$test->id}");
                    } catch (ValidationException $exception) {
                        $errors = [...$errors, ...$exception->errors()];
                    }
                }
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            foreach ($normalised as $participantId => $tests) {
                $participant = $participants->get($participantId);
                $all = $this->grader->storedRaw($participant);

                foreach ($tests as $testId => $raw) {
                    $all[$testId] = $raw;
                }

                $this->grader->handle($participant, $all, $user->id);
            }

            return count($normalised);
        });
    }
}
