<?php

namespace App\Testing\Catalogue;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * The catalogue services' own check, made before any write whoever calls them: the signed-in
 * user must pass manage-benchmarks (the owner alone — a super admin signed in with
 * TESTING_OWNER_EMAIL; nobody when it is blank). Anyone else gets a 403.
 */
trait AuthorisesOwner
{
    private function authoriseOwner(): User
    {
        Gate::authorize('manage-benchmarks');

        /** @var User */
        return Auth::user();
    }
}
