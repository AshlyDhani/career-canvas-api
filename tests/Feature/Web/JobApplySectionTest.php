<?php

use App\Domains\Jobs\Enums\JobStatus;
use App\Domains\Jobs\Models\Category;
use App\Domains\Jobs\Models\Company;
use App\Domains\Jobs\Models\Hub;
use App\Domains\Jobs\Models\Job;
use App\Domains\Web\Support\ApplyRoute;
use App\Domains\Web\Support\ApplySection;

/*
| A job page says how to apply once: the employer's "How to apply" section
| leaves the description and is printed in the apply box, laid out as it came.
*/

beforeEach(function () {
    $this->withoutVite();
    config(['site.page_cache_ttl' => 0]);
});

function applyJob(array $attributes = []): Job
{
    $job = Job::factory()->create($attributes + [
        'hub_id' => (Hub::query()->where('slug', 'zimbabwe')->first() ?? Hub::factory()->create(['slug' => 'zimbabwe', 'name' => 'Zimbabwe']))->id,
        'category_id' => Category::factory()->create()->id,
        'company_id' => Company::factory()->create(['name' => 'Acme Zimbabwe'])->id,
        'status' => JobStatus::Published->value,
        'published_at' => now()->subDay(),
        'deadline_at' => now()->addWeeks(2),
        'apply_url' => 'https://source.example/jobs/1',
        'source_url' => 'https://source.example/jobs/1',
    ]);

    // What ingest does: lift the instructions out of the description.
    $job->syncApplyRouting()->save();

    return $job;
}

/** The description column of a job page: from its "Overview" heading to the apply box. */
function overviewOf(string $html): string
{
    $from = strpos($html, '>Overview<');

    return substr($html, $from, strpos($html, 'id="apply"') - $from);
}

it('cuts a description at its apply heading, whatever the heading is made of', function (string $html, string $body, string $section) {
    expect(ApplySection::split($html))->toBe([$body, $section]);
})->with([
    'a heading tag, repeated by the employer' => [
        '<p>Duties</p><h3>How to Apply</h3><p>HOW TO APPLY</p><p>Email hr@acme.co.zw</p><p>The Head<br>P.O. Box 377</p>',
        '<p>Duties</p>',
        '<p>Email hr@acme.co.zw</p><p>The Head<br>P.O. Box 377</p>',
    ],
    'a bold line at the top of a paragraph' => [
        '<p>Duties</p><p><strong>TO APPLY</strong><br> Send a CV to hr@acme.co.zw<br> Only shortlisted candidates are contacted</p>',
        '<p>Duties</p>',
        '<p>Send a CV to hr@acme.co.zw<br> Only shortlisted candidates are contacted</p>',
    ],
    'a line in the middle of a paragraph' => [
        '<p>Duties<br>More duties<br>Application procedure:<br>Email hr@acme.co.zw</p><ul><li>CV</li><li>Certificates</li></ul>',
        '<p>Duties<br>More duties</p>',
        '<p>Email hr@acme.co.zw</p><ul><li>CV</li><li>Certificates</li></ul>',
    ],
]);

it('leaves a description without an apply heading alone', function () {
    $html = '<p>Applications should be sent to the manager.</p><ul><li>How to apply</li></ul>';

    expect(ApplySection::split($html))->toBe([$html, null]);
});

it('gives what follows the next heading back to the description', function () {
    [$body, $section] = ApplySection::split(
        '<p>Duties</p><h3>How to Apply</h3><p>Email hr@acme.co.zw</p><p><strong>Closing date</strong></p><p>Friday</p>'
        .'<h3>Requirements</h3><ul><li>A degree</li></ul><h3>share this post</h3><ul><li></li><li></li></ul>'
    );

    // "Closing date" is about applying; "Requirements" is not; a heading over nothing goes.
    expect($section)->toBe('<p>Email hr@acme.co.zw</p><p><strong>Closing date</strong></p><p>Friday</p>')
        ->and($body)->toBe('<p>Duties</p><h3>Requirements</h3><ul><li>A degree</li></ul>');
});

it('says how to apply once on a job page, in the apply box, with its layout', function () {
    $job = applyJob([
        'title' => 'Systems Engineer',
        'description' => '<h3>Duties</h3><p>Run the systems.</p><h3>How to Apply</h3><p>How to Apply</p>'
            .'<p>Applications should be addressed to:</p><p>The Head: Corporate Services<br>25 Samora Machel Avenue<br>Harare</p>'
            .'<p>OR email: recruitment@acme.co.zw</p>',
    ]);

    $html = $this->get('/jobs/'.$job->slug)->assertOk()->getContent();
    $box = substr($html, strpos($html, 'id="apply"'));

    expect(overviewOf($html))->toContain('Run the systems.')
        ->and(overviewOf($html))->not->toContain('How to Apply')
        ->and(overviewOf($html))->not->toContain('Samora Machel Avenue')
        ->and(substr_count($box, 'Samora Machel Avenue'))->toBe(1)
        ->and($box)->toContain('<p>The Head: Corporate Services<br>25 Samora Machel Avenue<br>Harare</p>')
        ->and($box)->toContain('mailto:recruitment@acme.co.zw')
        ->and($box)->not->toContain('data-test="apply-advert"');
});

it('links to the advert when the instructions give nothing to write to or open', function () {
    $hidden = ApplyRoute::for(applyJob([
        'description' => '<p>Duties</p><h3>How to Apply</h3><p>Send your CV to [email&#160;protected] by Friday, or click the Apply button.</p>',
        'apply_url' => 'https://source.example/jobs/1/apply',
    ]));

    expect($hidden->method)->toBe('instructions')
        ->and($hidden->advertUrl)->toBe('https://source.example/jobs/1/apply')
        ->and($hidden->advertLabel('https://source.example/jobs/1'))->toBe('View the original advert')
        ->and($hidden->html)->toContain('the email address on the original advert')
        ->and($hidden->html)->not->toContain('protected');

    $phone = ApplyRoute::for(applyJob(['description' => '<p>Duties</p><h3>How to Apply</h3><p>Send your CV on WhatsApp to +263 71 845 0530</p>']));

    expect($phone->advertUrl)->toBeNull();
});

it('drops an apply heading that only repeats the Apply button', function () {
    $job = applyJob([
        'title' => 'Network Specialist',
        'description' => '<p>Keep the network up.</p><h3>How to Apply</h3><p>Click to Apply</p>',
    ]);

    $apply = ApplyRoute::for($job);

    expect($apply->method)->toBe('external')
        ->and($apply->description)->toBe('<p>Keep the network up.</p>');

    $overview = overviewOf($this->get('/jobs/'.$job->slug)->assertOk()->getContent());

    expect($overview)->toContain('Keep the network up.')
        ->and($overview)->not->toContain('Click to Apply')
        ->and($overview)->not->toContain('How to Apply');
});

it('shows instructions an admin typed in place of the section', function () {
    $job = applyJob(['description' => '<p>Duties</p><h3>How to Apply</h3><p>Email old@acme.co.zw</p>']);
    $job->update(['application_instructions' => "Email new@acme.co.zw\n\nBring:\n- Your CV\n- Certified certificates"]);

    $apply = ApplyRoute::for($job->fresh());

    expect($apply->html)->toBe('<p>Email new@acme.co.zw</p><p>Bring:</p><ul><li>Your CV</li><li>Certified certificates</li></ul>')
        ->and($apply->description)->toBe('<p>Duties</p>')
        ->and($apply->emails)->toBe(['new@acme.co.zw']);
});

it('keeps the whole description on a closed job', function () {
    $job = applyJob([
        'description' => '<p>Duties</p><h3>How to Apply</h3><p>Email hr@acme.co.zw</p>',
        'deadline_at' => now()->subDay(),
    ]);

    expect(ApplyRoute::for($job)->description)->toContain('Email hr@acme.co.zw');
});
