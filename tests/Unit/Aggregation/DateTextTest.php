<?php

use App\Domains\Aggregation\Support\DateText;
use Illuminate\Support\Carbon;

/*
| Dates as Zimbabwean vacancy notices write them (day first, month names,
| labels in front), and the closing date a notice states in its own words.
*/

it('reads the date formats the source sites use', function (string $value, string $expected) {
    expect(DateText::parse($value, Carbon::parse('2026-12-27'))?->toDateString())->toBe($expected);
})->with([
    ['24 April 2026', '2026-04-24'],
    ['14th April 2023', '2023-04-14'],
    ['January 04, 2027', '2027-01-04'],
    ['Uploaded: 20 Mar 2023', '2023-03-20'],
    ['Deadline: 15/03/2023', '2023-03-15'],
    // Day first: the 4th of March, not the 3rd of April.
    ['04/03/2026', '2026-03-04'],
    ['25 JAN 2027', '2027-01-25'],
    ['2026-04-17T09:37:59+02:00', '2026-04-17'],
    ['not later than 16:00 hours Thursday, 12 October 2023.', '2023-10-12'],
]);

it('gives a date written without a year the nearest such day', function () {
    $now = Carbon::parse('2026-12-27');

    expect(DateText::parse('Closes Jan 04', $now)?->toDateString())->toBe('2027-01-04')
        ->and(DateText::parse('Closes Dec 20', $now)?->toDateString())->toBe('2026-12-20');
});

it('returns null when there is no date', function (?string $value) {
    expect(DateText::parse($value))->toBeNull();
})->with([null, '', 'Deadline:', 'To be advised', '31/02/2026']);

it('finds the closing date a notice states in its own words', function (string $text, string $expected) {
    expect(DateText::deadlineIn($text, Carbon::parse('2026-12-27'))?->toDateTimeString())->toBe($expected);
})->with([
    ['Send your CV to HR. Closing Date: 24 April 2026', '2026-04-24 23:59:59'],
    ['DUE: 25 JAN 2027 RE-ADVERT CHIEF OPERATIONS OFFICER', '2027-01-25 23:59:59'],
    ['To arrive not later than: 3 April 2023 (state the position).', '2023-04-03 23:59:59'],
    ['Applications should be received not later than 14 April 2023.', '2023-04-14 23:59:59'],
    ['The deadline for applications is 5 January 2027.', '2027-01-05 23:59:59'],
]);

it('does not take an unrelated date for the closing date', function (string $text) {
    expect(DateText::deadlineIn($text))->toBeNull();
})->with([
    'Established on 3 March 1998, the company makes pumps.',
    'Delays are due to the 2026 restructuring.',
    'Apply as soon as possible.',
]);
