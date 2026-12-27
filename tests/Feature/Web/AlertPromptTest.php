<?php

use App\Domains\Jobs\Enums\JobStatus;
use App\Domains\Jobs\Models\Category;
use App\Domains\Jobs\Models\Company;
use App\Domains\Jobs\Models\Hub;
use App\Domains\Jobs\Models\Job;
use App\Domains\Shared\Services\AlertSettings;

/*
| The job alerts popup: printed on the pages people read, switched off from the
| admin, and remembered by a cookie the browser sets (never the server).
*/

beforeEach(function () {
    $this->withoutVite();
    config(['site.page_cache_ttl' => 0]);

    $this->hub = Hub::factory()->create(['slug' => 'zimbabwe', 'name' => 'Zimbabwe']);
});

it('prints the popup on the pages people read, with the days the cookie lasts', function () {
    $home = $this->get('/')->assertOk();

    $home->assertSee('data-test="alert-prompt"', false)
        ->assertSee('alertPrompt(', false)
        ->assertSee(', 30)"', false)
        ->assertSee('No thanks')
        ->assertSee('aria-label="Close"', false);

    // The cookie is the browser's: the server still sets none.
    expect($home->headers->getCookies())->toBe([]);

    $this->get('/jobs')->assertOk()->assertSee('data-test="alert-prompt"', false);
    $this->get('/faq')->assertOk()->assertSee('data-test="alert-prompt"', false);
});

it('offers alerts for the category of the job being read', function () {
    $category = Category::factory()->create(['slug' => 'prompt-test-field', 'name' => 'Prompt Test Field']);
    $job = Job::factory()->create([
        'hub_id' => $this->hub->id,
        'category_id' => $category->id,
        'company_id' => Company::factory()->create()->id,
        'status' => JobStatus::Published->value,
        'published_at' => now()->subDay(),
        'deadline_at' => now()->addWeeks(2),
    ]);

    $this->get('/jobs/'.$job->slug)->assertOk()
        ->assertSee('New Prompt Test Field jobs, sent to you')
        ->assertSee('\u0022categories\u0022:[\u0022prompt-test-field\u0022]', false)
        ->assertSee('\u0022hubs\u0022:[\u0022zimbabwe\u0022]', false);
});

it('keeps the popup off pages where the visitor is busy with something else', function (string $path) {
    $this->get($path)->assertOk()->assertDontSee('data-test="alert-prompt"', false);
})->with(['/cookies', '/privacy', '/contact', '/employer', '/cv/builder', '/talent/register', '/advertise']);

it('removes the popup everywhere when an admin switches it off', function () {
    app(AlertSettings::class)->save(['popup' => false]);

    $this->get('/')->assertOk()
        ->assertDontSee('data-test="alert-prompt"', false)
        // The footer box stays.
        ->assertSee('footer-alerts-title', false);
});

it('reads the popup settings, with their defaults and limits', function () {
    $settings = app(AlertSettings::class);

    expect($settings->popup())->toBeTrue()->and($settings->popupDays())->toBe(30);

    $settings->save(['popup' => true, 'popup_days' => 7]);
    expect($settings->popupDays())->toBe(7);
    $this->get('/')->assertSee(', 7)"', false);

    $settings->save(['popup_days' => 5000]);
    expect($settings->popupDays())->toBe(365);
});

it('names the popup cookie in the cookie policy', function () {
    $this->get('/cookies')->assertOk()->assertSee('jz_alert_prompt');

    expect(file_get_contents(resource_path('js/app.js')))->toContain("const PROMPT_COOKIE = 'jz_alert_prompt';");
});
