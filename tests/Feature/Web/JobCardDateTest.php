<?php

use App\Domains\Jobs\Enums\JobStatus;
use App\Domains\Jobs\Models\Hub;
use App\Domains\Jobs\Models\Job;
use Illuminate\Support\Carbon;

/**
 * A job card prints the day the job was posted, as the source gave it. "1d
 * ago" read the same for two days running and aged inside the page cache.
 */
it('shows the date a job was posted on its card, not how long ago', function () {
    Carbon::setTestNow('2026-12-30 11:00:00');

    $hub = Hub::firstOrCreate(['slug' => 'zimbabwe'], ['name' => 'Zimbabwe']);
    Job::factory()->create([
        'hub_id' => $hub->id,
        'title' => 'Information Technology Officer',
        'status' => JobStatus::Published->value,
        'published_at' => '2026-12-28 09:43:25',
        'deadline_at' => '2027-01-15 23:59:59',
    ]);

    $this->get('/zimbabwe')
        ->assertOk()
        ->assertSee('Information Technology Officer')
        ->assertSee('Posted 28 Dec 2026')
        ->assertDontSee('1d ago');
});
