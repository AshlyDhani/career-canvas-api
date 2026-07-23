<?php

use App\Domains\Candidate\Models\CandidateProfile;
use App\Domains\Candidate\Models\Cv;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

/**
 * C-FU-1 — employer candidate browse/search (Module 7 follow-up).
 *
 * Contract: an authenticated employer can browse a MASKED talent pool. Only
 * candidates who opted in by publishing a listable CV (visible|anonymous) appear;
 * contact PII and real names are never present in results. Contact is reachable
 * only via the separate contact-unlock consent flow.
 */

/** Create a candidate with a profile and a CV at the given visibility. */
function candidateWith(string $visibility, array $profile = []): CandidateProfile
{
    $user = User::factory()->candidate()->create();
    Cv::factory()->state(['visibility' => $visibility])->create(['user_id' => $user->id]);

    return CandidateProfile::factory()->create(array_merge(['user_id' => $user->id], $profile));
}

function actingAsEmployer(): User
{
    $user = User::factory()->employer()->create();
    Sanctum::actingAs($user);

    return $user;
}

it('requires authentication', function () {
    $this->getJson('/api/employer/candidates')->assertUnauthorized();
});

it('forbids non-employers', function () {
    Sanctum::actingAs(User::factory()->candidate()->create());
    $this->getJson('/api/employer/candidates')->assertStatus(403);
});

it('lists only consenting (listable-CV) candidates and hides the rest', function () {
    actingAsEmployer();

    $visible = candidateWith('visible', ['headline' => 'Senior Engineer']);
    $anonymous = candidateWith('anonymous', ['headline' => 'Data Analyst']);
    candidateWith('hidden', ['headline' => 'Hidden Person']);            // opted out
    // A candidate profile with NO CV at all — also not discoverable.
    CandidateProfile::factory()->create(['headline' => 'No CV Person']);

    $res = $this->getJson('/api/employer/candidates')->assertOk();

    $refs = collect($res->json('data'))->pluck('ref');
    expect($refs)->toHaveCount(2)
        ->and($refs)->toContain('ZW-'.str_pad((string) $visible->id, 4, '0', STR_PAD_LEFT))
        ->and($refs)->toContain('ZW-'.str_pad((string) $anonymous->id, 4, '0', STR_PAD_LEFT));

    $res->assertJsonPath('meta.pagination.total', 2);
});

it('masks contact PII and the real name in every result', function () {
    actingAsEmployer();

    $profile = candidateWith('visible', [
        'contact_name' => 'Jane Real',
        'contact_email' => 'jane@example.com',
        'contact_phone' => '+263 77 123 4567',
    ]);

    $row = $this->getJson('/api/employer/candidates')->assertOk()->json('data.0');

    expect($row)->not->toHaveKey('contact')
        ->and($row)->not->toHaveKey('contact_email')
        ->and($row)->not->toHaveKey('contact_name');

    // Nothing anywhere in the payload leaks the private values.
    $body = $this->getJson('/api/employer/candidates')->getContent();
    expect($body)->not->toContain('jane@example.com')
        ->and($body)->not->toContain('Jane Real')
        ->and($body)->not->toContain('+263 77 123 4567');

    // But it does carry the handle needed to open an unlock request.
    expect($row['candidate_user_id'])->toBe($profile->user_id);
});

it('reports effective visibility and identity_visible flag', function () {
    actingAsEmployer();

    candidateWith('anonymous', ['headline' => 'Anon One']);
    $visible = candidateWith('visible', ['headline' => 'Visible One']);

    // A candidate with BOTH an anonymous and a visible CV → effective = visible.
    Cv::factory()->state(['visibility' => 'anonymous'])->create(['user_id' => $visible->user_id]);

    $data = collect($this->getJson('/api/employer/candidates')->json('data'))->keyBy('headline');

    expect($data['Anon One']['visibility'])->toBe('anonymous')
        ->and($data['Anon One']['identity_visible'])->toBeFalse()
        ->and($data['Visible One']['visibility'])->toBe('visible')
        ->and($data['Visible One']['identity_visible'])->toBeTrue();
});

it('filters by profession (category or headline), location and education', function () {
    actingAsEmployer();

    candidateWith('visible', ['headline' => 'Backend Engineer', 'category' => 'Technology', 'location' => 'Harare', 'education' => "Bachelor's Degree"]);
    candidateWith('visible', ['headline' => 'Accountant', 'category' => 'Finance', 'location' => 'Bulawayo', 'education' => 'Diploma']);

    expect($this->getJson('/api/employer/candidates?profession=Engineer')->json('data'))->toHaveCount(1);
    expect($this->getJson('/api/employer/candidates?profession=Finance')->json('data'))->toHaveCount(1);
    expect($this->getJson('/api/employer/candidates?location=Harare')->json('data'))->toHaveCount(1);
    expect($this->getJson('/api/employer/candidates?education=Diploma')->json('data'))->toHaveCount(1);

    // Matching is case-insensitive on both SQLite and Postgres.
    expect($this->getJson('/api/employer/candidates?profession=engineer')->json('data'))->toHaveCount(1);
    expect($this->getJson('/api/employer/candidates?location=HARARE')->json('data'))->toHaveCount(1);
});

it('filters by skills (AND), experience range and availability', function () {
    actingAsEmployer();

    candidateWith('visible', ['headline' => 'A', 'skills' => ['PHP', 'Laravel'], 'years_experience' => 8, 'availability' => 'Immediately']);
    candidateWith('visible', ['headline' => 'B', 'skills' => ['PHP'], 'years_experience' => 2, 'availability' => '3 months']);

    // Requires BOTH skills → only candidate A.
    expect($this->getJson('/api/employer/candidates?skills=PHP,Laravel')->json('data'))->toHaveCount(1);
    // Array form works too.
    expect($this->getJson('/api/employer/candidates?skills[]=PHP')->json('data'))->toHaveCount(2);

    expect($this->getJson('/api/employer/candidates?experience_min=5')->json('data'))->toHaveCount(1);
    expect($this->getJson('/api/employer/candidates?experience_max=3')->json('data'))->toHaveCount(1);
    expect($this->getJson('/api/employer/candidates?availability=Immediately')->json('data'))->toHaveCount(1);
});

it('can narrow by visibility without ever surfacing hidden candidates', function () {
    actingAsEmployer();

    candidateWith('visible', ['headline' => 'Vis']);
    candidateWith('anonymous', ['headline' => 'Anon']);
    candidateWith('hidden', ['headline' => 'Nope']);

    $anon = $this->getJson('/api/employer/candidates?visibility=anonymous')->json('data');
    expect($anon)->toHaveCount(1)->and($anon[0]['headline'])->toBe('Anon');

    $vis = $this->getJson('/api/employer/candidates?visibility=visible')->json('data');
    expect($vis)->toHaveCount(1)->and($vis[0]['headline'])->toBe('Vis');

    // `hidden` is rejected by validation — it can never be requested.
    $this->getJson('/api/employer/candidates?visibility=hidden')->assertStatus(422);
});

it('paginates with a capped per_page', function () {
    actingAsEmployer();

    foreach (range(1, 5) as $i) {
        candidateWith('visible', ['headline' => "Cand {$i}"]);
    }

    $res = $this->getJson('/api/employer/candidates?per_page=2')->assertOk();

    expect($res->json('data'))->toHaveCount(2);
    $res->assertJsonPath('meta.pagination.total', 5)
        ->assertJsonPath('meta.pagination.per_page', 2)
        ->assertJsonPath('meta.pagination.last_page', 3);

    // Over-cap is rejected by validation (max:50).
    $this->getJson('/api/employer/candidates?per_page=500')->assertStatus(422);
});
