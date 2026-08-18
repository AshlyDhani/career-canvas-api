<?php

namespace App\Domains\Jobs\Console\Commands;

use App\Domains\Jobs\Models\Job;
use Illuminate\Console\Command;

/**
 * Re-derives `application_instructions` and `apply_method` for every listing.
 *
 * Ingestion does this per listing from now on; this backfills rows that were
 * already in the table, and doubles as the repair tool after a change to the
 * extraction rules in ApplicationInstructions.
 */
class BackfillApplyRouting extends Command
{
    protected $signature = 'jobs:backfill-apply-routing {--dry-run : Report what would change without writing}';

    protected $description = 'Extract How-to-Apply instructions and set apply_method on existing listings';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $counts = [];
        $changed = 0;

        Job::query()->chunkById(200, function ($jobs) use (&$counts, &$changed, $dryRun) {
            foreach ($jobs as $job) {
                $before = [$job->application_instructions, $job->apply_method?->value];

                // Syndicated employer posts keep the employer's own fields —
                // their descriptions are first-party, not scraped pages.
                $job->syncApplyRouting(extractFromDescription: $job->job_post_id === null);

                $method = $job->apply_method->value;
                $counts[$method] = ($counts[$method] ?? 0) + 1;

                if ($before !== [$job->application_instructions, $method]) {
                    $changed++;

                    if (! $dryRun) {
                        $job->saveQuietly();
                    }
                }
            }
        });

        ksort($counts);

        foreach ($counts as $method => $count) {
            $this->line(sprintf('  %-13s %d', $method, $count));
        }

        $this->info($dryRun
            ? "{$changed} listing(s) would change (dry run)."
            : "Updated {$changed} listing(s).");

        return self::SUCCESS;
    }
}
