<?php

use App\Domains\Aggregation\Enums\RawListingStatus;
use App\Domains\Aggregation\Models\RawListing;
use App\Domains\Aggregation\Models\Source;
use App\Domains\Aggregation\Scrapers\ScraperFactory;
use App\Domains\Aggregation\Scrapers\SourceScraper;
use App\Domains\Aggregation\Services\SourceIngestor;
use App\Domains\Aggregation\Support\NormalizedListing;
use App\Domains\Candidate\Models\ApplicationTracker;
use App\Domains\Candidate\Models\SavedJob;
use App\Domains\Jobs\Models\Job;
use App\Domains\Jobs\Models\JobEligibilityLabel;
use App\Domains\Jobs\Models\JobTag;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;

/** Make the scraper for every source return exactly these listings. */
function scraperReturning(NormalizedListing ...$listings): void
{
    $scraper = new class($listings) implements SourceScraper
    {
        public function __construct(private array $listings) {}

        public function fetch(Source $source): array
        {
            return $this->listings;
        }
    };

    $factory = Mockery::mock(ScraperFactory::class);
    $factory->shouldReceive('for')->andReturn($scraper);
    app()->instance(ScraperFactory::class, $factory);
    app()->forgetInstance(SourceIngestor::class);
}

it('keeps closed listings for three months', function () {
    expect(Job::CLOSED_RETENTION_DAYS)->toBe(90);
});

it('keeps a closed listing visible inside the retention window, marked closed and listed last', function () {
    $open = Job::factory()->create();
    $recent = Job::factory()->expired()->create(['deadline_at' => now()->subDays(75)]);

    $this->getJson("/api/jobs/{$recent->slug}")
        ->assertOk()
        ->assertJsonPath('data.is_closed', true);

    $this->getJson("/api/jobs/{$open->slug}")
        ->assertOk()
        ->assertJsonPath('data.is_closed', false);

    // Visible in the list too, but marked closed and placed after the open job.
    $this->getJson('/api/jobs')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.slug', $open->slug)
        ->assertJsonPath('data.0.is_closed', false)
        ->assertJsonPath('data.1.slug', $recent->slug)
        ->assertJsonPath('data.1.is_closed', true);
});

it('stops serving a listing once it has been closed for more than 90 days', function () {
    $old = Job::factory()->expired()->create(['deadline_at' => now()->subDays(95)]);

    $this->getJson("/api/jobs/{$old->slug}")->assertNotFound();
});

it('drops a listing from lists once it has been closed for more than 90 days', function () {
    Job::factory()->create();
    Job::factory()->expired()->create(['deadline_at' => now()->subDays(95)]);

    $this->getJson('/api/jobs')->assertOk()->assertJsonCount(1, 'data');
});

it('purges only listings closed for more than 90 days', function () {
    $open = Job::factory()->create();
    $noDeadline = Job::factory()->create(['deadline_at' => null]);
    $recent = Job::factory()->expired()->create(['deadline_at' => now()->subDays(89)]);
    $old = Job::factory()->expired()->create(['deadline_at' => now()->subDays(91)]);
    // Marked expired by the source sweep, with no closing date of its own.
    $sweptLongAgo = Job::factory()->expired()->create(['deadline_at' => null]);
    Job::whereKey($sweptLongAgo->id)->update(['updated_at' => now()->subDays(120)]);
    $sweptRecently = Job::factory()->expired()->create(['deadline_at' => null]);

    $this->artisan('jobs:purge-expired')->assertSuccessful();

    expect(Job::pluck('id')->sort()->values()->all())
        ->toBe(collect([$open->id, $noDeadline->id, $recent->id, $sweptRecently->id])->sort()->values()->all())
        ->and(Job::find($old->id))->toBeNull()
        ->and(Job::find($sweptLongAgo->id))->toBeNull();
});

it('changes nothing on a purge dry run', function () {
    $old = Job::factory()->expired()->create(['deadline_at' => now()->subDays(200)]);

    $this->artisan('jobs:purge-expired --dry-run')
        ->expectsOutputToContain($old->slug)
        ->assertSuccessful();

    expect(Job::find($old->id))->not->toBeNull();
});

it('cleans up everything that pointed at a purged listing', function () {
    $old = Job::factory()->expired()->create(['deadline_at' => now()->subDays(100)]);
    $kept = Job::factory()->create();

    JobTag::factory()->create(['job_listing_id' => $old->id]);
    JobEligibilityLabel::factory()->create(['job_listing_id' => $old->id]);
    $keptTag = JobTag::factory()->create(['job_listing_id' => $kept->id]);

    SavedJob::factory()->create(['job_id' => $old->id]);
    $keptSave = SavedJob::factory()->create(['job_id' => $kept->id]);

    $tracked = ApplicationTracker::factory()->create(['job_id' => $old->id, 'job_title' => 'Old Role']);

    $raw = RawListing::factory()->create([
        'status' => RawListingStatus::Promoted->value,
        'job_listing_id' => $old->id,
    ]);

    $this->artisan('jobs:purge-expired')->assertSuccessful();

    expect(Job::find($old->id))->toBeNull()
        ->and(JobTag::where('job_listing_id', $old->id)->count())->toBe(0)
        ->and(JobEligibilityLabel::where('job_listing_id', $old->id)->count())->toBe(0)
        ->and(JobTag::find($keptTag->id))->not->toBeNull()
        ->and(SavedJob::where('job_id', $old->id)->count())->toBe(0)
        ->and(SavedJob::find($keptSave->id))->not->toBeNull();

    // The candidate keeps their own record of the application, without a dead link.
    $tracked->refresh();
    expect($tracked->job_title)->toBe('Old Role')
        ->and($tracked->job_id)->toBeNull()
        ->and($tracked->job_url)->toBeNull();

    // The staging row stays as a tombstone so a re-scrape cannot bring the job back.
    $raw->refresh();
    expect($raw->status)->toBe(RawListingStatus::Purged)
        ->and($raw->job_listing_id)->toBeNull()
        ->and($raw->purged_at)->not->toBeNull();
});

it('does not resurrect a purged job that the source still lists', function () {
    $source = Source::factory()->create(['config' => ['fetch_detail' => false]]);
    $listing = new NormalizedListing(
        title: 'Workshop Foreman',
        company: 'Acme Motors',
        location: 'Harare',
        url: 'https://source.test/jobs/workshop-foreman',
    );

    scraperReturning($listing);
    app(SourceIngestor::class)->run($source);
    expect(Job::count())->toBe(1);

    // The advert lapses and sits closed past the retention window.
    Job::query()->update(['status' => 'expired', 'deadline_at' => now()->subDays(95)]);
    $this->artisan('jobs:purge-expired')->assertSuccessful();
    expect(Job::count())->toBe(0);

    // The source never took the old advert down: the next scrape must skip it.
    $run = app(SourceIngestor::class)->run($source);

    expect(Job::count())->toBe(0)
        ->and($run->listings_created)->toBe(0)
        ->and($run->listings_duplicated)->toBe(1)
        ->and(RawListing::where('status', RawListingStatus::Purged->value)->count())->toBe(1);
});

it('brings a purged job back when the source advertises it afresh', function () {
    $source = Source::factory()->create(['config' => ['fetch_detail' => false]]);
    $advert = fn (?Carbon $deadline = null) => new NormalizedListing(
        title: 'Workshop Foreman',
        company: 'Acme Motors',
        location: 'Harare',
        url: 'https://source.test/jobs/workshop-foreman',
        deadlineAt: $deadline,
    );

    scraperReturning($advert());
    app(SourceIngestor::class)->run($source);
    Job::query()->update(['status' => 'expired', 'deadline_at' => now()->subDays(95)]);
    $this->artisan('jobs:purge-expired')->assertSuccessful();
    expect(Job::count())->toBe(0);

    scraperReturning($advert(now()->addDays(14)));
    $run = app(SourceIngestor::class)->run($source);

    expect($run->listings_created)->toBe(1)
        ->and(Job::published()->count())->toBe(1)
        ->and(RawListing::where('status', RawListingStatus::Purged->value)->count())->toBe(0)
        ->and(RawListing::where('status', RawListingStatus::Promoted->value)->count())->toBe(1);
});

it('runs the purge every day from the scheduler', function () {
    $commands = collect(app(Schedule::class)->events())->map(fn ($event) => $event->command);

    expect($commands->contains(fn ($command) => str_contains((string) $command, 'jobs:purge-expired')))->toBeTrue()
        ->and($commands->contains(fn ($command) => str_contains((string) $command, 'jobs:send-it-alerts')))->toBeTrue();
});
