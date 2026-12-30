<?php

use App\Domains\Aggregation\Models\Source;
use App\Domains\Aggregation\Services\JobIngestionService;
use App\Domains\Aggregation\Support\NormalizedListing;
use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Employer\Models\JobPost;
use App\Domains\Jobs\Models\Category;
use App\Domains\Jobs\Models\Job;
use App\Domains\Jobs\Support\CategoryTaxonomy;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

/** An employer with a profile, signed in. */
function taxonomyEmployer(): EmployerProfile
{
    $user = User::factory()->employer()->create();
    $profile = EmployerProfile::factory()->create(['user_id' => $user->id]);
    Sanctum::actingAs($user);

    return $profile;
}

/*
|--------------------------------------------------------------------------
| The fixed list
|--------------------------------------------------------------------------
*/

it('starts every install with exactly the fixed categories, in order', function () {
    expect(Category::orderBy('position')->pluck('slug')->all())->toBe(CategoryTaxonomy::slugs())
        ->and(Category::orderBy('position')->pluck('name')->all())->toBe(CategoryTaxonomy::names());
});

it('serves the fixed categories from the public API', function () {
    $slugs = collect($this->getJson('/api/categories')->assertOk()->json('data'))->pluck('slug');

    expect($slugs->all())->toContain('technology', 'accounting-finance', 'general-other')
        ->and($slugs->diff(CategoryTaxonomy::slugs())->all())->toBe([]);
});

/*
|--------------------------------------------------------------------------
| Ingestion
|--------------------------------------------------------------------------
*/

it('files a scraped job under a fixed category and never creates one', function () {
    $source = Source::factory()->create();
    $before = Category::count();

    ['job' => $job] = app(JobIngestionService::class)->upsert($source, new NormalizedListing(
        title: 'Truck Driver',
        company: 'Acme Haulage',
        location: 'Bulawayo',
        url: 'https://source.test/jobs/truck-driver',
        description: '<p>Class 2 licence and a clean defensive driving certificate.</p>',
        category: 'Driving Jobs In Zimbabwe 2026',
    ));

    expect($job->category->slug)->toBe('transport-logistics')
        ->and($job->source_category)->toBe('Driving Jobs In Zimbabwe 2026')
        ->and(Category::count())->toBe($before)
        ->and(Category::where('name', 'Driving Jobs In Zimbabwe 2026')->exists())->toBeFalse();
});

it('re-files a scraped job when a later scrape changes what it is', function () {
    $source = Source::factory()->create();
    $listing = fn (string $category) => new NormalizedListing(
        title: 'Branch Supervisor',
        company: 'Acme',
        location: 'Harare',
        url: 'https://source.test/jobs/branch-supervisor',
        category: $category,
    );

    ['job' => $job] = app(JobIngestionService::class)->upsert($source, $listing('Banking'));
    expect($job->category->slug)->toBe('banking-insurance');

    ['job' => $again, 'created' => $created] = app(JobIngestionService::class)->upsert($source, $listing('Retail'));
    expect($created)->toBeFalse()
        ->and($again->id)->toBe($job->id)
        ->and($again->fresh()->category->slug)->toBe('retail');
});

it('puts a scraped job nobody can place in the catch-all', function () {
    $source = Source::factory()->create();

    ['job' => $job] = app(JobIngestionService::class)->upsert($source, new NormalizedListing(
        title: 'Current Openings',
        company: 'Acme',
        url: 'https://source.test/jobs/current-openings',
    ));

    expect($job->category->slug)->toBe(CategoryTaxonomy::FALLBACK);
});

/*
|--------------------------------------------------------------------------
| jobs:recategorize
|--------------------------------------------------------------------------
*/

it('merges duplicate legacy categories into the fixed list and deletes them', function () {
    $ict = Category::factory()->create(['name' => 'Ict & Computer', 'slug' => 'ict-computer']);
    $it = Category::factory()->create(['name' => 'Information Technology', 'slug' => 'information-technology']);
    $wrong = Category::factory()->create(['name' => 'Agriculture, Farming', 'slug' => 'agriculture-farming']);

    $a = Job::factory()->create(['title' => 'Systems Administrator', 'category_id' => $ict->id]);
    // A vague title: the source label is believed because the advert reads like one.
    $b = Job::factory()->create([
        'title' => 'Team Member',
        'category_id' => $it->id,
        'description' => 'Look after our servers and network, write SQL and Python, and support our software on Linux.',
    ]);
    // The source filed it wrongly: the title decides.
    $c = Job::factory()->create(['title' => 'Boilermakers & Welders', 'category_id' => $wrong->id]);
    // Nothing to go on but the title.
    $d = Job::factory()->create(['title' => 'Accounts Clerk', 'category_id' => null]);
    // Closed listings are re-filed too.
    $e = Job::factory()->expired()->create(['title' => 'Registered Nurse', 'category_id' => null]);

    $this->artisan('jobs:recategorize')->assertSuccessful();

    expect($a->fresh()->category->slug)->toBe('technology')
        ->and($b->fresh()->category->slug)->toBe('technology')
        ->and($c->fresh()->category->slug)->toBe('skilled-trades')
        ->and($d->fresh()->category->slug)->toBe('accounting-finance')
        ->and($e->fresh()->category->slug)->toBe('healthcare-medical')
        ->and(Category::pluck('slug')->sort()->values()->all())
        ->toBe(collect(CategoryTaxonomy::slugs())->sort()->values()->all())
        ->and(Job::whereNull('category_id')->count())->toBe(0);

    // The search text follows the new category name.
    expect($d->fresh()->search_document)->toContain('Accounting & Finance');
});

it('never shows a category outside the fixed list, and clears it away on the schedule', function () {
    // As left on the live site by a copy of the old code: a source's own label made into a category.
    $old = Category::factory()->create(['name' => 'ICT & Technology', 'slug' => 'ict-technology']);
    $inOld = Job::factory()->create(['title' => 'IT Graduate Trainee', 'category_id' => $old->id, 'source_category' => 'ICT & Technology']);
    // Filed there by hand: its category is going, so it is read again too.
    $locked = Job::factory()->create(['title' => 'Registered Nurse', 'category_id' => $old->id, 'category_locked' => true]);
    $elsewhere = Job::factory()->create(['title' => 'Accounts Clerk', 'category_id' => Category::where('slug', 'legal')->value('id'), 'category_locked' => true]);

    // Until it is cleared: not on the pages, not in the API, not a choice in the alerts dialog.
    expect(app(\App\Domains\Web\Support\SiteData::class)->categories()->pluck('slug')->all())->toBe(CategoryTaxonomy::slugs());
    expect(collect($this->getJson('/api/categories')->assertOk()->json('data'))->pluck('slug')->all())->not->toContain('ict-technology');
    $this->get('/categories')->assertOk()->assertDontSee('ICT &amp; Technology', false);
    // The old site-wide address goes to the category that replaced it, though the old row is still there.
    $this->get('/jobs/category/ict-technology')->assertRedirect('/zimbabwe/category/technology');

    $task = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
        ->first(fn ($event) => $event->description === 'jobs:retire-legacy-categories');
    expect($task)->not->toBeNull();
    $task->run(app());

    expect(Category::where('slug', 'ict-technology')->exists())->toBeFalse()
        ->and($inOld->fresh()->category->slug)->toBe('technology')
        ->and($locked->fresh()->category->slug)->toBe('healthcare-medical')
        // A listing filed by hand under a fixed category is not touched.
        ->and($elsewhere->fresh()->category->slug)->toBe('legal')
        ->and($elsewhere->fresh()->category_locked)->toBeTrue()
        ->and(app(\App\Domains\Jobs\Services\CategoryAssigner::class)->retireLegacy())->toBe(['moved' => 0, 'removed' => 0]);

    // With the row gone, its hub address moves to the fixed category as well.
    $this->get('/zimbabwe/category/ict-technology')->assertRedirect('/zimbabwe/category/technology');
});

it('settles: a second run moves nothing', function () {
    $legacy = Category::factory()->create(['name' => 'Engineering Jobs', 'slug' => 'engineering-jobs']);
    Job::factory()->count(3)->create(['category_id' => $legacy->id]);
    Job::factory()->create(['title' => 'Vacancy', 'category_id' => null, 'description' => 'Apply now.']);

    $this->artisan('jobs:recategorize')->assertSuccessful();
    $filed = Job::orderBy('id')->pluck('category_id')->all();

    $this->artisan('jobs:recategorize')
        ->expectsOutputToContain('Moved 0 of 4')
        ->assertSuccessful();

    expect(Job::orderBy('id')->pluck('category_id')->all())->toBe($filed);
});

it('writes nothing on a recategorize dry run', function () {
    $legacy = Category::factory()->create(['name' => 'Ict & Computer', 'slug' => 'ict-computer']);
    $job = Job::factory()->create(['title' => 'Systems Administrator', 'category_id' => $legacy->id]);

    $this->artisan('jobs:recategorize --dry-run')
        ->expectsOutputToContain('1 of 1 listing(s) would move')
        ->assertSuccessful();

    expect($job->fresh()->category_id)->toBe($legacy->id)
        ->and(Category::find($legacy->id))->not->toBeNull();
});

/*
|--------------------------------------------------------------------------
| Employer posts
|--------------------------------------------------------------------------
*/

it('rejects an employer post with a category that is not on the list', function () {
    taxonomyEmployer();

    $this->postJson('/api/employer/job-posts', [
        'title' => 'Senior Backend Engineer',
        'description' => 'Build the platform API.',
        'employment_type' => 'full_time',
        'hub' => 'zimbabwe',
        'category' => 'Underwater Basket Weaving',
    ])->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_ERROR');

    expect(JobPost::count())->toBe(0);
});

it('accepts an old category label on an employer post and stores the fixed name', function () {
    taxonomyEmployer();

    $this->postJson('/api/employer/job-posts', [
        'title' => 'Senior Backend Engineer',
        'description' => 'Build the platform API.',
        'employment_type' => 'full_time',
        'hub' => 'zimbabwe',
        'category' => 'Information Technology',
    ])->assertCreated()->assertJsonPath('data.category', 'Technology');

    $this->postJson('/api/employer/job-posts', [
        'title' => 'Bookkeeper',
        'description' => 'Keep the books.',
        'employment_type' => 'full_time',
        'hub' => 'zimbabwe',
        'category' => 'accounting-finance',
    ])->assertCreated()->assertJsonPath('data.category', 'Accounting & Finance');
});

it('files a live employer post under the category the employer picked', function () {
    $profile = EmployerProfile::factory()->create(['user_id' => User::factory()->employer()->create()->id]);

    $post = JobPost::factory()->live()->create([
        'employer_profile_id' => $profile->id,
        'title' => 'Operations Lead',
        'category' => 'Mining',
    ]);

    $job = Job::where('job_post_id', $post->id)->firstOrFail();

    expect($job->category->slug)->toBe('mining')
        ->and(Category::count())->toBe(count(CategoryTaxonomy::slugs()));
});

it('reads an employer post that came without a category and files it itself', function () {
    $profile = EmployerProfile::factory()->create(['user_id' => User::factory()->employer()->create()->id]);

    $post = JobPost::factory()->live()->create([
        'employer_profile_id' => $profile->id,
        'title' => 'Senior Laravel Developer',
        'category' => null,
    ]);

    expect(Job::where('job_post_id', $post->id)->firstOrFail()->category->slug)->toBe('technology');
});

it('keeps an employer post under the picked category when listings are re-filed', function () {
    $profile = EmployerProfile::factory()->create(['user_id' => User::factory()->employer()->create()->id]);

    // The title alone would say Technology; the employer says Education.
    $post = JobPost::factory()->live()->create([
        'employer_profile_id' => $profile->id,
        'title' => 'Software Developer',
        'category' => 'Education & Teaching',
    ]);

    $this->artisan('jobs:recategorize')->assertSuccessful();

    expect(Job::where('job_post_id', $post->id)->firstOrFail()->category->slug)->toBe('education-teaching');
});

/*
|--------------------------------------------------------------------------
| Lapsed employer posts stay as closed listings
|--------------------------------------------------------------------------
*/

it('keeps a lapsed employer post on the site as a closed job, but takes down one the employer closed', function () {
    $profile = EmployerProfile::factory()->create(['user_id' => User::factory()->employer()->create()->id]);

    $lapsed = JobPost::factory()->live()->create(['employer_profile_id' => $profile->id]);
    $closed = JobPost::factory()->live()->create(['employer_profile_id' => $profile->id]);

    $lapsed->update(['expires_at' => now()->subDays(3)]);
    $closed->update(['status' => 'closed']);

    $lapsedJob = Job::where('job_post_id', $lapsed->id)->firstOrFail();
    $closedJob = Job::where('job_post_id', $closed->id)->firstOrFail();

    $this->getJson("/api/jobs/{$lapsedJob->slug}")->assertOk()->assertJsonPath('data.is_closed', true);
    $this->getJson("/api/jobs/{$closedJob->slug}")->assertNotFound();
});
