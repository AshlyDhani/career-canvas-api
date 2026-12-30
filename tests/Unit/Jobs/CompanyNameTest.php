<?php

use App\Domains\Jobs\Support\CompanyName;

it('shows a name a source escaped as the text it means', function (string $sent, string $shown) {
    expect(CompanyName::clean($sent))->toBe($shown);
})->with([
    ['Baker&#039;s Inn', "Baker's Inn"],
    ['NUST - National University of Science &amp; Technology', 'NUST - National University of Science & Technology'],
    // Escaped twice by the feed.
    ['Baker&amp;#039;s Inn', "Baker's Inn"],
    ["  Baker's \u{00A0} Inn ", "Baker's Inn"],
    ['AT&T', 'AT&T'],
    ['Delta Beverages', 'Delta Beverages'],
]);

it('reads one name under every spelling of it', function (string $spelling) {
    expect(CompanyName::key($spelling))->toBe('bakers inn');
})->with([
    ["Baker's Inn"],
    ['Baker&#039;s Inn'],
    ['Baker’s Inn'],
    ['Bakers Inn'],
    ["BAKER'S INN"],
    ["Baker's Inn (Pvt) Ltd"],
    ["The Baker's Inn"],
    ["Baker's Inn Zimbabwe"],
]);

it('keeps the country where it is the name', function () {
    expect(CompanyName::key('Air Zimbabwe'))->toBe('air zimbabwe')
        ->and(CompanyName::key('Reserve Bank of Zimbabwe'))->toBe('reserve bank of zimbabwe')
        ->and(CompanyName::key('Zimbabwe'))->toBe('zimbabwe')
        ->and(CompanyName::key('Plan International Zimbabwe'))->toBe(CompanyName::key('Plan International'));
});

it('does not read two names as one', function () {
    expect(CompanyName::key("Baker's Inn"))->not->toBe(CompanyName::key('Bakers Pride'))
        ->and(CompanyName::key('Simbisa Brands'))->not->toBe(CompanyName::key('Simbisa'));
});
