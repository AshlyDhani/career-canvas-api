<?php

namespace App\Domains\Jobs\Console\Commands;

use App\Domains\Jobs\Models\Job;
use App\Domains\Jobs\Services\ExpiredJobPurger;
use Illuminate\Console\Command;

/**
 * Deletes listings that have been closed for more than
 * Job::CLOSED_RETENTION_DAYS (90) days. Scheduled daily. Closed listings inside
 * that window are left alone: they stay on the site marked as closed.
 */
class PurgeExpiredJobs extends Command
{
    protected $signature = 'jobs:purge-expired {--dry-run : List what would be deleted without deleting}';

    protected $description = 'Delete job listings that closed more than 90 days ago';

    public function handle(ExpiredJobPurger $purger): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $result = $purger->purge($dryRun);

        if ($dryRun) {
            foreach (array_slice($result['slugs'], 0, 50) as $slug) {
                $this->line("  {$slug}");
            }
        }

        $days = Job::CLOSED_RETENTION_DAYS;
        $this->info($dryRun
            ? "{$result['count']} listing(s) closed for more than {$days} days would be deleted (dry run)."
            : "Deleted {$result['count']} listing(s) closed for more than {$days} days.");

        return self::SUCCESS;
    }
}
