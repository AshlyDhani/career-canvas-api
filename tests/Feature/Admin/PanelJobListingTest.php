<?php

use App\Domains\Admin\Models\AdminAction;
use App\Domains\Aggregation\Models\Source;
use App\Domains\Aggregation\Services\JobIngestionService;
use App\Domains\Aggregation\Support\NormalizedListing;
use App\Domains\Employer\Enums\JobPostStatus;
use App\Domains\Employer\Models\JobPost;
use App\Domains\Jobs\Enums\ApplyMethod;
use App\Domains\Jobs\Enums\JobStatus;
use App\Domains\Jobs\Models\Category;
use App\Domains\Jobs\Models\Hub;
use App\Domains\Jobs\Models\Job;
use App\Domains\Jobs\Services\CategoryAssigner;
use App\Domains\Jobs\Support\CategoryTaxonomy;
use App\Filament\Resources\CategoryResource;
use App\Filament\Resources\CategoryResource\Pages\EditCategory;
use App\Filament\Resources\HubResource;
use App\Filament\Resources\JobResource\Pages\CreateJob;
use App\Filament\Resources\JobResource\Pages\EditJob;
use App\Filament\Resources\JobResource\Pages\ListJobs;
use Livewire\Livewire;

require_once __DIR__.'/PanelHelpers.php';

/** A scraped developer job, filed under Technology by the classifier. */
function panelScrapedListing(): NormalizedListing
{
    return new NormalizedListing(
        title: 'Senior Laravel Developer',
        company: 'Acme Software',
        location: 'Harare',
        url: 'https://jobs.example.test/senior-laravel-developer',
        description: '<p>We need a PHP and Laravel software developer to build web applications.</p>',
        category: 'IT',
        externalId: 'ext-1',
    );
}

it('creates a job by hand: clean body, generated slug, automatic category', function () {
    panelAdmin();
    $hub = Hub::factory()->zimbabwe()->create();

    Livewire::test(CreateJob::class)
        ->fillForm([
            'title' => 'E2E Panel Software Developer',
            'hub_id' => $hub->id,
            'description' => '<h2>About</h2><p style="color:red">Build <strong>Laravel</strong> apps.</p><script>alert(1)</script><img src="x.png">',
            'apply_url' => 'https://example.test/apply',
            'status' => JobStatus::Published->value,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $job = Job::where('title', 'E2E Panel Software Developer')->first();

    expect($job)->not->toBeNull()
        ->and($job->slug)->toBe('e2e-panel-software-developer')
        ->and($job->description)->toContain('<h3>About</h3>')
        ->and($job->description)->toContain('<strong>Laravel</strong>')
        ->and($job->description)->not->toContain('script')
        ->and($job->description)->not->toContain('style=')
        ->and($job->description)->not->toContain('<img')
        ->and($job->category?->slug)->toBe(CategoryTaxonomy::TECHNOLOGY)
        ->and($job->category_locked)->toBeFalse()
        ->and($job->apply_method)->toBe(ApplyMethod::External)
        ->and($job->search_document)->toContain('E2E Panel Software Developer');

    $this->get('/jobs/'.$job->slug)->assertOk()->assertSee('E2E Panel Software Developer');
});

it('edits a job and switches the apply button to instructions', function () {
    panelAdmin();
    $job = Job::factory()->create(['apply_url' => 'https://example.test/a', 'application_instructions' => null, 'job_post_id' => null]);

    Livewire::test(EditJob::class, ['record' => $job->getRouteKey()])
        ->fillForm(['title' => 'Edited In Panel', 'application_instructions' => 'Email your CV to hr@example.test'])
        ->call('save')
        ->assertHasNoFormErrors();

    $job->refresh();
    expect($job->title)->toBe('Edited In Panel')
        ->and($job->apply_method)->toBe(ApplyMethod::Instructions)
        ->and($job->search_document)->toContain('Edited In Panel');
});

it('closes, reopens and features a listing with audit entries', function () {
    panelAdmin();
    $job = Job::factory()->create(['job_post_id' => null, 'is_featured' => false, 'deadline_at' => now()->subDay()]);

    Livewire::test(ListJobs::class)->callTableAction('feature', $job);
    expect($job->refresh()->is_featured)->toBeTrue();

    Livewire::test(ListJobs::class)->callTableAction('close', $job);
    expect($job->refresh()->status)->toBe(JobStatus::Closed);
    $this->get('/jobs/'.$job->slug)->assertNotFound();

    Livewire::test(ListJobs::class)->callTableAction('reopen', $job);
    expect($job->refresh()->status)->toBe(JobStatus::Published)
        ->and($job->deadline_at->isFuture())->toBeTrue();

    expect(AdminAction::whereIn('action', ['feature_job_listing', 'close_job_listing', 'reopen_job_listing'])->count())->toBe(3);
});

it('closes an employer-backed listing through its post so the sync cannot undo it', function () {
    panelAdmin();
    $post = JobPost::factory()->live()->create();
    $listing = Job::where('job_post_id', $post->id)->first();

    Livewire::test(ListJobs::class)->callTableAction('close', $listing);

    expect($post->refresh()->status)->toBe(JobPostStatus::Closed)
        ->and($listing->refresh()->status)->toBe(JobStatus::Closed);

    // Saving the post again (what employer:syndicate does) leaves it closed.
    $post->touch();
    expect($listing->refresh()->status)->toBe(JobStatus::Closed);
});

it('keeps a category set by an admin through recategorize and re-ingestion', function () {
    panelAdmin();
    $assigner = app(CategoryAssigner::class);
    $assigner->syncTaxonomy();

    $source = Source::factory()->create(['hub_slug' => 'zimbabwe']);
    $ingest = app(JobIngestionService::class);
    $job = $ingest->upsert($source, panelScrapedListing())['job'];

    expect($job->category->slug)->toBe(CategoryTaxonomy::TECHNOLOGY);

    $hospitality = Category::where('slug', CategoryTaxonomy::HOSPITALITY)->first();

    Livewire::test(ListJobs::class)
        ->callTableAction('change_category', $job, data: ['category_id' => $hospitality->id])
        ->assertHasNoTableActionErrors();

    expect($job->refresh()->category_id)->toBe($hospitality->id)->and($job->category_locked)->toBeTrue();

    // The classifier still thinks "Technology", but the lock wins both ways.
    $result = app(CategoryAssigner::class)->recategorize();
    expect($result['changed'])->toBe(0)->and($job->refresh()->category_id)->toBe($hospitality->id);

    $again = $ingest->upsert($source, panelScrapedListing())['job'];
    expect($again->id)->toBe($job->id)
        ->and($again->category_id)->toBe($hospitality->id)
        ->and($again->category_locked)->toBeTrue();

    // Unlocked again, the classifier takes over.
    $job->update(['category_locked' => false]);
    app(CategoryAssigner::class)->recategorize();
    expect($job->refresh()->category->slug)->toBe(CategoryTaxonomy::TECHNOLOGY);
});

it('keeps a job an admin closed when its source lists it again', function () {
    panelAdmin();
    $source = Source::factory()->create(['hub_slug' => 'zimbabwe']);
    $ingest = app(JobIngestionService::class);
    $job = $ingest->upsert($source, panelScrapedListing())['job'];

    Livewire::test(ListJobs::class)->callTableAction('close', $job);

    $again = $ingest->upsert($source, panelScrapedListing())['job'];
    expect($again->id)->toBe($job->id)->and($again->status)->toBe(JobStatus::Closed);

    // An expired job, on the other hand, comes back when it is listed again.
    $job->update(['status' => JobStatus::Expired->value]);
    expect($ingest->upsert($source, panelScrapedListing())['job']->status)->toBe(JobStatus::Published);
});

it('locks the fixed parts of a category and lets the description be edited', function () {
    panelAdmin();
    app(CategoryAssigner::class)->syncTaxonomy();
    $category = Category::where('slug', CategoryTaxonomy::TECHNOLOGY)->first();
    $name = $category->name;

    expect(CategoryResource::canCreate())->toBeFalse()
        ->and(CategoryResource::canDelete($category))->toBeFalse()
        ->and(HubResource::canCreate())->toBeFalse();

    Livewire::test(EditCategory::class, ['record' => $category->getRouteKey()])
        ->assertFormFieldIsDisabled('name')
        ->assertFormFieldIsDisabled('slug')
        ->assertFormFieldIsDisabled('blurb')
        ->fillForm(['name' => 'Hacked', 'description' => 'Software, data and IT support roles.'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($category->refresh()->name)->toBe($name)
        ->and($category->description)->toBe('Software, data and IT support roles.');

    // Re-filing rewrites name, blurb and order from the code, not the description.
    app(CategoryAssigner::class)->syncTaxonomy();
    expect($category->refresh()->description)->toBe('Software, data and IT support roles.');
});
