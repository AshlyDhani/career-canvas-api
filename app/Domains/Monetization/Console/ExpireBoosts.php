<?php

namespace App\Domains\Monetization\Console;

use App\Domains\Employer\Models\JobPost;
use App\Domains\Monetization\Models\FeaturedPlacement;
use Illuminate\Console\Command;

/** Ends paid boosts whose window has elapsed and un-features the post (the observer updates the listing). */
class ExpireBoosts extends Command
{
    protected $signature = 'boosts:expire';

    protected $description = 'Expire elapsed featured/sponsored placements';

    public function handle(): int
    {
        $n = 0;

        FeaturedPlacement::where('status', 'active')->where('ends_at', '<=', now())->each(function (FeaturedPlacement $p) use (&$n) {
            $p->update(['status' => 'expired']);
            $n++;

            if ($p->placeable_type !== 'job_post') {
                return;
            }

            $stillBoosted = FeaturedPlacement::where('placeable_type', 'job_post')->where('placeable_id', $p->placeable_id)
                ->where('status', 'active')->where('ends_at', '>', now())->exists();

            if (! $stillBoosted) {
                JobPost::whereKey($p->placeable_id)->first()?->update(['is_featured' => false]);
            }
        });

        $this->info("Boosts expired: {$n}");

        return self::SUCCESS;
    }
}
