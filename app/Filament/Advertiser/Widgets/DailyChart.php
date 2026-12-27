<?php

namespace App\Filament\Advertiser\Widgets;

use App\Domains\Advertising\Models\AdCampaign;
use App\Domains\Advertising\Services\CampaignStats;
use App\Filament\Advertiser\Support\Mine;
use Carbon\CarbonImmutable;
use Filament\Widgets\ChartWidget;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One measure, day by day, as columns: impressions in one chart, clicks in
 * another. They are a hundred times apart in size, so each gets its own chart
 * and scale; on one shared axis the clicks would be a flat line.
 *
 * On the dashboard it adds up every advert of the signed-in person; on one
 * advert's page it shows that advert.
 */
abstract class DailyChart extends ChartWidget
{
    /** The column of the daily figures this chart draws. */
    protected const MEASURE = 'views';

    protected const LABEL = 'Impressions';

    protected const COLOUR = '#257de0';

    public ?Model $record = null;

    protected static ?string $maxHeight = '280px';

    protected static ?string $pollingInterval = null;

    protected static bool $isLazy = false;

    public function mount(): void
    {
        $this->filter ??= $this->record instanceof AdCampaign ? 'run' : '30';

        parent::mount();
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getFilters(): ?array
    {
        return ($this->record instanceof AdCampaign ? ['run' => 'Whole run'] : [])
            + ['7' => 'Last 7 days', '30' => 'Last 30 days', '90' => 'Last 90 days'];
    }

    protected function getData(): array
    {
        $series = $this->series();

        return [
            'datasets' => [[
                'label' => static::LABEL,
                'data' => array_column($series, static::MEASURE),
                'backgroundColor' => static::COLOUR,
                'hoverBackgroundColor' => static::COLOUR,
                'borderWidth' => 0,
                // Rounded where the column ends, square where it stands.
                'borderRadius' => ['topLeft' => 4, 'topRight' => 4, 'bottomLeft' => 0, 'bottomRight' => 0],
                'borderSkipped' => false,
                'maxBarThickness' => 24,
                'categoryPercentage' => 0.86,
                'barPercentage' => 0.9,
            ]],
            'labels' => array_map(fn (array $day): string => Carbon::parse($day['day'])->format('j M'), $series),
        ];
    }

    protected function getOptions(): array
    {
        return [
            'interaction' => ['mode' => 'index', 'intersect' => false],
            'plugins' => [
                // One series, named by the heading: a legend would only repeat it.
                'legend' => ['display' => false],
            ],
            'scales' => [
                'y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0, 'maxTicksLimit' => 5]],
                'x' => ['grid' => ['display' => false], 'ticks' => ['maxTicksLimit' => 8, 'maxRotation' => 0, 'autoSkip' => true]],
            ],
        ];
    }

    /** @return list<array{day: string, views: int, clicks: int}> */
    private function series(): array
    {
        $stats = app(CampaignStats::class);
        $today = CarbonImmutable::parse(CampaignStats::today());

        if ($this->filter === 'run' && $this->record instanceof AdCampaign) {
            $run = Mine::mayRead($this->record) ? $stats->runDays($this->record) : null;

            return $run ? $stats->series(Mine::ids($this->record), $run[0], $run[1]) : [];
        }

        $days = in_array((int) $this->filter, [7, 30, 90], true) ? (int) $this->filter : 30;

        return $stats->series(Mine::ids($this->record), $today->subDays($days - 1)->toDateString(), $today->toDateString());
    }
}
