<?php

use App\Domains\Aggregation\Models\Source;
use App\Domains\Aggregation\Services\JobIngestionService;
use App\Domains\Aggregation\Support\NormalizedListing;
use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Jobs\Models\Company;
use App\Domains\Jobs\Models\CompanyAlias;
use App\Domains\Jobs\Models\Hub;
use App\Domains\Jobs\Models\Job;
use App\Domains\Jobs\Services\DuplicateCompanies;

/**
 * One employer is one company, however its adverts spell the name. The case
 * here showed on the live site as three: "Baker&#039;s Inn" from a feed that
 * escaped the apostrophe, "Baker's Inn", and a listing with no employer whose
 * advert was headed with the name.
 */
function bakersAdvert(string $role, string $head = '<p><strong>Baker\'s Inn</strong></p><p>Bulawayo</p>'): string
{
    return $head
        .'<p>BAKER’S INN</p><p>BUSINESS UNIT: Baker’s Inn Sales &amp; Distribution</p><p>REGION: Bulawayo</p>'
        ."<p>Applications are invited for the {$role} position that has arisen within the Southern Region. The successful candidate will be required to take full charge of all key responsibilities of the role.</p>"
        .'<h3>Duties</h3><ul><li>Supervising the loading of delivery trucks every morning before the routes leave the depot.</li><li>Reconciling returns and stock on hand with the dispatch notes at the end of each shift.</li></ul>';
}

function fromBoard(array $fields, string $board = 'VacancyBox'): array
{
    $source = Source::where('name', $board)->first()
        ?? Source::factory()->create(['name' => $board, 'slug' => Str::slug($board), 'hub_slug' => 'zimbabwe']);

    return app(JobIngestionService::class)->upsert($source, new NormalizedListing(...array_merge([
        'title' => 'Shop Manager',
        'location' => 'Bulawayo',
        'url' => 'https://'.$source->slug.'.test/job/'.Str::random(6),
        'description' => bakersAdvert('Shop Manager', ''),
    ], $fields)));
}

it('files an escaped name under the company it means and stores it as text', function () {
    fromBoard(['title' => 'Debtors Clerk', 'company' => "Baker's Inn", 'location' => 'Harare'], 'VacancyMail');
    $shop = fromBoard(['company' => 'Baker&#039;s Inn']);
    fromBoard(['title' => 'Business Manager', 'company' => 'Baker’s Inn']);
    fromBoard(['title' => 'Driver', 'company' => 'BAKERS INN (PVT) LTD']);

    expect(Company::count())->toBe(1)
        ->and(Company::first()->name)->toBe("Baker's Inn")
        ->and(Job::count())->toBe(4)
        ->and(Job::whereNull('company_id')->count())->toBe(0)
        ->and($shop['job']->slug)->toStartWith('shop-manager-bakers-inn-agg-');
});

it('makes a new company under the name as text, not as the feed escaped it', function () {
    $made = fromBoard(['title' => 'Fitter &amp; Turner', 'company' => 'Irvine&#039;s']);

    expect(Company::first()->name)->toBe("Irvine's")
        ->and(Company::first()->slug)->toBe('irvines')
        ->and($made['job']->title)->toBe('Fitter & Turner')
        ->and($made['job']->slug)->toStartWith('fitter-turner-irvines-agg-');
});

it('keeps a listing that came in under its escaped name, at the same address', function () {
    // As it was stored before names were tidied.
    $listing = ['title' => 'Fitter &amp; Turner', 'company' => 'Irvine&#039;s', 'url' => 'https://vacancybox.test/job/fitter'];
    $old = fromBoard($listing);
    $old['job']->forceFill(['slug' => 'fitter-amp-turner-irvine039s-agg-'.substr((new NormalizedListing(...$listing, location: 'Bulawayo'))->fingerprint(), 0, 10), 'title' => 'Fitter &amp; Turner'])->save();

    $again = fromBoard($listing);

    expect(Job::count())->toBe(1)
        ->and($again['created'])->toBeFalse()
        ->and($again['job']->slug)->toStartWith('fitter-amp-turner-irvine039s-agg-')
        ->and($again['job']->title)->toBe('Fitter & Turner');
});

it('files a nameless advert under the listed company whose name heads it', function () {
    fromBoard(['company' => "Baker's Inn"]);
    // The feed names the job board as the employer, which is nobody.
    $dispatch = fromBoard(['title' => 'Dispatch Supervisor', 'company' => 'VacancyBox', 'location' => 'ZW', 'description' => bakersAdvert('Dispatch Supervisor')]);

    expect(Company::count())->toBe(1)
        ->and($dispatch['job']->company?->name)->toBe("Baker's Inn");
});

it('does not take a company named in a sentence for the employer', function () {
    Company::factory()->create(['name' => 'Econet Wireless', 'slug' => 'econet-wireless']);

    $job = fromBoard([
        'title' => 'Systems Analyst',
        'company' => null,
        'description' => '<p>Our client in the telecoms sector needs an analyst. Experience with Econet Wireless billing systems is an advantage.</p><p>Econet Wireless and NetOne integrations are part of the daily work of this team.</p>',
    ]);

    expect($job['job']->company_id)->toBeNull();
});

it('does not read a town or a category heading as a company of that name', function () {
    Company::factory()->create(['name' => 'Bulawayo', 'slug' => 'bulawayo']);
    Company::factory()->create(['name' => 'Requirements', 'slug' => 'requirements']);

    $job = fromBoard(['title' => 'Clerk', 'company' => null, 'description' => '<p>Bulawayo</p><p>Requirements</p><p>Five O levels including English and Mathematics, and a clean class four licence.</p>']);

    expect($job['job']->company_id)->toBeNull();
});

it('joins the companies already listed twice and forwards the old page', function () {
    $hub = Hub::firstOrCreate(['slug' => 'zimbabwe'], ['name' => 'Zimbabwe']);
    $real = Company::factory()->create(['name' => "Baker's Inn", 'slug' => 'bakers-inn', 'logo_url' => 'https://cdn.test/bakers.png']);
    $escaped = Company::factory()->create(['name' => 'Baker&#039;s Inn', 'slug' => 'baker039s-inn', 'logo_url' => null]);
    $other = Company::factory()->create(['name' => 'Bakers Pride', 'slug' => 'bakers-pride']);
    $jobs = Job::factory()->count(2)->create(['hub_id' => $hub->id, 'company_id' => $escaped->id]);

    $listed = app(DuplicateCompanies::class)->sweep(dryRun: true);

    expect($listed)->toHaveCount(1)->and(Company::count())->toBe(3);

    $this->artisan('companies:merge-duplicates')->assertSuccessful();

    expect(Company::pluck('name')->sort()->values()->all())->toBe(["Baker's Inn", 'Bakers Pride'])
        ->and($jobs->every(fn (Job $job) => $job->refresh()->company_id === $real->id))->toBeTrue()
        ->and(CompanyAlias::where('slug', 'baker039s-inn')->value('company_id'))->toBe($real->id)
        ->and($other->refresh()->jobs()->count())->toBe(0);

    $this->get('/companies/baker039s-inn')->assertRedirect('/companies/bakers-inn');
});

it('tidies an escaped name that has no twin', function () {
    $company = Company::factory()->create(['name' => 'Irvine&#039;s', 'slug' => 'irvine039s']);

    $this->artisan('companies:merge-duplicates')->assertSuccessful();

    expect($company->refresh()->name)->toBe("Irvine's")
        ->and($company->slug)->toBe('irvine039s');
});

it('never merges a company an employer runs on the strength of its name', function () {
    $listed = Company::factory()->create(['name' => "Baker's Inn", 'slug' => 'bakers-inn']);
    $theirs = Company::factory()->create(['name' => 'Bakers Inn', 'slug' => 'bakers-inn-2']);
    EmployerProfile::factory()->create(['company_id' => $theirs->id]);

    $this->artisan('companies:merge-duplicates')->assertSuccessful();

    expect(Company::count())->toBe(2)
        ->and($listed->refresh()->exists)->toBeTrue()
        ->and($theirs->refresh()->exists)->toBeTrue();
});

it('names the listings that came in before their employer was listed', function () {
    $dispatch = fromBoard(['title' => 'Dispatch Supervisor', 'company' => 'VacancyBox', 'location' => 'ZW', 'description' => bakersAdvert('Dispatch Supervisor')]);

    expect($dispatch['job']->company_id)->toBeNull();

    fromBoard(['company' => 'Baker&#039;s Inn']);
    $this->artisan('aggregation:extract-companies')->assertSuccessful();

    expect($dispatch['job']->refresh()->company?->name)->toBe("Baker's Inn")
        ->and(Company::count())->toBe(1);
});
