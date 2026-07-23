<?php

use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Employer\Models\JobPost;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

/** An employer with an embed token and a mix of job posts. */
function embedEmployer(array $settings = []): EmployerProfile
{
    return EmployerProfile::factory()->verified()->create([
        'embed_token' => 'tok_'.str_repeat('a', 36),
        'embed_settings' => $settings,
    ]);
}

it('serves only live posts from the public embed endpoint (DoD)', function () {
    $employer = embedEmployer();
    $live = JobPost::factory()->live()->create(['employer_profile_id' => $employer->id, 'title' => 'Live Role']);
    JobPost::factory()->create(['employer_profile_id' => $employer->id, 'title' => 'Draft Role']);      // draft
    JobPost::factory()->pending()->create(['employer_profile_id' => $employer->id]);                     // pending
    JobPost::factory()->expired()->create(['employer_profile_id' => $employer->id]);                     // expired
    JobPost::factory()->live()->create(); // another employer's live post — must not appear

    $this->getJson("/api/embed/employers/{$employer->embed_token}/jobs")
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'Live Role')
        ->assertJsonPath('meta.company.name', $employer->company_name)
        ->assertJsonPath('meta.count', 1);
});

it('is unauthenticated and returns 404 for an unknown/revoked token', function () {
    $this->getJson('/api/embed/employers/does-not-exist/jobs')
        ->assertStatus(404)
        ->assertJsonPath('error.code', 'NOT_FOUND');
});

it('exposes no PII or internal fields in the embed payload', function () {
    $employer = embedEmployer();
    JobPost::factory()->live()->create(['employer_profile_id' => $employer->id]);

    $json = $this->getJson("/api/embed/employers/{$employer->embed_token}/jobs")->json();
    $body = json_encode($json);

    // No token, no employer contact fields, no applicant data anywhere.
    expect($body)->not->toContain($employer->embed_token)
        ->and($body)->not->toContain('contact_email')
        ->and($body)->not->toContain('contact_phone')
        ->and($body)->not->toContain('applications_count');

    // Job entries carry public fields only — no lifecycle timestamps.
    $this->getJson("/api/embed/employers/{$employer->embed_token}/jobs")
        ->assertJsonMissingPath('data.0.approved_at')
        ->assertJsonMissingPath('data.0.status');
});

it('sends wildcard CORS to ANY origin on the actual embed request (simple GET)', function () {
    $employer = embedEmployer();

    // A plain cross-origin GET (what embed.js does) — no preflight, wildcard ACAO.
    $response = $this->getJson("/api/embed/employers/{$employer->embed_token}/jobs", [
        'Origin' => 'https://some-random-employer-site.com',
    ]);

    $response->assertOk();
    expect($response->headers->get('Access-Control-Allow-Origin'))->toBe('*')
        ->and($response->headers->get('Access-Control-Allow-Methods'))->toContain('GET');
});

it('scopes wildcard CORS to the embed route only (authenticated API stays strict)', function () {
    // The strict, allow-listed API must NOT carry a wildcard ACAO header.
    $response = $this->getJson('/api/me', ['Origin' => 'https://some-random-employer-site.com']);

    expect($response->headers->get('Access-Control-Allow-Origin'))->not->toBe('*');
});

it('is edge-cacheable: sets Cache-Control + ETag and honours If-None-Match', function () {
    $employer = embedEmployer();
    JobPost::factory()->live()->create(['employer_profile_id' => $employer->id]);

    $first = $this->getJson("/api/embed/employers/{$employer->embed_token}/jobs")->assertOk();
    $etag = $first->headers->get('ETag');

    expect($first->headers->get('Cache-Control'))->toContain('max-age=')
        ->and($etag)->not->toBeNull();

    // Conditional GET → 304 Not Modified.
    $this->getJson("/api/embed/employers/{$employer->embed_token}/jobs", ['If-None-Match' => $etag])
        ->assertStatus(304);
});

it('respects embed settings: hub filter and max_jobs cap', function () {
    $employer = embedEmployer(['hub' => 'remote', 'max_jobs' => 2, 'branding' => true]);
    JobPost::factory()->count(3)->live()->create(['employer_profile_id' => $employer->id, 'hub' => 'remote']);
    JobPost::factory()->live()->create(['employer_profile_id' => $employer->id, 'hub' => 'zimbabwe']); // filtered out

    $this->getJson("/api/embed/employers/{$employer->embed_token}/jobs")
        ->assertOk()
        ->assertJsonCount(2, 'data')             // capped at max_jobs
        ->assertJsonPath('meta.branding', true)
        ->assertJsonPath('meta.powered_by.label', 'Powered by Zimbabwe Jobs');
});

it('generates, rotates, and revokes the embed token from the dashboard', function () {
    $user = User::factory()->employer()->create();
    $profile = EmployerProfile::factory()->create(['user_id' => $user->id]);
    Sanctum::actingAs($user);

    // Generate.
    $first = $this->postJson('/api/employer/embed/token')->assertCreated();
    $token = $first->json('data.embed_token');
    expect($token)->not->toBeNull();

    // Rotate → different token; the old one 404s.
    $second = $this->postJson('/api/employer/embed/token')->assertCreated();
    expect($second->json('data.embed_token'))->not->toBe($token);
    $this->getJson("/api/embed/employers/{$token}/jobs")->assertStatus(404);

    // Revoke → embed goes dark.
    $this->deleteJson('/api/employer/embed/token')->assertOk()->assertJsonPath('data.is_active', false);
});
