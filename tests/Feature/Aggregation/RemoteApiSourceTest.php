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

it('keeps cruise postings unless they say they are not open to Zimbabweans, and reads logo and flyer', function () {
    Http::preventStrayRequests();
    $body = str_repeat('Crew duties and responsibilities apply on board the vessel. ', 4);
    $page = fn (string $title, string $extra, string $img = '') => '<html><body><div class="header-image"><img src="/media/logo_acme.png"></div><h1>'
        .$title.'</h1><div id="job-details-description">'.$img.'<p>'.$body.$extra.'</p></div></body></html>';

    Http::fake([
        'https://cruise.test/' => Http::response('<a href="https://cruise.test/i11111/a/">a</a><a href="https://cruise.test/i22222/b/">b</a><a href="https://cruise.test/i33333/c/">c</a><a href="https://cruise.test/i44444/d/">d</a>'),
        'https://cruise.test/i11111/a/' => Http::response($page('Open Role', 'Open to all nationalities.', '<img src="/files/flyer.jpg">')),
        'https://cruise.test/i22222/b/' => Http::response($page('Not Open Role', 'Unfortunately we are not open to Zimbabwean applicants.')),
        'https://cruise.test/i33333/c/' => Http::response($page('EU Only Role', 'This role is for EU nationals only.')),
        'https://cruise.test/i44444/d/' => Http::response($page('Zim Role', 'South African and Zimbabwean candidates only.')),
    ]);

    $source = Source::factory()->create([
        'slug' => 'cruise-test', 'name' => 'Cruise Test', 'hub_slug' => 'cruise-ship', 'adapter' => 'html',
        'feed_url' => 'https://cruise.test/',
        'config' => [
            'link_selector' => "//a[contains(@href,'/i')]", 'max_pages' => 1, 'company' => 'Acme Cruises',
            'exclude_text' => ['/(?:not)\s+(?:open|eligible)[^.\n]{0,80}zimbabw/i'],
            'exclude_nationality_only' => ['/\b(?:nationals?|citizens?)\s+only\b/i'],
            'eligibility' => 'Check nationality requirements',
            'eligibility_explicit' => ['pattern' => '/zimbabw/i', 'label' => 'Open to Zimbabweans'],
            'detail_selectors' => [
                'title' => '//h1', 'description' => "//*[@id='job-details-description']",
                'logoUrl' => "//div[contains(@class,'header-image')]//img",
                'flyerUrl' => "//*[@id='job-details-description']//img",
            ],
        ],
    ]);

    app(SourceIngestor::class)->run($source);

    $jobs = Job::with(['eligibilityLabels', 'company'])->orderBy('title')->get()->keyBy('title');

    expect($jobs->keys()->all())->toBe(['Open Role', 'Zim Role'])
        ->and($jobs['Open Role']->eligibilityLabels->pluck('label')->all())->toBe(['Check nationality requirements'])
        ->and($jobs['Zim Role']->eligibilityLabels->pluck('label')->all())->toBe(['Open to Zimbabweans'])
        ->and($jobs['Open Role']->flyer_url)->toBe('https://cruise.test/files/flyer.jpg')
        ->and($jobs['Open Role']->company->logo_url)->toBe('https://cruise.test/media/logo_acme.png');
});

it('shuffles listings with a stable seed so pagination does not repeat', function () {
    Job::factory()->count(12)->create();

    $ids = fn (int $seed, int $page) => collect($this->getJson("/api/jobs?sort=random&seed={$seed}&per_page=6&page={$page}")->json('data'))->pluck('slug')->all();

    $first = [...$ids(7, 1), ...$ids(7, 2)];

    expect($first)->toHaveCount(12)
        ->and(array_unique($first))->toHaveCount(12)
        ->and($ids(7, 1))->toBe(array_slice($first, 0, 6))
        ->and([...$ids(99, 1), ...$ids(99, 2)])->not->toBe($first);
});
