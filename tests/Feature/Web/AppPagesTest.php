<?php

use App\Domains\Employer\Models\JobPost;
use App\Domains\Employer\Services\JobPostSyndicationService;
use App\Domains\Jobs\Models\Hub;
use App\Domains\Web\Support\AppPages;

/*
| Application page shells (AppPages) and the account pieces every page carries.
*/

beforeEach(function () {
    $this->withoutVite();
    config(['site.page_cache_ttl' => 0]);
    Hub::factory()->create(['slug' => 'zimbabwe', 'name' => 'Zimbabwe']);
});

it('carries the sign-in dialog and the account controls on every page', function () {
    $this->get('/')->assertOk()
        ->assertSee('x-data="accountDialog"', false)
        ->assertSee('$store.account.user', false)
        ->assertSee('href="/employer"', false);
});

it('registers every application page as a route', function () {
    $routes = collect(app('router')->getRoutes()->getRoutes())->map->uri();

    foreach (AppPages::uris() as $uri) {
        expect($routes)->toContain($uri);
        expect(AppPages::find($uri)['title'])->not->toBeEmpty();
    }
    expect(AppPages::find('nope'))->toBeNull();
});

it('offers the in-site application form, with its screening questions, on an employer post', function () {
    $post = JobPost::factory()->live()->create(['title' => 'Site Accountant', 'hub' => 'zimbabwe']);
    $question = $post->screeningQuestions()->create([
        'question' => 'Are you a registered accountant?', 'type' => 'boolean', 'is_required' => true, 'position' => 1,
    ]);
    $job = app(JobPostSyndicationService::class)->publish($post);

    $this->get('/jobs/'.$job->slug)->assertOk()
        ->assertSee("applyForm({$post->id},", false)
        ->assertSee('Are you a registered accountant?', false)
        ->assertSee('Apply Now');

    expect($question->exists)->toBeTrue();
});
