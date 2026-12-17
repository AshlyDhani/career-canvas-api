<?php

use App\Domains\Aggregation\Scrapers\JobDetailFetcher;
use App\Domains\Aggregation\Scrapers\RssSourceScraper;

function rssWithTitle(string $title): string
{
    $title = htmlspecialchars($title, ENT_XML1);

    return <<<XML
    <?xml version="1.0"?>
    <rss version="2.0"><channel><item>
      <title>{$title}</title>
      <link>https://example.test/jobs/1/</link>
      <guid>https://example.test/jobs/1/</guid>
      <description>snippet</description>
    </item></channel></rss>
    XML;
}

it('lifts the trailing "Expiry Date" out of the title and uses it as the deadline', function () {
    $scraper = new RssSourceScraper(app(JobDetailFetcher::class));

    [$listing] = $scraper->parse(rssWithTitle('Grade 6 & 7 Teacher (Zimsec & Cambridge) - Expiry Date: 2027-01-04'));

    expect($listing->title)->toBe('Grade 6 & 7 Teacher (Zimsec & Cambridge)')
        ->and($listing->deadlineAt?->toDateString())->toBe('2027-01-04');
});

it('also handles an en dash and a "Closing Date" label', function () {
    $scraper = new RssSourceScraper(app(JobDetailFetcher::class));

    [$listing] = $scraper->parse(rssWithTitle("Cake Decorator \u{2013} Closing Date: 2026-12-19"));

    expect($listing->title)->toBe('Cake Decorator')
        ->and($listing->deadlineAt?->toDateString())->toBe('2026-12-19');
});

it('leaves titles without a trailing expiry untouched', function () {
    $scraper = new RssSourceScraper(app(JobDetailFetcher::class));

    [$listing] = $scraper->parse(rssWithTitle('Accountant - Expiry Date Review Panel'));

    expect($listing->title)->toBe('Accountant - Expiry Date Review Panel')
        ->and($listing->deadlineAt)->toBeNull();
});
