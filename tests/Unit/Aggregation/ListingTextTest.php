<?php

use App\Domains\Aggregation\Support\ListingText;
use App\Domains\Jobs\Support\CompanyName;

it('reads one title however a source dresses it', function () {
    expect(ListingText::titleKey('INFORMATION TECHNOLOGY OFFICER'))->toBe(ListingText::titleKey('Information Technology Officer'))
        ->and(ListingText::titleKey('Drivers x2'))->toBe(ListingText::titleKey('Drivers'))
        ->and(ListingText::titleKey('Class 2 Driver (3 posts)'))->toBe(ListingText::titleKey('Class 2 Driver'))
        ->and(ListingText::titleKey('Sales & Marketing Officer'))->toBe(ListingText::titleKey('Sales and Marketing Officer'));
});

it('keeps apart titles that differ by more than decoration', function () {
    expect(ListingText::titleKey('Waiter (Japanese Speaking)'))->not->toBe(ListingText::titleKey('Waiter'))
        ->and(ListingText::titleKey('Photographer (Alaska Seasonal)'))->not->toBe(ListingText::titleKey('Photographer'))
        ->and(ListingText::titleKey('Class 2 Driver'))->not->toBe(ListingText::titleKey('Class 4 Driver'));
});

it('measures how much of the shorter advert is in the longer', function () {
    $advert = '<p>'.implode(' ', array_map(fn (int $n) => "word{$n}", range(1, 80))).'</p>';
    $dressed = '<h3>DUE: 15 JAN 2027</h3>'.$advert.'<p>How to apply: send your CV to the address below before the closing date.</p>';
    $other = '<p>'.implode(' ', array_map(fn (int $n) => "other{$n}", range(1, 80))).'</p>';

    expect(ListingText::shared(ListingText::runs($advert), ListingText::runs($dressed)))->toBeGreaterThan(0.95)
        ->and(ListingText::shared(ListingText::runs($advert), ListingText::runs($other)))->toBe(0.0)
        ->and(ListingText::shared(ListingText::runs($advert), ListingText::runs('<p>Too short to say.</p>')))->toBeNull();
});

it('knows one employer under its different spellings', function (string $one, string $other) {
    expect(CompanyName::same($one, $other))->toBeTrue();
})->with([
    ['Research Council of Zimbabwe (RCZ)', 'The Research Council of Zimbabwe'],
    ['Research Council of Zimbabwe', 'RCZ'],
    ['Cimas Health Group (Pvt) Ltd', 'CIMAS HEALTH GROUP'],
    ['Norwegian Cruise Line Holdings', 'Norwegian Cruise Line'],
    ['Public Service Commission (PSC)', 'Public Service Commission Zim…'],
]);

it('does not take two employers for one', function (string $one, string $other) {
    expect(CompanyName::same($one, $other))->toBeFalse();
})->with([
    ['National Foods', 'National University of Science and Technology'],
    ['Econet Wireless', 'NetOne'],
    ['', ''],
    ['Research Council of Zimbabwe', ''],
]);
