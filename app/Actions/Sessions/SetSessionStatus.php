<?php

namespace App\Actions\Sessions;

use App\Enums\SessionStatus;
use App\Models\TestingSession;
use App\Models\User;
use App\Testing\TestingAudit;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Finalise a session (its results become the read-only record progression and reports use)
 * or reopen a finalised one for corrections — reopening is ADMIN-ONLY. Both are audited.
 * Re-finalising after corrections keeps the same benchmark pins, so grades stay consistent.
 */
class SetSessionStatus
{
    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function finalise(User $user, TestingSession $session): TestingSession
    {
        Gate::forUser($user)->authorize('update', $session);

        return DB::transaction(function () use ($user, $session): TestingSession {
            $session = TestingSession::query()->lockForUpdate()->findOrFail($session->id);

            if ($session->status === SessionStatus::Finalised) {
                throw ValidationException::withMessages(['session' => __('This session is already finalised.')]);
            }

            $session->forceFill(['status' => SessionStatus::Finalised])->save();

            TestingAudit::record($user, TestingAudit::SESSION_FINALISED, $session, [
                'campaign_id' => $session->campaign_id,
                'title' => $session->title,
                'results' => $session->results()->count(),
            ]);

            return $session;
        });
    }

    /**
     * @throws AuthorizationException unless the user is an admin
     * @throws ValidationException
     */
    public function reopen(User $user, TestingSession $session, ?string $reason = null): TestingSession
    {
        Gate::forUser($user)->authorize('reopen', $session);

        return DB::transaction(function () use ($user, $session, $reason): TestingSession {
            $session = TestingSession::query()->lockForUpdate()->findOrFail($session->id);

            if ($session->status !== SessionStatus::Finalised) {
                throw ValidationException::withMessages(['session' => __('Only a finalised session can be reopened.')]);
            }

            $session->forceFill(['status' => SessionStatus::Open])->save();

            TestingAudit::record($user, TestingAudit::SESSION_REOPENED, $session, [
                'campaign_id' => $session->campaign_id,
                'title' => $session->title,
                'reason' => blank($reason) ? null : trim((string) $reason),
            ]);

            return $session;
        });
    }
}
