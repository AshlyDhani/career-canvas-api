<?php

namespace App\Domains\Jobs\Console\Commands;

use App\Domains\Jobs\Models\Category;
use App\Domains\Jobs\Services\CategoryAssigner;
use App\Domains\Jobs\Support\CategoryTaxonomy;
use Illuminate\Console\Command;

/**
 * Files every listing under the fixed CategoryTaxonomy and removes any category
 * outside it. Ingestion does this per listing; run this after changing the
 * classifier rules or the taxonomy. Safe to run repeatedly.
 */
class RecategorizeJobs extends Command
{
    protected $signature = 'jobs:recategorize {--dry-run : Report what would change without writing}';

    protected $description = 'Re-file every job under the fixed category list and drop leftover categories';

    public function handle(CategoryAssigner $assigner): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $result = $assigner->recategorize($dryRun);

        foreach (CategoryTaxonomy::all() as $row) {
            $this->line(sprintf('  %-26s %d', $row['name'], $result['by_category'][$row['slug']] ?? 0));
        }

        $legacy = Category::query()->whereNotIn('slug', CategoryTaxonomy::slugs())->count();

        if ($dryRun) {
            $this->info("{$result['changed']} of {$result['total']} listing(s) would move; {$legacy} leftover categor(ies) would be removed (dry run).");

            return self::SUCCESS;
        }

        $removed = $assigner->pruneLegacy();
        $this->info("Moved {$result['changed']} of {$result['total']} listing(s); removed {$removed} leftover categor(ies).");

        return self::SUCCESS;
    }
}
