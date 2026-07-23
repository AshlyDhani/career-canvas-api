<?php

use App\Domains\Shared\Enums\Role;

it('exposes exactly the three platform roles', function () {
    expect(Role::values())->toEqualCanonicalizing(['candidate', 'employer', 'admin']);
});

it('does not allow admin to be self-assigned at registration', function () {
    expect(Role::selfAssignable())
        ->toContain('candidate', 'employer')
        ->not->toContain('admin');
});
