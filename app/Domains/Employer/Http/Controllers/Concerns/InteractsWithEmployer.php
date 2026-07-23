<?php

namespace App\Domains\Employer\Http\Controllers\Concerns;

use App\Domains\Employer\Exceptions\ForbiddenException;
use App\Domains\Employer\Models\EmployerProfile;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;

/**
 * Shared employer-resolution + ownership helpers for Stream C controllers.
 */
trait InteractsWithEmployer
{
    /**
     * The authenticated user's employer profile, or a 404 if they haven't
     * created one yet.
     */
    protected function employerProfile(Request $request): EmployerProfile
    {
        $profile = EmployerProfile::where('user_id', $request->user()->id)->first();

        if ($profile === null) {
            throw (new ModelNotFoundException)->setModel(EmployerProfile::class);
        }

        return $profile;
    }

    /**
     * Guard that a resource belongs to the given employer profile. Returns 403
     * rather than 404 so ownership violations are unambiguous in tests/logs.
     */
    protected function assertOwned(int $ownerProfileId, EmployerProfile $profile): void
    {
        if ($ownerProfileId !== $profile->id) {
            throw new ForbiddenException('You do not own this resource.');
        }
    }
}
