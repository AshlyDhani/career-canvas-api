<?php

use App\Domains\Aggregation\Models\Source;
use App\Domains\Aggregation\Scrapers\ApiSourceScraper;
use App\Domains\Aggregation\Services\SourceIngestor;
use App\Domains\Jobs\Models\Job;
use Illuminate\Support\Facades\Http;

it('keeps only roles a Zimbabwean can take', function (string|array|null $geo, ?string $expected) {
    expect(ApiSourceScraper::eligibility($geo))->toBe($expected);
})->with([
    ['Worldwide', 'Worldwide'],
    ['Anywhere in the World', 'Worldwide'],
    ['', 'Worldwide'],
    [null, 'Worldwide'],
    ['Africa', 'Africa'],
    ['Europe, Africa', 'Africa'],
    ['Zimbabwe', 'Zimbabwe'],
    ['USA', null],
    ['US Only', null],
    ['Worldwide, US only', null],
    ['Europe, EMEA, Germany', null],
    ['Canada, USA', null],
]);

const REMOTIVE_BODY = 'We are hiring a senior engineer to build and maintain our payments platform. '
    .'You will own services end to end, work with a small distributed team and ship weekly.';

it('ingests remote jobs open to Zimbabweans with eligibility, real company and no US-only roles', function () {
    Http::preventStrayRequests();
    Http::fake(['https://remotive.test/api' => Http::response(['jobs' => [
        ['id' => 1, 'url' => 'https://remotive.test/j/1', 'title' => 'Backend Engineer', 'company_name' => 'Acme Ltd',
            'category' => 'Software Development', 'job_type' => 'full_time', 'publication_date' => '2026-12-10T10:00:00',
            'candidate_required_location' => 'Worldwide', 'salary' => '$4k-$6k', 'description' => '<p>'.REMOTIVE_BODY.'</p><script>x()</script>'],
        ['id' => 2, 'url' => 'https://remotive.test/j/2', 'title' => 'US Only Role', 'company_name' => 'Nope Inc',
            'category' => 'Support', 'job_type' => 'full_time', 'publication_date' => '2026-12-10T10:00:00',
            'candidate_required_location' => 'USA', 'salary' => '', 'description' => '<p>'.REMOTIVE_BODY.'</p>'],
    ]])]);

    $source = Source::factory()->create([
        'slug' => 'remotive', 'name' => 'Remotive', 'hub_slug' => 'remote', 'adapter' => 'api',
        'feed_url' => 'https://remotive.test/api', 'config' => ['driver' => 'remotive'],
    ]);

    app(SourceIngestor::class)->run($source);

    expect(Job::count())->toBe(1);

    $job = Job::with(['company', 'eligibilityLabels', 'hub'])->firstOrFail();

    expect($job->title)->toBe('Backend Engineer')
        ->and($job->company->name)->toBe('Acme Ltd')
        ->and($job->hub->slug)->toBe('remote')
        ->and($job->source_name)->toBe('Remotive')
        ->and($job->apply_url)->toBe('https://remotive.test/j/1')
        ->and($job->eligibilityLabels->pluck('label')->all())->toBe(['Worldwide'])
        ->and($job->description)->not->toContain('script');
});

it('keeps only cruise postings that name Zimbabwe and labels them', function () {
    Http::preventStrayRequests();
    $page = fn (string $title, string $extra) => '<html><body><h1>'.$title.'</h1><div id="job-details-description">'
        .'<p>'.str_repeat('Crew duties and responsibilities apply on board. ', 4).$extra.'</p></div></body></html>';

    Http::fake([
        'https://cruise.test/' => Http::response('<a href="https://cruise.test/i11111/a/">a</a><a href="https://cruise.test/i22222/b/">b</a>'),
        'https://cruise.test/i11111/a/' => Http::response($page('Open Role', 'For South African and Zimbabwean candidates only.')),
        'https://cruise.test/i22222/b/' => Http::response($page('Closed Role', 'Philippine nationals only.')),
    ]);

    $source = Source::factory()->create([
        'slug' => 'cruise-test', 'name' => 'Cruise Test', 'hub_slug' => 'cruise-ship', 'adapter' => 'html',
        'feed_url' => 'https://cruise.test/',
        'config' => [
            'link_selector' => "//a[contains(@href,'/i')]", 'max_pages' => 1,
            'require_text' => ['/zimbabw/i'], 'eligibility' => 'Open to Zimbabweans',
            'detail_selectors' => ['title' => '//h1', 'description' => "//*[@id='job-details-description']"],
        ],
    ]);

    app(SourceIngestor::class)->run($source);

    $job = Job::with('eligibilityLabels')->firstOrFail();

    expect(Job::count())->toBe(1)
        ->and($job->title)->toBe('Open Role')
        ->and($job->eligibilityLabels->pluck('label')->all())->toBe(['Open to Zimbabweans']);
});
