<?php

namespace App\Filament\Advertiser\Widgets;

/** How many times the adverts' links were opened, each day. */
class ClicksChart extends DailyChart
{
    protected const MEASURE = 'clicks';

    protected const LABEL = 'Clicks';

    protected const COLOUR = '#f47230';

    protected static ?int $sort = 3;

    protected static ?string $heading = 'Clicks by day';

    protected static ?string $description = 'Times someone opened your link';
}
