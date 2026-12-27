<?php

namespace App\Filament\Advertiser\Widgets;

/** How many times the adverts were seen, each day. */
class ImpressionsChart extends DailyChart
{
    protected const MEASURE = 'views';

    protected const LABEL = 'Impressions';

    protected const COLOUR = '#257de0';

    protected static ?int $sort = 2;

    protected static ?string $heading = 'Impressions by day';

    protected static ?string $description = 'Times your advert was on a visitor\'s screen';
}
