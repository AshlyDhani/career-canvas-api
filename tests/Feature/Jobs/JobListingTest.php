<?php

use App\Domains\Jobs\Enums\HubSlug;
use App\Domains\Jobs\Models\Category;
use App\Domains\Jobs\Models\Company;
use App\Domains\Jobs\Models\Job;
use App\Domains\Jobs\Models\Location;

it('lists only live listings and wraps them in the shared envelope', function () {
    Job::factory()->count(3)->create();
    Job::factory()->draft()->create();
    // Closed more than 90 days ago: no longer listed.
    Job::factory()->expired()->create(['deadline_at' => now()->subDays(120)]);

    $response = $this->getJson('/api/jobs');

    $response->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonCount(3, 'data')
        ->assertJsonStructure([
            'data' => [['slug', 'title', 'company', 'location', 'type', 'salary', 'tags', 'posted', 'category', 'featured', 'hub']],
            'meta' => ['pagination' => ['current_page', 'per_page', 'total', 'last_page', 'from', 'to']],
        ]);
});

it('paginates and caps per_page', function () {
    Job::factory()->count(20)->create();

    $this->getJson('/api/jobs?per_page=5')
        ->assertOk()
        ->assertJsonCount(5, 'data')
        ->assertJsonPath('meta.pagination.per_page', 5)
        ->assertJsonPath('meta.pagination.total', 20);

    // per_page above the cap (50) is a validation error, not silent clamping.
    $this->getJson('/api/jobs?per_page=500')
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'VALIDATION_ERROR');
});

it('filters by category slug and by name', function () {
    // The fixed categories are seeded by the taxonomy migration.
    $tech = Category::where('slug', 'technology')->firstOrFail();
    $finance = Category::where('slug', 'accounting-finance')->firstOrFail();

    Job::factory()->for($tech)->count(2)->create();
    Job::factory()->for($finance)->create();

    $this->getJson('/api/jobs?category=technology')->assertOk()->assertJsonCount(2, 'data');
    $this->getJson('/api/jobs?category[]=Accounting %26 Finance')->assertOk()->assertJsonCount(1, 'data');
});

it('still filters by a category label from before the list was fixed', function () {
    Job::factory()->for(Category::where('slug', 'technology')->firstOrFail())->count(2)->create();
    Job::factory()->for(Category::where('slug', 'accounting-finance')->firstOrFail())->create();

    // Old slugs and names resolve to the fixed category that absorbed them.
    $this->getJson('/api/jobs?category=ict-technology')->assertOk()->assertJsonCount(2, 'data');
    $this->getJson('/api/jobs?category[]=Finance')->assertOk()->assertJsonCount(1, 'data');
});

it('treats "Remote" as a cross-cutting category filter', function () {
    Job::factory()->remote()->create();
    Job::factory()->create(['is_remote' => false]);

    $this->getJson('/api/jobs?category=Remote')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.remote', true);
});

it('filters by location, company, type, level and remote flag', function () {
    $harare = Location::factory()->create(['slug' => 'harare', 'name' => 'Harare']);
    $acme = Company::factory()->create(['slug' => 'acme', 'name' => 'Acme']);

    Job::factory()->for($harare)->create(['employment_type' => 'Contract', 'experience_level' => 'Senior']);
    Job::factory()->for($acme)->create(['employment_type' => 'Full-time', 'experience_level' => 'Entry']);
    Job::factory()->create(['employment_type' => 'Full-time', 'experience_level' => 'Entry']);

    $this->getJson('/api/jobs?location=harare')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/jobs?company=Acme')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/jobs?type=Contract')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/jobs?level=Senior')->assertOk()->assertJsonCount(1, 'data');
});

it('finds listings by full-text search across title, company and tags', function () {
    $rust = Job::factory()->create(['title' => 'Rust Systems Engineer']);
    $rust->tags()->create(['label' => 'WebAssembly']);
    $rust->refreshSearchDocument();

    Job::factory()->create(['title' => 'Registered Nurse']);

    $this->getJson('/api/jobs?q=rust')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'Rust Systems Engineer');
    $this->getJson('/api/jobs?q=webassembly')->assertOk()->assertJsonCount(1, 'data');
});

it('returns suggestions when nothing matches', function () {
    $cat = Category::factory()->create(['name' => 'Technology']);
    Job::factory()->for($cat)->count(3)->create();

    $this->getJson('/api/jobs?q=nonexistentqueryxyz')
        ->assertOk()
        ->assertJsonCount(0, 'data')
        ->assertJsonPath('meta.pagination.total', 0)
        ->assertJsonStructure(['meta' => ['suggestions' => ['message', 'categories', 'locations']]]);
});

it('sorts by closing_soon and by salary', function () {
    Job::factory()->create(['title' => 'Later', 'deadline_at' => now()->addMonths(2), 'salary_max' => 100000]);
    Job::factory()->create(['title' => 'Sooner', 'deadline_at' => now()->addDays(2), 'salary_max' => 500000]);

    $this->getJson('/api/jobs?sort=closing_soon')
        ->assertOk()->assertJsonPath('data.0.title', 'Sooner');

    $this->getJson('/api/jobs?sort=salary')
        ->assertOk()->assertJsonPath('data.0.title', 'Sooner');
});

it('rejects an unknown sort value', function () {
    $this->getJson('/api/jobs?sort=bogus')
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'VALIDATION_ERROR');
});

it('scopes listings to a hub and echoes the hub in meta', function () {
    Job::factory()->forHub(HubSlug::Zimbabwe)->count(2)->create();
    Job::factory()->forHub(HubSlug::Remote)->create();

    $this->getJson('/api/hubs/zimbabwe/jobs')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.hub', 'zimbabwe');
});

it('shows a single published listing with full detail', function () {
    $job = Job::factory()->forHub(HubSlug::Remote)->remote()->create(['title' => 'Remote Engineer']);
    $job->eligibilityLabels()->create(['label' => 'Open worldwide', 'code' => 'open-worldwide']);

    $this->getJson("/api/jobs/{$job->slug}")
        ->assertOk()
        ->assertJsonPath('data.title', 'Remote Engineer')
        ->assertJsonPath('data.slug', $job->slug)
        ->assertJsonStructure(['data' => [
            'id', 'slug', 'title', 'description', 'hub', 'company', 'category', 'location',
            'salary' => ['display', 'min', 'max', 'currency', 'period', 'is_competitive'],
            'tags', 'eligibility_labels', 'source', 'status', 'published_at', 'remote' => ['eligibility_label', 'time_zone'],
        ]])
        ->assertJsonPath('data.eligibility_labels.0.code', 'open-worldwide');
});

it('returns 404 for an unknown or unpublished listing', function () {
    $draft = Job::factory()->draft()->create();

    $this->getJson('/api/jobs/does-not-exist')->assertStatus(404)->assertJsonPath('error.code', 'NOT_FOUND');
    $this->getJson("/api/jobs/{$draft->slug}")->assertStatus(404)->assertJsonPath('error.code', 'NOT_FOUND');
});

it('returns related listings in the same category, excluding itself', function () {
    $cat = Category::factory()->create();
    $job = Job::factory()->for($cat)->create();
    Job::factory()->for($cat)->count(3)->create();
    Job::factory()->create(); // different category

    $response = $this->getJson("/api/jobs/{$job->slug}/related")->assertOk();

    $slugs = collect($response->json('data'))->pluck('slug');
    expect($slugs)->not->toContain($job->slug)
        ->and($slugs->count())->toBeGreaterThanOrEqual(3);
});
