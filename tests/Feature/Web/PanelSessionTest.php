<?php

use App\Domains\Employer\Models\EmployerProfile;
use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

/*
| One sign-in for the public site (an API token in the browser) and the panels
| (a session): PanelSessionController carries it both ways.
*/

it('trades a site token for a panel session and lands in the right panel', function (string $role, string $home) {
    $user = User::factory()->{$role}()->create();
    if ($role === 'employer') {
        EmployerProfile::factory()->create(['user_id' => $user->id]);
    }
    $token = $user->createToken('site')->plainTextToken;

    $this->post('/panel/enter', ['token' => $token, 'panel' => 'candidate'])->assertRedirect($home);

    $this->assertAuthenticatedAs($user, 'web');
    $this->get($home)->assertOk();
})->with([
    'job seeker' => ['candidate', '/account'],
    'employer' => ['employer', '/recruit'],
    'admin' => ['admin', '/admin'],
]);

it('returns to the page the visitor was after, but only inside their own panel', function () {
    $user = User::factory()->candidate()->create();
    $token = $user->createToken('site')->plainTextToken;

    $this->get('/account/tracker')->assertRedirect('/account/login');
    $this->post('/panel/enter', ['token' => $token, 'panel' => 'candidate'])->assertRedirect(url('/account/tracker'));

    auth('web')->logout();

    // Sent to the recruiters' sign-in by a link, a job seeker still ends up in their own area.
    $this->get('/recruit/applicants')->assertRedirect('/recruit/login');
    $this->post('/panel/enter', ['token' => $token, 'panel' => 'employer'])->assertRedirect('/account');
});

it('shows the sign-in form again for a token that does not work', function () {
    $this->post('/panel/enter', ['token' => 'nope', 'panel' => 'employer'])->assertRedirect('/recruit/login');
    $this->post('/panel/enter', ['panel' => 'nonsense'])->assertRedirect('/account/login');

    $user = User::factory()->candidate()->create();
    $expired = $user->createToken('site', ['*'], now()->subMinute())->plainTextToken;
    $this->post('/panel/enter', ['token' => $expired, 'panel' => 'candidate'])->assertRedirect('/account/login');

    $this->assertGuest('web');
});

it('refuses a sign-in or sign-out posted from another website', function () {
    $user = User::factory()->candidate()->create();
    $token = $user->createToken('site')->plainTextToken;

    $this->post('/panel/enter', ['token' => $token], ['Origin' => 'https://evil.example'])->assertForbidden();
    $this->assertGuest('web');

    $this->actingAs($user);
    $this->post('/panel/leave', [], ['Origin' => 'https://evil.example'])->assertForbidden();
    $this->assertAuthenticatedAs($user, 'web');
});

it('hands a signed-in panel visitor a site token, and nobody else', function () {
    $this->postJson('/panel/site-session')->assertUnauthorized();

    $user = User::factory()->candidate()->create();
    $this->actingAs($user);

    $body = $this->postJson('/panel/site-session')->assertOk()->json();

    expect($body['user']['email'])->toBe($user->email)
        ->and($body['user']['role'])->toBe('candidate')
        ->and(PersonalAccessToken::findToken($body['token'])->tokenable->is($user))->toBeTrue();

    // The token works on the API the public pages call.
    auth('web')->logout();
    $this->withToken($body['token'])->postJson('/api/auth/logout')->assertSuccessful();
});

it('ends the panel session when the site signs out', function () {
    $user = User::factory()->candidate()->create();
    $this->actingAs($user);

    $this->post('/panel/leave')->assertNoContent();
    $this->assertGuest('web');
    $this->get('/account')->assertRedirect('/account/login');

    // Harmless when there is no session.
    $this->post('/panel/leave')->assertNoContent();
});

it('lands a panel sign-out on a page that clears the site sign-in too', function () {
    $user = User::factory()->candidate()->create();
    $this->actingAs($user);

    $this->post('/account/logout')->assertRedirect('/signed-out');
    $this->assertGuest('web');

    $this->get('/signed-out')
        ->assertOk()
        ->assertSee("localStorage.removeItem('jz.session')", false)
        ->assertHeaderMissing('Set-Cookie');
});

// One panel per test: Filament boots a panel's render hooks once per application.
it('puts the bridge on each sign-in page', function (string $panel, string $path) {
    $this->get("/{$path}/login")
        ->assertOk()
        ->assertSee('action="/panel/enter"', false)
        ->assertSee('name="panel" value="'.$panel.'"', false)
        ->assertDontSee('/panel/site-session', false);
})->with([
    ['admin', 'admin'],
    ['employer', 'recruit'],
    ['candidate', 'account'],
]);

it('puts the bridge back to the site on signed-in panel pages', function () {
    $this->actingAs(User::factory()->candidate()->create());
    $this->get('/account')->assertOk()->assertSee('/panel/site-session', false)->assertDontSee('action="/panel/enter"', false);
});

it('sends someone who signs in on the wrong panel to their own', function () {
    $user = User::factory()->candidate()->create(['password' => bcrypt('secret-pass-1')]);

    Livewire\Livewire::test(App\Filament\Auth\Login::class)
        ->fillForm(['email' => $user->email, 'password' => 'secret-pass-1'])
        ->call('authenticate')
        ->assertHasNoFormErrors()
        ->assertRedirect('/account');

    $this->assertAuthenticatedAs($user, 'web');
});
