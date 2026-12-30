<?php

namespace App\Domains\AutoApply\Services;

use App\Domains\AutoApply\Models\AutoApplication;
use App\Domains\AutoApply\Models\AutoApplyProfile;
use App\Domains\Candidate\Enums\ApplicationStatus;
use App\Domains\Candidate\Enums\JobSource;
use App\Domains\Candidate\Models\ApplicationTracker;
use App\Domains\Jobs\Models\Job;
use App\Domains\Web\Support\ApplyRoute;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which adverts are worth the writer's time for one person: new since they
 * switched on, inside the fields and words they chose, taking applications by
 * email, and not answered by them before. The writer still reads each one and
 * may judge it not a fit; this only keeps the reading (which costs money) to
 * adverts that could be.
 */
class JobMatcher
{
    /** A second advert for the same post at the same address is not answered again inside this many days. */
    private const REPEAT_DAYS = 45;

    /**
     * @return array<int, array{job: Job, emails: array<int, string>}> oldest first
     */
    public function for(AutoApplyProfile $profile, int $limit): array
    {
        if ($limit < 1 || ! $profile->hasFilter()) {
            return [];
        }

        $found = [];

        foreach ($this->query($profile)->lazyById(200) as $job) {
            if (! $this->titleFits($profile, $job->title)) {
                continue;
            }

            $emails = self::emails($job);

            if ($emails === [] || $this->answeredBefore($profile, $job, $emails)) {
                continue;
            }

            $found[] = ['job' => $job, 'emails' => $emails];

            if (count($found) >= $limit) {
                break;
            }
        }

        return $found;
    }

    /**
     * The addresses an advert takes applications at. None when it is closed,
     * is applied to on the site itself, or sends people to a website.
     *
     * @return array<int, string>
     */
    public static function emails(Job $job): array
    {
        $route = ApplyRoute::for($job);

        if ($route->method !== 'instructions') {
            return [];
        }

        $emails = array_filter(array_map(fn ($email) => strtolower(trim((string) $email)), $route->emails), fn (string $email) => filter_var($email, FILTER_VALIDATE_EMAIL) !== false);

        return array_slice(array_values(array_unique($emails)), 0, 5);
    }

    /** @return Builder<Job> */
    private function query(AutoApplyProfile $profile): Builder
    {
        $taken = AutoApplication::query()
            ->where('user_id', $profile->user_id)
            ->whereNotNull('job_listing_id')
            ->select('job_listing_id');

        // A job the person has already moved past "saved" in their own tracker was applied to by hand.
        $tracked = ApplicationTracker::query()
            ->where('user_id', $profile->user_id)
            ->where('job_source', JobSource::Listing->value)
            ->where('status', '!=', ApplicationStatus::Saved->value)
            ->whereNotNull('job_id')
            ->select('job_id');

        return $this->open($profile)
            // A job an employer posted here is applied to on the site, not by email.
            ->whereNull('job_post_id')
            ->where('created_at', '>=', $profile->jobs_since ?? now())
            ->where('application_instructions', 'like', '%@%')
            ->whereNotIn('id', $taken)
            ->whereNotIn('id', $tracked)
            ->with(['company', 'hub', 'category']);
    }

    /**
     * Every open advert in the hubs and fields the person chose, however it
     * is applied to.
     *
     * @return Builder<Job>
     */
    private function open(AutoApplyProfile $profile): Builder
    {
        return Job::query()
            ->published()
            ->when(filled($profile->hubs), fn (Builder $q) => $q->whereHas('hub', fn (Builder $h) => $h->whereIn('slug', $profile->hubs)))
            ->when(filled($profile->categories), fn (Builder $q) => $q->whereHas('category', fn (Builder $c) => $c->whereIn('name', $profile->categories)));
    }

    /**
     * The open adverts that fit what the person asked for, newest first: the
     * ones auto apply can answer and the ones they must apply to themselves.
     * This is their own list to work through; nothing here costs a reading.
     *
     * @return array<int, int> job ids
     */
    public function fitting(AutoApplyProfile $profile, int $limit = 1000): array
    {
        if (! $profile->hasFilter()) {
            return [];
        }

        $ids = [];

        foreach ($this->open($profile)->select(['id', 'title'])->lazyByIdDesc(500, 'id') as $job) {
            if (! $this->titleFits($profile, (string) $job->title)) {
                continue;
            }

            $ids[] = (int) $job->id;

            if (count($ids) >= $limit) {
                break;
            }
        }

        return $ids;
    }

    private function titleFits(AutoApplyProfile $profile, string $title): bool
    {
        if (self::has($title, $profile->excluded_keywords ?? [])) {
            return false;
        }

        return blank($profile->keywords) || self::has($title, $profile->keywords);
    }

    /**
     * Whole words only: "IT" is in "IT Officer", not in "Credit Controller".
     *
     * @param  array<int, mixed>  $words
     */
    public static function has(string $title, array $words): bool
    {
        foreach ($words as $word) {
            $word = trim((string) $word);

            if ($word !== '' && preg_match('/(?<![\p{L}\p{N}])'.preg_quote($word, '/').'(?![\p{L}\p{N}])/iu', $title) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * The same post, re-advertised under a new listing, going to an address
     * this person has already written to about it.
     *
     * @param  array<int, string>  $emails
     */
    private function answeredBefore(AutoApplyProfile $profile, Job $job, array $emails): bool
    {
        return AutoApplication::query()
            ->where('user_id', $profile->user_id)
            ->whereIn('to_email', $emails)
            ->whereRaw('LOWER(job_title) = ?', [mb_strtolower(trim($job->title))])
            ->where('created_at', '>=', now()->subDays(self::REPEAT_DAYS))
            ->exists();
    }
}
