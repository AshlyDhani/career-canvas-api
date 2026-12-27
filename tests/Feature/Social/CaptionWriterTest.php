<?php

use App\Domains\Employer\Models\JobPost;
use App\Domains\Jobs\Models\Category;
use App\Domains\Jobs\Models\Company;
use App\Domains\Jobs\Models\Location;
use App\Domains\Social\Models\SocialPost;
use App\Domains\Social\Services\CaptionWriter;
use App\Domains\Social\Services\SocialPlanner;

require_once __DIR__.'/SocialHelpers.php';

beforeEach(function () {
    socialSetUp();
    $this->writer = app(CaptionWriter::class);
    $this->job = socialJob([
        'title' => 'Senior Accountant',
        'slug' => 'senior-accountant-1',
        'company_id' => Company::factory()->create(['name' => 'Delta Beverages'])->id,
        'category_id' => Category::factory()->create(['name' => 'Accounting & Finance'])->id,
        'location_id' => Location::factory()->create(['name' => 'Harare'])->id,
        'location_label' => 'Harare, Zimbabwe',
        'salary_display' => 'USD 1,200 per month',
        'deadline_at' => '2026-12-05 12:00:00',
        'source_name' => 'Vacancy Mail',
    ]);
});

it('carries the title, employer, place, salary, deadline, tagged link, credit and hashtags', function () {
    foreach (range(0, CaptionWriter::PATTERNS - 1) as $variant) {
        $caption = $this->writer->write($this->job, SocialPost::FACEBOOK, $variant);

        expect($caption)
            ->toContain('Senior Accountant')
            ->toContain('Delta Beverages')
            ->toContain('Harare')
            ->toContain('USD 1,200 per month')
            ->toContain('5 December 2026')
            ->toContain('/jobs/senior-accountant-1?utm_source=facebook&utm_medium=social&utm_campaign=job-flyers')
            ->toContain('Listed via Vacancy Mail')
            ->toContain('#ZimbabweJobs')
            ->toContain('#AccountingFinance')
            ->toContain('#Harare')
            ->not->toContain("\u{2014}");

        $tags = preg_match_all('/#\w+/', $caption);
        expect($tags)->toBeGreaterThanOrEqual(3)->toBeLessThanOrEqual(5);
    }
});

it('words every pattern differently', function () {
    $openings = collect(range(0, CaptionWriter::PATTERNS - 1))
        ->map(fn (int $variant) => strtok($this->writer->write($this->job, SocialPost::FACEBOOK, $variant), "\n"));

    expect($openings->unique())->toHaveCount(CaptionWriter::PATTERNS)
        ->and($this->writer->write($this->job, SocialPost::FACEBOOK, CaptionWriter::PATTERNS))
        ->toBe($this->writer->write($this->job, SocialPost::FACEBOOK, 0));
});

it('never gives two posts in a row the same wording in a planned day', function () {
    foreach (range(1, 8) as $n) {
        socialJobIn("Field {$n}", ['title' => 'Clerk']);
    }

    app(SocialPlanner::class)->planPlatform(SocialPost::FACEBOOK);

    $openings = SocialPost::query()->where('platform', SocialPost::FACEBOOK)->orderBy('scheduled_for')->get()
        ->map(fn (SocialPost $post) => preg_replace('/\b(at|in|with) .*/', '', strtok($post->caption, "\n")))
        ->values();

    expect($openings)->toHaveCount(8);
    foreach (range(1, 7) as $i) {
        expect($openings[$i])->not->toBe($openings[$i - 1]);
    }
});

it('tags the link with the platform it is posted on', function () {
    expect($this->writer->write($this->job, SocialPost::LINKEDIN))->toContain('utm_source=linkedin');
});

it('gives no source credit to a job the employer posted on the site', function () {
    $post = JobPost::factory()->create();
    $this->job->update(['job_post_id' => $post->id, 'source_name' => 'Direct']);

    expect($this->writer->write($this->job->fresh(), SocialPost::FACEBOOK))->not->toContain('Listed via');
});

it('leaves out what is not known and uses hub hashtags', function () {
    $remote = socialJob(['title' => 'Support Engineer', 'salary_display' => null, 'deadline_at' => null, 'source_name' => 'We Work Remotely'], 'remote');
    $cruise = socialJob(['title' => 'Deck Steward'], 'cruise');

    $caption = $this->writer->write($remote, SocialPost::FACEBOOK, 0);

    expect($caption)
        ->toContain('#RemoteJobs')
        ->toContain('Listed via We Work Remotely')
        ->not->toContain('Salary:')
        ->not->toContain('Apply by:')
        ->and($this->writer->write($cruise, SocialPost::FACEBOOK, 2))->toContain('#CruiseShipJobs');
});

it('replaces a long dash from the listing with a hyphen', function () {
    $this->job->update(['title' => "Accountant \u{2014} Harare Branch"]);

    expect($this->writer->write($this->job->fresh(), SocialPost::FACEBOOK))
        ->toContain('Accountant - Harare Branch')
        ->not->toContain("\u{2014}");
});
