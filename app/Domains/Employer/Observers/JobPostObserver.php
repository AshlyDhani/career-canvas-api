<?php

namespace App\Domains\Employer\Observers;

use App\Domains\Employer\Models\JobPost;
use App\Domains\Employer\Services\JobPostSyndicationService;

/**
 * Keeps a post's public listing in step with the post itself.
 *
 * Deliberately an observer rather than calls sprinkled through
 * JobPostController: a post's status changes from seven different actions
 * (update, submit, close, renew, approve, reject, delete) plus seeders and
 * future admin tooling, and a listing left behind after a post closes is worse
 * than one that never appeared - it is a live Apply button on a dead job.
 */
class JobPostObserver
{
    public function __construct(private readonly JobPostSyndicationService $syndication) {}

    /**
     * Covers create and every update. sync() is a no-op for posts that are not
     * publicly visible and have no listing yet, which is the common case for
     * drafts.
     */
    public function saved(JobPost $post): void
    {
        $this->syndication->sync($post);
    }

    /** Soft delete - take the listing down but keep the row. */
    public function deleted(JobPost $post): void
    {
        $this->syndication->withdraw($post);
    }

    public function restored(JobPost $post): void
    {
        $this->syndication->sync($post);
    }

    /**
     * Runs *before* the row goes, while `job_post_id` still resolves. The FK is
     * nullOnDelete, so afterwards the listing could not be found by post id.
     */
    public function forceDeleting(JobPost $post): void
    {
        $this->syndication->detach($post);
    }
}
