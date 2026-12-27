<?php

use App\Domains\Aggregation\Scrapers\JobDetailFetcher;

it('resolves apply-button hrefs against the posting page', function (string $href, ?string $expected) {
    expect(JobDetailFetcher::absoluteLinkUrl($href, 'https://pri.careers-page.com/jobs/abc/'))->toBe($expected);
})->with([
    'absolute employer ATS' => ['https://acme.wd3.myworkdayjobs.com/en/job/1', 'https://acme.wd3.myworkdayjobs.com/en/job/1'],
    'root relative' => ['/jobs/apply_for_job/1/', 'https://pri.careers-page.com/jobs/apply_for_job/1/'],
    'dot-dot relative' => ['../jobs/abc/apply', 'https://pri.careers-page.com/jobs/abc/apply'],
    'protocol relative' => ['//apply.acme.test/x', 'https://apply.acme.test/x'],
    'mailto rejected' => ['mailto:hr@acme.test', null],
    'javascript rejected' => ['javascript:void(0)', null],
    'anchor rejected' => ['#job-application', null],
]);

it('takes the Apply button link from the page when a selector is configured', function () {
    $html = '<html><body><h1>Role</h1><a class="x" href="https://acme.wd3.myworkdayjobs.com/job/9">Click to Apply</a></body></html>';

    $detail = app(JobDetailFetcher::class)->parse($html, ['detail_selectors' => [
        'applyUrl' => "//a[contains(normalize-space(.),'Click to Apply')]",
    ]]);

    expect($detail['applyUrl'])->toBe('https://acme.wd3.myworkdayjobs.com/job/9');
});
