<?php

namespace App\Domains\Aggregation\Console\Commands;

use App\Domains\Aggregation\Services\ListingExpiry;
use Illuminate\Console\Command;

/**
 * Expires aggregated listings past their deadline (docs/AGGREGATION.md).
 * Scheduled hourly. Only touches listings A2 promoted — see ListingExpiry.
 */
class ExpireListings extends Command
{
    protected $signature = 'aggregation:expire';

    protected $description = 'Mark aggregated job listings past their deadline as expired';

    public function handle(ListingExpiry $expiry): int
    {
        $count = $expiry->sweep();

        $this->info("Expired {$count} aggregated listing(s).");

        return self::SUCCESS;
    }
}
