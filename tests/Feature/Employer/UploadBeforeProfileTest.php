<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/*
| The company form offers the logo uploader while the profile is being created,
| so the upload has to work before a profile exists.
*/

it('lets a new employer upload a logo first and create the profile with it', function () {
    Storage::fake('public', ['url' => 'http://api.test/storage']);
    $user = User::factory()->employer()->create();
    Sanctum::actingAs($user);

    $logo = $this->post('/api/employer/uploads', ['kind' => 'logo', 'file' => UploadedFile::fake()->image('logo.png', 200, 200)], ['Accept' => 'application/json'])
        ->assertCreated()->json('data');

    expect($logo['url'])->toContain("/employers/u{$user->id}/logo/");

    $this->postJson('/api/employer/profile', ['company_name' => 'Fresh Start Ltd', 'logo_url' => $logo['url']])
        ->assertCreated()
        ->assertJsonPath('data.logo_url', $logo['url']);
});

it('still keeps uploads to signed-in employers', function () {
    $file = ['kind' => 'logo', 'file' => UploadedFile::fake()->image('logo.png', 200, 200)];

    $this->post('/api/employer/uploads', $file, ['Accept' => 'application/json'])->assertUnauthorized();

    Sanctum::actingAs(User::factory()->create());
    $this->post('/api/employer/uploads', $file, ['Accept' => 'application/json'])->assertForbidden();
});
