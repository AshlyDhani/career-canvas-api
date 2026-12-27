<?php

use App\Domains\Jobs\Enums\JobStatus;
use App\Domains\Social\Models\SocialPost;
use App\Domains\Social\Publishers\LinkedInPagePublisher;
use App\Domains\Social\Publishers\PublisherManager;
use App\Domains\Social\Services\SocialPoster;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/SocialHelpers.php';

beforeEach(function () {
    // Mid-morning in Harare: inside the posting window.
    $this->flyers = socialSetUp('2026-11-16 10:00');
    $this->poster = app(SocialPoster::class);
    Http::preventStrayRequests();
});

function fakeLinkedIn(int $postStatus = 201, array $postBody = []): void
{
    Http::fake([
        'api.linkedin.com/rest/images*' => Http::response(['value' => [
            'uploadUrl' => 'https://www.linkedin.com/dms-uploads/abc?token=upload',
            'image' => 'urn:li:image:C4E10AQFoyyAjHPMQuQ',
        ]]),
        'www.linkedin.com/dms-uploads/*' => Http::response('', 201),
        'api.linkedin.com/rest/posts' => Http::response($postBody, $postStatus, $postStatus === 201 ? ['x-restli-id' => 'urn:li:share:7001'] : []),
    ]);
}

it('posts a flyer to the Facebook Page and stores the post id and link', function () {
    connectFacebook();
    $post = socialPost(socialJob(['title' => 'Mine Surveyor']));
    Http::fake(['graph.facebook.com/*' => Http::response(['id' => '9001', 'post_id' => '1234567890_9002'])]);

    $results = $this->poster->run();

    $post->refresh();
    expect($results[0]['outcome'])->toBe(SocialPoster::POSTED)
        ->and($post->status)->toBe(SocialPost::POSTED)
        ->and($post->posted_at)->not->toBeNull()
        ->and($post->external_id)->toBe('1234567890_9002')
        ->and($post->external_url)->toBe('https://www.facebook.com/1234567890_9002')
        ->and($post->error)->toBeNull();

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => $request->method() === 'POST'
        && $request->url() === 'https://graph.facebook.com/v23.0/1234567890/photos'
        && $request->isMultipart()
        && $request->hasFile('source')
        && str_contains($request->body(), 'Now hiring: Mine Surveyor')
        && str_contains($request->body(), 'test-page-token'));
});

it('sends Facebook the flyer by URL when the file is not on our disk', function () {
    connectFacebook();
    $post = socialPost(socialJob(), SocialPost::FACEBOOK, ['flyer_path' => null, 'flyer_url' => 'https://cdn.example.test/own-flyer.jpg', 'flyer_original' => true]);
    Http::fake(['graph.facebook.com/*' => Http::response(['id' => '9001'])]);

    $this->poster->run();

    expect($post->fresh()->status)->toBe(SocialPost::POSTED)
        ->and($post->fresh()->external_id)->toBe('9001')
        ->and($this->flyers->made)->toBe([]);
    Http::assertSent(fn (Request $request) => $request['url'] === 'https://cdn.example.test/own-flyer.jpg' && filled($request['caption']));
});

it('records a Facebook error, tries again, and gives up after three tries', function () {
    connectFacebook();
    $post = socialPost(socialJob());
    Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Invalid OAuth access token.', 'code' => 190]], 400)]);

    expect($this->poster->run()[0]['outcome'])->toBe(SocialPoster::RETRY);
    $post->refresh();
    expect($post->status)->toBe(SocialPost::QUEUED)
        ->and($post->attempts)->toBe(1)
        ->and($post->error)->toBe('Facebook refused the post: Invalid OAuth access token. (code 190)');

    $this->poster->run();
    expect($this->poster->run()[0]['outcome'])->toBe(SocialPoster::FAILED);

    $post->refresh();
    expect($post->status)->toBe(SocialPost::FAILED)
        ->and($post->attempts)->toBe(3)
        ->and($post->posted_at)->toBeNull();

    // A failed post is left alone from then on.
    expect($this->poster->run())->toBe([]);
    Http::assertSentCount(3);
});

it('leaves posts queued, without counting a try, while a platform has no credentials', function () {
    $facebook = socialPost(socialJob());
    $linkedin = socialPost(socialJob(), SocialPost::LINKEDIN);
    Http::fake();

    $results = $this->poster->run();

    expect(collect($results)->pluck('outcome')->unique()->all())->toBe([SocialPoster::NOT_CONFIGURED])
        ->and($results[0]['message'])->toContain('no credentials')
        ->and($facebook->fresh()->only(['status', 'attempts', 'error']))->toBe(['status' => SocialPost::QUEUED, 'attempts' => 0, 'error' => null])
        ->and($linkedin->fresh()->status)->toBe(SocialPost::QUEUED)
        ->and($this->poster->send($facebook))->toBe(SocialPoster::NOT_CONFIGURED)
        ->and(app(PublisherManager::class)->for(SocialPost::FACEBOOK)->isConfigured())->toBeFalse();
    Http::assertNothingSent();
});

it('posts a flyer to the LinkedIn Company Page as the organization', function () {
    connectLinkedIn();
    $post = socialPost(socialJob(['title' => 'Plant Engineer']), SocialPost::LINKEDIN, ['caption' => 'Plant Engineer (Harare) #Hiring']);
    fakeLinkedIn();

    $this->poster->run();

    $post->refresh();
    expect($post->status)->toBe(SocialPost::POSTED)
        ->and($post->external_id)->toBe('urn:li:share:7001')
        ->and($post->external_url)->toBe('https://www.linkedin.com/feed/update/urn:li:share:7001/');

    Http::assertSentCount(3);
    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.linkedin.com/rest/images?action=initializeUpload'
        && $request['initializeUploadRequest']['owner'] === 'urn:li:organization:5550001'
        && $request->hasHeader('LinkedIn-Version', '202610')
        && $request->hasHeader('X-Restli-Protocol-Version', '2.0.0')
        && $request->hasHeader('Authorization', 'Bearer test-member-token'));
    Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://www.linkedin.com/dms-uploads/')
        && $request->method() === 'PUT'
        && $request->body() === 'fake image bytes');
    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.linkedin.com/rest/posts'
        && $request['author'] === 'urn:li:organization:5550001'
        && $request['commentary'] === 'Plant Engineer \(Harare\) #Hiring'
        && $request['visibility'] === 'PUBLIC'
        && $request['lifecycleState'] === 'PUBLISHED'
        && $request['distribution']['feedDistribution'] === 'MAIN_FEED'
        && $request['content']['media']['id'] === 'urn:li:image:C4E10AQFoyyAjHPMQuQ'
        && $request['content']['media']['altText'] === 'Job flyer: Plant Engineer'
        && $request->hasHeader('LinkedIn-Version', '202610'));
});

it('escapes the characters LinkedIn treats as markup but keeps hashtags', function () {
    expect(LinkedInPagePublisher::littleText('C# dev (remote) @ACME_Ltd [urgent] #Hiring'))
        ->toBe('C# dev \(remote\) \@ACME\_Ltd \[urgent\] #Hiring');
});

it('records a LinkedIn error and keeps the post for another try', function () {
    connectLinkedIn();
    $post = socialPost(socialJob(), SocialPost::LINKEDIN);
    fakeLinkedIn(403, ['message' => 'Not enough permissions to access: partnerApiPostsExternal.CREATE', 'status' => 403]);

    expect($this->poster->run()[0]['outcome'])->toBe(SocialPoster::RETRY);

    $post->refresh();
    expect($post->status)->toBe(SocialPost::QUEUED)
        ->and($post->attempts)->toBe(1)
        ->and($post->error)->toContain('LinkedIn refused the post')->toContain('Not enough permissions');
});

it('sends one post per platform per run and keeps the gap between posts', function () {
    connectFacebook();
    $first = socialPost(socialJob(), SocialPost::FACEBOOK, ['scheduled_for' => now()->subMinutes(30)]);
    $second = socialPost(socialJob(), SocialPost::FACEBOOK, ['scheduled_for' => now()->subMinutes(10)]);
    Http::fake(['graph.facebook.com/*' => Http::response(['id' => '9001', 'post_id' => '1_2'])]);

    $this->poster->run();
    expect($first->fresh()->status)->toBe(SocialPost::POSTED)
        ->and($second->fresh()->status)->toBe(SocialPost::QUEUED);

    // Ten minutes later the second is still held back: the last post is too recent.
    $this->travel(10)->minutes();
    $held = $this->poster->run();
    expect($held[0]['outcome'])->toBe(SocialPoster::WAITING)
        ->and($second->fresh()->status)->toBe(SocialPost::QUEUED);

    $this->travel(85)->minutes();
    $this->poster->run();
    expect($second->fresh()->status)->toBe(SocialPost::POSTED);
    Http::assertSentCount(2);
});

it('holds everything outside the posting hours', function () {
    connectFacebook();
    $post = socialPost(socialJob());
    Http::fake();
    $this->travelTo(Carbon::parse('2026-11-16 22:30', 'Africa/Harare'));

    $results = $this->poster->run();

    expect($results[0]['outcome'])->toBe(SocialPoster::WAITING)
        ->and($post->fresh()->status)->toBe(SocialPost::QUEUED);
    Http::assertNothingSent();
});

it('skips a post whose job has closed and moves on to the next one', function () {
    connectFacebook();
    $closed = socialPost(socialJob(['status' => JobStatus::Expired->value]), SocialPost::FACEBOOK, ['scheduled_for' => now()->subMinutes(30)]);
    $open = socialPost(socialJob());
    Http::fake(['graph.facebook.com/*' => Http::response(['id' => '9001', 'post_id' => '1_2'])]);

    $this->poster->run();

    expect($closed->fresh()->status)->toBe(SocialPost::SKIPPED)
        ->and($closed->fresh()->error)->toContain('closed')
        ->and($open->fresh()->status)->toBe(SocialPost::POSTED);
    Http::assertSentCount(1);
});

it('makes the flyer again when its file has gone missing', function () {
    connectFacebook();
    $post = socialPost(socialJob());
    Storage::disk('public')->delete($post->flyer_path);
    Http::fake(['graph.facebook.com/*' => Http::response(['id' => '9001', 'post_id' => '1_2'])]);

    $this->poster->run();

    expect($post->fresh()->status)->toBe(SocialPost::POSTED)
        ->and($this->flyers->made)->toHaveCount(1)
        ->and($this->flyers->made[0]['template'])->toBe('navy-bold');
    Storage::disk('public')->assertExists($post->fresh()->flyer_path);
});

it('does not post what is not yet due', function () {
    connectFacebook();
    socialPost(socialJob(), SocialPost::FACEBOOK, ['scheduled_for' => now()->addHour()]);
    Http::fake();

    expect($this->poster->run())->toBe([]);
    Http::assertNothingSent();
});
