<?php

namespace App\Domains\Admin\Services;

use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Employer\Models\JobPost;
use App\Models\User;
use DomainException;

/**
 * Deleting an employer or a user from the admin panel.
 *
 * The database cascades employer profile -> job posts on its own, but a cascade
 * skips model events, so the public listings those posts fed would stay live
 * with a dead Apply button. Posts are therefore removed through the model
 * first: JobPostObserver then closes and detaches each listing.
 */
class AccountRemoval
{
    public function __construct(private readonly AdminAudit $audit) {}

    public function deleteEmployer(User $admin, EmployerProfile $profile): void
    {
        $this->releaseListings($profile);

        $this->audit->record($admin, 'delete_employer', $profile, metadata: ['company_name' => $profile->company_name]);

        $profile->delete();
    }

    public function deleteUser(User $admin, User $user): void
    {
        if ($admin->is($user)) {
            throw new DomainException('You cannot delete your own account.');
        }

        $profile = EmployerProfile::where('user_id', $user->id)->first();

        if ($profile !== null) {
            $this->releaseListings($profile);
        }

        $this->audit->record($admin, 'delete_user', $user, metadata: ['email' => $user->email, 'role' => $user->role->value]);

        $user->delete();
    }

    /** Force-delete the employer's posts one by one so each listing is closed. */
    public function releaseListings(EmployerProfile $profile): int
    {
        $posts = JobPost::withTrashed()->where('employer_profile_id', $profile->id)->get();

        $posts->each(fn (JobPost $post) => $post->forceDelete());

        return $posts->count();
    }
}
