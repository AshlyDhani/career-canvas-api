<?php

namespace App\Domains\Advertising\Console;

use App\Domains\Advertising\Models\AdCampaign;
use App\Domains\Advertising\Services\CampaignMailer;
use App\Domains\Advertising\Services\CampaignStats;
use Illuminate\Console\Command;

/**
 * Every ten minutes: read what each running advert's promotion has counted
 * and book it to today (CampaignStats), and tell a client whose run has just
 * finished what it delivered.
 *
 * Nothing here switches an advert on or off: the promotion carries the run's
 * dates and stops showing by itself.
 */
class SyncCampaigns extends Command
{
    protected $signature = 'advertising:sync';

    protected $description = 'Update the daily figures of running adverts and send the end-of-run results';

    public function handle(CampaignStats $stats, CampaignMailer $mailer): int
    {
        // A run that ended is read for one more day: a cached page can still
        // show it, and count it, a little after its last minute.
        $running = AdCampaign::query()
            ->whereNotNull('promotion_id')
            ->whereNotNull('starts_at')
            ->where('starts_at', '<=', now())
            ->where('ends_at', '>', now()->subDay())
            ->get();

        $stats->syncMany($running);

        $finished = AdCampaign::query()
            ->whereNotNull('promotion_id')
            ->whereNull('cancelled_at')
            ->whereNull('ended_notified_at')
            ->where('ends_at', '<=', now())
            ->get();

        foreach ($finished as $campaign) {
            $campaign = $stats->sync($campaign);
            $campaign->forceFill(['ended_notified_at' => now()])->save();
            $mailer->ended($campaign);
        }

        $this->info("Updated {$running->count()} running advert(s); {$finished->count()} finished.");

        return self::SUCCESS;
    }
}
