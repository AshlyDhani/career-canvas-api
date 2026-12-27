<?php

use App\Domains\Admin\Services\SubscriberImport;
use App\Domains\Jobs\Models\Category;
use App\Domains\Jobs\Models\Job;
use App\Domains\Shared\Mail\JobAlertDigest;
use App\Domains\Shared\Models\Subscriber;
use App\Domains\Shared\Models\SubscriberDelivery;
use App\Domains\Shared\Services\AlertSettings;
use App\Domains\Shared\Services\JobAlertSender;
use App\Domains\Shared\Support\AlertOutcome;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

/*
| The newsletter around the matching (which JobAlertDigestTest covers): the
| send log, the settings an admin controls, the hourly schedule with its
| sending hours and cap, test copies, and importing a list.
*/

beforeEach(function () {
    config(['seo.frontend_url' => 'https://site.test', 'app.url' => 'https://site.test']);
});

function newsJob(array $attributes = []): Job
{
    return Job::factory()->create([
        'category_id' => Category::where('slug', 'technology')->value('id'),
        'published_at' => now()->subHours(3),
        ...$attributes,
    ]);
}

function newsSubscriber(array $attributes = []): Subscriber
{
    return Subscriber::create([
        'channel' => 'email',
        'contact' => fake()->unique()->safeEmail(),
        'topic' => 'jobs',
        'token' => fake()->unique()->lexify(str_repeat('?', 24)),
        ...$attributes,
    ]);
}

describe('the send log', function () {
    it('records a newsletter that went out, with its subject and job counts', function () {
        Mail::fake();
        foreach (range(1, 4) as $n) {
            newsJob(['title' => "Job {$n}", 'published_at' => now()->subMinutes($n)]);
        }
        $subscriber = newsSubscriber();

        $outcome = app(JobAlertSender::class)->send($subscriber, limit: 3);

        expect($outcome->status)->toBe(AlertOutcome::SENT)->and($outcome->total)->toBe(4);

        $row = SubscriberDelivery::sole();
        expect($row->subscriber_id)->toBe($subscriber->id)
            ->and($row->kind)->toBe('digest')
            ->and($row->status)->toBe('sent')
            ->and($row->channel)->toBe('email')
            ->and($row->jobs_count)->toBe(3)
            ->and($row->matched_count)->toBe(4)
            ->and($row->subject)->toBe('4 new jobs for you, including Job 1')
            ->and($subscriber->deliveries()->count())->toBe(1);
    });

    it('records a refused send with the reason, and leaves the subscriber due', function () {
        newsJob();
        $subscriber = newsSubscriber(['contact' => 'bad@example.test']);
        Mail::shouldReceive('to')->with('bad@example.test')->andThrow(new RuntimeException('550 mailbox unavailable'));

        $outcome = app(JobAlertSender::class)->send($subscriber);

        expect($outcome->status)->toBe(AlertOutcome::FAILED)
            ->and(SubscriberDelivery::sole()->status)->toBe('failed')
            ->and(SubscriberDelivery::sole()->error)->toContain('mailbox unavailable')
            ->and($subscriber->fresh()->last_sent_at)->toBeNull();
    });

    it('records nothing when no job matches', function () {
        Mail::fake();
        $outcome = app(JobAlertSender::class)->send(newsSubscriber(['categories' => ['mining']]));

        expect($outcome->status)->toBe(AlertOutcome::NO_MATCH)->and(SubscriberDelivery::count())->toBe(0);
        Mail::assertNothingSent();
    });

    it('records the confirmation sent after subscribing', function () {
        Mail::fake();

        $this->postJson('/api/subscribers', ['channel' => 'email', 'email' => 'new@example.test'])->assertCreated();

        $row = SubscriberDelivery::sole();
        expect($row->kind)->toBe('welcome')
            ->and($row->status)->toBe('sent')
            ->and(Subscriber::sole()->source)->toBe('site');
    });

    it('drops old lines', function () {
        $subscriber = newsSubscriber();
        $sender = app(JobAlertSender::class);
        $sender->record($subscriber, 'digest', 'sent');
        SubscriberDelivery::query()->update(['created_at' => now()->subDays(400)]);
        $sender->record($subscriber, 'digest', 'sent');

        expect($sender->pruneLog())->toBe(1)->and(SubscriberDelivery::count())->toBe(1);
    });

    it('goes with the subscriber when they are deleted', function () {
        $subscriber = newsSubscriber();
        app(JobAlertSender::class)->record($subscriber, 'digest', 'sent');

        $subscriber->delete();

        expect(SubscriberDelivery::count())->toBe(0);
    });
});

describe('the settings', function () {
    it('starts from the server defaults and keeps what an admin saves', function () {
        $settings = app(AlertSettings::class);

        expect($settings->enabled())->toBeTrue()
            ->and($settings->sendHour())->toBe(7)
            ->and($settings->maxJobs())->toBe(10)
            ->and($settings->intro())->toBeNull()
            ->and($settings->whatsappChannelUrl())->toBeNull();

        $settings->save(['enabled' => false, 'send_hour' => 9, 'max_jobs' => 5, 'max_per_run' => 40, 'intro' => ' Happy new year. ', 'promote_cv' => false, 'whatsapp_channel_url' => 'https://whatsapp.com/channel/0029VaAbCdEf']);

        expect($settings->enabled())->toBeFalse()
            ->and($settings->sendHour())->toBe(9)
            ->and($settings->maxJobs())->toBe(5)
            ->and($settings->maxPerRun())->toBe(40)
            ->and($settings->intro())->toBe('Happy new year.')
            ->and($settings->promoteCv())->toBeFalse()
            ->and($settings->whatsappChannelUrl())->toBe('https://whatsapp.com/channel/0029VaAbCdEf');

        // Clearing a field brings its default back; the switches stay as set.
        $settings->save(['enabled' => true, 'send_hour' => null, 'intro' => '', 'promote_cv' => false]);

        expect($settings->enabled())->toBeTrue()
            ->and($settings->sendHour())->toBe(7)
            ->and($settings->intro())->toBeNull()
            ->and($settings->promoteCv())->toBeFalse();
    });

    it('only accepts a WhatsApp Channel link as the channel link', function () {
        $settings = app(AlertSettings::class);
        $settings->save(['whatsapp_channel_url' => 'https://evil.example/channel/abc']);

        expect($settings->whatsappChannelUrl())->toBeNull();
    });

    it('knows the sending hours on the Harare clock', function () {
        $settings = app(AlertSettings::class);

        // 05:30 UTC is 07:30 in Harare; 03:00 UTC is 05:00; 19:30 UTC is 21:30.
        expect($settings->inSendingHours(Carbon::parse('2026-12-28 05:30', 'UTC')))->toBeTrue()
            ->and($settings->inSendingHours(Carbon::parse('2026-12-28 03:00', 'UTC')))->toBeFalse()
            ->and($settings->inSendingHours(Carbon::parse('2026-12-28 18:59', 'UTC')))->toBeTrue()
            ->and($settings->inSendingHours(Carbon::parse('2026-12-28 19:30', 'UTC')))->toBeFalse();
    });
});

describe('the hourly schedule', function () {
    beforeEach(function () {
        Mail::fake();
        newsJob();
    });

    it('sends inside the sending hours', function () {
        $this->travelTo(Carbon::parse('2026-12-28 06:00', 'UTC'));
        Job::query()->update(['published_at' => now()->subHours(3)]);
        newsSubscriber();

        $this->artisan('subscribers:send-digest --scheduled')->expectsOutputToContain('Alerts sent: 1')->assertSuccessful();

        Mail::assertSent(JobAlertDigest::class, 1);
    });

    it('waits outside the sending hours', function () {
        $this->travelTo(Carbon::parse('2026-12-28 01:00', 'UTC'));
        Job::query()->update(['published_at' => now()->subHours(3)]);
        $subscriber = newsSubscriber();

        $this->artisan('subscribers:send-digest --scheduled')->expectsOutputToContain('Outside the sending hours')->assertSuccessful();

        Mail::assertNothingSent();
        expect($subscriber->fresh()->last_sent_at)->toBeNull();

        // Run by hand, it sends whatever the hour.
        $this->artisan('subscribers:send-digest')->assertSuccessful();
        Mail::assertSent(JobAlertDigest::class, 1);
    });

    it('does nothing while the newsletter is paused', function () {
        $this->travelTo(Carbon::parse('2026-12-28 06:00', 'UTC'));
        app(AlertSettings::class)->save(['enabled' => false]);
        newsSubscriber();

        $this->artisan('subscribers:send-digest --scheduled')->expectsOutputToContain('paused')->assertSuccessful();

        Mail::assertNothingSent();
    });

    it('stops at the hourly cap and picks the rest up on the next run', function () {
        $this->travelTo(Carbon::parse('2026-12-28 06:00', 'UTC'));
        Job::query()->update(['published_at' => now()->subHours(3)]);
        app(AlertSettings::class)->save(['max_per_run' => 2]);
        foreach (range(1, 5) as $n) {
            newsSubscriber();
        }

        $this->artisan('subscribers:send-digest --scheduled')->expectsOutputToContain('Stopped at the cap of 2')->assertSuccessful();
        expect(Subscriber::whereNotNull('last_sent_at')->count())->toBe(2);

        $this->artisan('subscribers:send-digest --scheduled')->assertSuccessful();
        $this->artisan('subscribers:send-digest --scheduled')->assertSuccessful();
        expect(Subscriber::whereNotNull('last_sent_at')->count())->toBe(5);
        Mail::assertSent(JobAlertDigest::class, 5);
    });

    it('lists as many jobs as the setting says', function () {
        foreach (range(1, 6) as $n) {
            newsJob();
        }
        app(AlertSettings::class)->save(['max_jobs' => 4]);
        newsSubscriber();

        $this->artisan('subscribers:send-digest')->assertSuccessful();

        Mail::assertSent(JobAlertDigest::class, fn (JobAlertDigest $mail) => $mail->jobs->count() === 4 && $mail->total === 7);
    });

    it('waits six hours before trying a failed send again', function () {
        $subscriber = newsSubscriber();
        app(JobAlertSender::class)->record($subscriber, 'digest', 'failed', error: '550 mailbox unavailable');

        $this->artisan('subscribers:send-digest')->expectsOutputToContain('Alerts sent: 0')->assertSuccessful();
        Mail::assertNothingSent();

        $this->travel(7)->hours();
        Job::query()->update(['published_at' => now()->subHours(3)]);

        $this->artisan('subscribers:send-digest')->expectsOutputToContain('Alerts sent: 1')->assertSuccessful();
        Mail::assertSent(JobAlertDigest::class, 1);
    });

    it('is on the schedule every hour', function () {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($event) => str_contains((string) $event->command, 'subscribers:send-digest'));

        expect($events)->toHaveCount(1)
            ->and($events->first()->expression)->toBe('0 * * * *')
            ->and($events->first()->command)->toContain('--scheduled');
    });
});

describe('what the newsletter carries', function () {
    it('prints the team note, the CV boxes and the WhatsApp Channel when they are set', function () {
        $job = newsJob(['title' => 'Systems Analyst']);
        $subscriber = newsSubscriber();
        $sender = app(JobAlertSender::class);

        $plain = $sender->digest($subscriber, collect([$job]), 1);
        $plain->assertSeeInHtml('Build your CV in minutes');
        $plain->assertDontSeeInHtml('From the team');
        $plain->assertDontSeeInHtml('whatsapp.com/channel');

        app(AlertSettings::class)->save(['intro' => "Offices are closed on 1 January.\nAlerts carry on.", 'promote_cv' => false, 'whatsapp_channel_url' => 'https://whatsapp.com/channel/0029VaAbCdEf']);

        $mail = $sender->digest($subscriber, collect([$job]), 1);
        $mail->assertSeeInHtml('From the team');
        $mail->assertSeeInHtml('Offices are closed on 1 January.');
        $mail->assertSeeInHtml('https://whatsapp.com/channel/0029VaAbCdEf');
        $mail->assertSeeInHtml('Follow the channel');
        $mail->assertDontSeeInHtml('Build your CV in minutes');
        $mail->assertSeeInText('Offices are closed on 1 January.');
        $mail->assertSeeInText('https://whatsapp.com/channel/0029VaAbCdEf');
    });

    it('escapes whatever an admin types into the note', function () {
        app(AlertSettings::class)->save(['intro' => '<script>alert(1)</script> & more']);

        $html = app(JobAlertSender::class)->digest(newsSubscriber(), collect([newsJob()]), 1)->render();

        expect($html)->not->toContain('<script>alert(1)')->toContain('&lt;script&gt;');
    });

    it('sends a marked test copy without touching the list or the log', function () {
        Mail::fake();
        newsJob(['title' => 'Systems Analyst']);
        $real = newsSubscriber(['categories' => ['technology'], 'token' => 'real-secret-token']);

        app(JobAlertSender::class)->sendTest('boss@example.test', $real);

        Mail::assertSent(JobAlertDigest::class, function (JobAlertDigest $mail) {
            $html = $mail->render();

            return $mail->hasTo('boss@example.test')
                && str_starts_with($mail->envelope()->subject, '[Test] ')
                && str_contains($html, 'Test copy.')
                && ! str_contains($html, 'real-secret-token');
        });

        expect(Subscriber::count())->toBe(1)
            ->and(SubscriberDelivery::count())->toBe(0)
            ->and($real->fresh()->last_sent_at)->toBeNull();
    });

    it('always has something to show in a preview', function () {
        $sender = app(JobAlertSender::class);
        $old = newsJob(['title' => 'Old but open', 'published_at' => now()->subDays(40)]);

        $mail = $sender->preview($sender->sample());

        expect($mail->jobs->pluck('id')->all())->toBe([$old->id]);
    });
});

describe('importing a list', function () {
    it('cleans what was pasted', function () {
        $parsed = app(SubscriberImport::class)->parse("Email\nRudo@Example.test, \"tendai@example.test\"\nTendai Moyo <TENDAI@example.test>;not-an-email\n\n", 'email');

        expect($parsed['valid'])->toBe(['rudo@example.test', 'tendai@example.test'])
            ->and($parsed['invalid'])->toBe(['not-an-email']);
    });

    it('reads phone numbers the way people type them', function () {
        $parsed = app(SubscriberImport::class)->parse("0771 234 567\n+263 77 765 4321\n00447911123456\n12345", 'whatsapp');

        expect($parsed['valid'])->toBe(['+263771234567', '+263777654321', '+447911123456'])
            ->and($parsed['invalid'])->toBe(['12345']);
    });

    it('adds new contacts and leaves existing and unsubscribed ones alone', function () {
        $existing = newsSubscriber(['contact' => 'here@example.test', 'frequency' => 'daily', 'categories' => ['mining']]);
        $gone = newsSubscriber(['contact' => 'gone@example.test', 'is_active' => false, 'unsubscribed_at' => now()->subMonth()]);

        $result = app(SubscriberImport::class)->import("here@example.test\ngone@example.test\nnew@example.test\nbroken@", 'email', [
            'frequency' => 'daily',
            'categories' => ['technology'],
        ]);

        expect($result['added'])->toBe(1)
            ->and($result['existing'])->toBe(1)
            ->and($result['unsubscribed'])->toBe(1)
            ->and($result['invalid'])->toBe(['broken@']);

        $new = Subscriber::where('contact', 'new@example.test')->sole();
        expect($new->source)->toBe('import')
            ->and($new->frequency)->toBe('daily')
            ->and($new->categories)->toBe(['technology'])
            ->and($new->is_active)->toBeTrue()
            ->and(strlen($new->token))->toBe(40)
            // Untouched.
            ->and($existing->fresh()->categories)->toBe(['mining'])
            ->and($gone->fresh()->is_active)->toBeFalse();
    });
});
