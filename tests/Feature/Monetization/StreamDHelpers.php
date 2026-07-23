<?php

use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Monetization\Services\CreditLedger;
use App\Domains\Monetization\Enums\CreditReason;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

/*
|--------------------------------------------------------------------------
| Stream D shared test helpers
|--------------------------------------------------------------------------
| Required by each Stream D test file (Pest only auto-loads *Test.php, so this
| non-test file is pulled in explicitly). Names are prefixed `streamD` and
| guarded with function_exists so multiple requires never redeclare, and so they
| can't collide with another stream's global test helpers.
*/

if (! function_exists('streamDAdmin')) {
    /** Create and act as an admin; return the user. */
    function streamDAdmin(): User
    {
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);

        return $admin;
    }
}

if (! function_exists('streamDEmployer')) {
    /** Create an employer with a profile and act as them; return the profile. */
    function streamDEmployer(array $profileAttributes = []): EmployerProfile
    {
        $user = User::factory()->employer()->create();
        $profile = EmployerProfile::factory()->create(array_merge(['user_id' => $user->id], $profileAttributes));
        Sanctum::actingAs($user);

        return $profile;
    }
}

if (! function_exists('streamDCandidate')) {
    /** Create a candidate user (not acted-as). */
    function streamDCandidate(): User
    {
        return User::factory()->candidate()->create();
    }
}

if (! function_exists('streamDGiveCredits')) {
    /** Seed a user's credit balance through the ledger so balance_after is consistent. */
    function streamDGiveCredits(User $user, int $amount): void
    {
        app(CreditLedger::class)->grant($user, $amount, CreditReason::AdminGrant, 'test seed');
    }
}
