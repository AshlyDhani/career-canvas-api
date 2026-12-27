<?php

use App\Domains\Shared\Enums\Role;

it('exposes exactly the four platform roles', function () {
    expect(Role::values())->toEqualCanonicalizing(['candidate', 'employer', 'advertiser', 'admin']);
});

it('does not allow admin to be self-assigned at registration', function () {
    // An advertiser account is made by booking an advert (or in the advertiser
    // panel), never picked on the site's own sign-up form.
    expect(Role::selfAssignable())
        ->toContain('candidate', 'employer')
        ->not->toContain('admin')
        ->not->toContain('advertiser');
});
