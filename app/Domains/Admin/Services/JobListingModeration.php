<?php

namespace App\Domains\Admin\Services;

use App\Domains\Employer\Enums\JobPostStatus;
use App\Domains\Jobs\Enums\JobStatus;
use App\Domains\Jobs\Models\Category;
use App\Domains\Jobs\Models\Job;
use App\Models\User;

/**
 * Admin actions on a public listing (job_listings).
 *
 * A listing has two possible owners. One scraped from a source belongs to the
 * aggregator; one with a job_post_id mirrors an employer's post and is rewritten
 * every time that post is saved. So for a post-backed listing the change is made
 * on the post (the observer then updates the listing), otherwise it would be
 * undone by the next sync.
 */
class JobListingModeration
{
    /** Days a reopened listing stays open when its old closing date has passed. */
    public const REOPEN_DAYS = 30;

    public function __construct(private readonly AdminAudit $audit) {}

    /** Take a listing off the site. Re-ingestion leaves a closed listing closed. */
    public function close(User $admin, Job $job): Job
    {
        if ($job->jobPost !== null) {
            $job->jobPost->update(['status' => JobPostStatus::Closed->value]);
        } else {
            $job->update(['status' => JobStatus::Closed->value]);
        }

        $this->audit->record($admin, 'close_job_listing', $job);

        return $job->refresh();
    }

    public function reopen(User $admin, Job $job): Job
    {
        $deadline = $job->deadline_at === null || $job->deadline_at->isPast()
            ? now()->addDays(self::REOPEN_DAYS)
            : $job->deadline_at;

        if ($job->jobPost !== null) {
            $job->jobPost->update([
                'status' => JobPostStatus::Live->value,
                'published_at' => $job->jobPost->published_at ?? now(),
                'expires_at' => $deadline,
            ]);
        } else {
            $job->update([
                'status' => JobStatus::Published->value,
                'published_at' => $job->published_at ?? now(),
                'deadline_at' => $deadline,
            ]);
        }

        $this->audit->record($admin, 'reopen_job_listing', $job);

        return $job->refresh();
    }

    public function setFeatured(User $admin, Job $job, bool $featured): Job
    {
        if ($job->jobPost !== null) {
            $job->jobPost->update(['is_featured' => $featured]);
        } else {
            $job->update(['is_featured' => $featured]);
        }

        $this->audit->record($admin, $featured ? 'feature_job_listing' : 'unfeature_job_listing', $job);

        return $job->refresh();
    }

    /**
     * File the listing under a category by hand and lock it, so the classifier
     * (jobs:recategorize, re-ingestion, post syndication) keeps the choice.
     */
    public function setCategory(User $admin, Job $job, Category $category): Job
    {
        $from = $job->category?->slug;

        $job->update(['category_id' => $category->id, 'category_locked' => true]);
        $job->setRelation('category', $category);
        $job->refreshSearchDocument();

        $this->audit->record($admin, 'set_job_category', $job, metadata: ['from' => $from, 'to' => $category->slug]);

        return $job;
    }
}
