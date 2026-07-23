<?php

use App\Domains\Aggregation\Models\RawListing;
use App\Domains\Aggregation\Models\Source;
use App\Domains\Aggregation\Services\ListingExpiry;
use App\Domains\Jobs\Enums\JobStatus;
use App\Domains\Jobs\Models\Job;

/** Link a job to a source as if A2 had promoted it. */
function stagePromoted(Job $job): RawListing
{
    return RawListing::factory()->create([
        'source_id' => Source::factory(),
        'job_listing_id' => $job->id,
        'status' => 'promoted',
    ]);
}

it('expires aggregated listings whose deadline has passed', function () {
    $stale = Job::factory()->create([
        'status' => JobStatus::Published->value,
        'deadline_at' => now()->subDay(),
    ]);
    stagePromoted($stale);

    $expired = app(ListingExpiry::class)->sweep();

    expect($expired)->toBe(1)
        ->and($stale->fresh()->status)->toBe(JobStatus::Expired);
});

it('leaves aggregated listings with a future deadline published', function () {
    $fresh = Job::factory()->create([
        'status' => JobStatus::Published->value,
        'deadline_at' => now()->addWeek(),
    ]);
    stagePromoted($fresh);

    app(ListingExpiry::class)->sweep();

    expect($fresh->fresh()->status)->toBe(JobStatus::Published);
});

it('never touches direct listings A2 did not promote', function () {
    // A Stream A/C direct post, past deadline, with NO raw_listings back-link.
    $direct = Job::factory()->create([
        'status' => JobStatus::Published->value,
        'deadline_at' => now()->subDay(),
        'source_name' => 'Direct',
    ]);

    $expired = app(ListingExpiry::class)->sweep();

    expect($expired)->toBe(0)
        ->and($direct->fresh()->status)->toBe(JobStatus::Published);
});
