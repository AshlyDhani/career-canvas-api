<?php

use App\Domains\Candidate\Enums\ApplicationStatus;
use App\Domains\Candidate\Enums\CvVisibility;
use App\Domains\Candidate\Enums\Hub;
use App\Domains\Candidate\Enums\JobSource;

it('exposes the full application pipeline in order', function () {
    expect(ApplicationStatus::values())
        ->toBe(['saved', 'applied', 'interview', 'offer', 'rejected']);

    expect(ApplicationStatus::Saved->order())->toBeLessThan(ApplicationStatus::Rejected->order());
});

it('only reveals identity for a visible CV', function () {
    expect(CvVisibility::Visible->revealsIdentity())->toBeTrue()
        ->and(CvVisibility::Anonymous->revealsIdentity())->toBeFalse()
        ->and(CvVisibility::Hidden->revealsIdentity())->toBeFalse();

    // Only visible + anonymous are ever shown to non-owners.
    expect(CvVisibility::Visible->isPublic())->toBeTrue()
        ->and(CvVisibility::Anonymous->isPublic())->toBeTrue()
        ->and(CvVisibility::Hidden->isPublic())->toBeFalse();
});

it('mirrors exactly the three fixed hubs', function () {
    expect(Hub::values())->toEqualCanonicalizing(['zimbabwe', 'cruise-ship', 'remote']);
});

it('references both aggregated listings and direct posts', function () {
    // listing → job_listings (Stream A), post → job_posts (Stream C).
    expect(JobSource::values())->toEqualCanonicalizing(['listing', 'post']);
});
