<?php

use App\Domains\Jobs\Enums\JobStatus;
use App\Domains\Jobs\Models\Category;
use App\Domains\Jobs\Models\Company;
use App\Domains\Jobs\Models\Hub;
use App\Domains\Jobs\Models\Job;
use App\Domains\Jobs\Models\Location;
use Illuminate\Support\Facades\Storage;

/*
| The flyer picture or PDF notice shown above a job's description
| (components/job-flyer.blade.php, App\Domains\Web\Support\JobFlyer).
*/

beforeEach(function () {
    $this->withoutVite();
    config(['site.page_cache_ttl' => 0, 'app.url' => 'https://zimvacancies.test']);
});

function flyerPageJob(?string $flyerUrl): Job
{
    return Job::factory()->create([
        'hub_id' => Hub::factory()->create(['slug' => 'zimbabwe', 'name' => 'Zimbabwe'])->id,
        'category_id' => Category::factory()->create()->id,
        'location_id' => Location::factory()->create(['slug' => 'harare', 'name' => 'Harare'])->id,
        'company_id' => Company::factory()->create(['name' => 'City of Harare'])->id,
        'status' => JobStatus::Published->value,
        'published_at' => now()->subDay(),
        'deadline_at' => now()->addWeeks(2),
        'flyer_url' => $flyerUrl,
    ]);
}

it('draws our own copy of a PDF notice in the page, with a button to open it', function () {
    $job = flyerPageJob('/storage/job-media/4f/4ff5c4bd42b72e709e3415c84f096982aee285fb.pdf');

    $this->get('/jobs/'.$job->slug)
        ->assertOk()
        ->assertSee('data-pdf-viewer="/storage/job-media/4f/4ff5c4bd42b72e709e3415c84f096982aee285fb.pdf"', false)
        ->assertSee('Vacancy notice (PDF)')
        ->assertSee('Open the PDF')
        // A PDF is never put in an <img>.
        ->assertDontSee('alt="Job flyer for', false);
});

it('shows a copied flyer picture from this site whatever domain the page is on', function () {
    $job = flyerPageJob('/storage/job-media/ab/abcdef0123456789abcdef0123456789abcdef01.jpg');

    $this->get('/jobs/'.$job->slug)
        ->assertOk()
        ->assertSee('<img src="/storage/job-media/ab/abcdef0123456789abcdef0123456789abcdef01.jpg"', false)
        ->assertDontSee('data-pdf-viewer', false);
});

it('draws a PDF an employer uploaded to this site and links one that lives elsewhere', function () {
    $own = flyerPageJob('https://zimvacancies.test/storage/employers/7/flyer/abc.pdf');

    $this->get('/jobs/'.$own->slug)->assertOk()->assertSee('data-pdf-viewer="/storage/employers/7/flyer/abc.pdf"', false);

    $remote = Job::factory()->create(['hub_id' => $own->hub_id, 'category_id' => $own->category_id, 'status' => JobStatus::Published->value, 'published_at' => now(), 'deadline_at' => now()->addWeek(), 'flyer_url' => 'https://council.example/notice.pdf']);

    $this->get('/jobs/'.$remote->slug)
        ->assertOk()
        ->assertSee('href="https://council.example/notice.pdf"', false)
        ->assertSee('published as a PDF')
        ->assertDontSee('data-pdf-viewer', false);
});

it('shows nothing for a flyer link that is not https and not ours', function () {
    $job = flyerPageJob('http://insecure.example/flyer.jpg');

    $this->get('/jobs/'.$job->slug)->assertOk()->assertDontSee('insecure.example', false);
});

it('deletes copied media no job uses any more, but never a fresh file', function () {
    Storage::fake('public');
    $disk = Storage::disk('public');

    $disk->put('job-media/aa/used.pdf', '%PDF-1.4');
    $disk->put('job-media/bb/orphan.pdf', '%PDF-1.4');
    $disk->put('job-media/cc/fresh.pdf', '%PDF-1.4');
    touch($disk->path('job-media/aa/used.pdf'), now()->subDays(10)->getTimestamp());
    touch($disk->path('job-media/bb/orphan.pdf'), now()->subDays(10)->getTimestamp());

    flyerPageJob('/storage/job-media/aa/used.pdf');

    $this->artisan('aggregation:prune-media')->assertSuccessful();

    $disk->assertExists('job-media/aa/used.pdf');
    $disk->assertMissing('job-media/bb/orphan.pdf');
    // Stored by a scrape that has not saved its job yet.
    $disk->assertExists('job-media/cc/fresh.pdf');
});
