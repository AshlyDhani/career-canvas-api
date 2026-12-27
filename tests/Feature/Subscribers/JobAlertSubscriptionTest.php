<?php

use App\Domains\Jobs\Models\Location;
use App\Domains\Shared\Mail\SubscriptionConfirmed;
use App\Domains\Shared\Models\Subscriber;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function () {
    Mail::fake();
    $this->harare = Location::factory()->create(['slug' => 'harare', 'name' => 'Harare']);
});

it('stores the preferences a subscriber chose', function () {
    $this->postJson('/api/subscribers', [
        'channel' => 'email',
        'email' => 'Rudo@Example.test',
        'hubs' => ['zimbabwe', 'remote'],
        'categories' => ['technology', 'engineering', 'technology'],
        'locations' => ['harare'],
        'frequency' => 'daily',
    ])->assertCreated()->assertExactJson(['success' => true, 'data' => ['subscribed' => true]]);

    $subscriber = Subscriber::sole();

    expect($subscriber->contact)->toBe('rudo@example.test')
        ->and($subscriber->hubs)->toBe(['zimbabwe', 'remote'])
        ->and($subscriber->categories)->toBe(['technology', 'engineering'])
        ->and($subscriber->locations)->toBe(['harare'])
        ->and($subscriber->frequency)->toBe('daily')
        ->and($subscriber->is_active)->toBeTrue();
});

it('treats missing or empty lists as "everything", weekly by default', function () {
    $this->postJson('/api/subscribers', ['channel' => 'email', 'email' => 'a@example.test', 'categories' => [], 'hubs' => null])
        ->assertCreated();

    $subscriber = Subscriber::sole();

    expect($subscriber->hubs)->toBeNull()
        ->and($subscriber->categories)->toBeNull()
        ->and($subscriber->locations)->toBeNull()
        ->and($subscriber->frequency)->toBe('weekly');
});

it('still accepts the single hub the old footer box sent', function () {
    $this->postJson('/api/subscribers', ['channel' => 'email', 'email' => 'a@example.test', 'hub' => 'cruise-ship'])->assertCreated();

    expect(Subscriber::sole()->hubs)->toBe(['cruise-ship'])
        ->and(Subscriber::sole()->hub)->toBeNull();
});

it('keeps one alert per contact: subscribing again replaces the preferences', function () {
    $this->postJson('/api/subscribers', ['channel' => 'email', 'email' => 'a@example.test', 'hubs' => ['zimbabwe'], 'categories' => ['technology']])->assertCreated();
    $token = Subscriber::sole()->token;

    $this->postJson('/api/subscribers', ['channel' => 'email', 'email' => 'A@example.test', 'hubs' => ['remote'], 'frequency' => 'daily'])->assertCreated();

    $subscriber = Subscriber::sole();

    expect($subscriber->token)->toBe($token)
        ->and($subscriber->hubs)->toBe(['remote'])
        ->and($subscriber->categories)->toBeNull()
        ->and($subscriber->frequency)->toBe('daily');
});

it('keeps email and WhatsApp alerts for the same person apart', function () {
    $this->postJson('/api/subscribers', ['channel' => 'email', 'email' => 'a@example.test'])->assertCreated();
    $this->postJson('/api/subscribers', ['channel' => 'whatsapp', 'phone' => '0771234567', 'categories' => ['mining']])->assertCreated();

    expect(Subscriber::count())->toBe(2)
        ->and(Subscriber::where('channel', 'whatsapp')->sole()->contact)->toBe('+263771234567')
        ->and(Subscriber::where('channel', 'whatsapp')->sole()->categories)->toBe(['mining']);
});

it('rejects preferences that are not on the lists, naming the field', function (array $input, string $field) {
    $this->postJson('/api/subscribers', ['channel' => 'email', 'email' => 'a@example.test', ...$input])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'VALIDATION_ERROR')
        ->assertJsonStructure(['error' => ['details' => [$field]]]);

    expect(Subscriber::count())->toBe(0);
})->with([
    'unknown hub' => [['hubs' => ['mars']], 'hubs'],
    'unknown category' => [['categories' => ['technology', 'wizardry']], 'categories'],
    'unknown city' => [['locations' => ['atlantis']], 'locations'],
    'nested value' => [['categories' => [['technology']]], 'categories'],
    'bad frequency' => [['frequency' => 'hourly'], 'frequency'],
    'bad email' => [['email' => 'nope'], 'email'],
]);

it('never returns the token when subscribing', function () {
    $response = $this->postJson('/api/subscribers', ['channel' => 'email', 'email' => 'a@example.test'])->assertCreated();

    expect($response->getContent())->not->toContain(Subscriber::sole()->token);
});

it('emails a confirmation that plays the choices back, once per cool-down', function () {
    $this->postJson('/api/subscribers', [
        'channel' => 'email', 'email' => 'a@example.test', 'categories' => ['technology'], 'locations' => ['harare'], 'frequency' => 'daily',
    ])->assertCreated();

    Mail::assertSent(SubscriptionConfirmed::class, function (SubscriptionConfirmed $mail) {
        return $mail->hasTo('a@example.test')
            && $mail->updated === false
            && $mail->summary['categories'] === 'Technology'
            && $mail->summary['locations'] === 'Harare'
            && $mail->summary['frequency'] === 'Every day';
    });

    // Submitting the form again straight away does not mail the address again.
    $this->postJson('/api/subscribers', ['channel' => 'email', 'email' => 'a@example.test'])->assertCreated();
    Mail::assertSentCount(1);

    // After the cool-down a change is confirmed as an update.
    RateLimiter::clear('subscriber-confirmation:'.Subscriber::sole()->id);
    $this->postJson('/api/subscribers', ['channel' => 'email', 'email' => 'a@example.test', 'categories' => ['mining']])->assertCreated();

    Mail::assertSent(SubscriptionConfirmed::class, fn (SubscriptionConfirmed $mail) => $mail->updated === true && $mail->summary['categories'] === 'Mining');
});

it('sends no confirmation for WhatsApp or for the CV-builder waitlist', function () {
    $this->postJson('/api/subscribers', ['channel' => 'whatsapp', 'phone' => '+263771234567'])->assertCreated();
    $this->postJson('/api/subscribers', ['channel' => 'email', 'email' => 'a@example.test', 'topic' => 'cv_builder'])->assertCreated();

    Mail::assertNothingSent();
});

it('still subscribes when the confirmation mail cannot be sent', function () {
    Mail::shouldReceive('to')->andThrow(new RuntimeException('smtp down'));

    $this->postJson('/api/subscribers', ['channel' => 'email', 'email' => 'a@example.test'])->assertCreated();

    expect(Subscriber::sole()->is_active)->toBeTrue();
});

describe('the manage link', function () {
    beforeEach(function () {
        $this->subscriber = Subscriber::create([
            'channel' => 'email', 'contact' => 'rudo.chikafu@example.test', 'topic' => 'jobs', 'token' => 'tok-manage-1',
            'categories' => ['technology'], 'locations' => ['harare'], 'frequency' => 'weekly',
        ]);
    });

    it('shows the alert with the address masked', function () {
        $this->getJson('/api/subscribers/tok-manage-1')
            ->assertOk()
            ->assertJsonPath('data.channel', 'email')
            ->assertJsonPath('data.contact', 'ru**********@example.test')
            ->assertJsonPath('data.categories', ['technology'])
            ->assertJsonPath('data.locations', ['harare'])
            ->assertJsonPath('data.hubs', [])
            ->assertJsonPath('data.frequency', 'weekly')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.summary.locations', 'Harare')
            ->assertJsonMissing(['contact' => 'rudo.chikafu@example.test']);
    });

    it('answers 404 for a token that does not exist', function () {
        $this->getJson('/api/subscribers/nope')->assertNotFound()->assertJsonPath('error.code', 'NOT_FOUND');
        $this->patchJson('/api/subscribers/nope', ['frequency' => 'daily'])->assertNotFound();
    });

    it('changes the preferences, leaving out what was not sent', function () {
        $this->patchJson('/api/subscribers/tok-manage-1', ['categories' => ['mining', 'engineering'], 'frequency' => 'daily'])
            ->assertOk()
            ->assertJsonPath('data.categories', ['mining', 'engineering'])
            ->assertJsonPath('data.frequency', 'daily');

        $fresh = $this->subscriber->fresh();

        expect($fresh->categories)->toBe(['mining', 'engineering'])
            ->and($fresh->locations)->toBe(['harare'])
            ->and($fresh->frequency)->toBe('daily');

        // An empty list clears that preference.
        $this->patchJson('/api/subscribers/tok-manage-1', ['locations' => []])->assertOk();
        expect($this->subscriber->fresh()->locations)->toBeNull();
    });

    it('validates changes the same way as subscribing', function () {
        $this->patchJson('/api/subscribers/tok-manage-1', ['categories' => ['wizardry']])
            ->assertStatus(422)
            ->assertJsonStructure(['error' => ['details' => ['categories']]]);

        expect($this->subscriber->fresh()->categories)->toBe(['technology']);
    });

    it('unsubscribes with a POST and resumes when preferences are saved again', function () {
        $this->postJson('/api/subscribers/tok-manage-1/unsubscribe')->assertOk()->assertJsonPath('data.unsubscribed', true);

        $stopped = $this->subscriber->fresh();
        expect($stopped->is_active)->toBeFalse()->and($stopped->unsubscribed_at)->not->toBeNull();

        $this->getJson('/api/subscribers/tok-manage-1')->assertOk()->assertJsonPath('data.is_active', false);

        $this->patchJson('/api/subscribers/tok-manage-1', ['frequency' => 'weekly'])->assertOk()->assertJsonPath('data.is_active', true);
        expect($this->subscriber->fresh()->unsubscribed_at)->toBeNull();
    });

    it('accepts the one-click unsubscribe a mail client posts', function () {
        $this->post('/api/subscribers/tok-manage-1/unsubscribe', ['List-Unsubscribe' => 'One-Click'])->assertOk();

        expect($this->subscriber->fresh()->is_active)->toBeFalse();
    });

    it('keeps the unsubscribe link from older emails working', function () {
        $this->getJson('/api/subscribers/unsubscribe/tok-manage-1')->assertOk();

        expect($this->subscriber->fresh()->is_active)->toBeFalse();
    });

    it('gives the same answer for an unknown token when unsubscribing', function () {
        $this->postJson('/api/subscribers/who-knows/unsubscribe')->assertOk()->assertJsonPath('data.unsubscribed', true);
    });
});
