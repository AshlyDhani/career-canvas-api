<?php

use App\Domains\Jobs\Support\ApplicationInstructions;

it('lifts the block that follows a How to Apply heading', function () {
    $description = implode("\n", [
        'Duties and Responsibilities',
        'Keep the ledgers.',
        '',
        'How to Apply',
        '',
        'Send your CV & Cover Letter to:',
        'Email: birrecruitment@example.co.zw',
        'Closing Date: 30 July 2026.',
    ]);

    expect(ApplicationInstructions::extract($description))->toBe(
        "Send your CV & Cover Letter to:\nEmail: birrecruitment@example.co.zw\nClosing Date: 30 July 2026."
    );
});

it('skips a heading the source repeated', function () {
    // VacancyMail emits the heading twice, sometimes followed by a second one.
    $description = "Duties\n\nHow to Apply\n\nHow to Apply\n\nApplication Process\n\nEmail hr@example.com";

    expect(ApplicationInstructions::extract($description))->toBe('Email hr@example.com');
});

it('recognises the other headings sources use', function (string $heading) {
    $description = "Duties\n\n{$heading}\n\nEmail hr@example.com";

    expect(ApplicationInstructions::extract($description))->toBe('Email hr@example.com');
})->with(['How to Apply', 'HOW TO APPLY', 'To Apply:', '**Application Process**', 'Method of Application']);

it('returns null when the block is only a click-through', function (string $body) {
    expect(ApplicationInstructions::extract("Duties\n\nHow to Apply\n\n{$body}"))->toBeNull();
})->with(['Click to Apply', 'Please click here to apply online today', 'Visit the careers portal to apply']);

it('keeps a short block when it carries something actionable', function () {
    // Shorter than the prose threshold, but an address is the whole point.
    expect(ApplicationInstructions::extract("D\n\nHow to Apply\n\nEmail: hr@x.co.zw"))
        ->toBe('Email: hr@x.co.zw');

    expect(ApplicationInstructions::extract("D\n\nTo Apply\n\nCall +263 77 123 4567"))
        ->toBe('Call +263 77 123 4567');
});

it('reads an employer post written as HTML', function () {
    $description = '<p>Duties</p><h3>How to Apply</h3><p>Email <b>jobs@acme.io</b> by 5 May</p>';

    expect(ApplicationInstructions::extract($description))->toBe('Email jobs@acme.io by 5 May');
});

it('returns null when there is no apply section at all', function () {
    expect(ApplicationInstructions::extract('Just a description of the role.'))->toBeNull();
    expect(ApplicationInstructions::extract(null))->toBeNull();
    expect(ApplicationInstructions::extract(''))->toBeNull();
});

it('does not mistake prose beginning with "Applications" for a heading', function () {
    // The heading test requires a whole short line, so this stays body copy -
    // and with no heading above it, there is nothing to extract.
    $description = 'Applications should be sent to the Human Resources Department via email.';

    expect(ApplicationInstructions::extract($description))->toBeNull();
});

it('caps a runaway block', function () {
    $description = "How to Apply\n\n".str_repeat('a', 5000);

    expect(mb_strlen(ApplicationInstructions::extract($description)))->toBeLessThanOrEqual(2000);
});
