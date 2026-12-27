<?php

use App\Domains\Aggregation\Models\Source;
use App\Domains\Aggregation\Services\JobIngestionService;
use App\Domains\Aggregation\Support\NormalizedListing;
use App\Domains\Jobs\Enums\JobStatus;
use App\Domains\Jobs\Models\Category;
use App\Domains\Jobs\Models\Company;
use App\Domains\Jobs\Models\Hub;
use App\Domains\Jobs\Models\Job;
use App\Domains\Jobs\Models\Location;
use App\Domains\Jobs\Support\PublicSector;
use App\Domains\Social\Flyers\CompanyLogo;

/*
| Government, ministry and other public sector employers that have no logo of
| their own are shown with the national coat of arms (PublicSector).
*/

beforeEach(function () {
    $this->withoutVite();
    config(['site.page_cache_ttl' => 0, 'app.url' => 'https://zimvacancies.test']);
});

function publicSectorJob(array $company): Job
{
    return Job::factory()->create([
        'hub_id' => Hub::factory()->create(['slug' => 'zimbabwe', 'name' => 'Zimbabwe'])->id,
        'category_id' => Category::factory()->create()->id,
        'location_id' => Location::factory()->create(['slug' => 'harare', 'name' => 'Harare'])->id,
        'company_id' => Company::factory()->create(['logo_url' => null, 'industry' => null, ...$company])->id,
        'status' => JobStatus::Published->value,
        'published_at' => now()->subDay(),
        'deadline_at' => now()->addWeeks(2),
    ]);
}

it('knows a state body by its name', function (string $name, bool $expected) {
    expect(PublicSector::isName($name))->toBe($expected);
})->with([
    ['Ministry of Health and Child Care', true],
    ['Public Service Commission (PSC)', true],
    ['Judicial Service Commission', true],
    ['Parliament of Zimbabwe', true],
    ['Zimbabwe Gender Commission', true],
    ['City of Harare', true],
    ['Mutare City Council', true],
    ['Nyanga Rural District Council', true],
    ['Shurugwi Town Council', true],
    ['Zimbabwe Republic Police', true],
    // Private employers, and state bodies that trade under their own brand.
    ['Econet Wireless Zimbabwe', false],
    ['Stanbic Bank Zimbabwe', false],
    ['University of Zimbabwe', false],
    ['Zimbabwe Tourism Authority', false],
    ['City of Cape Town', false],
    ['Public Relations Commission Agents', false],
]);

it('shows the coat of arms for a ministry that has no logo', function () {
    $job = publicSectorJob(['name' => 'Ministry of Environment, Climate and Wildlife']);

    $this->get('/jobs/'.$job->slug)
        ->assertOk()
        ->assertSee('<img src="'.PublicSector::LOGO.'" alt="Ministry of Environment, Climate and Wildlife logo"', false);

    expect(public_path(ltrim(PublicSector::LOGO, '/')))->toBeFile();
});

it('shows it for any employer filed as government or public sector', function () {
    $job = publicSectorJob(['name' => 'National Arts Council of Zimbabwe', 'industry' => 'Public sector']);

    $this->get('/jobs/'.$job->slug)->assertOk()->assertSee('src="'.PublicSector::LOGO.'"', false);
});

it('keeps an employer\'s own logo, and never gives the coat of arms to a private employer', function () {
    $own = publicSectorJob(['name' => 'Ministry of Finance', 'logo_url' => 'https://cdn.example.test/mof.png']);

    $this->get('/jobs/'.$own->slug)
        ->assertOk()
        ->assertSee('src="https://cdn.example.test/mof.png"', false)
        ->assertDontSee(PublicSector::LOGO, false);

    $private = Job::factory()->create([
        'hub_id' => $own->hub_id,
        'category_id' => $own->category_id,
        'location_id' => $own->location_id,
        'company_id' => Company::factory()->create(['name' => 'Acme Hardware', 'logo_url' => null, 'industry' => 'Retail'])->id,
        'status' => JobStatus::Published->value,
        'published_at' => now()->subDay(),
        'deadline_at' => now()->addWeeks(2),
    ]);

    $this->get('/jobs/'.$private->slug)->assertOk()->assertDontSee(PublicSector::LOGO, false);
});

it('gives the API the coat of arms as a full address', function () {
    $job = publicSectorJob(['name' => 'Ministry of Health and Child Care']);

    $this->getJson('/api/jobs/'.$job->slug)
        ->assertOk()
        ->assertJsonPath('data.company.logo_url', url(PublicSector::LOGO));
});

it('puts the coat of arms on a social flyer for an employer without a logo', function () {
    $logos = app(CompanyLogo::class);

    expect($logos->for(Company::factory()->make(['name' => 'Ministry of Finance', 'logo_url' => null])))->toBeInstanceOf(GdImage::class)
        ->and($logos->for(Company::factory()->make(['name' => 'Acme Hardware', 'logo_url' => null, 'industry' => null])))->toBeNull();
});

it('files employers found on a government source as public sector, leaving a set industry alone', function () {
    $source = Source::factory()->create(['name' => 'Government Jobs Board', 'config' => ['public_sector' => true]]);
    $listing = fn (string $title, string $company) => new NormalizedListing(
        title: $title,
        company: $company,
        url: 'https://govboard.test/'.str($title)->slug(),
        description: '<p>Applications are invited from suitably qualified persons for this post.</p>',
    );

    Company::factory()->create(['slug' => 'state-energy-company', 'name' => 'State Energy Company', 'industry' => 'Energy', 'logo_url' => null]);

    $ingest = app(JobIngestionService::class);
    $new = $ingest->upsert($source, $listing('Records Officer', 'National Archives Office'))['job'];
    $kept = $ingest->upsert($source, $listing('Loss Control Officer', 'State Energy Company'))['job'];

    expect($new->company->industry)->toBe(PublicSector::INDUSTRY)
        ->and(PublicSector::logoFor($new->company))->toBe(PublicSector::LOGO)
        ->and($kept->company->fresh()->industry)->toBe('Energy');
});
