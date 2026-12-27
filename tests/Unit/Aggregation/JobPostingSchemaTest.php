<?php

use App\Domains\Aggregation\Scrapers\Support\JobPostingSchema;

function jobPostingJson(array $over = []): string
{
    return json_encode(array_merge([
        '@type' => 'JobPosting',
        'title' => 'Accountant',
        'description' => '<p>Do the books.</p>',
        'datePosted' => '2026-12-09',
        'validThrough' => '2027-01-03T00:00',
        'jobLocation' => ['address' => ['addressLocality' => 'Harare', 'addressRegion' => 'Harare']],
    ], $over));
}

it('drops a closing date that falls before the posting date', function () {
    $detail = JobPostingSchema::fromBlocks([jobPostingJson(['validThrough' => '2026-01-03T00:00'])]);

    expect($detail)->not->toHaveKey('deadlineAt');
});

it('keeps a closing date after the posting date', function () {
    $detail = JobPostingSchema::fromBlocks([jobPostingJson()]);

    expect($detail['deadlineAt'])->toBe('2027-01-03T00:00');
});

it('does not repeat the city when the region is the same', function () {
    $detail = JobPostingSchema::fromBlocks([jobPostingJson()]);

    expect($detail['location'])->toBe('Harare');
});
