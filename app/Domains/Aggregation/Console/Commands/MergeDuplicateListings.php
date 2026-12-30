<?php

namespace App\Domains\Aggregation\Console\Commands;

use App\Domains\Aggregation\Services\DuplicateListings;
use Illuminate\Console\Command;

/**
 * Joins listings that are one vacancy collected from more than one source
 * (DuplicateListings). New listings are checked as they come in; this is for
 * the ones already on the site, and runs every hour as a safety net.
 */
class MergeDuplicateListings extends Command
{
    protected $signature = 'aggregation:merge-duplicates {--dry-run : List what would be joined without changing anything}';

    protected $description = 'Join listings that are the same vacancy from different sources';

    public function handle(DuplicateListings $duplicates): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $merged = $duplicates->sweep($dryRun);

        foreach ($merged as $pair) {
            $this->line("  {$pair['title']}: {$pair['dropped']}  =>  {$pair['kept']}");
        }

        $count = count($merged);
        $this->info($dryRun ? "{$count} duplicate listing(s) would be joined (dry run)." : "Joined {$count} duplicate listing(s).");

        return self::SUCCESS;
    }
}
