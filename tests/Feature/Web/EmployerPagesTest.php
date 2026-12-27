<?php

use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Employer\Models\JobPost;
use App\Domains\Employer\Services\JobPostSyndicationService;
use App\Domains\Jobs\Models\Hub;
use App\Domains\Jobs\Support\CategoryTaxonomy;

/*
| The employer portal shells and the embed widget (loader script + iframe page).
*/

beforeEach(function () {
    $this->withoutVite();
    config(['site.page_cache_ttl' => 0]);
    Hub::factory()->create(['slug' => 'zimbabwe', 'name' => 'Zimbabwe']);
});

/** An employer with an embed token. */
function widgetEmployer(array $attributes = []): EmployerProfile
{
    return EmployerProfile::factory()->verified()->create($attributes + [
        'company_name' => 'Kariba Foods',
        'embed_token' => 'tok_'.str_repeat('b', 36),
    ]);
}

it('renders the employer landing page as an indexable page', function () {
    $this->get('/employer')->assertOk()
        ->assertSee('x-data="employerLanding"', false)
        ->assertSee('Hire in Zimbabwe, on ships and remotely')
        ->assertSee('Create employer account')
        ->assertSee('href="/employer/embed"', false)
        ->assertSee('<meta name="robots" content="index, follow">', false);
});

it('renders the dashboard shell, kept out of the index, with the fixed category list', function () {
    $response = $this->get('/employer/dashboard')->assertOk();

    $response->assertSee('employerDashboard(', false)
        ->assertSee('Sign in to your employer account')
        ->assertSee('Save and submit for review')
        ->assertSee('Boost this job')
        ->assertSee('Screening questions')
        ->assertSee('<meta name="robots" content="noindex, nofollow">', false);

    // The post form offers the taxonomy's categories (JSON-encoded for Alpine).
    $first = CategoryTaxonomy::names()[0];
    expect($response->getContent())->toContain(trim(json_encode($first, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG), '"'));

    // The shell is the same for everyone: no session, no cookies.
    expect($response->headers->getCookies())->toBeEmpty();
});

it('renders the embed builder with snippets that point at this site', function () {
    $this->get('/employer/embed')->assertOk()
        ->assertSee('embedBuilder(', false)
        ->assertSee('Put your live jobs on your own website')
        ->assertSee('x-text="scriptSnippet"', false)
        ->assertSee('x-text="iframeSnippet"', false)
        ->assertSee('<meta name="robots" content="noindex, follow">', false);
});

it('renders an employer\'s live posts on the chrome-free embed page', function () {
    $employer = widgetEmployer();
    $live = JobPost::factory()->live()->create([
        'employer_profile_id' => $employer->id, 'title' => 'Production Supervisor', 'hub' => 'zimbabwe',
        'location' => 'Harare', 'employment_type' => 'full_time', 'apply_url' => null,
        'salary_min' => 800, 'salary_max' => 1200, 'salary_currency' => 'USD', 'salary_period' => 'month',
    ]);
    $external = JobPost::factory()->live()->create([
        'employer_profile_id' => $employer->id, 'title' => 'Fleet Mechanic', 'apply_url' => 'https://kariba.example/careers/mechanic',
    ]);
    JobPost::factory()->create(['employer_profile_id' => $employer->id, 'title' => 'Unpublished Draft']);
    JobPost::factory()->live()->create(['title' => 'Somebody Else Role']);
    $listing = app(JobPostSyndicationService::class)->publish($live);

    $response = $this->get("/embed/{$employer->embed_token}")->assertOk();

    $response->assertSee('Kariba Foods')
        ->assertSee('Verified')
        ->assertSee('Production Supervisor')
        ->assertSee('Fleet Mechanic')
        ->assertSee('USD 800 - 1,200 / month')
        ->assertSee('Full Time')
        ->assertSee('href="'.url('/jobs/'.$listing->slug).'"', false)
        ->assertSee('href="'.$external->apply_url.'"', false)
        ->assertDontSee('Unpublished Draft')
        ->assertDontSee('Somebody Else Role')
        ->assertSee('<meta name="robots" content="noindex, follow">', false)
        ->assertSee('data-theme="auto"', false)
        // No site chrome and no scripts: it lives inside someone else's page.
        ->assertDontSee('x-data="accountDialog"', false)
        ->assertDontSee('<script', false)
        ->assertDontSee('<header', false)
        ->assertDontSee('<footer', false);

    expect($response->headers->get('Cache-Control'))->toContain('public')
        ->and($response->headers->getCookies())->toBeEmpty()
        ->and($response->headers->has('X-Frame-Options'))->toBeFalse();
});

it('takes the embed page theme from the query string and ignores anything else', function () {
    $employer = widgetEmployer();

    $this->get("/embed/{$employer->embed_token}?theme=dark")->assertOk()
        ->assertSee('data-theme="dark"', false)
        ->assertSee('No open positions right now. Check back soon.');
    $this->get("/embed/{$employer->embed_token}?theme=light")->assertSee('data-theme="light"', false);
    $this->get("/embed/{$employer->embed_token}?theme=%22%3E%3Cscript%3E")->assertOk()
        ->assertSee('data-theme="auto"', false)
        ->assertDontSee('<script', false);
});

it('answers 404 with a bare page for an unknown or revoked embed token', function () {
    $this->get('/embed/does-not-exist')
        ->assertNotFound()
        ->assertSee('These job listings are not available.')
        ->assertDontSee('x-data="accountDialog"', false);
});

it('serves the embed loader as cacheable JavaScript that any site may load', function () {
    $response = $this->get('/embed.js')->assertOk();

    expect($response->headers->get('Content-Type'))->toStartWith('application/javascript')
        ->and($response->headers->get('Cache-Control'))->toContain('public')->toContain('max-age=600')
        ->and($response->headers->get('Access-Control-Allow-Origin'))->toBe('*')
        ->and($response->headers->getCookies())->toBeEmpty();

    $script = $response->getContent();
    expect($script)->toContain('document.currentScript')
        ->toContain('/api/embed/employers/')
        ->toContain('data-token')
        ->toContain(json_encode(url('/'), JSON_UNESCAPED_SLASHES))
        ->toContain('"use strict"');
});
