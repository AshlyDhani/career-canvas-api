<?php

namespace App\Domains\Advertising\Services;

use App\Domains\Admin\Models\Promotion;
use App\Domains\Advertising\Models\AdCampaign;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * A booking's figures, day by day.
 *
 * The promotion showing the advert keeps two running totals: views (counted
 * when half of it has been on a visitor's screen for a second) and clicks
 * (counted on the way out through /go/{id}); both skip known bots. This class
 * reads those totals and books what was added since it last looked to today.
 * It runs every ten minutes (advertising:sync) and whenever a dashboard or a
 * report is opened, so a day's figure is right to within minutes.
 */
class CampaignStats
{
    /** Bring one booking's figures up to date. */
    public function sync(AdCampaign $campaign): AdCampaign
    {
        if (! $campaign->promotion_id) {
            return $campaign;
        }

        $totals = Promotion::query()->whereKey($campaign->promotion_id)->toBase()->first(['views', 'clicks']);

        if ($totals === null) {
            return $campaign; // the promotion was deleted: the figures stay as last read
        }

        DB::transaction(function () use ($campaign, $totals): void {
            $fresh = AdCampaign::whereKey($campaign->getKey())->lockForUpdate()->first();

            $views = max(0, (int) $totals->views - $fresh->views);
            $clicks = max(0, (int) $totals->clicks - $fresh->clicks);

            if ($views === 0 && $clicks === 0) {
                return;
            }

            $day = self::today();
            $row = DB::table('ad_campaign_days')->where('ad_campaign_id', $fresh->getKey())->whereDate('day', $day)->first();

            if ($row === null) {
                DB::table('ad_campaign_days')->insert([
                    'ad_campaign_id' => $fresh->getKey(), 'day' => $day, 'views' => $views, 'clicks' => $clicks,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            } else {
                DB::table('ad_campaign_days')->where('id', $row->id)->update([
                    'views' => $row->views + $views, 'clicks' => $row->clicks + $clicks, 'updated_at' => now(),
                ]);
            }

            $fresh->forceFill(['views' => $fresh->views + $views, 'clicks' => $fresh->clicks + $clicks])->save();
        });

        return $campaign->refresh();
    }

    /**
     * @param  iterable<AdCampaign>  $campaigns
     */
    public function syncMany(iterable $campaigns): void
    {
        foreach ($campaigns as $campaign) {
            $this->sync($campaign);
        }
    }

    /**
     * One entry per day from $from to $to (Y-m-d, both included), days with
     * nothing counted as zero, for one booking or several added together.
     *
     * @param  list<int>  $campaignIds
     * @return list<array{day: string, views: int, clicks: int}>
     */
    public function series(array $campaignIds, string $from, string $to): array
    {
        $rows = $campaignIds === [] ? collect() : DB::table('ad_campaign_days')
            ->whereIn('ad_campaign_id', $campaignIds)
            ->whereDate('day', '>=', $from)
            ->whereDate('day', '<=', $to)
            ->get(['day', 'views', 'clicks']);

        $byDay = [];
        foreach ($rows as $row) {
            $day = substr((string) $row->day, 0, 10);
            $byDay[$day]['views'] = ($byDay[$day]['views'] ?? 0) + (int) $row->views;
            $byDay[$day]['clicks'] = ($byDay[$day]['clicks'] ?? 0) + (int) $row->clicks;
        }

        $series = [];
        $end = CarbonImmutable::parse($to);

        for ($day = CarbonImmutable::parse($from); $day->lte($end); $day = $day->addDay()) {
            $key = $day->toDateString();
            $series[] = ['day' => $key, 'views' => $byDay[$key]['views'] ?? 0, 'clicks' => $byDay[$key]['clicks'] ?? 0];
        }

        return $series;
    }

    /**
     * The days a booking's report covers: from the day its run started to the
     * day it ended, or today while it is still running.
     *
     * @return array{0: string, 1: string}|null null before the run has started
     */
    public function runDays(AdCampaign $campaign): ?array
    {
        if ($campaign->starts_at === null || $campaign->starts_at->isFuture()) {
            return null;
        }

        $zone = self::zone();
        $from = $campaign->starts_at->copy()->timezone($zone)->toDateString();
        $to = min(self::today(), ($campaign->ends_at ?? now())->copy()->timezone($zone)->toDateString());

        // A cached page can count a view a little after the last minute of
        // the run: every day that has a figure is part of the report.
        $counted = DB::table('ad_campaign_days')->where('ad_campaign_id', $campaign->getKey())
            ->selectRaw('min(day) as first_day, max(day) as last_day')->first();

        if (filled($counted?->first_day)) {
            $from = min($from, substr((string) $counted->first_day, 0, 10));
            $to = max($to, substr((string) $counted->last_day, 0, 10));
        }

        return [$from, max($from, $to)];
    }

    /** Today's date where the site's readers are. */
    public static function today(): string
    {
        return now(self::zone())->toDateString();
    }

    public static function zone(): string
    {
        return (string) (config('advertising.timezone') ?: config('app.timezone'));
    }
}
