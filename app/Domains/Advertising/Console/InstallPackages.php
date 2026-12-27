<?php

namespace App\Domains\Advertising\Console;

use App\Domains\Advertising\Support\StarterPackages;
use Illuminate\Console\Command;

/** Adds whichever starter advert packages are missing. Existing ones are left alone. */
class InstallPackages extends Command
{
    protected $signature = 'advertising:install';

    protected $description = 'Add the starter advert packages that are not there yet';

    public function handle(): int
    {
        $added = StarterPackages::install();

        $this->info($added > 0 ? "Added {$added} advert package(s)." : 'Every starter package is already there.');

        return self::SUCCESS;
    }
}
