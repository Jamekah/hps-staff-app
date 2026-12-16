<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Benchmark Owner
    |--------------------------------------------------------------------------
    |
    | The one account that may edit the Testing catalogue: benchmark sets,
    | test definitions, guidance, grading scales and the grade vocabulary
    | (the `manage-benchmarks` gate).
    |
    | Being a super admin is not enough, because a super admin can create
    | another super admin on the Users page. The gate needs BOTH the
    | super_admin role AND this email, compared trimmed and lowercased.
    |
    | Fails closed: unset or blank means nobody passes. Set it in the local
    | .env and in Laravel Cloud to the email the owner signs in with. Never
    | commit the address.
    |
    */

    'owner_email' => env('TESTING_OWNER_EMAIL'),

];
