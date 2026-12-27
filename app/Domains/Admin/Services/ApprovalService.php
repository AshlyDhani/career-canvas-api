<?php

namespace App\Domains\Admin\Services;

use App\Domains\Employer\Enums\JobPostStatus;
use App\Domains\Employer\Enums\VerificationStatus;
use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Employer\Models\JobPost;
use App\Models\User;

/**
 * Employer verification and job post approval.
 *
 * One place for the rules, used by both the admin API (ApprovalController) and
 * the admin panel, so a post approved from either lands in the same state.
 * Saving a post fires JobPostObserver, which carries the result through to the
 * public job_listings row.
 */
class ApprovalService
{
    /** Days an approved post stays live. */
    public const LIVE_DAYS = 30;

    public function __construct(private readonly AdminAudit $audit) {}

    public function approveJob(User $admin, JobPost $post): JobPost
    {
        $post->update([
            'status' => JobPostStatus::Live->value,
            'approved_at' => now(),
            'published_at' => now(),
            'expires_at' => now()->addDays(self::LIVE_DAYS),
        ]);

        $this->audit->record($admin, 'approve_job', $post);

        return $post;
    }

    /** Back to draft: the employer can fix it and submit again. */
    public function rejectJob(User $admin, JobPost $post, ?string $note = null): JobPost
    {
        $post->update([
            'status' => JobPostStatus::Draft->value,
            'approved_at' => null,
        ]);

        $this->audit->record($admin, 'reject_job', $post, $note);

        return $post;
    }

    public function approveEmployer(User $admin, EmployerProfile $profile): EmployerProfile
    {
        $profile->update([
            'verification_status' => VerificationStatus::Verified->value,
            'verified_at' => now(),
        ]);

        $this->audit->record($admin, 'approve_employer', $profile);

        return $profile;
    }

    public function rejectEmployer(User $admin, EmployerProfile $profile, ?string $note = null): EmployerProfile
    {
        $profile->update([
            'verification_status' => VerificationStatus::Rejected->value,
            'verified_at' => null,
        ]);

        $this->audit->record($admin, 'reject_employer', $profile, $note);

        return $profile;
    }
}
