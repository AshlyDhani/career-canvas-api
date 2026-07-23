<?php

use App\Domains\Candidate\Models\Cv;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

it('lists the seeded ATS templates (at least three)', function () {
    Sanctum::actingAs(User::factory()->candidate()->create());

    $this->getJson('/api/candidate/cv-templates')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonCount(3, 'data')
        ->assertJsonFragment(['key' => 'ats-classic'])
        ->assertJsonFragment(['key' => 'ats-modern'])
        ->assertJsonFragment(['key' => 'ats-minimal']);
});

it('creates a CV by template key with a default hidden visibility', function () {
    Sanctum::actingAs(User::factory()->candidate()->create());

    $this->postJson('/api/candidate/cvs', [
        'title' => 'My Software CV',
        'template_key' => 'ats-modern',
    ])->assertCreated()
        ->assertJsonPath('data.title', 'My Software CV')
        ->assertJsonPath('data.visibility', 'hidden')
        ->assertJsonPath('data.template.key', 'ats-modern');
});

it('rejects creating a CV with an unknown template', function () {
    Sanctum::actingAs(User::factory()->candidate()->create());

    $this->postJson('/api/candidate/cvs', [
        'title' => 'X',
        'template_id' => 99999,
    ])->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_ERROR');
});

it('adds, updates, reorders and deletes sections', function () {
    $user = User::factory()->candidate()->create();
    Sanctum::actingAs($user);
    $cv = Cv::factory()->for($user)->create();

    $a = $this->postJson("/api/candidate/cvs/{$cv->id}/sections", [
        'type' => 'summary',
        'heading' => 'Summary',
        'content' => ['text' => 'Experienced engineer.'],
    ])->assertCreated()->json('data.id');

    $b = $this->postJson("/api/candidate/cvs/{$cv->id}/sections", [
        'type' => 'experience',
        'content' => ['items' => [['title' => 'Dev', 'company' => 'Acme']]],
    ])->assertCreated()->json('data.id');

    // Reorder: B before A.
    $this->putJson("/api/candidate/cvs/{$cv->id}/sections/reorder", [
        'section_ids' => [$b, $a],
    ])->assertOk()->assertJsonPath('data.sections.0.id', $b);

    $this->putJson("/api/candidate/cvs/{$cv->id}/sections/{$a}", [
        'heading' => 'Professional Summary',
    ])->assertOk()->assertJsonPath('data.heading', 'Professional Summary');

    $this->deleteJson("/api/candidate/cvs/{$cv->id}/sections/{$b}")->assertOk();

    $this->getJson("/api/candidate/cvs/{$cv->id}")->assertOk()->assertJsonCount(1, 'data.sections');
});

it('promotes a single primary CV, demoting the previous one', function () {
    $user = User::factory()->candidate()->create();
    Sanctum::actingAs($user);
    $first = Cv::factory()->for($user)->create(['is_primary' => true]);
    $second = Cv::factory()->for($user)->create();

    $this->putJson("/api/candidate/cvs/{$second->id}", ['is_primary' => true])->assertOk();

    expect($first->fresh()->is_primary)->toBeFalse()
        ->and($second->fresh()->is_primary)->toBeTrue();
});

it("cannot see or edit another candidate's CV", function () {
    $owner = User::factory()->candidate()->create();
    $cv = Cv::factory()->for($owner)->create();

    Sanctum::actingAs(User::factory()->candidate()->create());

    $this->getJson("/api/candidate/cvs/{$cv->id}")->assertNotFound();
    $this->deleteJson("/api/candidate/cvs/{$cv->id}")->assertNotFound();
});
