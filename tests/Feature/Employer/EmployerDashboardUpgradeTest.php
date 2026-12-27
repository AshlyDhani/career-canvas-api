<?php

use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Employer\Models\JobPost;
use App\Domains\Monetization\Models\FeaturedPlacement;
use App\Domains\Monetization\Models\JobBoost;
use App\Domains\Monetization\Services\PaynowGateway;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function dashEmployer(): EmployerProfile
{
    $user = User::factory()->employer()->create();
    $profile = EmployerProfile::factory()->create(['user_id' => $user->id]);
    Sanctum::actingAs($user);

    return $profile;
}

function paynowSigned(array $fields, string $key = 'test-key'): string
{
    $fields['hash'] = app(PaynowGateway::class)->hash($fields, $key);

    return http_build_query($fields);
}

beforeEach(fn () => config([
    'services.paynow.accounts.USD' => ['id' => '1001', 'key' => 'test-key'],
    'seo.frontend_url' => 'https://site.test',
]));

it('validates company fields', function () {
    dashEmployer();


    $this->patchJson('/api/employer/profile', [
        'website' => 'https://localhost', 'contact_email' => 'nope', 'contact_phone' => 'abc',
        'industry' => 'Basket weaving', 'size' => '12-13',
    ])->assertStatus(422)->assertJsonValidationErrors(['website', 'contact_email', 'contact_phone', 'industry', 'size'], 'error.details');

    $this->patchJson('/api/employer/profile', [
        'website' => 'https://www.example.co.zw', 'contact_email' => 'hr@example.co.zw', 'contact_phone' => '+263 77 123 4567',
        'industry' => 'Mining & Minerals', 'size' => '51-200', 'country' => 'Zimbabwe', 'location' => 'Harare',
    ])->assertOk()->assertJsonPath('data.size', '51-200')->assertJsonPath('data.country', 'Zimbabwe');
});

it('uploads a logo and a flyer, and rejects other file types', function () {
    Storage::fake('public', ['url' => 'http://api.test/storage']);
    dashEmployer();

    $logo = $this->post('/api/employer/uploads', ['kind' => 'logo', 'file' => UploadedFile::fake()->image('logo.png', 200, 200)], ['Accept' => 'application/json'])
        ->assertCreated()->json('data');
    expect($logo['url'])->toContain('/employers/')->and($logo['type'])->toBe('image');

    $this->post('/api/employer/uploads', ['kind' => 'flyer', 'file' => UploadedFile::fake()->create('flyer.pdf', 200, 'application/pdf')], ['Accept' => 'application/json'])
        ->assertCreated()->assertJsonPath('data.type', 'pdf');

    $this->post('/api/employer/uploads', ['kind' => 'logo', 'file' => UploadedFile::fake()->create('logo.pdf', 100, 'application/pdf')], ['Accept' => 'application/json'])->assertStatus(422);
    $this->post('/api/employer/uploads', ['kind' => 'flyer', 'file' => UploadedFile::fake()->create('x.exe', 10, 'application/octet-stream')], ['Accept' => 'application/json'])->assertStatus(422);

    // Only URLs we issued are accepted on a profile or job.
    $this->patchJson('/api/employer/profile', ['logo_url' => 'https://evil.test/x.png'])->assertStatus(422);
    $this->patchJson('/api/employer/profile', ['logo_url' => $logo['url']])->assertOk()->assertJsonPath('data.logo_url', $logo['url']);
    $this->postJson('/api/employer/job-posts', ['title' => 'T', 'description' => 'D', 'flyer_url' => 'https://evil.test/x.pdf'])->assertStatus(422);
});

it('boosts a job through Paynow and activates it when paid', function () {
    $profile = dashEmployer();
    $post = JobPost::factory()->create(['employer_profile_id' => $profile->id, 'status' => 'draft']);

    Http::fake(['*initiatetransaction' => Http::response(paynowSigned([
        'status' => 'Ok', 'browserurl' => 'https://paynow.test/pay/9', 'pollurl' => 'https://paynow.test/poll/9',
    ]))]);

    $res = $this->postJson("/api/employer/job-posts/{$post->id}/boost", ['tier' => 'featured', 'method' => 'web', 'amount' => 1])->assertCreated();
    expect($res->json('data.redirect'))->toBe('https://paynow.test/pay/9');

    $boost = JobBoost::first();
    expect($boost->amount)->toBe(1000)->and($boost->status)->toBe('pending');
    Http::assertSent(fn ($r) => $r['amount'] === '10.00' && str_contains($r['returnurl'], 'https://site.test/employer/dashboard?boost='));

    // Not boosted until Paynow says paid.
    expect($post->fresh()->is_featured)->toBeFalse();

    Http::fake(['paynow.test/poll/9' => Http::response(paynowSigned(['reference' => 'BOOST-1', 'paynowreference' => 'PN7', 'amount' => '10.00', 'status' => 'Paid']))]);
    $this->getJson("/api/employer/boosts/{$boost->public_token}")->assertJsonPath('data.status', 'paid');
    $this->getJson("/api/employer/boosts/{$boost->public_token}")->assertJsonPath('data.status', 'paid');

    expect($post->fresh()->is_featured)->toBeTrue()->and(FeaturedPlacement::count())->toBe(1);
    $this->getJson("/api/employer/job-posts/{$post->id}")->assertJsonPath('data.boost.tier', 'featured');

    // One active boost at a time.
    $this->postJson("/api/employer/job-posts/{$post->id}/boost", ['tier' => 'sponsored', 'method' => 'web'])->assertStatus(409);

    // And it lapses.
    FeaturedPlacement::query()->update(['ends_at' => now()->subMinute()]);
    $this->artisan('boosts:expire')->assertSuccessful();
    expect($post->fresh()->is_featured)->toBeFalse();
});

it('rejects forged callbacks, other employers, and bad mobile numbers for boosts', function () {
    $profile = dashEmployer();
    $post = JobPost::factory()->create(['employer_profile_id' => $profile->id, 'status' => 'draft']);
    $boost = JobBoost::create(['public_token' => 'bt1', 'user_id' => $profile->user_id, 'job_post_id' => $post->id, 'tier' => 'featured', 'amount' => 1000, 'payment_method' => 'web', 'paynow_poll_url' => 'https://paynow.test/poll/1']);

    $this->post('/api/boosts/bt1/paynow-callback', ['status' => 'Paid', 'hash' => 'BAD'])->assertStatus(400);
    expect($boost->fresh()->status)->toBe('pending');

    $this->postJson("/api/employer/job-posts/{$post->id}/boost", ['tier' => 'featured', 'method' => 'ecocash', 'phone' => '12'])->assertStatus(422);

    $other = JobPost::factory()->create(['employer_profile_id' => EmployerProfile::factory()->create()->id, 'status' => 'draft']);
    $this->postJson("/api/employer/job-posts/{$other->id}/boost", ['tier' => 'featured', 'method' => 'web'])->assertForbidden();

    $this->actingAs(User::factory()->employer()->create(), 'sanctum');
    EmployerProfile::factory()->create(['user_id' => auth('sanctum')->id()]);
    $this->getJson('/api/employer/boosts/bt1')->assertNotFound();
});
