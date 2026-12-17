<?php

namespace App\Actions\Testing;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

/**
 * Switches `can_test` on or off — and nothing else. This is the one place an admin may change
 * anything on an account that has a login (UserPolicy::setTester); `UserPolicy::update` still
 * refuses them, so it writes the single column directly rather than going through a form.
 */
class SetTester
{
    /**
     * @throws AuthorizationException unless the actor is an admin and the target an active,
     *                                login-enabled non-admin
     */
    public function handle(User $admin, User $target, bool $canTest): User
    {
        Gate::forUser($admin)->authorize('setTester', $target);

        if ($target->can_test !== $canTest) {
            $target->forceFill(['can_test' => $canTest])->save();
        }

        return $target;
    }
}
