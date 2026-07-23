<?php

use App\Domains\Jobs\Enums\HubSlug;
use App\Domains\Jobs\Models\Category;
use App\Domains\Jobs\Models\Company;
use App\Domains\Jobs\Models\Job;
use App\Domains\Jobs\Models\Location;

it('lists the three hubs with published job counts', function () {
    Job::factory()->forHub(HubSlug::Zimbabwe)->count(2)->create();
    Job::factory()->forHub(HubSlug::CruiseShip)->create();
    Job::factory()->forHub(HubSlug::Remote)->create();

    $response = $this->getJson('/api/hubs')->assertOk();

    $hubs = collect($response->json('data'))->keyBy('slug');
    expect($hubs)->toHaveKeys(['zimbabwe', 'cruise-ship', 'remote'])
        ->and($hubs['zimbabwe']['jobs_count'])->toBe(2);
});

it('shows a single hub', function () {
    Job::factory()->forHub(HubSlug::Zimbabwe)->create();

    $this->getJson('/api/hubs/zimbabwe')
        ->assertOk()
        ->assertJsonPath('data.slug', 'zimbabwe')
        ->assertJsonPath('data.jobs_count', 1);
});

it('lists categories with counts of published jobs only', function () {
    $tech = Category::factory()->create(['name' => 'Technology']);
    Job::factory()->for($tech)->count(2)->create();
    Job::factory()->for($tech)->draft()->create(); // excluded from the count

    $response = $this->getJson('/api/categories')->assertOk();

    $tech = collect($response->json('data'))->firstWhere('slug', $tech->slug);
    expect($tech['jobs_count'])->toBe(2);
});

it('lists only locations and companies that have live listings', function () {
    $harare = Location::factory()->create(['name' => 'Harare']);
    Location::factory()->create(['name' => 'Empty Town']); // no jobs → hidden

    $acme = Company::factory()->create(['name' => 'Acme']);
    Company::factory()->create(['name' => 'Ghost Co']); // no jobs → hidden

    Job::factory()->for($harare)->for($acme)->create();

    $locations = collect($this->getJson('/api/locations')->assertOk()->json('data'))->pluck('name');
    expect($locations)->toContain('Harare')->not->toContain('Empty Town');

    $companies = collect($this->getJson('/api/companies')->assertOk()->json('data'))->pluck('name');
    expect($companies)->toContain('Acme')->not->toContain('Ghost Co');
});

it('shows a company with its live listings', function () {
    $acme = Company::factory()->create(['slug' => 'acme', 'name' => 'Acme']);
    Job::factory()->for($acme)->count(2)->create();

    $this->getJson('/api/companies/acme')
        ->assertOk()
        ->assertJsonPath('data.company.slug', 'acme')
        ->assertJsonPath('data.company.jobs_count', 2)
        ->assertJsonCount(2, 'data.jobs')
        ->assertJsonStructure(['meta' => ['pagination']]);
});
