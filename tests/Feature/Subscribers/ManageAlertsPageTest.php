<?php

use App\Domains\Jobs\Models\Hub;
use App\Domains\Jobs\Models\Job;
use App\Domains\Jobs\Models\Location;
use App\Domains\Shared\Models\Subscriber;

it('serves the manage page as a private shell that holds nothing about the subscriber', function () {
    Hub::factory()->create(['slug' => 'zimbabwe', 'name' => 'Zimbabwe']);
    $harare = Location::factory()->create(['slug' => 'harare', 'name' => 'Harare']);
    Job::factory()->create(['location_id' => $harare->id]);

    Subscriber::create(['channel' => 'email', 'contact' => 'rudo@example.test', 'topic' => 'jobs', 'token' => 'tok-page-1']);

    $this->get('/alerts/tok-page-1')
        ->assertOk()
        ->assertSee('Manage your job alerts')
        ->assertSee('noindex, nofollow', false)
        ->assertSee('x-data="alertPreferences(', false)
        // The choices on offer: hubs, the fixed categories, cities with live jobs.
        ->assertSee('Zimbabwe')
        ->assertSee('Technology')
        ->assertSee('Harare')
        ->assertSee('Every day')
        ->assertSee('Unsubscribe')
        // The page is the same for every token: the alert is loaded by the browser.
        ->assertDontSee('rudo@example.test')
        ->assertDontSee('tok-page-1');
});

it('serves the same shell for a link that matches no alert', function () {
    $this->get('/alerts/nothing-here')->assertOk()->assertSee('This link is not valid any more');
});

it('does not expose the email previews outside local development', function () {
    $this->get('/_preview/email')->assertNotFound();
    $this->get('/_preview/email/job-digest')->assertNotFound();
});
