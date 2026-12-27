<?php

use App\Domains\Aggregation\Models\Source;
use App\Domains\Aggregation\Services\SourceIngestor;
use App\Domains\Jobs\Models\Job;
use Illuminate\Support\Facades\Http;

/**
 * Cruise-line career sites read through their ATS: Pinpoint (Princess),
 * Phenom (MSC) and Workday (NCL), plus the HTML adapter walking several
 * paginated category listings (All Cruise Jobs). No network: every call is faked.
 */
const CRUISE_BODY = 'Prepare and present dishes to company standards in a busy galley, follow USPH '
    .'sanitation rules, rotate stock and support the chef de partie across a six to nine month contract.';

function cruiseSource(array $attrs): Source
{
    return Source::factory()->create($attrs + [
        'hub_slug' => 'cruise-ship', 'adapter' => 'api',
    ]);
}

it('keeps only the configured Pinpoint locations and reads the full posting', function () {
    Http::preventStrayRequests();
    Http::fake(['https://princess.test/postings.json' => Http::response(['data' => [
        ['id' => 1, 'title' => 'Commis Chef', 'url' => 'https://princess.test/p/1', 'location' => ['name' => ' GLOBAL'],
            'description' => '<p>'.CRUISE_BODY.'</p>', 'key_responsibilities_header' => 'Key Responsibilities',
            'key_responsibilities' => '<ul><li>Cook to recipe</li></ul>', 'employment_type_text' => 'Fixed Term Contract',
            'compensation_visible' => true, 'compensation_minimum' => 1600, 'compensation_maximum' => 2300,
            'compensation_currency' => 'USD', 'compensation_frequency' => 'month', 'deadline_at' => null,
            'job' => ['department' => ['name' => 'Galley'], 'requisition_id' => 'SEA-1']],
        ['id' => 2, 'title' => 'Commis Chef - SP', 'url' => 'https://princess.test/p/2', 'location' => ['name' => 'Selection Partners (South America)'],
            'description' => '<p>'.CRUISE_BODY.'</p>', 'job' => []],
    ]])]);

    $source = cruiseSource(['slug' => 'princess-cruises', 'name' => 'Princess Cruises',
        'feed_url' => 'https://princess.test/postings.json',
        'config' => ['driver' => 'pinpoint', 'employer_site' => true, 'company' => 'Princess Cruises', 'locations' => ['GLOBAL'],
            'eligibility' => 'Check nationality requirements']]);

    app(SourceIngestor::class)->run($source);

    $job = Job::with(['company', 'eligibilityLabels', 'hub'])->sole();

    expect($job->title)->toBe('Commis Chef')
        ->and($job->company->name)->toBe('Princess Cruises')
        ->and($job->hub->slug)->toBe('cruise-ship')
        ->and($job->location_label)->toBe('Cruise ship')
        ->and($job->salary_display)->toBe('USD 1,600 - 2,300 / month')
        ->and($job->description)->toContain('Key Responsibilities')
        ->and($job->eligibilityLabels->pluck('label')->all())->toBe(['Check nationality requirements']);
});

it('lists Phenom onboard roles and opens each posting for the full description', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://msc.test/widgets' => Http::sequence()
            ->push(['refineSearch' => ['data' => ['jobs' => [
                ['title' => 'Sushi Master', 'jobSeqNo' => 'MSC1', 'AShoreOrOnboard' => 'Onboard', 'category' => 'Culinary',
                    'brand' => 'MSC Cruises', 'postedDate' => '2026-12-07T15:03:01.000+0000', 'descriptionTeaser' => CRUISE_BODY],
                ['title' => 'Payroll Analyst', 'jobSeqNo' => 'MSC2', 'AShoreOrOnboard' => 'Shore', 'category' => 'Finance',
                    'brand' => 'MSC Cruises', 'postedDate' => '2026-12-07T15:03:01.000+0000', 'descriptionTeaser' => CRUISE_BODY],
            ]]]])
            ->push(['refineSearch' => ['data' => ['jobs' => []]]]),
        'https://msc.test/job/MSC1/Sushi-Master' => Http::response(
            '<html><script type="application/ld+json">'.json_encode([
                '@context' => 'http://schema.org', '@type' => 'JobPosting', 'title' => 'Sushi Master',
                'description' => '<p>'.CRUISE_BODY.' Full posting: prepare sushi and sashimi for the specialty restaurant.</p>',
                'hiringOrganization' => ['@type' => 'Organization', 'name' => 'MSC Cruises'],
                'employmentType' => ['FULL_TIME'],
            ]).'</script></html>', 200),
    ]);

    $source = cruiseSource(['slug' => 'msc-cruises', 'name' => 'MSC Cruises',
        'feed_url' => 'https://msc.test/onboard-roles',
        'config' => ['driver' => 'phenom', 'widgets_url' => 'https://msc.test/widgets',
            'job_url_template' => 'https://msc.test/job/{jobSeqNo}/{slug}', 'onboard_only' => true,
            'request_delay_ms' => 0, 'page_size' => 10]]);

    app(SourceIngestor::class)->run($source);

    $job = Job::sole();

    expect($job->title)->toBe('Sushi Master')
        ->and($job->description)->toContain('specialty restaurant')
        ->and($job->employment_type)->toBe('Full-time')
        ->and($job->apply_url)->toBe('https://msc.test/job/MSC1/Sushi-Master');
});

it('reads Workday postings and keeps only the configured country', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://wd.test/cxs/site/jobs' => Http::response(['jobPostings' => [
            ['title' => 'Casino Dealer', 'externalPath' => '/job/A', 'locationsText' => 'Norwegian Cruise Line'],
            ['title' => 'Beach Maintenance', 'externalPath' => '/job/B', 'locationsText' => 'Belize'],
        ]]),
        'https://wd.test/cxs/site/job/A' => Http::response(['jobPostingInfo' => [
            'title' => 'Casino Dealer', 'jobDescription' => '<p>'.CRUISE_BODY.'</p>', 'jobReqId' => 'JR1',
            'externalUrl' => 'https://wd.test/en-US/site/job/A', 'startDate' => '2026-12-14', 'timeType' => 'Full time',
            'country' => ['descriptor' => 'Maritime'],
        ]]),
        'https://wd.test/cxs/site/job/B' => Http::response(['jobPostingInfo' => [
            'title' => 'Beach Maintenance', 'jobDescription' => '<p>'.CRUISE_BODY.'</p>', 'jobReqId' => 'JR2',
            'externalUrl' => 'https://wd.test/en-US/site/job/B', 'country' => ['descriptor' => 'Belize'],
        ]]),
    ]);

    $source = cruiseSource(['slug' => 'ncl-shipboard', 'name' => 'NCLH',
        'feed_url' => 'https://wd.test/cxs/site',
        'config' => ['driver' => 'workday', 'country' => 'Maritime']]);

    app(SourceIngestor::class)->run($source);

    $job = Job::with('company')->sole();

    expect($job->title)->toBe('Casino Dealer')
        ->and($job->company->name)->toBe('Norwegian Cruise Line')
        ->and($job->apply_url)->toBe('https://wd.test/en-US/site/job/A');
});

it('walks several paginated listing pages for one HTML source', function () {
    Http::preventStrayRequests();
    $listing = fn (string ...$hrefs) => '<html><body>'.implode('', array_map(
        fn ($h) => "<div class=\"job-card\"><a href=\"{$h}\">Job</a></div>", $hrefs)).'</body></html>';
    $posting = fn (string $title) => '<html><script type="application/ld+json">'.json_encode([
        '@context' => 'https://schema.org', '@type' => 'JobPosting', 'title' => $title,
        'description' => '<p>'.CRUISE_BODY.'</p>',
    ]).'</script></html>';

    Http::fake([
        'https://board.test/galley-jobs/' => Http::response($listing('https://board.test/j/1')),
        'https://board.test/galley-jobs/2/' => Http::response($listing('https://board.test/j/2')),
        'https://board.test/galley-jobs/3/' => Http::response('', 404),
        'https://board.test/deck-jobs/' => Http::response($listing('https://board.test/j/3', 'https://board.test/j/1')),
        'https://board.test/deck-jobs/2/' => Http::response($listing('https://board.test/j/3')),
        'https://board.test/j/1' => Http::response($posting('Cook')),
        'https://board.test/j/2' => Http::response($posting('Baker')),
        'https://board.test/j/3' => Http::response($posting('Able Seaman')),
    ]);

    $source = cruiseSource(['slug' => 'board', 'adapter' => 'html', 'feed_url' => 'https://board.test/',
        'config' => ['listing_urls' => ['https://board.test/galley-jobs/', 'https://board.test/deck-jobs/'],
            'page_url_template' => '{base}{page}/', 'max_pages' => 5]]);

    app(SourceIngestor::class)->run($source);

    expect(Job::orderBy('title')->pluck('title')->all())->toBe(['Able Seaman', 'Baker', 'Cook']);
});
