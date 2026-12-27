<?php

use App\Domains\Employer\Models\JobPost;
use App\Domains\Jobs\Enums\HubSlug;
use App\Domains\Jobs\Enums\JobStatus;
use App\Domains\Jobs\Models\Job;
use App\Domains\Social\Contracts\MakesFlyers;
use App\Domains\Social\Flyers\FlyerContent;
use App\Domains\Social\Flyers\FlyerFactory;
use App\Domains\Social\Flyers\RemoteImage;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/*
| Job flyers (app/Domains/Social/Flyers): a 1080x1350 PNG drawn from one of five
| templates, or the job's own flyer handed back untouched when it has one.
| Nothing here touches the network: HTTP is faked and DNS is stubbed.
*/

beforeEach(function () {
    Storage::fake('public');
    Storage::fake('local');
    Http::preventStrayRequests();

    config([
        'seo.frontend_url' => 'https://zimbabwejobs.co.zw',
        // One pass instead of two keeps the suite quick; the full-quality path has its own test.
        'social.flyers.supersample' => 1,
    ]);

    // Every host name resolves to a public address unless a test says otherwise.
    $this->addresses = [];
    app()->bind(RemoteImage::class, fn () => new RemoteImage(
        fn (string $host): array => $this->addresses[$host] ?? ['93.184.216.34'],
    ));
});

function flyerJob(array $attributes = [], HubSlug $hub = HubSlug::Zimbabwe): Job
{
    return Job::factory()->forHub($hub)->create($attributes + [
        'title' => 'Diesel Plant Fitter',
        'status' => JobStatus::Published->value,
        'published_at' => now()->subDay(),
        'deadline_at' => now()->addWeeks(2),
        'source_name' => 'VacancyMail',
    ]);
}

function flyerPicture(int $width, int $height, string $format = 'jpeg'): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefilledrectangle($image, 0, 0, $width, $height, imagecolorallocate($image, 200, 30, 60));

    ob_start();
    $format === 'png' ? imagepng($image) : imagejpeg($image, null, 80);

    return (string) ob_get_clean();
}

function flyerBytes(string $path): string
{
    return (string) Storage::disk('public')->get($path);
}

it('renders each template as a 1080x1350 PNG', function (string $template) {
    $job = flyerJob();

    $flyer = app(MakesFlyers::class)->for($job, $template);

    expect($flyer->original)->toBeFalse()
        ->and($flyer->template)->toBe($template)
        ->and($flyer->path)->toStartWith("social/flyers/{$job->id}/{$template}-")
        ->and($flyer->path)->toEndWith('.png')
        ->and($flyer->url)->toStartWith('http')
        ->and($flyer->url)->toEndWith($flyer->path);

    Storage::disk('public')->assertExists($flyer->path);

    $info = getimagesizefromstring(flyerBytes($flyer->path));

    expect($info[0])->toBe(1080)
        ->and($info[1])->toBe(1350)
        ->and($info[2])->toBe(IMAGETYPE_PNG);
})->with(MakesFlyers::TEMPLATES);

it('picks the template from the hub when none is asked for', function () {
    $flyers = app(MakesFlyers::class);

    expect($flyers->for(flyerJob())->template)->toBe('navy-bold')
        ->and($flyers->for(flyerJob([], HubSlug::Remote))->template)->toBe('remote')
        ->and($flyers->for(flyerJob([], HubSlug::CruiseShip))->template)->toBe('cruise');
});

it('refuses a template it does not know', function () {
    app(MakesFlyers::class)->for(flyerJob(), 'comic-sans');
})->throws(InvalidArgumentException::class);

it('still renders a very long title', function (string $template) {
    $job = flyerJob([
        'title' => 'Senior Electromechanical/Instrumentation-and-Control Maintenance Superintendent (Underground Operations), '
            .'with responsibility for Pneumonoultramicroscopicsilicovolcanoconiosisprevention across all three shafts and the processing plant',
    ]);

    $info = getimagesizefromstring(flyerBytes(app(MakesFlyers::class)->for($job, $template)->path));

    expect([$info[0], $info[1]])->toBe([1080, 1350]);
})->with(MakesFlyers::TEMPLATES);

it('still renders a job with no company, salary, deadline, type or source', function (string $template) {
    $job = flyerJob([
        'company_id' => null,
        'salary_display' => null,
        'deadline_at' => null,
        'employment_type' => null,
        'location_label' => null,
        'source_name' => '',
    ]);

    $info = getimagesizefromstring(flyerBytes(app(MakesFlyers::class)->for($job, $template)->path));

    expect([$info[0], $info[1]])->toBe([1080, 1350]);
})->with(MakesFlyers::TEMPLATES);

it('carries a QR code that leads to the job page', function () {
    config(['social.flyers.supersample' => 2]);

    $job = flyerJob(['slug' => 'diesel-plant-fitter-green-fuel']);
    $png = flyerBytes(app(MakesFlyers::class)->for($job, 'lime-split')->path);

    $read = (new QRCode(new QROptions(['readerUseImagickIfAvailable' => false])))->readFromBlob($png);

    expect((string) $read->data)->toBe('https://zimbabwejobs.co.zw/jobs/diesel-plant-fitter-green-fuel');
});

it('keeps a flyer until the job changes, then draws a fresh one', function () {
    $flyers = app(MakesFlyers::class);
    $job = flyerJob();

    $first = $flyers->for($job, 'clean-card');
    $again = $flyers->for($job->fresh(), 'clean-card');

    expect($again->path)->toBe($first->path);

    $job->update(['title' => 'Senior Diesel Plant Fitter']);
    $edited = $flyers->for($job->fresh(), 'clean-card');

    expect($edited->path)->not->toBe($first->path);
    Storage::disk('public')->assertExists($edited->path);
    Storage::disk('public')->assertMissing($first->path);
});

it('hands back the job\'s own flyer untouched', function () {
    $bytes = flyerPicture(1080, 1350);
    Http::fake(['cdn.example.com/*' => Http::response($bytes, 200, ['Content-Type' => 'image/jpeg'])]);

    $flyers = app(MakesFlyers::class);
    $job = flyerJob(['flyer_url' => 'https://cdn.example.com/flyers/fitter.jpg']);

    expect($flyers->hasOriginal($job))->toBeTrue();

    // A template is asked for, but the job's own flyer always wins.
    $flyer = $flyers->for($job, 'navy-bold');

    expect($flyer->original)->toBeTrue()
        ->and($flyer->template)->toBeNull()
        ->and($flyer->path)->toStartWith("social/flyers/{$job->id}/original-")
        ->and($flyer->path)->toEndWith('.jpg')
        ->and(flyerBytes($flyer->path))->toBe($bytes);

    // Copied once, then served from disk.
    $flyers->for($job->fresh());
    Http::assertSentCount(1);
});

it('uses the flyer on the employer\'s post when the listing has none', function () {
    $bytes = flyerPicture(900, 1200, 'png');
    Http::fake(['cdn.example.com/*' => Http::response($bytes, 200, ['Content-Type' => 'image/png'])]);

    // A live post is syndicated into a listing of its own; the flyer stays on the post here.
    $post = JobPost::factory()->live()->create(['flyer_url' => 'https://cdn.example.com/posts/flyer.png']);
    $job = Job::query()->where('job_post_id', $post->id)->firstOrFail();
    $job->forceFill(['flyer_url' => null])->save();

    $flyer = app(MakesFlyers::class)->for($job);

    expect($flyer->original)->toBeTrue()
        ->and($flyer->path)->toEndWith('.png')
        ->and(flyerBytes($flyer->path))->toBe($bytes);
});

it('reads an uploaded flyer straight from the public disk', function () {
    $bytes = flyerPicture(1000, 1000, 'png');
    Storage::disk('public')->put('employers/7/flyer/abc.png', $bytes);

    $job = flyerJob(['flyer_url' => Storage::disk('public')->url('employers/7/flyer/abc.png')]);
    $flyer = app(MakesFlyers::class)->for($job);

    expect($flyer->original)->toBeTrue()
        ->and(flyerBytes($flyer->path))->toBe($bytes);

    Http::assertNothingSent();
});

it('draws a template when the job\'s own flyer is broken', function () {
    Http::fake(['cdn.example.com/*' => Http::response('<html><body>Sign in</body></html>', 200, ['Content-Type' => 'text/html'])]);

    $flyer = app(MakesFlyers::class)->for(flyerJob(['flyer_url' => 'https://cdn.example.com/flyers/fitter.jpg']));
    $info = getimagesizefromstring(flyerBytes($flyer->path));

    expect($flyer->original)->toBeFalse()
        ->and($flyer->template)->toBe('navy-bold')
        ->and([$info[0], $info[1], $info[2]])->toBe([1080, 1350, IMAGETYPE_PNG]);
});

it('does not take a flyer link that is not a usable picture', function (Closure $response) {
    Http::fake(['cdn.example.com/*' => $response()]);

    $job = flyerJob(['flyer_url' => 'https://cdn.example.com/flyers/fitter.jpg']);

    expect(app(MakesFlyers::class)->hasOriginal($job))->toBeFalse();
    Http::assertSentCount(1);
})->with([
    'a missing file' => [fn () => Http::response('Not found', 404)],
    'a web page' => [fn () => Http::response('<html><body>Sign in</body></html>', 200, ['Content-Type' => 'text/html'])],
    'a PDF' => [fn () => Http::response("%PDF-1.7\n%%EOF", 200, ['Content-Type' => 'application/pdf'])],
    'a page sent as an image' => [fn () => Http::response('<html></html>', 200, ['Content-Type' => 'image/jpeg'])],
    'a thumbnail' => [fn () => Http::response(flyerPicture(120, 120), 200, ['Content-Type' => 'image/jpeg'])],
    'a file over the size limit' => [fn () => Http::response(flyerPicture(800, 800), 200, ['Content-Type' => 'image/jpeg', 'Content-Length' => '99000000'])],
    'a server error' => [fn () => Http::response('', 500)],
]);

it('never requests a flyer link that is not https or points at a private address', function (string $url) {
    Http::fake(['*' => Http::response(flyerPicture(1080, 1350), 200, ['Content-Type' => 'image/jpeg'])]);
    $this->addresses = ['intranet.example.com' => ['10.0.0.12'], 'metadata.example.com' => ['169.254.169.254']];

    expect(app(MakesFlyers::class)->hasOriginal(flyerJob(['flyer_url' => $url])))->toBeFalse();
    Http::assertNothingSent();
})->with([
    'plain http' => 'http://cdn.example.com/flyer.jpg',
    'a loopback address' => 'https://127.0.0.1/flyer.jpg',
    'localhost' => 'https://localhost/flyer.jpg',
    'a name that resolves inside the network' => 'https://intranet.example.com/flyer.jpg',
    'a cloud metadata address' => 'https://metadata.example.com/latest/flyer.jpg',
    'another port' => 'https://cdn.example.com:8443/flyer.jpg',
    'credentials in the link' => 'https://user:secret@cdn.example.com/flyer.jpg',
    'not a link at all' => 'javascript:alert(1)',
]);

it('does not follow a redirect to a private address', function () {
    Http::fake([
        'cdn.example.com/*' => Http::response('', 302, ['Location' => 'https://intranet.example.com/flyer.jpg']),
        'intranet.example.com/*' => Http::response(flyerPicture(1080, 1350), 200, ['Content-Type' => 'image/jpeg']),
    ]);
    $this->addresses = ['intranet.example.com' => ['192.168.1.20']];

    expect(app(MakesFlyers::class)->hasOriginal(flyerJob(['flyer_url' => 'https://cdn.example.com/flyer.jpg'])))->toBeFalse();
    Http::assertSentCount(1);
});

it('follows a redirect to another public host', function () {
    $bytes = flyerPicture(1080, 1350);
    Http::fake([
        'cdn.example.com/*' => Http::response('', 301, ['Location' => 'https://images.example.org/flyer.jpg']),
        'images.example.org/*' => Http::response($bytes, 200, ['Content-Type' => 'image/jpeg']),
    ]);

    $flyer = app(MakesFlyers::class)->for(flyerJob(['flyer_url' => 'https://cdn.example.com/flyer.jpg']));

    expect($flyer->original)->toBeTrue()
        ->and(flyerBytes($flyer->path))->toBe($bytes);
});

it('shows the company logo when it can be fetched and the initials when it cannot', function () {
    Http::fake([
        'logos.example.com/good.png' => Http::response(flyerPicture(240, 120, 'png'), 200, ['Content-Type' => 'image/png']),
        'logos.example.com/*' => Http::response('gone', 404),
    ]);

    $flyers = app(FlyerFactory::class);

    $withLogo = flyerJob();
    $withLogo->company->forceFill(['logo_url' => 'https://logos.example.com/good.png'])->save();

    $without = flyerJob();
    $without->company->forceFill(['logo_url' => 'https://logos.example.com/dead.png'])->save();

    foreach ([$withLogo, $without] as $job) {
        $info = getimagesizefromstring(flyerBytes($flyers->generate($job->fresh(), 'clean-card')->path));
        expect([$info[0], $info[1]])->toBe([1080, 1350]);
    }

    // The logo is kept after the first fetch; the dead one is not retried on every flyer.
    $flyers->generate($withLogo->fresh(), 'navy-bold');
    $flyers->generate($without->fresh(), 'navy-bold');
    Http::assertSentCount(2);
});

it('cleans up what goes on the flyer', function () {
    $job = flyerJob([
        'title' => "  \u{1F680} Senior   Developer \u{2014} Payments <b>Team</b> ",
        'location_label' => 'HARARE, Harare',
        'salary_display' => '.',
        'source_name' => 'Direct',
        'deadline_at' => now()->subDay(),
    ]);

    $content = FlyerContent::fromJob($job);

    expect($content->title)->toBe('Senior Developer - Payments Team')
        ->and($content->location)->toBe('Harare')
        ->and($content->salary)->toBeNull()
        ->and($content->source)->toBeNull()
        ->and($content->deadline)->toBeNull()
        ->and($content->jobUrl)->toBe('https://zimbabwejobs.co.zw/jobs/'.$job->slug)
        ->and($content->siteLabel)->toBe('zimbabwejobs.co.zw');
});

it('serves the flyer as an image with long cache headers', function () {
    $job = flyerJob(['slug' => 'diesel-plant-fitter-zw']);

    $response = $this->get('/flyers/diesel-plant-fitter-zw.png');

    $response->assertOk()->assertHeader('Content-Type', 'image/png');

    expect($response->headers->get('Cache-Control'))->toContain('public')->toContain('max-age=604800')
        ->and($response->headers->has('Set-Cookie'))->toBeFalse();

    $info = getimagesizefromstring($response->getContent());
    expect([$info[0], $info[1], $info[2]])->toBe([1080, 1350, IMAGETYPE_PNG]);

    Storage::disk('public')->assertExists(collect(Storage::disk('public')->files("social/flyers/{$job->id}"))->first());

    $this->get('/flyers/diesel-plant-fitter-zw.png', ['If-None-Match' => $response->headers->get('ETag')])
        ->assertStatus(304);
});

it('serves the template asked for in the query string', function () {
    $job = flyerJob(['slug' => 'diesel-plant-fitter-zw']);

    $this->get('/flyers/diesel-plant-fitter-zw.png?template=lime-split')->assertOk()->assertHeader('Content-Type', 'image/png');

    expect(Storage::disk('public')->files("social/flyers/{$job->id}")[0])->toContain('/lime-split-');

    $this->get('/flyers/diesel-plant-fitter-zw.png?template=nope')->assertNotFound();
});

it('serves the job\'s own flyer with its real type', function () {
    Http::fake(['cdn.example.com/*' => Http::response(flyerPicture(1080, 1350), 200, ['Content-Type' => 'image/jpeg'])]);
    flyerJob(['slug' => 'with-own-flyer', 'flyer_url' => 'https://cdn.example.com/flyers/own.jpg']);

    $this->get('/flyers/with-own-flyer.png')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
});

it('answers 404 for unknown, unpublished and closed jobs', function () {
    flyerJob(['slug' => 'closed-job', 'deadline_at' => now()->subDay()]);
    flyerJob(['slug' => 'draft-job', 'status' => JobStatus::Draft->value]);
    flyerJob(['slug' => 'expired-job', 'status' => JobStatus::Expired->value]);

    $this->get('/flyers/no-such-job.png')->assertNotFound();
    $this->get('/flyers/closed-job.png')->assertNotFound();
    $this->get('/flyers/draft-job.png')->assertNotFound();
    $this->get('/flyers/expired-job.png')->assertNotFound();
});

it('writes flyers from the command line', function () {
    $job = flyerJob(['slug' => 'diesel-plant-fitter-zw']);

    $this->artisan('social:flyer', ['job' => 'diesel-plant-fitter-zw'])
        ->expectsOutputToContain('navy-bold')
        ->assertSuccessful();

    expect(Storage::disk('public')->files("social/flyers/{$job->id}"))->toHaveCount(1);

    $this->artisan('social:flyer', ['job' => (string) $job->id, '--all-templates' => true])->assertSuccessful();

    expect(Storage::disk('public')->files("social/flyers/{$job->id}"))->toHaveCount(5);

    $this->artisan('social:flyer', ['job' => (string) $job->id, '--template' => 'cruise'])->assertSuccessful();
    $this->artisan('social:flyer', ['job' => 'no-such-job'])->assertFailed();
    $this->artisan('social:flyer', ['job' => (string) $job->id, '--template' => 'nope'])->assertFailed();
});

it('tells the command line user when a job has its own flyer', function () {
    Http::fake(['cdn.example.com/*' => Http::response(flyerPicture(1080, 1350), 200, ['Content-Type' => 'image/jpeg'])]);
    $job = flyerJob(['flyer_url' => 'https://cdn.example.com/flyers/own.jpg']);

    $this->artisan('social:flyer', ['job' => (string) $job->id])
        ->expectsOutputToContain('has its own flyer')
        ->assertSuccessful();

    expect(Storage::disk('public')->files("social/flyers/{$job->id}"))->toHaveCount(1);
});
