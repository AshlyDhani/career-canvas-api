<?php

use App\Domains\Jobs\Enums\EmploymentType;
use App\Domains\Jobs\Enums\JobStatus;
use App\Domains\Jobs\Models\Category;
use App\Domains\Jobs\Models\Company;
use App\Domains\Jobs\Models\Hub;
use App\Domains\Jobs\Models\Job;
use App\Domains\Jobs\Models\Location;

/*
| The employer directory (/companies) and a company's own page: filters that
| come from the companies' live listings, where the ads sit, and what search
| engines are told about filtered views.
*/

beforeEach(function () {
    $this->withoutVite();
    config(['site.page_cache_ttl' => 0]);

    $this->zimbabwe = Hub::factory()->create(['slug' => 'zimbabwe', 'name' => 'Zimbabwe']);
    $this->remote = Hub::factory()->create(['slug' => 'remote', 'name' => 'Remote']);
    // The fixed categories are already in the table (the taxonomy migration).
    $this->finance = Category::query()->where('slug', 'accounting-finance')->firstOrFail();
    $this->tech = Category::query()->where('slug', 'technology')->firstOrFail();
    $this->harare = Location::factory()->create(['slug' => 'harare', 'name' => 'Harare']);
    $this->bulawayo = Location::factory()->create(['slug' => 'bulawayo', 'name' => 'Bulawayo']);
});

function company(string $name): Company
{
    return Company::factory()->create(['slug' => Str::slug($name), 'name' => $name]);
}

function companyJob(Company $company, array $attributes = []): Job
{
    $test = test();

    return Job::factory()->create($attributes + [
        'company_id' => $company->id,
        'hub_id' => $test->zimbabwe->id,
        'category_id' => $test->finance->id,
        'location_id' => $test->harare->id,
        'employment_type' => EmploymentType::FullTime->value,
        'status' => JobStatus::Published->value,
        'published_at' => now()->subDays(3),
        'deadline_at' => now()->addWeeks(2),
    ]);
}

/** How many in-feed ad units a page printed. */
function inFeedAds(string $html): int
{
    return substr_count($html, 'data-ad-format="fluid"');
}

it('lists every company that is hiring, busiest first, with the filter bar', function () {
    $small = company('Small Firm');
    $big = company('Big Firm');
    companyJob($small);
    companyJob($big);
    companyJob($big);
    company('Idle Firm');

    $this->get('/companies')
        ->assertOk()
        ->assertSeeInOrder(['Big Firm', '2 open roles', 'Small Firm', '1 open role'])
        ->assertDontSee('Idle Firm')
        ->assertSee('data-test="company-filter-bar"', false)
        ->assertSee('index, follow', false)
        ->assertSee('<link rel="canonical" href="'.config('seo.frontend_url').'/companies">', false);
});

it('narrows the directory by hub, category, town, name and number of open roles', function () {
    $local = company('Harare Ledgers');
    $coder = company('Remote Coders');
    $mixed = company('Mixed Works');
    companyJob($local);
    companyJob($coder, ['hub_id' => $this->remote->id, 'category_id' => $this->tech->id, 'location_id' => null]);
    companyJob($mixed, ['location_id' => $this->bulawayo->id]);
    companyJob($mixed, ['hub_id' => $this->remote->id, 'category_id' => $this->tech->id, 'location_id' => null]);
    companyJob($mixed, ['hub_id' => $this->remote->id, 'category_id' => $this->tech->id, 'location_id' => null]);

    $this->get('/companies?hub=remote')->assertOk()
        ->assertSee('Remote Coders')->assertSee('Mixed Works')->assertDontSee('Harare Ledgers');
    $this->get('/companies?category=accounting-finance')->assertOk()
        ->assertSee('Harare Ledgers')->assertSee('Mixed Works')->assertDontSee('Remote Coders');
    $this->get('/companies?location=bulawayo')->assertOk()
        ->assertSee('Mixed Works')->assertDontSee('Harare Ledgers')->assertDontSee('Remote Coders');
    $this->get('/companies?q=ledger')->assertOk()
        ->assertSee('Harare Ledgers')->assertDontSee('Mixed Works')->assertDontSee('Remote Coders');
    $this->get('/companies?min=2')->assertOk()
        ->assertSee('Mixed Works')->assertDontSee('Harare Ledgers')->assertDontSee('Remote Coders');
    // The minimum counts the roles that match the other filters.
    $this->get('/companies?hub=zimbabwe&min=2')->assertOk()
        ->assertSee('No companies match these filters')->assertDontSee('data-test="company-card"', false);
    $this->get('/companies?sort=name')->assertOk()
        ->assertSeeInOrder(['Harare Ledgers', 'Mixed Works', 'Remote Coders']);
});

it('shows how many of a company\'s roles match the filter', function () {
    $mixed = company('Mixed Works');
    companyJob($mixed);
    companyJob($mixed, ['hub_id' => $this->remote->id, 'category_id' => $this->tech->id, 'location_id' => null]);
    companyJob($mixed, ['hub_id' => $this->remote->id, 'category_id' => $this->tech->id, 'location_id' => null]);

    $this->get('/companies?hub=zimbabwe')->assertOk()
        ->assertSee('1 matching role')
        ->assertSee('of 3 open')
        // The link to the company carries none of the directory's filters.
        ->assertSee('href="'.route('companies.show', 'mixed-works').'"', false);
});

it('offers only filter options that have companies, and ignores unknown values', function () {
    companyJob(company('Harare Ledgers'));

    $html = $this->get('/companies?hub=nowhere&category=nonsense&min=3&sort=sideways')->assertOk()
        ->assertSee('Harare Ledgers')
        ->assertSee('index, follow', false)
        ->getContent();

    expect($html)
        ->toContain('<option value="accounting-finance"')
        ->toContain('<option value="harare"')
        ->not->toContain('<option value="technology"')
        ->not->toContain('<option value="bulawayo"')
        ->not->toContain('<option value="remote"');
});

it('keeps filtered directory pages out of the index without naming a canonical', function () {
    companyJob(company('Harare Ledgers'));

    foreach (['/companies?hub=zimbabwe', '/companies?q=ledger', '/companies?min=2', '/companies?sort=name'] as $url) {
        $this->get($url)->assertOk()
            ->assertSee('noindex, follow', false)
            ->assertDontSee('rel="canonical"', false);
    }
});

it('puts an ad after every three rows of the directory and pages it', function () {
    foreach (range(1, 30) as $n) {
        companyJob(company(sprintf('Firm %02d', $n)));
    }

    $first = $this->get('/companies?sort=name')->assertOk()->getContent();
    expect(substr_count($first, 'data-test="company-card"'))->toBe(27)
        ->and(inFeedAds($first))->toBe(2);

    // The ads sit before the tenth and the nineteenth card, never after the last.
    $cards = preg_split('/data-test="company-card"/', $first);
    expect(inFeedAds($cards[9]))->toBe(1)
        ->and(inFeedAds($cards[18]))->toBe(1)
        ->and(inFeedAds($cards[27]))->toBe(0);

    $second = $this->get('/companies?page=2')->assertOk()
        ->assertSee('Companies Hiring in Zimbabwe - Page 2', false)
        ->assertSee('<link rel="canonical" href="'.config('seo.frontend_url').'/companies?page=2">', false)
        ->assertSee('index, follow', false)
        ->getContent();
    expect(substr_count($second, 'data-test="company-card"'))->toBe(3)
        ->and(inFeedAds($second))->toBe(0);
});

it('shows a company only the filters its own jobs make useful', function () {
    $firm = company('Choice Firm');
    companyJob($firm, ['title' => 'Ledger Clerk']);
    companyJob($firm, ['title' => 'Platform Engineer', 'category_id' => $this->tech->id]);

    $this->get('/companies/choice-firm')->assertOk()
        ->assertSee('Search these jobs')
        ->assertSee('data-test="filter-category"', false)
        ->assertSee('value="technology"', false)
        ->assertSee('value="accounting-finance"', false)
        // One hub, one town, one job type: nothing to choose between.
        ->assertDontSee('data-test="filter-hub"', false)
        ->assertDontSee('data-test="filter-location"', false)
        ->assertDontSee('data-test="filter-type"', false)
        ->assertDontSee('data-test="filter-mode"', false);
});

it('gives a company with a single job the search box and no filter groups', function () {
    companyJob(company('Solo Firm'), ['title' => 'Only Role']);

    $this->get('/companies/solo-firm')->assertOk()
        ->assertSee('Only Role')
        ->assertSee('Search these jobs')
        ->assertDontSee('data-test="company-filter-groups"', false)
        ->assertSee('index, follow', false)
        ->assertSee('<link rel="canonical" href="'.config('seo.frontend_url').'/companies/solo-firm">', false);
});

it('searches and filters within one company only', function () {
    $firm = company('Choice Firm');
    $other = company('Other Firm');
    companyJob($firm, ['title' => 'Ledger Clerk']);
    companyJob($firm, ['title' => 'Platform Engineer', 'category_id' => $this->tech->id, 'hub_id' => $this->remote->id, 'location_id' => null]);
    companyJob($other, ['title' => 'Ledger Supervisor']);

    $this->get('/companies/choice-firm?q=ledger')->assertOk()
        ->assertSee('Ledger Clerk')->assertDontSee('Platform Engineer')->assertDontSee('Ledger Supervisor');
    $this->get('/companies/choice-firm?category[]=technology')->assertOk()
        ->assertSee('Platform Engineer')->assertDontSee('Ledger Clerk');
    $this->get('/companies/choice-firm?hub=remote')->assertOk()
        ->assertSee('data-test="filter-hub"', false)
        ->assertSee('Platform Engineer')->assertDontSee('Ledger Clerk');
    // A hub this company has nothing in is not a filter at all.
    $this->get('/companies/other-firm?hub=remote')->assertOk()
        ->assertSee('Ledger Supervisor')->assertSee('index, follow', false);
});

it('keeps filtered company pages out of the index without naming a canonical', function () {
    $firm = company('Choice Firm');
    companyJob($firm, ['title' => 'Ledger Clerk']);
    companyJob($firm, ['title' => 'Platform Engineer', 'category_id' => $this->tech->id]);

    foreach (['?q=ledger', '?category[]=technology', '?sort=salary', '?date=past_week'] as $query) {
        $this->get('/companies/choice-firm'.$query)->assertOk()
            ->assertSee('noindex, follow', false)
            ->assertDontSee('rel="canonical"', false)
            // The structured data still names the company and its place on the site.
            ->assertSee('"@type":"Organization"', false)
            ->assertSee('BreadcrumbList', false);
    }
});

it('tells a search with no result apart from a company with no jobs', function () {
    $firm = company('Choice Firm');
    companyJob($firm, ['title' => 'Ledger Clerk']);
    company('Quiet Firm');

    $this->get('/companies/choice-firm?q=zzzz')->assertOk()
        ->assertSee('No jobs at Choice Firm match these filters')
        ->assertSee('Search these jobs');
    $this->get('/companies/quiet-firm')->assertOk()
        ->assertSee('No open roles at Quiet Firm right now')
        ->assertDontSee('Search these jobs')
        ->assertSee('noindex, follow', false);
});

it('puts an ad after every two rows of a company\'s jobs', function () {
    $firm = company('Busy Firm');
    foreach (range(1, 9) as $n) {
        companyJob($firm, ['title' => "Busy Role {$n}", 'published_at' => now()->subHours($n)]);
    }

    $html = $this->get('/companies/busy-firm')->assertOk()->getContent();
    $cards = explode('<article', $html);

    // Nine cards, two to a row: an ad before the fifth and before the ninth.
    expect(count($cards) - 1)->toBe(9)
        ->and(inFeedAds($html))->toBe(2)
        ->and(inFeedAds($cards[4]))->toBe(1)
        ->and(inFeedAds($cards[8]))->toBe(1);
});

it('drops filter options that would give nothing with the other filters', function () {
    $firm = company('Choice Firm');
    companyJob($firm, ['title' => 'Ledger Clerk', 'location_id' => $this->harare->id]);
    companyJob($firm, ['title' => 'Platform Engineer', 'category_id' => $this->tech->id, 'location_id' => $this->bulawayo->id]);

    $html = $this->get('/companies/choice-firm?category[]=technology')->assertOk()->getContent();
    $towns = Str::between($html, 'data-test="filter-location"', '</fieldset>');

    expect($towns)->toContain('value="bulawayo"')->not->toContain('value="harare"');
    // The picked category stays listed next to the one it could be swapped for.
    expect(Str::between($html, 'data-test="filter-category"', '</fieldset>'))
        ->toContain('value="technology"')->toContain('value="accounting-finance"');
});
