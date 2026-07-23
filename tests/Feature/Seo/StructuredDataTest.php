<?php

use App\Domains\Seo\Contracts\JobDataSource;
use App\Domains\Seo\Services\ArrayJobDataSource;

/**
 * Stream E DoD: valid JobPosting JSON-LD for a live job, plus Organization and
 * BreadcrumbList. Jobs come from an in-memory JobDataSource so the SEO surface
 * is testable before Stream A's tables land.
 */
function bindJobs(array $jobs): void
{
    app()->instance(JobDataSource::class, new ArrayJobDataSource($jobs));
}

function sampleJob(array $overrides = []): array
{
    return array_merge([
        'slug' => 'senior-php-developer-harare',
        'title' => 'Senior PHP Developer',
        'description' => 'Build and maintain Laravel applications for a growing fintech.',
        'company_name' => 'PayNow',
        'company_slug' => 'paynow',
        'company_logo' => 'https://cdn.example.com/paynow.png',
        'company_url' => 'https://paynow.co.zw',
        'hub' => 'zimbabwe',
        'date_posted' => '2026-07-10T09:00:00Z',
        'valid_through' => '2026-08-30T00:00:00Z',
        'employment_type' => 'Full-time',
        'location' => 'Harare',
        'location_region' => 'Harare Province',
        'location_country' => 'ZW',
        'eligibility' => ['Zimbabwe'],
        'category' => 'Engineering',
        'salary_currency' => 'USD',
        'salary_min' => 1500,
        'salary_max' => 2500,
        'salary_unit' => 'MONTH',
    ], $overrides);
}

it('emits valid JobPosting JSON-LD for a live job', function () {
    bindJobs([sampleJob()]);

    $response = $this->getJson('/api/seo/jobs/senior-php-developer-harare/json-ld')
        ->assertOk()
        ->assertJsonPath('success', true);

    $jobPosting = $response->json('data.json_ld.0');

    expect($jobPosting['@context'])->toBe('https://schema.org')
        ->and($jobPosting['@type'])->toBe('JobPosting')
        ->and($jobPosting['title'])->toBe('Senior PHP Developer')
        ->and($jobPosting['employmentType'])->toBe('FULL_TIME')
        ->and($jobPosting['datePosted'])->toStartWith('2026-07-10')
        ->and($jobPosting['validThrough'])->toStartWith('2026-08-30')
        ->and($jobPosting['hiringOrganization']['name'])->toBe('PayNow')
        ->and($jobPosting['hiringOrganization']['sameAs'])->toBe('https://paynow.co.zw')
        ->and($jobPosting['jobLocation']['address']['addressLocality'])->toBe('Harare')
        ->and($jobPosting['jobLocation']['address']['addressCountry'])->toBe('ZW')
        ->and($jobPosting['applicantLocationRequirements'])->toBe(['@type' => 'Country', 'name' => 'Zimbabwe'])
        ->and($jobPosting['baseSalary']['currency'])->toBe('USD')
        ->and($jobPosting['baseSalary']['value']['minValue'])->toBe(1500);
});

it('includes a BreadcrumbList alongside the JobPosting', function () {
    bindJobs([sampleJob()]);

    $breadcrumb = $this->getJson('/api/seo/jobs/senior-php-developer-harare/json-ld')
        ->assertOk()
        ->json('data.json_ld.1');

    expect($breadcrumb['@type'])->toBe('BreadcrumbList')
        ->and($breadcrumb['itemListElement'])->toHaveCount(3)
        ->and($breadcrumb['itemListElement'][0]['position'])->toBe(1)
        ->and($breadcrumb['itemListElement'][2]['name'])->toBe('Senior PHP Developer');
});

it('marks remote jobs as TELECOMMUTE with applicant location requirements', function () {
    bindJobs([sampleJob([
        'slug' => 'remote-support-engineer',
        'hub' => 'remote',
        'is_remote' => true,
        'eligibility' => ['Open to Zimbabweans'],
    ])]);

    $jobPosting = $this->getJson('/api/seo/jobs/remote-support-engineer/json-ld')
        ->assertOk()
        ->json('data.json_ld.0');

    expect($jobPosting['jobLocationType'])->toBe('TELECOMMUTE')
        ->and($jobPosting)->not->toHaveKey('jobLocation')
        ->and($jobPosting['applicantLocationRequirements']['name'])->toBe('Zimbabwe');
});

it('returns 404 for an unknown job slug', function () {
    bindJobs([]);

    $this->getJson('/api/seo/jobs/does-not-exist/json-ld')
        ->assertStatus(404)
        ->assertJsonPath('error.code', 'NOT_FOUND');
});

it('exposes an Organization graph', function () {
    $org = $this->getJson('/api/seo/organization')
        ->assertOk()
        ->json('data.json_ld.0');

    expect($org['@type'])->toBe('Organization')
        ->and($org['name'])->not->toBeEmpty()
        ->and($org['url'])->toStartWith('http');
});
