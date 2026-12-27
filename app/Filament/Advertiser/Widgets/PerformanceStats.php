<?php

namespace App\Filament\Advertiser\Widgets;

use App\Domains\Advertising\Models\AdCampaign;
use App\Domains\Advertising\Services\CampaignStats;
use App\Filament\Advertiser\Support\Mine;
use Carbon\CarbonImmutable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Model;

/**
 * The headline figures. On the dashboard: every advert together over the last
 * 30 days. On one advert's page: that advert, over its whole run.
 */
class PerformanceStats extends StatsOverviewWidget
{
    private const DAYS = 30;

    public ?Model $record = null;

    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $pollingInterval = null;

    protected static bool $isLazy = false;

    protected function getStats(): array
    {
        return $this->record instanceof AdCampaign ? $this->forOne($this->record) : $this->forAll();
    }

    /** @return list<Stat> */
    private function forAll(): array
    {
        $today = CarbonImmutable::parse(CampaignStats::today());
        $series = app(CampaignStats::class)->series(Mine::ids(), $today->subDays(self::DAYS - 1)->toDateString(), $today->toDateString());

        $views = array_sum(array_column($series, 'views'));
        $clicks = array_sum(array_column($series, 'clicks'));
        $allTime = Mine::campaigns()->toBase()->selectRaw('coalesce(sum(views), 0) as views, coalesce(sum(clicks), 0) as clicks')->first();

        $live = Mine::campaigns()->inState(AdCampaign::LIVE)->count();
        $waiting = Mine::campaigns()->inState(AdCampaign::IN_REVIEW)->count() + Mine::campaigns()->inState(AdCampaign::SCHEDULED)->count();
        $unpaid = Mine::campaigns()->inState(AdCampaign::AWAITING_PAYMENT)->count();

        return [
            Stat::make('Impressions, last '.self::DAYS.' days', number_format($views))
                ->description(number_format((int) $allTime->views).' since your first advert')
                ->icon('heroicon-o-eye')
                ->chart(array_column($series, 'views'))
                ->color('info'),
            Stat::make('Clicks, last '.self::DAYS.' days', number_format($clicks))
                ->description(number_format((int) $allTime->clicks).' since your first advert')
                ->icon('heroicon-o-cursor-arrow-rays')
                ->chart(array_column($series, 'clicks'))
                ->color('warning'),
            Stat::make('Click rate', self::rate($views, $clicks))
                ->description('Clicks per 100 impressions')
                ->icon('heroicon-o-chart-pie'),
            Stat::make('Live adverts', number_format($live))
                ->description(match (true) {
                    $unpaid > 0 => $unpaid.' awaiting payment',
                    $waiting > 0 => $waiting.' in review or scheduled',
                    $live > 0 => 'On the site now',
                    default => 'Nothing running at the moment',
                })
                ->icon('heroicon-o-megaphone')
                ->color($live > 0 ? 'success' : 'gray'),
        ];
    }

    /** @return list<Stat> */
    private function forOne(AdCampaign $campaign): array
    {
        if (! Mine::mayRead($campaign)) {
            return [];
        }

        $campaign = $campaign->fresh() ?? $campaign;
        $run = app(CampaignStats::class)->runDays($campaign);
        $series = $run ? app(CampaignStats::class)->series([(int) $campaign->getKey()], $run[0], $run[1]) : [];
        $state = $campaign->state();

        return [
            Stat::make('Impressions', number_format($campaign->views))
                ->description($series !== [] ? 'About '.number_format((int) round($campaign->views / count($series))).' a day' : 'Counted once it is live')
                ->icon('heroicon-o-eye')
                ->chart(array_column($series, 'views'))
                ->color('info'),
            Stat::make('Clicks', number_format($campaign->clicks))
                ->description('Visits to your link')
                ->icon('heroicon-o-cursor-arrow-rays')
                ->chart(array_column($series, 'clicks'))
                ->color('warning'),
            Stat::make('Click rate', self::rate($campaign->views, $campaign->clicks))
                ->description('Clicks per 100 impressions')
                ->icon('heroicon-o-chart-pie'),
            Stat::make($state === AdCampaign::LIVE ? 'Day of the run' : 'Days run', $campaign->dayOfRun().' of '.$campaign->days)
                ->description(match ($state) {
                    AdCampaign::LIVE => 'Ends '.$campaign->ends_at?->timezone(CampaignStats::zone())->format('j M Y'),
                    AdCampaign::ENDED => 'Run complete',
                    default => $campaign->stateLabel(),
                })
                ->icon('heroicon-o-calendar-days')
                ->color(AdCampaign::STATE_COLORS[$state]),
        ];
    }

    private static function rate(int $views, int $clicks): string
    {
        return $views > 0 ? number_format($clicks / $views * 100, 2).'%' : 'n/a';
    }
}
