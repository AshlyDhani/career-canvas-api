<?php

use App\Domains\Aggregation\Support\ListingFreshness;
use App\Domains\Aggregation\Support\NormalizedListing;
use App\Domains\Aggregation\Support\PdfText;
use Illuminate\Support\Carbon;

/*
| Closed and long-dead notices must never be published as new: official sites
| leave their old vacancies up for years.
*/

function freshListing(array $fields = []): NormalizedListing
{
    return (new NormalizedListing(title: 'Clerk'))->with($fields);
}

beforeEach(fn () => $this->now = Carbon::parse('2026-12-27 10:00:00'));

it('keeps everything for a source with no freshness rules', function () {
    $old = freshListing(['deadlineAt' => Carbon::parse('2023-04-03'), 'publishedAt' => Carbon::parse('2023-03-20')]);

    expect(ListingFreshness::check($old, [], $this->now))->toBe($old);
});

it('drops a closed posting but keeps one that closes today', function () {
    $config = ['skip_closed' => true];

    expect(ListingFreshness::check(freshListing(['deadlineAt' => Carbon::parse('2026-12-26')]), $config, $this->now))->toBeNull()
        // A closing date with no time runs to the end of that day.
        ->and(ListingFreshness::check(freshListing(['deadlineAt' => Carbon::parse('2026-12-27')]), $config, $this->now))->not->toBeNull();
});

it('reads the closing date from the advert and lets it outrank the one attached', function () {
    $listing = freshListing([
        'description' => '<p>DUE: 23 DEC 2026</p><p>We are hiring.</p>',
        // The board's own listing expiry, a month out.
        'deadlineAt' => Carbon::parse('2027-01-25'),
    ]);

    expect(ListingFreshness::check($listing, ['deadline_from_text' => true, 'skip_closed' => true], $this->now))->toBeNull();

    $open = ListingFreshness::check(
        freshListing(['description' => '<p>Closing Date: 8 January 2027</p>']),
        ['deadline_from_text' => true, 'skip_closed' => true],
        $this->now,
    );

    expect($open?->deadlineAt?->toDateString())->toBe('2027-01-08');
});

it('drops an old posting with no closing date ahead', function () {
    $config = ['max_age_days' => 60];

    expect(ListingFreshness::check(freshListing(['publishedAt' => Carbon::parse('2023-03-20')]), $config, $this->now))->toBeNull()
        ->and(ListingFreshness::check(freshListing(['publishedAt' => Carbon::parse('2026-12-01')]), $config, $this->now))->not->toBeNull()
        // Old, but still open: kept.
        ->and(ListingFreshness::check(freshListing(['publishedAt' => Carbon::parse('2026-09-01'), 'deadlineAt' => Carbon::parse('2027-01-31')]), $config, $this->now))->not->toBeNull();
});

it('wants proof that a posting is current when the source asks for it', function () {
    $config = ['require_date' => true];

    expect(ListingFreshness::check(freshListing(), $config, $this->now))->toBeNull()
        ->and(ListingFreshness::check(freshListing(['deadlineAt' => Carbon::parse('2027-01-10')]), $config, $this->now))->not->toBeNull()
        ->and(ListingFreshness::check(freshListing(['publishedAt' => Carbon::parse('2026-12-20')]), $config, $this->now))->not->toBeNull()
        // The proof may only be on the posting itself, so the listing-page check lets it through.
        ->and(ListingFreshness::precheck(freshListing(), $config, $this->now))->not->toBeNull();
});

it('rebuilds paragraphs, headings and lists from the text of a PDF notice', function () {
    $raw = "CITY OF HARARE\nVACANCY NOTICE\nPOSITION                 : WORKSHOP SUPERINTENDENT (1 Position)\n"
        ."Applications are invited from suitably qualified and experienced persons to fill in the above\n"
        ."mentioned vacancy in the Central Mechanical Workshop.\n"
        ."KEY RESULT AREAS\n"
        ."\u{F0B7} Organizes and manages smooth running of the workshops and ensures that the\nworkshop operates on professional lines.\n"
        ."\u{F0B7} Recommends plant and equipment disposals on technical basis.\n";

    $html = PdfText::toHtml(PdfText::tidy($raw));

    expect($html)->toContain('<h3>KEY RESULT AREAS</h3>')
        ->toContain('<p>POSITION : WORKSHOP SUPERINTENDENT (1 Position)</p>')
        // A sentence the page width broke in two is one paragraph again.
        ->toContain('<p>Applications are invited from suitably qualified and experienced persons to fill in the above mentioned vacancy in the Central Mechanical Workshop.</p>')
        ->toContain('<ul><li>Organizes and manages smooth running of the workshops and ensures that the workshop operates on professional lines.</li><li>Recommends plant and equipment disposals on technical basis.</li></ul>');
});
