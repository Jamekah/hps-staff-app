<?php

namespace App\Actions\Sessions;

use App\Enums\SessionStatus;
use App\Models\Campaign;
use App\Models\TestingSession;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Create a testing session on an ACTIVE campaign with a non-empty battery. The first session
 * locks the campaign's battery (it never unlocks), so every session tests the same battery.
 */
class CreateSession
{
    /**
     * @param  array<string, mixed>  $input  title, session_date (Y-m-d)
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(User $user, Campaign $campaign, array $input): TestingSession
    {
        Gate::forUser($user)->authorize('create', [TestingSession::class, $campaign]);

        $data = Validator::make($input, [
            'title' => ['required', 'string', 'max:100'],
            'session_date' => ['required', 'date_format:Y-m-d'],
        ], [], [
            'session_date' => __('session date'),
        ])->validate();

        return DB::transaction(function () use ($user, $campaign, $data): TestingSession {
            // Same row lock as the battery editor: the battery cannot change under a new session.
            $campaign = Campaign::query()->lockForUpdate()->findOrFail($campaign->id);

            if (! $campaign->isActive()) {
                throw ValidationException::withMessages(['session' => __('This campaign is closed. Reopen it to add a session.')]);
            }

            if (! $campaign->tests()->exists()) {
                throw ValidationException::withMessages(['session' => __('Add tests to the campaign’s battery before creating a session.')]);
            }

            $session = new TestingSession;
            $session->forceFill([
                'campaign_id' => $campaign->id,
                'title' => trim((string) $data['title']),
                'session_date' => $data['session_date'],
                'status' => SessionStatus::Open,
                'created_by' => $user->id,
            ])->save();

            if (! $campaign->battery_locked) {
                $campaign->forceFill(['battery_locked' => true])->save();
            }

            return $session;
        });
    }
}
