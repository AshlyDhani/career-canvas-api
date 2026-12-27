<?php

use App\Domains\Admin\Models\AdminAction;
use App\Domains\Jobs\Models\Category;
use App\Domains\Jobs\Models\Job;
use App\Domains\Shared\Mail\JobAlertDigest;
use App\Domains\Shared\Models\Subscriber;
use App\Domains\Shared\Models\SubscriberDelivery;
use App\Domains\Shared\Services\AlertSettings;
use App\Filament\Pages\ManageNewsletter;
use App\Filament\Resources\SubscriberResource\Pages\CreateSubscriber;
use App\Filament\Resources\SubscriberResource\Pages\EditSubscriber;
use App\Filament\Resources\SubscriberResource\Pages\ListSubscribers;
use App\Filament\Resources\SubscriberResource\RelationManagers\DeliveriesRelationManager;
use App\Filament\Resources\SubscriberResource\Widgets\SubscriberStats;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

require_once __DIR__.'/PanelHelpers.php';

/*
| The admin side of the job alerts: managing the email and WhatsApp lists
| (Subscribers), the Newsletter page and the Send log.
*/

function panelSubscriber(array $attributes = []): Subscriber
{
    return Subscriber::create([
        'channel' => 'email',
        'contact' => fake()->unique()->safeEmail(),
        'topic' => 'jobs',
        'token' => fake()->unique()->lexify(str_repeat('?', 30)),
        ...$attributes,
    ]);
}

function panelJob(array $attributes = []): Job
{
    return Job::factory()->create([
        'category_id' => Category::where('slug', 'technology')->value('id'),
        'published_at' => now()->subHours(2),
        ...$attributes,
    ]);
}

describe('the subscribers list', function () {
    it('opens with its figures, and splits the list by channel', function () {
        panelAdmin();
        $email = panelSubscriber(['contact' => 'reader@example.test']);
        $whatsapp = panelSubscriber(['channel' => 'whatsapp', 'contact' => '+263771234567']);
        $gone = panelSubscriber(['contact' => 'gone@example.test', 'is_active' => false, 'unsubscribed_at' => now()]);

        $this->get('/admin/subscribers')->assertOk()->assertSee('Import a list')->assertSee('Download CSV');

        Livewire::test(SubscriberStats::class)->assertOk()
            ->assertSee('Email subscribers')->assertSee('WhatsApp subscribers')->assertSee('Alerts sent in 7 days');

        Livewire::test(ListSubscribers::class)
            ->assertCanSeeTableRecords([$email, $whatsapp, $gone])
            ->set('activeTab', 'email')->assertCanSeeTableRecords([$email])->assertCanNotSeeTableRecords([$whatsapp, $gone])
            ->set('activeTab', 'whatsapp')->assertCanSeeTableRecords([$whatsapp])->assertCanNotSeeTableRecords([$email, $gone])
            ->set('activeTab', 'unsubscribed')->assertCanSeeTableRecords([$gone])->assertCanNotSeeTableRecords([$email, $whatsapp]);
    });

    it('filters by what subscribers asked for', function () {
        panelAdmin();
        $tech = panelSubscriber(['categories' => ['technology'], 'hubs' => ['remote']]);
        $mining = panelSubscriber(['categories' => ['mining']]);
        $all = panelSubscriber();

        Livewire::test(ListSubscribers::class)
            ->filterTable('category', 'technology')
            ->assertCanSeeTableRecords([$tech])->assertCanNotSeeTableRecords([$mining, $all])
            ->resetTableFilters()
            ->filterTable('hub', 'remote')
            ->assertCanSeeTableRecords([$tech])->assertCanNotSeeTableRecords([$mining, $all]);
    });

    it('imports a pasted list, only with the consent box ticked', function () {
        panelAdmin();
        panelSubscriber(['contact' => 'here@example.test']);

        Livewire::test(ListSubscribers::class)
            ->callAction('import', data: ['channel' => 'email', 'contacts' => "new@example.test\nhere@example.test", 'frequency' => 'weekly', 'consent' => false])
            ->assertHasActionErrors(['consent']);

        expect(Subscriber::count())->toBe(1);

        Livewire::test(ListSubscribers::class)
            ->callAction('import', data: [
                'channel' => 'whatsapp',
                'contacts' => "0771234567\n+263 77 765 4321\nnonsense",
                'frequency' => 'daily',
                'categories' => ['technology'],
                'consent' => true,
            ])
            ->assertHasNoActionErrors();

        $added = Subscriber::where('channel', 'whatsapp')->orderBy('contact')->get();
        expect($added->pluck('contact')->all())->toBe(['+263771234567', '+263777654321'])
            ->and($added->first()->frequency)->toBe('daily')
            ->and($added->first()->categories)->toBe(['technology'])
            ->and($added->first()->source)->toBe('import');

        $audit = AdminAction::where('action', 'import_subscribers')->sole();
        expect($audit->metadata['added'])->toBe(2)->and($audit->metadata['invalid'])->toBe(1);
    });

    it('saves a local number in international format when one is added by hand', function () {
        panelAdmin();

        Livewire::test(CreateSubscriber::class)
            ->fillForm(['channel' => 'whatsapp', 'contact' => '077 123 4567', 'topic' => 'jobs', 'frequency' => 'weekly', 'is_active' => true])
            ->call('create')
            ->assertHasNoFormErrors();

        $subscriber = Subscriber::sole();
        expect($subscriber->contact)->toBe('+263771234567')->and($subscriber->source)->toBe('admin')->and(strlen($subscriber->token))->toBe(40);
    });

    it('stops and restarts sending, one at a time or in bulk', function () {
        panelAdmin();
        $one = panelSubscriber();
        $two = panelSubscriber();

        Livewire::test(ListSubscribers::class)->callTableAction('pause', $one)->assertHasNoTableActionErrors();
        expect($one->fresh()->is_active)->toBeFalse()->and($one->fresh()->unsubscribed_at)->not->toBeNull();

        Livewire::test(ListSubscribers::class)->callTableAction('resume', $one->fresh());
        expect($one->fresh()->is_active)->toBeTrue()->and($one->fresh()->unsubscribed_at)->toBeNull();

        Livewire::test(ListSubscribers::class)->callTableBulkAction('pause', [$one, $two]);
        expect(Subscriber::where('is_active', false)->count())->toBe(2);

        Livewire::test(ListSubscribers::class)->callTableBulkAction('frequency', [$one, $two], data: ['frequency' => 'daily']);
        expect(Subscriber::where('frequency', 'daily')->count())->toBe(2);
    });

    it('sends one subscriber their alert on request and logs it', function () {
        panelAdmin();
        Mail::fake();
        panelJob(['title' => 'Network Engineer']);
        $subscriber = panelSubscriber(['contact' => 'reader@example.test', 'categories' => ['technology']]);
        $nothing = panelSubscriber(['categories' => ['mining']]);

        Livewire::test(ListSubscribers::class)->callTableAction('send_now', $subscriber)->assertHasNoTableActionErrors();

        Mail::assertSent(JobAlertDigest::class, fn (JobAlertDigest $mail) => $mail->hasTo('reader@example.test') && $mail->jobs->first()->title === 'Network Engineer');
        expect($subscriber->fresh()->last_sent_at)->not->toBeNull()
            ->and(SubscriberDelivery::where('subscriber_id', $subscriber->id)->sole()->status)->toBe('sent');

        // Nothing matches: nothing goes out and nothing is logged.
        Livewire::test(ListSubscribers::class)->callTableAction('send_now', $nothing);
        Mail::assertSent(JobAlertDigest::class, 1);
        expect($nothing->fresh()->last_sent_at)->toBeNull();
    });

    it('previews a subscriber\'s newsletter without their manage link', function () {
        panelAdmin();
        panelJob(['title' => 'Network Engineer']);
        $subscriber = panelSubscriber(['token' => 'very-secret-manage-token', 'categories' => ['technology']]);

        Livewire::test(ListSubscribers::class)
            ->mountTableAction('preview', $subscriber)
            ->assertSee('Network Engineer')
            ->assertDontSee('very-secret-manage-token');
    });

    it('lists what a subscriber was sent under their form', function () {
        panelAdmin();
        $subscriber = panelSubscriber();
        SubscriberDelivery::create(['subscriber_id' => $subscriber->id, 'channel' => 'email', 'kind' => 'digest', 'status' => 'sent', 'subject' => '3 new jobs for you, including Driver', 'jobs_count' => 3, 'matched_count' => 3, 'created_at' => now()]);

        $this->get('/admin/subscribers/'.$subscriber->id.'/edit')->assertOk();

        Livewire::test(DeliveriesRelationManager::class, ['ownerRecord' => $subscriber, 'pageClass' => EditSubscriber::class])
            ->assertOk()
            ->assertSee('What they were sent')
            ->assertSee('3 new jobs for you, including Driver');
    });
});

describe('the newsletter page', function () {
    it('shows where things stand and saves the settings', function () {
        panelAdmin();
        panelSubscriber();

        $this->get('/admin/newsletter')->assertOk()
            ->assertSee('Automatic sending')->assertSee('Due now')->assertSee('Email delivery')->assertSee('WhatsApp Channel link');

        Livewire::test(ManageNewsletter::class)
            ->fillForm([
                'enabled' => false,
                'send_hour' => 9,
                'max_per_run' => 80,
                'max_jobs' => 6,
                'promote_cv' => false,
                'intro' => 'Happy new year from the team.',
                'whatsapp_channel_url' => 'https://whatsapp.com/channel/0029VaAbCdEf',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $settings = app(AlertSettings::class);
        expect($settings->enabled())->toBeFalse()
            ->and($settings->sendHour())->toBe(9)
            ->and($settings->maxPerRun())->toBe(80)
            ->and($settings->maxJobs())->toBe(6)
            ->and($settings->intro())->toBe('Happy new year from the team.')
            ->and($settings->whatsappChannelUrl())->toBe('https://whatsapp.com/channel/0029VaAbCdEf')
            ->and(AdminAction::where('action', 'update_newsletter_settings')->exists())->toBeTrue();

        // The link reaches the public pages: the subscribe dialog offers the channel.
        $this->get('/')->assertOk()->assertSee('https://whatsapp.com/channel/0029VaAbCdEf', false);
    });

    it('refuses a channel link that is not a WhatsApp Channel', function () {
        panelAdmin();

        Livewire::test(ManageNewsletter::class)
            ->fillForm(['whatsapp_channel_url' => 'https://wa.me/263771234567'])
            ->call('save')
            ->assertHasFormErrors(['whatsapp_channel_url']);
    });

    it('sends a test copy to the address given', function () {
        panelAdmin();
        Mail::fake();
        panelJob();

        Livewire::test(ManageNewsletter::class)
            ->callAction('send_test', data: ['email' => 'owner@example.test'])
            ->assertHasNoActionErrors();

        Mail::assertSent(JobAlertDigest::class, fn (JobAlertDigest $mail) => $mail->hasTo('owner@example.test') && $mail->testCopy);
        expect(Subscriber::count())->toBe(0);
    });

    it('sends the due alerts on request', function () {
        panelAdmin();
        Mail::fake();
        panelJob();
        $due = panelSubscriber();
        $done = panelSubscriber(['last_sent_at' => now()->subDay()]);

        Livewire::test(ManageNewsletter::class)->callAction('send_due')->assertHasNoActionErrors();

        Mail::assertSent(JobAlertDigest::class, 1);
        expect($due->fresh()->last_sent_at)->not->toBeNull()
            ->and(AdminAction::where('action', 'send_newsletter_now')->sole()->metadata['sent'])->toBe(1);
    });

    it('previews the newsletter and the welcome email', function () {
        panelAdmin();
        panelJob(['title' => 'Network Engineer']);

        Livewire::test(ManageNewsletter::class)->mountAction('preview_newsletter')->assertSee('Network Engineer');
        Livewire::test(ManageNewsletter::class)->mountAction('preview_welcome')->assertSee('You are on the list');
    });
});

describe('the send log', function () {
    it('lists what went out and what failed, read only', function () {
        panelAdmin();
        $subscriber = panelSubscriber(['contact' => 'reader@example.test']);
        SubscriberDelivery::create(['subscriber_id' => $subscriber->id, 'channel' => 'email', 'kind' => 'digest', 'status' => 'sent', 'subject' => '3 new jobs for you, including Driver', 'jobs_count' => 3, 'matched_count' => 9, 'created_at' => now()]);
        SubscriberDelivery::create(['subscriber_id' => $subscriber->id, 'channel' => 'email', 'kind' => 'digest', 'status' => 'failed', 'error' => '550 mailbox unavailable', 'created_at' => now()]);

        $this->get('/admin/send-log')->assertOk()
            ->assertSee('reader@example.test')
            ->assertSee('3 new jobs for you, including Driver')
            ->assertSee('3 of 9')
            ->assertSee('550 mailbox unavailable');

        $this->get('/admin/send-log/create')->assertNotFound();
    });

    it('is closed to people who are not admins', function () {
        $this->actingAs(User::factory()->create());

        $this->get('/admin/send-log')->assertForbidden();
        $this->get('/admin/newsletter')->assertForbidden();
    });
});
