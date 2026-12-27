<?php

use App\Domains\Jobs\Models\Category;
use App\Domains\Jobs\Models\Company;
use App\Domains\Jobs\Models\Job;
use App\Domains\Jobs\Models\Location;
use App\Domains\Shared\Mail\JobAlertDigest;
use App\Domains\Shared\Mail\SubscriptionConfirmed;
use App\Domains\Shared\Models\Subscriber;
use App\Domains\Shared\Services\JobAlertMatcher;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    config(['seo.frontend_url' => 'https://site.test', 'app.url' => 'https://site.test']);

    $this->harare = Location::factory()->create(['slug' => 'harare', 'name' => 'Harare']);
    $this->bulawayo = Location::factory()->create(['slug' => 'bulawayo', 'name' => 'Bulawayo']);
});

/** An open job filed under one of the fixed categories, published a day ago. */
function alertJob(string $category, array $attributes = [], string $state = 'zimbabwe'): Job
{
    $factory = match ($state) {
        'remote' => Job::factory()->remote(),
        'cruise' => Job::factory()->cruise(),
        default => Job::factory(),
    };

    return $factory->create([
        'category_id' => Category::where('slug', $category)->value('id'),
        'published_at' => now()->subDay(),
        ...$attributes,
    ]);
}

function alertSubscriber(array $attributes = []): Subscriber
{
    return Subscriber::create([
        'channel' => 'email',
        'contact' => fake()->unique()->safeEmail(),
        'topic' => 'jobs',
        'token' => fake()->unique()->lexify(str_repeat('?', 24)),
        ...$attributes,
    ]);
}

/** Titles the matcher would send a subscriber, in order. */
function matched(Subscriber $subscriber): array
{
    return app(JobAlertMatcher::class)->query($subscriber)->pluck('title')->all();
}

describe('matching', function () {
    it('sends a Technology-in-Harare subscriber only Technology jobs in Harare', function () {
        alertJob('technology', ['title' => 'Harare Developer', 'location_id' => $this->harare->id]);
        alertJob('accounting-finance', ['title' => 'Bulawayo Accountant', 'location_id' => $this->bulawayo->id]);
        alertJob('technology', ['title' => 'Bulawayo Developer', 'location_id' => $this->bulawayo->id]);
        alertJob('accounting-finance', ['title' => 'Harare Accountant', 'location_id' => $this->harare->id]);

        $subscriber = alertSubscriber(['categories' => ['technology'], 'locations' => ['harare']]);

        expect(matched($subscriber))->toBe(['Harare Developer']);
    });

    it('sends everything open to a subscriber with no preferences', function () {
        alertJob('technology', ['title' => 'A']);
        alertJob('mining', ['title' => 'B'], 'remote');
        Job::factory()->expired()->create(['title' => 'Closed']);
        Job::factory()->draft()->create(['title' => 'Draft']);

        expect(matched(alertSubscriber()))->toEqualCanonicalizing(['A', 'B']);
    });

    it('keeps to the hubs that were chosen', function () {
        alertJob('technology', ['title' => 'Local']);
        alertJob('technology', ['title' => 'Remote'], 'remote');
        alertJob('hospitality-tourism', ['title' => 'At sea'], 'cruise');

        expect(matched(alertSubscriber(['hubs' => ['remote']])))->toBe(['Remote'])
            ->and(matched(alertSubscriber(['hubs' => ['remote', 'cruise-ship']])))->toEqualCanonicalizing(['Remote', 'At sea']);
    });

    it('lets a city narrow the local jobs without hiding a hub chosen by name', function () {
        alertJob('technology', ['title' => 'Harare job', 'location_id' => $this->harare->id]);
        alertJob('technology', ['title' => 'Bulawayo job', 'location_id' => $this->bulawayo->id]);
        alertJob('technology', ['title' => 'Remote job'], 'remote');
        alertJob('hospitality-tourism', ['title' => 'Cruise job'], 'cruise');

        // A city on its own means local jobs in that city, nothing else.
        expect(matched(alertSubscriber(['locations' => ['harare']])))->toBe(['Harare job'])
            // Remote was asked for by name, so it still comes alongside the city.
            ->and(matched(alertSubscriber(['locations' => ['harare'], 'hubs' => ['zimbabwe', 'remote']])))->toEqualCanonicalizing(['Harare job', 'Remote job']);
    });

    it('lists newest first and can be limited to what was published since a moment', function () {
        alertJob('technology', ['title' => 'Old', 'published_at' => now()->subDays(10)]);
        alertJob('technology', ['title' => 'Yesterday', 'published_at' => now()->subDay()]);
        alertJob('technology', ['title' => 'Today', 'published_at' => now()->subHour()]);

        $matcher = app(JobAlertMatcher::class);
        $subscriber = alertSubscriber();

        expect($matcher->query($subscriber)->pluck('title')->all())->toBe(['Today', 'Yesterday', 'Old'])
            ->and($matcher->query($subscriber, now()->subDays(3))->pluck('title')->all())->toBe(['Today', 'Yesterday']);
    });

    it('builds the "see all" link from the same preferences', function () {
        $matcher = app(JobAlertMatcher::class);

        expect($matcher->listingUrl(alertSubscriber()))->toBe('https://site.test/jobs?hub=all')
            ->and($matcher->listingUrl(alertSubscriber(['hubs' => ['zimbabwe']])))->toBe('https://site.test/jobs')
            ->and(urldecode($matcher->listingUrl(alertSubscriber(['hubs' => ['remote'], 'categories' => ['technology', 'mining']]))))
            ->toBe('https://site.test/jobs?hub=remote&category[0]=technology&category[1]=mining')
            ->and(urldecode($matcher->listingUrl(alertSubscriber(['locations' => ['harare']]))))
            ->toBe('https://site.test/jobs?location[0]=harare');
    });
});

describe('who is due', function () {
    it('is everyone never messaged, daily subscribers after a day and weekly ones after a week', function () {
        $new = alertSubscriber();
        $dailyDue = alertSubscriber(['frequency' => 'daily', 'last_sent_at' => now()->subDay()]);
        $dailyDone = alertSubscriber(['frequency' => 'daily', 'last_sent_at' => now()->subHours(3)]);
        $weeklyDue = alertSubscriber(['frequency' => 'weekly', 'last_sent_at' => now()->subDays(7)]);
        $weeklyDone = alertSubscriber(['frequency' => 'weekly', 'last_sent_at' => now()->subDays(3)]);
        $stopped = alertSubscriber(['is_active' => false]);
        $waitlist = alertSubscriber(['topic' => 'cv_builder']);

        expect(Subscriber::query()->jobAlerts()->due()->pluck('id')->all())
            ->toEqualCanonicalizing([$new->id, $dailyDue->id, $weeklyDue->id]);
    });
});

describe('the digest command', function () {
    beforeEach(fn () => Mail::fake());

    it('mails each subscriber their own matches and records the send', function () {
        alertJob('technology', ['title' => 'Harare Developer', 'location_id' => $this->harare->id]);
        alertJob('accounting-finance', ['title' => 'Bulawayo Accountant', 'location_id' => $this->bulawayo->id]);

        $tech = alertSubscriber(['contact' => 'tech@example.test', 'categories' => ['technology'], 'locations' => ['harare']]);
        $finance = alertSubscriber(['contact' => 'finance@example.test', 'categories' => ['accounting-finance']]);
        $miner = alertSubscriber(['contact' => 'miner@example.test', 'categories' => ['mining']]);

        $this->artisan('subscribers:send-digest')->assertSuccessful();

        Mail::assertSent(JobAlertDigest::class, fn (JobAlertDigest $mail) => $mail->hasTo('tech@example.test')
            && $mail->jobs->pluck('title')->all() === ['Harare Developer'] && $mail->total === 1);
        Mail::assertSent(JobAlertDigest::class, fn (JobAlertDigest $mail) => $mail->hasTo('finance@example.test')
            && $mail->jobs->pluck('title')->all() === ['Bulawayo Accountant']);
        Mail::assertNotSent(JobAlertDigest::class, fn (JobAlertDigest $mail) => $mail->hasTo('miner@example.test'));

        expect($tech->fresh()->last_sent_at)->not->toBeNull()
            ->and($finance->fresh()->last_sent_at)->not->toBeNull()
            // Nothing matched: not mailed, and still due for the next run.
            ->and($miner->fresh()->last_sent_at)->toBeNull();
    });

    it('only sends what was published since the last alert', function () {
        alertJob('technology', ['title' => 'Seen already', 'published_at' => now()->subDays(3)]);
        alertJob('technology', ['title' => 'Brand new', 'published_at' => now()->subHours(2)]);

        alertSubscriber(['contact' => 'daily@example.test', 'frequency' => 'daily', 'last_sent_at' => now()->subDay()]);

        $this->artisan('subscribers:send-digest')->assertSuccessful();

        Mail::assertSent(JobAlertDigest::class, fn (JobAlertDigest $mail) => $mail->jobs->pluck('title')->all() === ['Brand new']);
    });

    it('skips subscribers who are not due yet', function () {
        alertJob('technology', ['title' => 'Fresh', 'published_at' => now()->subHour()]);
        alertSubscriber(['frequency' => 'weekly', 'last_sent_at' => now()->subDays(2)]);

        $this->artisan('subscribers:send-digest')->assertSuccessful();

        Mail::assertNothingSent();
    });

    it('caps the jobs shown but reports how many match', function () {
        foreach (range(1, 5) as $n) {
            alertJob('technology', ['title' => "Job {$n}", 'published_at' => now()->subMinutes($n)]);
        }
        alertSubscriber();

        $this->artisan('subscribers:send-digest --limit=3')->assertSuccessful();

        Mail::assertSent(JobAlertDigest::class, fn (JobAlertDigest $mail) => $mail->jobs->pluck('title')->all() === ['Job 1', 'Job 2', 'Job 3'] && $mail->total === 5);
    });

    it('sends and records nothing on a dry run', function () {
        alertJob('technology', ['title' => 'Harare Developer']);
        $subscriber = alertSubscriber(['contact' => 'someone@example.test']);

        $this->artisan('subscribers:send-digest --dry-run')
            ->expectsOutputToContain('Harare Developer')
            ->expectsOutputToContain('Would send: 1')
            ->assertSuccessful();

        Mail::assertNothingSent();
        expect($subscriber->fresh()->last_sent_at)->toBeNull();
    });

    it('carries on when one mail fails', function () {
        alertJob('technology', ['title' => 'A job']);
        $bad = alertSubscriber(['contact' => 'bad@example.test']);
        $good = alertSubscriber(['contact' => 'good@example.test']);

        Mail::shouldReceive('to')->with('bad@example.test')->andThrow(new RuntimeException('mailbox full'));
        Mail::shouldReceive('to')->with('good@example.test')->andReturn(Mockery::mock(['send' => null]));

        $this->artisan('subscribers:send-digest')->expectsOutputToContain('Failed: 1')->assertSuccessful();

        expect($bad->fresh()->last_sent_at)->toBeNull()
            ->and($good->fresh()->last_sent_at)->not->toBeNull();
    });
});

describe('WhatsApp', function () {
    beforeEach(fn () => Mail::fake());

    it('keeps WhatsApp subscribers waiting while the API is not configured', function () {
        Http::fake();
        alertJob('technology');
        $subscriber = alertSubscriber(['channel' => 'whatsapp', 'contact' => '+263771234567']);

        $this->artisan('subscribers:send-digest')
            ->expectsOutputToContain('1 WhatsApp subscriber(s) are waiting')
            ->assertSuccessful();

        Http::assertNothingSent();
        expect($subscriber->fresh()->last_sent_at)->toBeNull();
    });

    it('sends the alert as a template message with single-line variables', function () {
        config(['services.whatsapp' => ['token' => 'secret-token', 'phone_number_id' => '10203040', 'template' => 'job_alert', 'language' => 'en', 'version' => 'v23.0']]);
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.1']]])]);

        $acme = Company::factory()->create(['name' => 'Acme']);
        alertJob('technology', ['title' => "Senior\nDeveloper", 'company_id' => $acme->id, 'published_at' => now()->subHour()]);
        alertJob('technology', ['title' => 'Data   Analyst', 'company_id' => $acme->id, 'published_at' => now()->subHours(2)]);
        alertJob('mining', ['title' => 'Geologist']);

        $subscriber = $this->whatsappSubscriber = alertSubscriber(['channel' => 'whatsapp', 'contact' => '+263771234567', 'categories' => ['technology']]);

        $this->artisan('subscribers:send-digest')->assertSuccessful();

        Http::assertSentCount(1);
        Http::assertSent(function ($request) {
            $body = $request->data();
            $parameters = $body['template']['components'][0]['parameters'];

            return $request->url() === 'https://graph.facebook.com/v23.0/10203040/messages'
                && $request->hasHeader('Authorization', 'Bearer secret-token')
                && $body['messaging_product'] === 'whatsapp'
                && $body['to'] === '263771234567'
                && $body['type'] === 'template'
                && $body['template']['name'] === 'job_alert'
                && $body['template']['language'] === ['code' => 'en']
                && $body['template']['components'][0]['type'] === 'body'
                && $parameters[0] === ['type' => 'text', 'text' => '2']
                && $parameters[1] === ['type' => 'text', 'text' => 'Senior Developer at Acme | Data Analyst at Acme']
                && str_starts_with($parameters[2]['text'], 'https://site.test/jobs')
                // The way out travels with every message.
                && $parameters[3] === ['type' => 'text', 'text' => $this->whatsappSubscriber->manageUrl()];
        });

        Mail::assertNothingSent();
        expect($subscriber->fresh()->last_sent_at)->not->toBeNull();
    });

    it('does not record a send the API refused', function () {
        config(['services.whatsapp' => ['token' => 't', 'phone_number_id' => '1', 'template' => 'job_alert']]);
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Template name does not exist']], 404)]);

        alertJob('technology');
        $subscriber = alertSubscriber(['channel' => 'whatsapp', 'contact' => '+263771234567']);

        $this->artisan('subscribers:send-digest')->expectsOutputToContain('Failed: 1')->assertSuccessful();

        expect($subscriber->fresh()->last_sent_at)->toBeNull();
    });
});

describe('the emails', function () {
    it('renders the digest with the jobs, their deadline and the ways out', function () {
        $acme = Company::factory()->create(['name' => 'Acme & Sons']);
        $job = alertJob('technology', [
            'title' => 'Backend Developer', 'slug' => 'backend-developer-1', 'company_id' => $acme->id,
            'location_id' => $this->harare->id, 'location_label' => 'Harare', 'deadline_at' => now()->addDays(20),
        ]);
        $subscriber = alertSubscriber(['contact' => 'rudo@example.test', 'token' => 'tok-abc', 'categories' => ['technology']]);

        $mail = new JobAlertDigest($subscriber, collect([$job->load('company', 'category')]), 4, 'https://site.test/jobs?hub=all', 'Technology');

        $mail->assertHasSubject('4 new jobs for you, including Backend Developer');
        $mail->assertSeeInHtml('4 new jobs match your alert');
        $mail->assertSeeInHtml('Backend Developer');
        $mail->assertSeeInHtml('Acme &amp; Sons', false);
        $mail->assertSeeInHtml('https://site.test/jobs/backend-developer-1');
        $mail->assertSeeInHtml('Deadline:');
        $mail->assertSeeInHtml(now()->addDays(20)->format('j M Y'));
        $mail->assertSeeInHtml('https://site.test/alerts/tok-abc');
        $mail->assertSeeInHtml('https://site.test/alerts/tok-abc#unsubscribe');
        $mail->assertSeeInHtml('There are 3 more on the site');

        // The plain-text part is real text, not escaped HTML.
        $mail->assertSeeInText('Backend Developer at Acme & Sons');
        $mail->assertSeeInText('https://site.test/alerts/tok-abc');
        $mail->assertDontSeeInText('&amp;');

        $headers = $mail->headers()->text;
        expect($headers['List-Unsubscribe'])->toBe('<https://site.test/api/subscribers/tok-abc/unsubscribe>')
            ->and($headers['List-Unsubscribe-Post'])->toBe('List-Unsubscribe=One-Click');
    });

    it('flags a deadline that is close', function () {
        $job = alertJob('technology', ['deadline_at' => now()->addDays(2)]);

        $mail = new JobAlertDigest(alertSubscriber(), collect([$job]), 1, 'https://site.test/jobs', 'All categories');

        $mail->assertSeeInHtml('Closing soon:');
        $mail->assertHasSubject('New job for you: '.$job->title);
    });

    it('renders the confirmation with the choices that were made', function () {
        $subscriber = alertSubscriber(['token' => 'tok-xyz', 'categories' => ['technology', 'mining'], 'locations' => ['harare'], 'frequency' => 'daily']);
        $matcher = app(JobAlertMatcher::class);

        $mail = new SubscriptionConfirmed($subscriber, $matcher->summary($subscriber), 7, $matcher->listingUrl($subscriber));

        $mail->assertSeeInHtml('You are on the list');
        $mail->assertSeeInHtml('Technology, Mining');
        $mail->assertSeeInHtml('Harare');
        $mail->assertSeeInHtml('Every day');
        $mail->assertSeeInHtml('7 open jobs match');
        $mail->assertSeeInHtml('https://site.test/alerts/tok-xyz');
        $mail->assertSeeInText('Categories: Technology, Mining');
    });

    it('uses no em dash and no image but our own logo', function () {
        $job = alertJob('technology');
        $subscriber = alertSubscriber();
        $matcher = app(JobAlertMatcher::class);

        $html = (new JobAlertDigest($subscriber, collect([$job]), 1, 'https://site.test/jobs', 'All categories'))->render()
            .(new SubscriptionConfirmed($subscriber, $matcher->summary($subscriber), 0, 'https://site.test/jobs'))->render();

        preg_match_all('/<img[^>]+src="([^"]+)"/', $html, $images);

        // Company logos sit on other people's servers: a mail never depends on them.
        expect($html)->not->toContain("\u{2014}")
            ->and(array_unique($images[1]))->toBe(['https://site.test/images/email/logo.png']);
    });
});
