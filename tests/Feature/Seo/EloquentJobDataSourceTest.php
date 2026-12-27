<?php

use App\Domains\Seo\Contracts\JobDataSource;
use App\Domains\Seo\Services\EloquentJobDataSource;
use Illuminate\Support\Facades\DB;

/**
 * Stream E - E-FU-1 + A-FU-1 (docs/BACKEND_PLAN.md §9). Proves the PRODUCTION
 * reader projects Stream A's FK-normalised schema correctly:
 *   - hub via `hub_id` → `hubs.slug` (A has no flat `hub` column);
 *   - company via `company_id` → `companies`;
 *   - eligibility labels and tags hydrated from their child tables, so a
 *     JobPosting gets `applicantLocationRequirements` (← eligibility) and
 *     `keywords` (← tags).
 *
 * Rows are inserted through the query builder, never A's Eloquent models, so
 * Stream E stays read-only against A's tables (§3). No bindJobs() here - these
 * exercise the real container-bound EloquentJobDataSource end to end.
 */
function seedFullListing(array $jobOverrides = []): int
{
    $hubId = DB::table('hubs')->insertGetId(['slug' => 'zimbabwe', 'name' => 'Zimbabwe', 'position' => 0]);
    $companyId = DB::table('companies')->insertGetId([
        'slug' => 'paynow', 'name' => 'PayNow', 'website' => 'https://paynow.co.zw',
    ]);
    // A fixed category: seeded by the taxonomy migration, never inserted ad hoc.
    $categoryId = DB::table('categories')->where('slug', 'engineering')->value('id');
    $locationId = DB::table('locations')->insertGetId([
        'slug' => 'harare', 'name' => 'Harare', 'province' => 'Harare Province', 'country' => 'Zimbabwe',
    ]);

    $jobId = DB::table('job_listings')->insertGetId(array_merge([
        'slug' => 'senior-php-developer-harare',
        'hub_id' => $hubId,
        'company_id' => $companyId,
        'category_id' => $categoryId,
        'location_id' => $locationId,
        'title' => 'Senior PHP Developer',
        'description' => 'Build and maintain Laravel applications.',
        'employment_type' => 'Full-time',
        'status' => 'published',
        'salary_currency' => 'USD',
        'salary_min' => 1500,
        'salary_max' => 2500,
        'salary_period' => 'month',
        'published_at' => now(),
        'deadline_at' => now()->addMonth(),
    ], $jobOverrides));

    DB::table('job_eligibility_labels')->insert([
        ['job_listing_id' => $jobId, 'label' => 'Open to Zimbabweans', 'code' => 'zw-citizen'],
    ]);
    DB::table('job_tags')->insert([
        ['job_listing_id' => $jobId, 'label' => 'PHP', 'slug' => 'php'],
        ['job_listing_id' => $jobId, 'label' => 'Laravel', 'slug' => 'laravel'],
    ]);

    return $jobId;
}

it('projects hub slug, company, category, location, eligibility and tags from A\'s FK schema', function () {
    seedFullListing();

    $source = app(JobDataSource::class);
    expect($source)->toBeInstanceOf(EloquentJobDataSource::class);

    $job = $source->find('senior-php-developer-harare');

    expect($job)->not->toBeNull()
        ->and($job->hub)->toBe('zimbabwe')
        ->and($job->company->name)->toBe('PayNow')
        ->and($job->company->websiteUrl)->toBe('https://paynow.co.zw')
        ->and($job->category)->toBe('Engineering')
        ->and($job->categorySlug)->toBe('engineering')
        ->and($job->locationLocality)->toBe('Harare')
        ->and($job->locationRegion)->toBe('Harare Province')
        ->and($job->eligibilityLabels)->toBe(['Open to Zimbabweans'])
        ->and($job->tags)->toBe(['PHP', 'Laravel'])
        ->and($job->salaryUnit)->toBe('MONTH');
});

it('scopes forHub on hubs.slug (not a flat hub column)', function () {
    seedFullListing();

    $source = app(JobDataSource::class);

    $inHub = $source->forHub('zimbabwe');
    expect($inHub)->toHaveCount(1)
        ->and($inHub[0]->slug)->toBe('senior-php-developer-harare');

    // A job in another hub is not returned, and querying never hits a `.hub` column.
    expect($source->forHub('remote'))->toBe([])
        ->and($source->all())->toHaveCount(1);
});

it('feeds applicantLocationRequirements and keywords into JobPosting JSON-LD', function () {
    seedFullListing();

    $jobPosting = $this->getJson('/api/seo/jobs/senior-php-developer-harare/json-ld')
        ->assertOk()
        ->json('data.json_ld.0');

    expect($jobPosting['@type'])->toBe('JobPosting')
        ->and($jobPosting['applicantLocationRequirements'])->toBe(['@type' => 'Country', 'name' => 'Zimbabwe'])
        ->and($jobPosting['keywords'])->toBe('PHP, Laravel')
        ->and($jobPosting['hiringOrganization']['name'])->toBe('PayNow');
});

it('drops a listing from live reads once its deadline has passed', function () {
    seedFullListing(['slug' => 'expired-role', 'deadline_at' => now()->subDay()]);

    $source = app(JobDataSource::class);

    // find() still resolves it: its page stays up for the retention window ...
    expect($source->find('expired-role'))->not->toBeNull()
        ->and($source->find('expired-role')->isIndexable())->toBeTrue();
    // ... but it is no longer an open job ...
    expect($source->forHub('zimbabwe'))->toBe([]);
    // ... it is a closed one, still listed for the sitemap.
    expect(array_map(fn ($j) => $j->slug, $source->closedForHub('zimbabwe')))->toBe(['expired-role']);
});

it('stops listing a closed job once its retention window is over', function () {
    seedFullListing(['slug' => 'long-gone', 'status' => 'expired', 'deadline_at' => now()->subDays(120)]);

    $source = app(JobDataSource::class);

    expect($source->closedForHub('zimbabwe'))->toBe([])
        ->and($source->find('long-gone')->isIndexable())->toBeFalse();
});

it('treats a withdrawn listing as gone, not as a closed job', function () {
    seedFullListing(['slug' => 'pulled', 'status' => 'closed']);

    $source = app(JobDataSource::class);

    expect($source->closedForHub('zimbabwe'))->toBe([])
        ->and($source->find('pulled')->isIndexable())->toBeFalse();
});
