<?php

use App\Domains\Aggregation\Scrapers\JobDetailFetcher;

/**
 * The "open the job and read the real data" step, parsing HTML fixtures (never
 * the network). JSON-LD is trusted first; a page without it falls back to the
 * content-body heuristic.
 */
function fixture(string $name): string
{
    return file_get_contents(base_path("tests/Fixtures/Aggregation/{$name}"));
}

it('extracts full structured data from a JSON-LD JobPosting', function () {
    $detail = app(JobDetailFetcher::class)->parse(fixture('job-jsonld.html'));

    expect($detail['title'])->toBe('Accountant')
        ->and($detail['company'])->toBe('Acme Widgets')
        ->and($detail['location'])->toBe('Harare, ZW')
        ->and($detail['employmentType'])->toBe('Full-time')
        ->and($detail['salaryDisplay'])->toBe('USD 1200–1800 / month')
        ->and($detail['publishedAt'])->toBe('2026-07-20')
        ->and($detail['deadlineAt'])->toBe('2026-08-15T23:59')
        // Full description kept AS MARKUP - not the OG blurb.
        ->and($detail['description'])->toContain('qualified Accountant')
        ->and($detail['description'])->toContain('general ledger')
        ->and($detail['description'])->not->toContain('OG blurb');
});

it('prefers the full HTML body over a truncated JSON-LD summary', function () {
    // Mirrors VacancyMail: JSON-LD carries only a one-line teaser while the full
    // posting (multiple sections) lives in the page markup.
    $detail = app(JobDetailFetcher::class)->parse(fixture('job-truncated-jsonld.html'));

    // The full, multi-section description won - not the JSON-LD teaser.
    expect($detail['description'])->toContain('Duties and Responsibilities')
        ->and($detail['description'])->toContain('Qualifications and Experience')
        ->and($detail['description'])->toContain('hiring@example.test')
        // Inline ad script text is stripped, not leaked as content.
        ->and($detail['description'])->not->toContain('adsbygoogle')
        // The trailing "Similar Jobs" widget is trimmed off.
        ->and($detail['description'])->not->toContain('Similar Jobs')
        ->and($detail['description'])->not->toContain('TV Sales')
        // A bare currency with no figure is not surfaced as a salary.
        ->and($detail)->not->toHaveKey('salaryDisplay')
        ->and($detail['deadlineAt'])->toBe('Aug. 25, 2026');
});

it('keeps the source structure - headings, paragraphs and lists - as safe markup', function () {
    // Flattening a posting to plain text is what produced wall-of-text listings:
    // the newlines that carried the structure collapse to spaces once the body is
    // rendered as HTML. The body must arrive with its blocks intact.
    $detail = app(JobDetailFetcher::class)->parse(fixture('job-truncated-jsonld.html'));

    expect($detail['description'])->toContain('<h3>Duties and Responsibilities</h3>')
        ->and($detail['description'])->toStartWith('<h3>')
        // No bare newline-delimited prose left behind.
        ->and($detail['description'])->not->toContain('
');
});

it('rebuilds br-separated bullet runs as real list items', function () {
    // Sources paste bulleted blocks as one <p> full of <br>s and literal glyphs,
    // hard-wrapped mid-sentence; the wrapped tail belongs to the item above.
    $html = '<html><body><div class="job-description"><p>Requirements:<br>'
        .'&bull; Five years experience in a similar role,<br>preferably in FMCG<br>'
        .'&bull; Clean class 4 licence</p></div></body></html>';

    $detail = app(JobDetailFetcher::class)->parse($html);

    expect($detail['description'])->toContain('<ul><li>Five years experience in a similar role, preferably in FMCG</li>')
        ->and($detail['description'])->toContain('<li>Clean class 4 licence</li></ul>')
        ->and($detail['description'])->toContain('<p>Requirements:</p>');
});

it('strips scripts, styles, event handlers and unsafe links from the body', function () {
    // The body is rendered with dangerouslySetInnerHTML, so ingest is the only
    // place this can be made safe. Nothing is passed through - the markup is
    // rebuilt from an allow-list.
    $html = '<html><body><div class="job-description">'
        .'<p onclick="steal()">Apply now<img src=x onerror="alert(1)"></p>'
        .'<script>alert("xss")</script><style>body{display:none}</style>'
        .'<p><a href="javascript:alert(1)">click me</a> '
        .'<a href="https://example.com/apply">real link</a></p>'
        .'</div></body></html>';

    $body = app(JobDetailFetcher::class)->parse($html)['description'];

    expect($body)->not->toContain('onclick')
        ->and($body)->not->toContain('onerror')
        ->and($body)->not->toContain('javascript:')
        ->and($body)->not->toContain('<script')
        ->and($body)->not->toContain('<style')
        // Unsafe link dropped, its text kept; safe link survives with rel/target.
        ->and($body)->toContain('click me')
        ->and($body)->toContain('<a href="https://example.com/apply" target="_blank" rel="nofollow noreferrer">real link</a>');
});

it('paragraphs a plain-text description so text-only sources still read well', function () {
    $html = JobDetailFetcher::textToHtml('About the Role

We need an Accountant.
Start date is flexible.');

    expect($html)->toBe('<p>About the Role</p><p>We need an Accountant.<br>Start date is flexible.</p>');
});

it('falls back to the content-body heuristic when there is no JSON-LD', function () {
    $detail = app(JobDetailFetcher::class)->parse(fixture('job-heuristic.html'));

    expect($detail['title'])->toBe('Delivery Driver')          // from og:title
        ->and($detail['description'])->toContain("Class 2 driver's licence")
        ->and($detail['description'])->toContain('5 years experience');
});

it('honours per-source XPath selectors for fields JSON-LD omits', function () {
    $html = '<html><body><h1>Chef</h1><span class="deadline">2026-09-01</span>'
        .'<div class="desc">Cook great food.</div></body></html>';

    $detail = app(JobDetailFetcher::class)->parse($html, [
        'detail_selectors' => [
            'deadlineAt' => '//span[@class="deadline"]',
            'description' => '//div[@class="desc"]',
        ],
    ]);

    expect($detail['deadlineAt'])->toBe('2026-09-01')
        ->and($detail['description'])->toBe('Cook great food.');
});

it('lets a selector replace a JSON-LD field listed in selector_overrides', function () {
    $html = '<html><script type="application/ld+json">'.json_encode([
        '@context' => 'https://schema.org', '@type' => 'JobPosting', 'title' => 'Activity Manager',
        'description' => '<p>Plan and run guest activities across the ship, lead a small team and report to the cruise director.</p>',
        'hiringOrganization' => ['@type' => 'Organization', 'name' => 'The Job Board'],
    ]).'</script><dl><dt>Recruiter:</dt><dd>Princess Cruises</dd></dl></html>';

    $selectors = ['detail_selectors' => ['company' => "//dt[normalize-space()='Recruiter:']/following-sibling::dd[1]"]];
    $fetcher = app(\App\Domains\Aggregation\Scrapers\JobDetailFetcher::class);

    expect($fetcher->parse($html, $selectors)['company'])->toBe('The Job Board')
        ->and($fetcher->parse($html, $selectors + ['selector_overrides' => ['company']])['company'])->toBe('Princess Cruises');
});
