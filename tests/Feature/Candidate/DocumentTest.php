<?php

use App\Domains\Candidate\Models\Document;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

it('uploads a document to the private disk and lists it', function () {
    Storage::fake('local');
    $user = User::factory()->candidate()->create();
    Sanctum::actingAs($user);

    $response = $this->postJson('/api/candidate/documents', [
        'file' => UploadedFile::fake()->create('resume.pdf', 120, 'application/pdf'),
        'type' => 'cv_upload',
    ])->assertCreated()
        ->assertJsonPath('data.original_name', 'resume.pdf')
        ->assertJsonPath('data.type', 'cv_upload');

    // Stored path is namespaced by user and present on the private disk.
    $doc = Document::firstOrFail();
    Storage::disk('local')->assertExists($doc->path);
    expect($doc->path)->toStartWith("candidate/{$user->id}/documents");

    // The raw disk path is never serialized to the client.
    $response->assertJsonMissingPath('data.path');

    $this->getJson('/api/candidate/documents')->assertOk()->assertJsonCount(1, 'data');
});

it('rejects an oversized or wrong-type upload', function () {
    Storage::fake('local');
    Sanctum::actingAs(User::factory()->candidate()->create());

    $this->postJson('/api/candidate/documents', [
        'file' => UploadedFile::fake()->create('malware.exe', 50, 'application/x-msdownload'),
    ])->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_ERROR');
});

it('only lets the owner download their document', function () {
    Storage::fake('local');
    $owner = User::factory()->candidate()->create();
    Sanctum::actingAs($owner);

    $docId = $this->postJson('/api/candidate/documents', [
        'file' => UploadedFile::fake()->create('resume.pdf', 100, 'application/pdf'),
    ])->json('data.id');

    // Owner can download.
    $this->get("/api/candidate/documents/{$docId}/download")->assertOk();

    // A different candidate cannot.
    Sanctum::actingAs(User::factory()->candidate()->create());
    $this->get("/api/candidate/documents/{$docId}/download")->assertNotFound();
});
