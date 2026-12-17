<?php

use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Employer\Models\JobPost;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

/**
 * A job body is rendered as markup, not escaped text, so an employer-submitted
 * description is untrusted HTML heading for a public page. It has to be reduced
 * to the same allow-list a scraped body goes through, at the point it is stored.
 */

/** Create an employer user that already has a profile, and act as them. */
function actingEmployerForBody(): EmployerProfile
{
    $user = User::factory()->employer()->create();
    $profile = EmployerProfile::factory()->create(['user_id' => $user->id]);
    Sanctum::actingAs($user);

    return $profile;
}

it('strips scripts, event handlers and unsafe links from a submitted body', function () {
    actingEmployerForBody();

    $this->postJson('/api/employer/job-posts', [
        'title' => 'Senior Backend Engineer',
        'description' => '<p onclick="steal()">Build the platform API.</p>'
            .'<script>alert("xss")</script>'
            .'<img src=x onerror="alert(1)">'
            .'<p><a href="javascript:alert(1)">click</a> '
            .'<a href="https://example.com">docs</a></p>',
        'hub' => 'zimbabwe',
    ])->assertCreated();

    $stored = JobPost::latest('id')->firstOrFail()->description;

    expect($stored)->not->toContain('<script')
        ->and($stored)->not->toContain('onclick')
        ->and($stored)->not->toContain('onerror')
        ->and($stored)->not->toContain('javascript:')
        // Readable content survives; so does a safe link, with rel/target added.
        ->and($stored)->toContain('<p>Build the platform API.</p>')
        ->and($stored)->toContain('click')
        ->and($stored)->toContain('<a href="https://example.com" target="_blank" rel="nofollow noreferrer">docs</a>');
});

it('sanitizes a body on update too, not just on create', function () {
    $profile = actingEmployerForBody();
    $post = JobPost::factory()->create(['employer_profile_id' => $profile->id]);

    $this->patchJson("/api/employer/job-posts/{$post->id}", [
        'description' => '<p>Updated.</p><script>alert(1)</script>',
    ])->assertOk();

    expect($post->fresh()->description)->toBe('<p>Updated.</p>');
});

it('keeps the formatting an employer legitimately used', function () {
    actingEmployerForBody();

    $this->postJson('/api/employer/job-posts', [
        'title' => 'Accountant',
        'description' => '<h2>About the role</h2><p>Own the <strong>ledger</strong>.</p>'
            .'<ul><li>Reconcile accounts</li><li>Prepare management accounts</li></ul>',
        'hub' => 'zimbabwe',
    ])->assertCreated();

    // Headings collapse to h3 — the page already owns h1/h2.
    expect(JobPost::latest('id')->firstOrFail()->description)
        ->toBe('<h3>About the role</h3><p>Own the <strong>ledger</strong>.</p>'
            .'<ul><li>Reconcile accounts</li><li>Prepare management accounts</li></ul>');
});

it('rejects a body that is nothing but markup, since sanitizing empties it', function () {
    actingEmployerForBody();

    // `required` sees the sanitized value, so a script-only body is no body.
    $this->postJson('/api/employer/job-posts', [
        'title' => 'Ghost Role',
        'description' => '<script>alert(1)</script>',
        'hub' => 'zimbabwe',
    ])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['description']]]);
});

it('leaves an absent description absent on update', function () {
    $profile = actingEmployerForBody();
    $post = JobPost::factory()->create([
        'employer_profile_id' => $profile->id,
        'description' => '<p>Original.</p>',
    ]);

    // `sometimes` must keep meaning "not sent" — not "sent as empty".
    $this->patchJson("/api/employer/job-posts/{$post->id}", ['title' => 'Renamed'])
        ->assertOk();

    expect($post->fresh()->description)->toBe('<p>Original.</p>');
});
