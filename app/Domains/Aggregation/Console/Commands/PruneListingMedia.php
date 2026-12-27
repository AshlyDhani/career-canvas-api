<?php

namespace App\Domains\Aggregation\Console\Commands;

use App\Domains\Aggregation\Services\ListingMedia;
use App\Domains\Jobs\Models\Job;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes copied flyers and PDF notices (`job-media/`, see ListingMedia) that no
 * job points at any more: the job was purged after its 90 days, or the source
 * replaced the file. Scheduled daily.
 *
 * A file younger than two days is always kept: a scrape stores the file before
 * it saves the job, so a fresh file with no job yet is not an orphan.
 */
class PruneListingMedia extends Command
{
    protected $signature = 'aggregation:prune-media {--dry-run : List what would be deleted without deleting it}';

    protected $description = 'Delete copied job flyers and PDF notices that no job uses any more';

    public function handle(): int
    {
        $disk = Storage::disk('public');
        $cutoff = Carbon::now()->subDays(2)->getTimestamp();

        /** @var array<string, true> $inUse disk paths some job still shows */
        $inUse = [];

        Job::query()
            ->where('flyer_url', 'like', '%/'.ListingMedia::DIRECTORY.'/%')
            ->pluck('flyer_url')
            ->each(function (string $url) use (&$inUse): void {
                $path = ListingMedia::diskPath($url);

                if ($path !== null) {
                    $inUse[$path] = true;
                }
            });

        $deleted = 0;

        foreach ($disk->allFiles(ListingMedia::DIRECTORY) as $path) {
            if (isset($inUse[$path]) || $disk->lastModified($path) > $cutoff) {
                continue;
            }

            if ($this->option('dry-run')) {
                $this->line($path);
            } else {
                $disk->delete($path);
            }

            $deleted++;
        }

        $this->info(($this->option('dry-run') ? 'Would delete ' : 'Deleted ').$deleted.' unused file(s).');

        return self::SUCCESS;
    }
}
