<?php

namespace App\Filament\Seo;

use App\Domains\Seo\Services\SearchConsole;
use App\Domains\Seo\Services\SearchConsoleException;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** The headline Google Search numbers for the chosen period, each against the period before. */
class SearchStats extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $pollingInterval = null;

    /** Rendered with the page: the Search performance page has already fetched the report. */
    protected static bool $isLazy = false;

    protected function getColumns(): int
    {
        return 4;
    }

    protected function getStats(): array
    {
        $days = self::days($this->filters);

        try {
            $report = app(SearchConsole::class)->report($days);
        } catch (SearchConsoleException) {
            return []; // the page itself says what went wrong
        }

        $now = $report['totals'];
        $before = $report['previous'];
        $span = "the {$days} days before";

        return [
            self::compared(Stat::make('Clicks', number_format($now['clicks'])), $now['clicks'], $before['clicks'], $span)
                ->icon('heroicon-o-cursor-arrow-rays')
                ->chart(self::spark(array_column($report['timeline'], 'clicks'))),
            self::compared(Stat::make('Times shown in results', number_format($now['impressions'])), $now['impressions'], $before['impressions'], $span)
                ->icon('heroicon-o-eye')
                ->chart(self::spark(array_column($report['timeline'], 'impressions'))),
            Stat::make('Click rate', number_format($now['ctr'] * 100, 1).'%')
                ->description($before['impressions'] > 0 ? number_format($before['ctr'] * 100, 1)."% in {$span}" : 'Clicks out of times shown')
                ->icon('heroicon-o-hand-raised')
                ->color('gray'),
            self::position($now['position'], $before['position'], $span),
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

        return array_key_exists($days, SearchConsole::PERIODS) ? $days : 28;
    }

    /** "12% more than the 28 days before", with the arrow and colour to match. */
    private static function compared(Stat $stat, float $now, float $before, string $span): Stat
    {
        if ($before <= 0) {
            return $stat->description($now > 0 ? "None in {$span}" : 'None yet')->color('gray');
        }

        $change = (int) round(($now - $before) / $before * 100);

        return match (true) {
            $change > 0 => $stat->description("{$change}% more than {$span}")->descriptionIcon('heroicon-m-arrow-trending-up')->color('success'),
            $change < 0 => $stat->description(abs($change)."% fewer than {$span}")->descriptionIcon('heroicon-m-arrow-trending-down')->color('danger'),
            default => $stat->description("Level with {$span}")->color('gray'),
        };
    }

    /** Average position: a smaller number is higher up the page, so "down" is the good news. */
    private static function position(float $now, float $before, string $span): Stat
    {
        $stat = Stat::make('Average position', $now > 0 ? number_format($now, 1) : 'Not ranked')->icon('heroicon-o-list-bullet');

        if ($now <= 0 || $before <= 0) {
            return $stat->description('1 is the top of the first page')->color('gray');
        }

        $moved = round($before - $now, 1);

        return match (true) {
            $moved > 0 => $stat->description("Up {$moved} places on {$span}")->descriptionIcon('heroicon-m-arrow-trending-up')->color('success'),
            $moved < 0 => $stat->description('Down '.abs($moved)." places on {$span}")->descriptionIcon('heroicon-m-arrow-trending-down')->color('danger'),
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
}
