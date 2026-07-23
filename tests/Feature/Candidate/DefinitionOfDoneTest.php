<?php

use Illuminate\Support\Facades\Storage;

/**
 * Stream B Definition of Done (docs/BACKEND_PLAN.md §5):
 *   register → build CV → download PDF → save jobs.
 * This test walks the whole journey through the HTTP surface with a token,
 * exactly as the Cloudflare frontend will.
 */
it('completes the Stream B DoD end to end', function () {
    Storage::fake('local');

    // 1. Register a candidate → bearer token.
    $token = $this->postJson('/api/auth/register', [
        'name' => 'Rutendo Chikwava',
        'email' => 'rutendo@example.com',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
        'role' => 'candidate',
    ])->assertCreated()->json('data.token');

    $auth = ['Authorization' => "Bearer {$token}"];

    // Fill the profile (private contact block).
    $this->putJson('/api/candidate/profile', [
        'headline' => 'Full-Stack Engineer',
        'skills' => ['PHP', 'Laravel', 'React'],
        'contact' => ['name' => 'Rutendo Chikwava', 'email' => 'rutendo@example.com'],
    ], $auth)->assertOk();

    // 2. Build a CV against a seeded ATS template + add sections.
    $cvId = $this->postJson('/api/candidate/cvs', [
        'title' => 'My CV',
        'template_key' => 'ats-classic',
        'visibility' => 'anonymous',
    ], $auth)->assertCreated()->json('data.id');

    $this->postJson("/api/candidate/cvs/{$cvId}/sections", [
        'type' => 'summary',
        'content' => ['text' => 'Seven years building web platforms.'],
    ], $auth)->assertCreated();

    $this->postJson("/api/candidate/cvs/{$cvId}/sections", [
        'type' => 'experience',
        'content' => ['items' => [[
            'title' => 'Engineer', 'company' => 'Acme', 'start' => '2019', 'end' => 'Present',
            'bullets' => ['Built the payments service'],
        ]]],
    ], $auth)->assertCreated();

    // 3. Download the CV as a PDF.
    $pdf = $this->get("/api/candidate/cvs/{$cvId}/download", $auth);
    $pdf->assertOk();
    expect($pdf->getContent())->toStartWith('%PDF');

    // 4. Save a job.
    $this->postJson('/api/candidate/saved-jobs', [
        'job_id' => 4242,
        'hub' => 'zimbabwe',
        'job_title' => 'Senior Engineer',
    ], $auth)->assertCreated();

    $this->getJson('/api/candidate/saved-jobs', $auth)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.job_id', 4242);
});
