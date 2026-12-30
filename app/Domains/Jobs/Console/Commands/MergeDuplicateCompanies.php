<?php

namespace App\Domains\Jobs\Console\Commands;

use App\Domains\Jobs\Services\DuplicateCompanies;
use Illuminate\Console\Command;

/**
 * Joins companies that are one employer listed under two spellings of its
 * name (DuplicateCompanies). New adverts are filed with the right company as
 * they come in; this is for the ones already on the site, and runs every hour
 * as a safety net.
 */
class MergeDuplicateCompanies extends Command
{
    protected $signature = 'companies:merge-duplicates {--dry-run : List what would be joined without changing anything}';

    protected $description = 'Join companies that are the same employer under two spellings of its name';

    public function handle(DuplicateCompanies $duplicates): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $renamed = $duplicates->tidyNames($dryRun);

        foreach ($renamed as $name) {
            $this->line("  name: {$name['from']}  =>  {$name['to']}");
        }

        $merged = $duplicates->sweep($dryRun);
        $joined = 0;

        foreach ($merged as $pair) {
            if ($pair['skipped']) {
                $this->warn("  left for an admin (an employer runs it): {$pair['kept']}");

                continue;
            }

            $joined++;
            $this->line("  {$pair['dropped']} ({$pair['jobs']} jobs)  =>  {$pair['kept']}");
        }

        $names = count($renamed);
        $this->info($dryRun
            ? "{$names} name(s) would be tidied and {$joined} duplicate company page(s) joined (dry run)."
            : "Tidied {$names} name(s) and joined {$joined} duplicate company page(s).");

        return self::SUCCESS;
    }
}
