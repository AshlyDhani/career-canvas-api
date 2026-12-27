<?php

namespace App\Domains\Seo\Console\Commands;

use App\Domains\Jobs\Models\Job;
use App\Domains\Seo\Services\SearchEngineNotifier;
use App\Domains\Seo\Support\SiteUrl;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Tells search engines about job pages that changed since the last run. New or
 * edited live listings and listings that just expired are URL_UPDATED: an
 * expired listing keeps its page for the retention window, it only loses its
 * JobPosting markup. Withdrawn listings are URL_DELETED (purged ones are
 * reported by `jobs:purge-expired`). Scheduled every 10 minutes by
 * SeoServiceProvider.
 *
 * Google only receives listings that carry JobPosting markup (a named employer
 * and a source that allows resubmission) - the Indexing API is not for other
 * page types. IndexNow receives every changed indexable URL.
 */
class NotifySearchEngines extends Command
{
    protected $signature = 'seo:notify-search-engines
        {--since= : ISO date/time to look back to (default: the previous run, or 1 hour)}
        {--dry-run : List what would be sent without sending}';

    protected $description = 'Push new/expired job URLs to Google (Indexing API) and IndexNow';

    private const CURSOR = 'seo:indexing:cursor';

    public function handle(SearchEngineNotifier $notifier): int
    {
        if (! $notifier->indexNowEnabled() && ! $notifier->googleEnabled() && ! $this->option('dry-run')) {
            $this->line('No indexing credentials configured; nothing to do.');

            return self::SUCCESS;
        }

        $startedAt = now();
        $since = $this->option('since')
            ? now()->parse((string) $this->option('since'))
            : (Cache::get(self::CURSOR) ?? now()->subHour());
        $batch = max(1, (int) config('seo.indexing.batch_size', 500));
        $blocked = array_map('strtolower', (array) config('seo.no_job_posting_sources', []));

        $live = Job::query()->published()->with('company')
            ->where('updated_at', '>', $since)->orderBy('updated_at')->limit($batch)->get();

        // Expired: still a page, now without JobPosting markup.
        $expired = Job::query()->where('status', 'expired')->with('company')
            ->where('updated_at', '>', $since)->orderBy('updated_at')->limit($batch)->get();

        // Withdrawn: the page is gone.
        $gone = Job::query()->where('status', 'closed')->with('company')
            ->where('updated_at', '>', $since)->orderBy('updated_at')->limit($batch)->get();

        $liveUrls = $live->map(fn (Job $j) => SiteUrl::job($j->slug))->all();
        $expiredUrls = $expired->map(fn (Job $j) => SiteUrl::job($j->slug))->all();
        $goneUrls = $gone->map(fn (Job $j) => SiteUrl::job($j->slug))->all();

        $eligible = fn ($jobs) => $jobs->filter(function (Job $j) use ($blocked): bool {
            $name = trim((string) $j->company?->name);

            return $name !== '' && strcasecmp($name, 'Unknown') !== 0
                && ! in_array(strtolower((string) $j->source_name), $blocked, true);
        })->map(fn (Job $j) => SiteUrl::job($j->slug))->values()->all();

        $googleLive = array_merge($eligible($live), $eligible($expired));
        $googleGone = $eligible($gone);

        $this->info(sprintf(
            'Since %s: %d live, %d expired, %d withdrawn (Google-eligible: %d updated / %d deleted).',
            $since->toDateTimeString(), count($liveUrls), count($expiredUrls), count($goneUrls), count($googleLive), count($googleGone),
        ));

        if ($this->option('dry-run')) {
            foreach (array_slice(array_merge($liveUrls, $expiredUrls, $goneUrls), 0, 20) as $url) {
                $this->line("  {$url}");
            }

            return self::SUCCESS;
        }

        $indexNow = $notifier->indexNow(array_merge($liveUrls, $expiredUrls, $goneUrls));
        $googleSent = $notifier->google($googleLive, 'URL_UPDATED') + $notifier->google($googleGone, 'URL_DELETED');
        $this->info("Sent: IndexNow {$indexNow}, Google {$googleSent}.");
        $notifier->rememberRun([
            'live' => count($liveUrls),
            'expired' => count($expiredUrls),
            'gone' => count($goneUrls),
            'indexnow' => $indexNow,
            'google' => $googleSent,
        ]);

        // Oldest first, so a full batch resumes from where it stopped. When both
        // lists overflow, resume from the earlier point (resending is harmless).
        $cursor = $startedAt;
        foreach ([$live, $expired, $gone] as $jobs) {
            if ($jobs->count() >= $batch) {
                $cursor = $cursor->min($jobs->last()->updated_at);
            }
        }
        Cache::forever(self::CURSOR, $cursor);

        return self::SUCCESS;
    }
}
