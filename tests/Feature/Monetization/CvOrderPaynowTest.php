<?php

use App\Domains\Monetization\Models\CvOrder;
use App\Domains\Monetization\Services\PaynowGateway;
use App\Domains\Shared\Models\Subscriber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'services.paynow.accounts.USD' => ['id' => '1001', 'key' => 'test-key'],
        'monetization.cv_order_notify_email' => 'admin@example.test',
        'seo.frontend_url' => 'https://site.test',
    ]);
});

/** A Paynow-signed urlencoded body, exactly as the gateway would send it. */
function paynowBody(array $fields, string $key = 'test-key'): string
{
    $fields['hash'] = app(PaynowGateway::class)->hash($fields, $key);

    return http_build_query($fields);
}

function order(array $over = []): CvOrder
{
    return CvOrder::create($over + [
        'public_token' => 'tok123', 'name' => 'Tendai', 'email' => 't@example.test',
        'package' => 'professional', 'amount' => 1900, 'currency' => 'USD',
        'payment_method' => 'web', 'paynow_poll_url' => 'https://paynow.test/poll/1',
    ]);
}

it('creates a web-checkout order priced by the server and returns the Paynow redirect', function () {
    Http::fake(['*initiatetransaction' => Http::response(paynowBody([
        'status' => 'Ok', 'browserurl' => 'https://paynow.test/pay/1', 'pollurl' => 'https://paynow.test/poll/1',
    ]))]);

    $res = $this->postJson('/api/cv-orders', [
        'name' => 'Tendai', 'email' => 't@example.test', 'package' => 'professional', 'method' => 'web', 'amount' => 1,
    ])->assertCreated();

    expect($res->json('data.redirect'))->toBe('https://paynow.test/pay/1')->and($res->json('data.status'))->toBe('pending');

    $order = CvOrder::first();
    expect($order->amount)->toBe(1900)->and($order->paynow_poll_url)->toBe('https://paynow.test/poll/1');

    Http::assertSent(fn ($r) => $r['amount'] === '19.00' && $r['returnurl'] === 'https://site.test/cv/order/'.$order->public_token);
});

it('starts an express mobile-money payment', function () {
    Http::fake(['*remotetransaction' => Http::response(paynowBody([
        'status' => 'Ok', 'instructions' => 'Dial *151#', 'pollurl' => 'https://paynow.test/poll/2',
    ]))]);

    $this->postJson('/api/cv-orders', [
        'name' => 'Tendai', 'email' => 't@example.test', 'phone' => '+263 77 123 4567', 'package' => 'starter', 'method' => 'ecocash',
    ])->assertCreated()->assertJsonPath('data.instructions', 'Dial *151#');

    Http::assertSent(fn ($r) => ($r['phone'] ?? null) === '0771234567' && $r['method'] === 'ecocash');
});

it('rejects an unknown package, a bad mobile number, and an unconfigured gateway', function () {
    $this->postJson('/api/cv-orders', ['name' => 'T', 'email' => 't@example.test', 'package' => 'gold', 'method' => 'web'])->assertStatus(422);
    $this->postJson('/api/cv-orders', ['name' => 'T', 'email' => 't@example.test', 'package' => 'starter', 'method' => 'ecocash', 'phone' => '123'])->assertStatus(422);

    config(['services.paynow.accounts.USD' => ['id' => null, 'key' => null]]);
    $this->postJson('/api/cv-orders', ['name' => 'T', 'email' => 't@example.test', 'package' => 'starter', 'method' => 'web'])->assertStatus(503);
});

it('marks the order failed when Paynow rejects it', function () {
    Http::fake(['*' => Http::response('status=Error&error=Invalid+Integration+Id')]);

    $this->postJson('/api/cv-orders', ['name' => 'T', 'email' => 't@example.test', 'package' => 'starter', 'method' => 'web'])->assertStatus(502);

    expect(CvOrder::first()->status)->toBe('failed');
});

it('settles a pending order from a verified poll, idempotently', function () {
    $order = order();
    Http::fake(['paynow.test/poll/1' => Http::response(paynowBody(['reference' => 'CV-1', 'paynowreference' => 'PN9', 'amount' => '19.00', 'status' => 'Paid']))]);

    $this->getJson('/api/cv-orders/tok123')->assertJsonPath('data.status', 'paid');
    $this->getJson('/api/cv-orders/tok123')->assertJsonPath('data.status', 'paid');

    expect($order->fresh()->paynow_reference)->toBe('PN9');
});

it('ignores a poll response with a forged hash', function () {
    $order = order();
    Http::fake(['paynow.test/poll/1' => Http::response(paynowBody(['status' => 'Paid'], 'wrong-key'))]);

    $this->getJson('/api/cv-orders/tok123')->assertJsonPath('data.status', 'pending');
});

it('accepts a signed callback and rejects an unsigned one', function () {
    $order = order();

    $this->post('/api/cv-orders/tok123/paynow-callback', ['status' => 'Paid', 'hash' => 'BAD'])->assertStatus(400);
    expect($order->fresh()->status)->toBe('pending');

    $fields = ['reference' => 'CV-1', 'paynowreference' => 'PN1', 'amount' => '19.00', 'status' => 'Paid'];
    $fields['hash'] = app(PaynowGateway::class)->hash($fields, 'test-key');

    $this->post('/api/cv-orders/tok123/paynow-callback', $fields)->assertOk();
    expect($order->fresh()->status)->toBe('paid')->and($order->fresh()->paid_at)->not->toBeNull();
});

it('marks a cancelled payment failed', function () {
    $order = order();
    $fields = ['status' => 'Cancelled'];
    $fields['hash'] = app(PaynowGateway::class)->hash($fields, 'test-key');

    $this->post('/api/cv-orders/tok123/paynow-callback', $fields)->assertOk();
    expect($order->fresh()->status)->toBe('failed');
});

it('subscribes by email idempotently and unsubscribes by token', function () {
    $this->postJson('/api/subscribers', ['channel' => 'email', 'email' => 'A@Example.test'])->assertCreated();
    $this->postJson('/api/subscribers', ['channel' => 'email', 'email' => 'a@example.test'])->assertCreated();

    expect(Subscriber::count())->toBe(1)->and(Subscriber::first()->contact)->toBe('a@example.test');

    $this->getJson('/api/subscribers/unsubscribe/'.Subscriber::first()->token)->assertOk();
    expect(Subscriber::first()->is_active)->toBeFalse();

    $this->postJson('/api/subscribers', ['channel' => 'email', 'email' => 'a@example.test'])->assertCreated();
    expect(Subscriber::first()->is_active)->toBeTrue();
});

it('normalises WhatsApp numbers and validates them', function () {
    $this->postJson('/api/subscribers', ['channel' => 'whatsapp', 'phone' => '077 123 4567'])->assertCreated();
    expect(Subscriber::first()->contact)->toBe('+263771234567');

    $this->postJson('/api/subscribers', ['channel' => 'whatsapp', 'phone' => '12'])->assertStatus(422);
    $this->postJson('/api/subscribers', ['channel' => 'email', 'email' => 'nope'])->assertStatus(422);
});

it('keeps the CV-builder waitlist separate from the job digest list', function () {
    $this->postJson('/api/subscribers', ['channel' => 'email', 'email' => 'a@example.test'])->assertCreated();
    $this->postJson('/api/subscribers', ['channel' => 'email', 'email' => 'a@example.test', 'topic' => 'cv_builder'])->assertCreated();

    expect(Subscriber::count())->toBe(2)->and(Subscriber::where('topic', 'cv_builder')->count())->toBe(1);

    $this->artisan('subscribers:send-digest')->assertSuccessful();
});
