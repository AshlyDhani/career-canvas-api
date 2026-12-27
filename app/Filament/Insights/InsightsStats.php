<?php

namespace App\Filament\Insights;

use App\Domains\Admin\Services\GoogleAnalytics;
use App\Domains\Admin\Services\GoogleAnalyticsException;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** The headline visitor numbers for the chosen period, each against the period before. */
class InsightsStats extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $pollingInterval = null;

    /** Rendered with the page: the Insights page has already fetched the report. */
    protected static bool $isLazy = false;

    protected function getColumns(): int
    {
        return 3;
    }

    protected function getStats(): array
    {
        $analytics = app(GoogleAnalytics::class);
        $days = self::days($this->filters);

        try {
            $report = $analytics->report($days);
        } catch (GoogleAnalyticsException) {
            return []; // the page itself says what went wrong
        }

        $now = $report['totals'];
        $before = $report['previous'];
        $live = $analytics->live();
        $series = fn (string $key): array => self::spark(array_column($report['timeline'], $key));

        return [
            self::compared(Stat::make('Visitors', number_format($now['visitors'])), $now['visitors'], $before['visitors'], $days)
                ->icon('heroicon-o-users')
                ->chart($series('visitors')),
            self::compared(Stat::make('Page views', number_format($now['views'])), $now['views'], $before['views'], $days)
                ->icon('heroicon-o-eye')
                ->chart($series('views')),
            self::compared(Stat::make('Visits', number_format($now['sessions'])), $now['sessions'], $before['sessions'], $days)
                ->icon('heroicon-o-cursor-arrow-rays'),
            self::compared(Stat::make('First-time visitors', number_format($now['new_visitors'])), $now['new_visitors'], $before['new_visitors'], $days)
                ->icon('heroicon-o-user-plus'),
            Stat::make('Time per visit', self::duration($now['seconds_per_visit']))
                ->description(number_format($now['engagement_rate'] * 100).'% of visits were engaged (stayed, or opened a second page)')
                ->icon('heroicon-o-clock'),
            Stat::make('On the site now', $live === null ? 'Not available' : number_format($live))
                ->description('Visitors in the last 30 minutes')
                ->icon('heroicon-o-signal'),
        ];
    }

    /**
     * The period the page's filter asks for, kept to the ones on offer.
     *
     * @param  array<string, mixed>|null  $filters
     */
    public static function days(?array $filters): int
    {
        $days = (int) ($filters['days'] ?? 28);

        return array_key_exists($days, GoogleAnalytics::PERIODS) ? $days : 28;
    }

    /** "12% more than the 28 days before", with the arrow and colour to match. */
    private static function compared(Stat $stat, float $now, float $before, int $days): Stat
    {
        $span = "the {$days} days before";

        if ($before <= 0) {
            return $stat->description($now > 0 ? "None in {$span}" : 'No visits yet')->color('gray');
        }

        $change = (int) round(($now - $before) / $before * 100);

        return match (true) {
            $change > 0 => $stat->description("{$change}% more than {$span}")->descriptionIcon('heroicon-m-arrow-trending-up')->color('success'),
            $change < 0 => $stat->description(abs($change)."% fewer than {$span}")->descriptionIcon('heroicon-m-arrow-trending-down')->color('danger'),
            default => $stat->description("Level with {$span}")->color('gray'),
        };
    }

    /**
     * At most 30 points for the little line under a number.
     *
     * @param  array<int, int>  $values
     * @return array<int, int>
     */
    private static function spark(array $values): array
    {
        $size = (int) ceil(max(1, count($values)) / 30);

        return array_map(fn (array $chunk): int => (int) array_sum($chunk), array_chunk($values, $size));
    }

    private static function duration(float $seconds): string
    {
        $seconds = (int) round($seconds);

        return $seconds >= 60
            ? intdiv($seconds, 60).' min '.str_pad((string) ($seconds % 60), 2, '0', STR_PAD_LEFT).' s'
            : $seconds.' s';
    }
}
