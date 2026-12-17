<?php

use App\Domains\Aggregation\Scrapers\JobDetailFetcher;
use App\Domains\Jobs\Enums\EmploymentType;

it('maps source labels onto the canonical employment types', function (?string $label, ?EmploymentType $expected) {
    expect(EmploymentType::fromLabel($label))->toBe($expected);
})->with([
    ['Full Time', EmploymentType::FullTime],
    ['full-time', EmploymentType::FullTime],
    ['Part Time', EmploymentType::PartTime],
    ['Temporary', EmploymentType::Contract],
    ['Contract', EmploymentType::Contract],
    ['Graduate Trainee', EmploymentType::Internship],
    ['Industrial Attachment', EmploymentType::Internship],
    ['Whatever', null],
    ['', null],
    [null, null],
]);

it('reads category, location and type from configured selectors and tidies the category', function () {
    $page = <<<'HTML'
    <html><body>
      <h1>Accountant</h1>
      <h5><a href="/c/">Accounting &amp; Finance Jobs</a></h5>
      <ul>
        <li><i class="icon-material-outline-location-on"></i> <a href="/l/">Harare</a></li>
        <li><i class="icon-material-outline-business-center"></i> Full Time</li>
      </ul>
      <div class="single-page-section"><h3>Job Description</h3><p>Own the ledger and the month-end close for a growing group.</p></div>
    </body></html>
    HTML;

    $detail = app(JobDetailFetcher::class)->parse($page, ['detail_selectors' => [
        'category' => '//h1/following-sibling::h5[1]/a',
        'location' => "//li[i[contains(@class,'location-on')]]",
        'employmentType' => "//li[i[contains(@class,'business-center')]]",
    ]]);

    expect($detail['category'])->toBe('Accounting & Finance')
        ->and($detail['location'])->toBe('Harare')
        ->and($detail['employmentType'])->toBe('Full Time');
});
