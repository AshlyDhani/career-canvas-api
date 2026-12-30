<?php

use App\Domains\Aggregation\Enums\RawListingStatus;
use App\Domains\Aggregation\Models\RawListing;
use App\Domains\Aggregation\Models\Source;
use App\Domains\Aggregation\Services\DuplicateListings;
use App\Domains\Aggregation\Services\JobIngestionService;
use App\Domains\Aggregation\Support\NormalizedListing;
use App\Domains\Jobs\Models\Company;
use App\Domains\Jobs\Models\Job;
use App\Domains\Seo\Models\SeoRedirect;

/**
 * One vacancy collected from two job boards is one listing (DuplicateListings).
 * The adverts here are the pair that showed twice on the live site: one board
 * named the employer, the other only said it in the text.
 */
function rczAdvert(string $before = '', string $after = ''): string
{
    return $before
        .'<p>The Research Council of Zimbabwe (RCZ) invites applications from suitably qualified and experienced candidates to fill the following positions. The RCZ offers a competitive package commensurate with qualifications and experience.</p>'
        .'<h3>Key Responsibilities</h3><ul>'
        .'<li>Monitoring and maintaining computer systems and networks, including identifying and resolving hardware, software and network problems.</li>'
        .'<li>Advising on the purchase of computer equipment and software, and testing and evaluating new technologies and applications.</li>'
        .'<li>Providing technical support to users and preparing user guides and other support documents.</li>'
        .'<li>Developing and maintaining databases and ensuring that they function properly.</li></ul>'
        .'<h3>Qualifications and Experience</h3><p>A Degree in Information Technology, Computer Science, Computer Systems Engineering or an equivalent qualification. At least 4 years of relevant working experience.</p>'
        .$after;
}

function otherAdvert(): string
{
    return '<p>We need someone to look after the point of sale tills in our supermarkets, train the cashiers on the new stock system and keep the branch printers and scanners working every day of the week.</p>'
        .'<p>You will travel between branches, order spare parts, log every fault and report to the regional manager each Friday with the week\'s figures and the plan for the next.</p>';
}

function board(string $name): Source
{
    return Source::factory()->create(['name' => $name, 'slug' => Str::slug($name), 'hub_slug' => 'zimbabwe']);
}

function collected(Source $source, array $fields): array
{
    return app(JobIngestionService::class)->upsert($source, new NormalizedListing(...array_merge([
        'title' => 'Information Technology Officer',
        'location' => 'Harare',
        'url' => 'https://'.$source->slug.'.test/job/'.Str::random(6),
        'description' => rczAdvert(),
    ], $fields)));
}

it('makes one listing of a vacancy two boards carry, the second without the employer', function () {
    $first = collected(board('VacancyBox'), ['company' => 'Research Council of Zimbabwe (RCZ)', 'description' => rczAdvert('<p>DUE: 15 JAN 2027</p>')]);
    // No employer from this board, and a kind of business its reader cannot name.
    $second = collected(board('VacancyMail'), ['description' => str_replace('The Research Council of Zimbabwe (RCZ) invites', 'Applications are invited', rczAdvert('<h3>Job Description</h3>'))]);

    expect(Job::count())->toBe(1)
        ->and($first['created'])->toBeTrue()
        ->and($second['created'])->toBeFalse()
        ->and($second['duplicate'])->toBeTrue()
        ->and($second['job']->is($first['job']))->toBeTrue()
        ->and(Job::first()->source_name)->toBe('VacancyBox');
});

it('reads the employer from the advert so both copies name it, and files them under one company', function () {
    collected(board('VacancyBox'), ['company' => 'Research Council of Zimbabwe (RCZ)']);
    collected(board('VacancyMail'), ['description' => rczAdvert('<h3>Job Description</h3>')]);

    expect(Job::count())->toBe(1)
        ->and(Company::count())->toBe(1)
        ->and(Company::first()->name)->toBe('Research Council of Zimbabwe (RCZ)');
});

it('gives the first copy the employer when only the second one names it', function () {
    $nameless = str_replace('The Research Council of Zimbabwe (RCZ) invites', 'Applications are invited', rczAdvert());
    $first = collected(board('VacancyMail'), ['description' => $nameless, 'location' => null]);

    expect($first['job']->company_id)->toBeNull();

    collected(board('VacancyBox'), ['company' => 'Research Council of Zimbabwe (RCZ)', 'employmentType' => 'Full-time']);

    $job = Job::sole();
    expect($job->company->name)->toBe('Research Council of Zimbabwe (RCZ)')
        ->and($job->location_label)->toBe('Harare')
        ->and($job->getRawOriginal('employment_type'))->not->toBeNull()
        ->and($job->search_document)->toContain('Research Council');

    // The first board comes round again, still without a name: nothing is lost.
    collected(Source::where('name', 'VacancyMail')->first(), ['description' => $nameless, 'location' => null, 'url' => $job->source_url]);

    expect(Job::sole()->company->name)->toBe('Research Council of Zimbabwe (RCZ)');
});

it('keeps apart listings that only share a title', function (array $second) {
    collected(board('VacancyBox'), ['company' => 'Research Council of Zimbabwe (RCZ)']);
    collected(board('VacancyMail'), $second);

    expect(Job::count())->toBe(2);
})->with([
    'another town' => [['company' => 'Research Council of Zimbabwe', 'location' => 'Bulawayo']],
    'another employer, even with the same words' => [['company' => 'Harare Institute of Public Health']],
    'no employer and another advert' => [['description' => otherAdvert()]],
    'the same employer and a quite different advert' => [['company' => 'Research Council of Zimbabwe', 'description' => otherAdvert()]],
    'a title with more to it' => [['company' => 'Research Council of Zimbabwe', 'title' => 'Information Technology Officer (Bulawayo Office)']],
]);

it('counts the copy as a duplicate of the run and ties it to the listing', function () {
    collected(board('VacancyBox'), ['company' => 'Research Council of Zimbabwe (RCZ)']);
    $kept = Job::sole();

    Http::preventStrayRequests();
    Http::fake(['https://vacancymail.test/feed' => Http::response(
        '<?xml version="1.0"?><rss version="2.0"><channel><item>'
        .'<title>Information Technology Officer</title>'
        .'<link>https://vacancymail.test/jobs/ito-1/</link><guid>https://vacancymail.test/jobs/ito-1/</guid>'
        .'<description><![CDATA['.rczAdvert('<h3>Job Description</h3>').']]></description>'
        .'</item></channel></rss>', 200, ['Content-Type' => 'application/rss+xml'])]);

    $source = Source::factory()->create(['name' => 'VacancyMail', 'slug' => 'vacancymail', 'hub_slug' => 'zimbabwe', 'adapter' => 'rss',
        'feed_url' => 'https://vacancymail.test/feed', 'config' => ['fetch_detail' => false]]);

    $run = app(App\Domains\Aggregation\Services\SourceIngestor::class)->run($source);
    $again = app(App\Domains\Aggregation\Services\SourceIngestor::class)->run($source->fresh());

    $raw = RawListing::where('source_id', $source->id)->sole();

    expect(Job::count())->toBe(1)
        ->and($run->listings_created)->toBe(0)
        ->and($run->listings_duplicated)->toBe(1)
        ->and($again->listings_created)->toBe(0)
        ->and($raw->status)->toBe(RawListingStatus::Duplicate)
        ->and($raw->job_listing_id)->toBe($kept->id);
});

it('joins two copies that are already on the site and forwards the dropped address', function () {
    $nameless = Job::factory()->create(['title' => 'Information Technology Officer', 'slug' => 'information-technology-officer-agg-8e922f7892',
        'company_id' => null, 'location_label' => 'Harare', 'description' => rczAdvert('<h3>Job Description</h3>'), 'source_name' => 'VacancyMail']);
    $named = Job::factory()->create(['title' => 'Information Technology Officer', 'slug' => 'information-technology-officer-research-council-of-zimbabwe-rcz-agg-4905440c17',
        'company_id' => Company::factory()->create(['name' => 'Research Council of Zimbabwe (RCZ)']), 'location_label' => 'Harare', 'description' => rczAdvert('<p>DUE: 15 JAN 2027</p>'), 'source_name' => 'VacancyBox']);
    // Same title, another employer and advert: not part of it.
    $other = Job::factory()->create(['title' => 'Information Technology Officer', 'location_label' => 'Harare', 'description' => otherAdvert()]);

    $raw = RawListing::factory()->create(['job_listing_id' => $nameless->id, 'status' => RawListingStatus::Promoted]);

    expect(app(DuplicateListings::class)->sweep(dryRun: true))->toHaveCount(1)
        ->and(Job::count())->toBe(3);

    $this->artisan('aggregation:merge-duplicates')->expectsOutputToContain('Joined 1 duplicate listing(s).')->assertSuccessful();

    expect(Job::pluck('id')->all())->toEqualCanonicalizing([$named->id, $other->id])
        ->and($raw->fresh()->job_listing_id)->toBe($named->id)
        ->and($raw->fresh()->status)->toBe(RawListingStatus::Duplicate)
        ->and(SeoRedirect::where('from_path', '/jobs/'.$nameless->slug)->value('to_url'))->toBe('/jobs/'.$named->slug);

    $this->get('/jobs/'.$nameless->slug)->assertRedirect('/jobs/'.$named->slug);
    $this->get('/jobs/'.$named->slug)->assertOk();

    // Nothing left to join.
    $this->artisan('aggregation:merge-duplicates')->expectsOutputToContain('Joined 0 duplicate listing(s).');
});

it('never drops an employer\'s own post for a collected copy', function () {
    $company = Company::factory()->create(['name' => 'Research Council of Zimbabwe']);
    $post = App\Domains\Employer\Models\JobPost::factory()->create();
    $own = Job::factory()->create(['title' => 'Information Technology Officer', 'company_id' => $company, 'job_post_id' => $post->id,
        'location_label' => 'Harare', 'description' => rczAdvert(), 'source_name' => null]);

    $copy = collected(board('VacancyMail'), ['company' => 'Research Council of Zimbabwe (RCZ)', 'description' => rczAdvert('<h3>Job Description</h3>', '<p>How to apply: see the advert.</p>')]);

    expect(Job::count())->toBe(1)
        ->and($copy['duplicate'])->toBeTrue()
        ->and($copy['job']->is($own))->toBeTrue()
        ->and($own->fresh()->description)->toBe(rczAdvert());
});
