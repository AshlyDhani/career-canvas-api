<?php

use App\Domains\Jobs\Models\Category;
use App\Domains\Jobs\Models\Job;
use App\Domains\Jobs\Services\CategoryAssigner;
use App\Domains\Jobs\Support\CategoryTaxonomy;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

/** A listing filed under one of the fixed categories. */
function jobIn(string $categorySlug, array $attributes = []): Job
{
    return Job::factory()->create([
        'category_id' => Category::where('slug', $categorySlug)->value('id'),
        ...$attributes,
    ]);
}

it('takes the alert inboxes from the environment and keeps none in the code', function () {
    $read = function (string $value): array {
        putenv('IT_ALERT_RECIPIENTS='.$value);
        $_ENV['IT_ALERT_RECIPIENTS'] = $_SERVER['IT_ALERT_RECIPIENTS'] = $value;

        return (require config_path('alerts.php'))['it_recipients'];
    };

    try {
        expect($read(''))->toBe([])
            ->and($read(' First@Example.com, second@example.com ,first@example.com'))
            ->toBe(['first@example.com', 'second@example.com']);
    } finally {
        putenv('IT_ALERT_RECIPIENTS');
        unset($_ENV['IT_ALERT_RECIPIENTS'], $_SERVER['IT_ALERT_RECIPIENTS']);
    }
});

it('forwards each new Technology job once, with deadline and how to apply', function () {
    Mail::fake();
    config(['alerts.it_recipients' => ['one@example.com', 'two@example.com']]);

    $tech = jobIn(CategoryTaxonomy::TECHNOLOGY, [
        'title' => 'Backend Developer',
        'deadline_at' => now()->addDays(5),
        'application_instructions' => 'Email your CV to jobs@acme.test',
    ]);
    jobIn('general-other', ['title' => 'Office Cleaner']);

    $this->artisan('jobs:send-it-alerts')->assertSuccessful();

    Mail::assertSentCount(1);
    expect(Job::whereNotNull('it_alert_sent_at')->pluck('id')->all())->toBe([$tech->id]);

    // Nothing new on the next run.
    $this->artisan('jobs:send-it-alerts')->assertSuccessful();
    Mail::assertSentCount(1);
});

it('goes by the category the job is filed under, not by its title', function () {
    Mail::fake();
    config(['alerts.it_recipients' => ['one@example.com']]);

    // A title with a tech word, filed (correctly) under Sales & Marketing.
    jobIn('sales-marketing', ['title' => 'Software Sales Executive']);
    // A plain title an employer filed under Technology.
    $filed = jobIn(CategoryTaxonomy::TECHNOLOGY, ['title' => 'Team Member']);

    $this->artisan('jobs:send-it-alerts')->assertSuccessful();

    expect(Job::whereNotNull('it_alert_sent_at')->pluck('id')->all())->toBe([$filed->id]);
});

it('does not forward closed Technology jobs', function () {
    Mail::fake();
    config(['alerts.it_recipients' => ['one@example.com']]);

    Job::factory()->expired()->create([
        'category_id' => Category::where('slug', CategoryTaxonomy::TECHNOLOGY)->value('id'),
    ]);

    $this->artisan('jobs:send-it-alerts')->assertSuccessful();

    Mail::assertNothingSent();
});

it('lists what it would send on a dry run without sending or marking anything', function () {
    Mail::fake();
    config(['alerts.it_recipients' => ['one@example.com']]);

    jobIn(CategoryTaxonomy::TECHNOLOGY, ['title' => 'Data Engineer']);

    $this->artisan('jobs:send-it-alerts --dry-run')
        ->expectsOutputToContain('Data Engineer')
        ->assertSuccessful();

    Mail::assertNothingSent();
    expect(Job::whereNotNull('it_alert_sent_at')->count())->toBe(0);
});

it('does not send a job again after categories are re-filed', function () {
    Mail::fake();
    config(['alerts.it_recipients' => ['one@example.com']]);

    $legacy = Category::factory()->create(['name' => 'Ict & Computer', 'slug' => 'ict-computer']);
    $sent = Job::factory()->create([
        'title' => 'Systems Administrator',
        'category_id' => $legacy->id,
        'it_alert_sent_at' => now()->subDay(),
    ]);
    $fresh = Job::factory()->create(['title' => 'Laravel Developer', 'category_id' => $legacy->id]);

    app(CategoryAssigner::class)->recategorize();

    expect($sent->fresh()->category->slug)->toBe(CategoryTaxonomy::TECHNOLOGY)
        ->and($fresh->fresh()->category->slug)->toBe(CategoryTaxonomy::TECHNOLOGY);

    $this->artisan('jobs:send-it-alerts')->assertSuccessful();

    // One digest, carrying only the job that had never been forwarded.
    Mail::assertSentCount(1);
    expect(Carbon::parse($sent->fresh()->it_alert_sent_at)->lessThan(now()->subHours(12)))->toBeTrue()
        ->and($fresh->fresh()->it_alert_sent_at)->not->toBeNull();
});

it('sends nothing when no recipients are configured', function () {
    Mail::fake();
    config(['alerts.it_recipients' => []]);
    jobIn(CategoryTaxonomy::TECHNOLOGY, ['title' => 'Software Engineer']);

    $this->artisan('jobs:send-it-alerts')->assertSuccessful();

    Mail::assertNothingSent();
});
