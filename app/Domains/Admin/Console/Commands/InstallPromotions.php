<?php

namespace App\Domains\Admin\Console\Commands;

use App\Domains\Admin\Support\StarterPromotions;
use Illuminate\Console\Command;

/**
 * Add the starter partner promotions (scholarship site, Unicaf, InterServer,
 * Trip.com search boxes) that are not in the table yet. Safe to run again:
 * ones that exist, edited or not, are left as they are.
 */
class InstallPromotions extends Command
{
    protected $signature = 'promotions:install';

    protected $description = 'Add the starter partner promotions that are missing';

    public function handle(): int
    {
        $added = StarterPromotions::install();

        $this->info($added === 0 ? 'Nothing to add: every starter promotion is already there.' : "Added {$added} partner promotions.");

        return self::SUCCESS;
    }
}
