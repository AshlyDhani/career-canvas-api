<?php

use App\Domains\Social\Models\SocialPost;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;

require_once __DIR__.'/SocialHelpers.php';

beforeEach(function () {
    $this->flyers = socialSetUp();
    Http::preventStrayRequests();
});

it('shows the day\'s picks and why on a plan dry run, without queueing anything', function () {
    socialJobIn('Mining', ['title' => 'Mine Surveyor', 'is_featured' => true]);
    socialJobIn('Banking', ['title' => 'Bank Teller', 'flyer_url' => 'https://cdn.example.test/teller.jpg']);
    socialJob(['title' => 'Support Engineer'], 'remote');

    Artisan::call('social:plan', ['--dry-run' => true]);
    $output = Artisan::output();

    expect($output)
        ->toContain('Dry run for Monday 16 November 2026')
        ->toContain('Facebook')
        ->toContain('LinkedIn')
        ->toContain('not connected yet')
        ->toContain('Bank Teller')
        ->toContain('has its own flyer')
        ->toContain('own flyer')
        ->toContain('Mine Surveyor')
        ->toContain('best in Mining: score')
        ->toContain('Support Engineer')
        ->toContain('the day\'s remote job')
        ->and(SocialPost::count())->toBe(0)
        ->and($this->flyers->made)->toBe([]);
});

it('queues the day and says so, then adds nothing on a second run', function () {
    socialJobIn('Mining');
    socialJobIn('Banking');

    $this->artisan('social:plan')->expectsOutputToContain('2 posts queued')->assertSuccessful();
    expect(SocialPost::where('platform', SocialPost::FACEBOOK)->count())->toBe(2)
        ->and(SocialPost::where('platform', SocialPost::LINKEDIN)->count())->toBe(2);

    $this->artisan('social:plan')->expectsOutputToContain('Nothing to add')->assertSuccessful();
    expect(SocialPost::count())->toBe(4);
});

it('plans another day with --date and rejects a date it cannot read', function () {
    socialJobIn('Mining');

    $this->artisan('social:plan', ['--date' => '2026-11-18'])->assertSuccessful();
    expect(SocialPost::query()->first()->scheduled_for->copy()->timezone('Africa/Harare')->toDateString())->toBe('2026-11-18');

    $this->artisan('social:plan', ['--date' => 'next tuesday'])->expectsOutputToContain('--date must look like')->assertFailed();
});

it('plans and posts nothing while social posting is switched off', function () {
    config(['social.enabled' => false]);
    connectFacebook();
    socialJobIn('Mining');
    socialPost(socialJobIn('Banking'));
    Http::fake();
    $this->travel(5)->hours();

    $this->artisan('social:plan')->expectsOutputToContain('switched off')->assertSuccessful();
    $this->artisan('social:publish')->expectsOutputToContain('switched off')->assertSuccessful();

    expect(SocialPost::count())->toBe(1)
        ->and(SocialPost::first()->status)->toBe(SocialPost::QUEUED);
    Http::assertNothingSent();
});

it('lists what is due on a publish dry run without sending or changing anything', function () {
    connectFacebook();
    $this->travel(5)->hours();
    $post = socialPost(socialJobIn('Mining', ['title' => 'Mine Surveyor']));
    socialPost(socialJobIn('Banking'), SocialPost::LINKEDIN);
    Http::fake();

    Artisan::call('social:publish', ['--dry-run' => true]);
    $output = Artisan::output();

    expect($output)
        ->toContain("Facebook #{$post->id}: would post - Mine Surveyor")
        ->toContain('LinkedIn: not configured')
        ->and($post->fresh()->only(['status', 'attempts']))->toBe(['status' => SocialPost::QUEUED, 'attempts' => 0]);
    Http::assertNothingSent();
});

it('publishes what is due and honours --limit', function () {
    connectFacebook();
    connectLinkedIn();
    $this->travel(5)->hours();
    $facebook = socialPost(socialJobIn('Mining'));
    $linkedin = socialPost(socialJobIn('Banking'), SocialPost::LINKEDIN);
    Http::fake(['graph.facebook.com/*' => Http::response(['id' => '9001', 'post_id' => '1_2'])]);

    $this->artisan('social:publish', ['--limit' => 1])->expectsOutputToContain('posted')->assertSuccessful();

    expect($facebook->fresh()->status)->toBe(SocialPost::POSTED)
        ->and($linkedin->fresh()->status)->toBe(SocialPost::QUEUED);
    Http::assertSentCount(1);
});

it('says so when nothing is due', function () {
    $this->artisan('social:publish')->expectsOutputToContain('Nothing is due')->assertSuccessful();
});

it('is on the schedule: the plan every morning in Harare time, the publisher every ten minutes', function () {
    $events = collect(app(Schedule::class)->events())->keyBy(fn ($event) => str($event->command)->after('artisan" ')->after("artisan' ")->toString());

    $plan = $events->first(fn ($event, string $command) => str_contains($command, 'social:plan'));
    $publish = $events->first(fn ($event, string $command) => str_contains($command, 'social:publish'));

    expect($plan)->not->toBeNull()
        ->and($plan->expression)->toBe('30 6 * * *')
        ->and((string) $plan->timezone)->toBe('Africa/Harare')
        ->and($publish)->not->toBeNull()
        ->and($publish->expression)->toBe('*/10 * * * *');
});
