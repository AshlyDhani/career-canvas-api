<?php

use App\Domains\Social\Models\SocialPost;
use App\Filament\Resources\SocialPostResource;
use App\Filament\Resources\SocialPostResource\Pages\ListSocialPosts;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

require_once __DIR__.'/SocialHelpers.php';
require_once __DIR__.'/../Admin/PanelHelpers.php';

beforeEach(function () {
    // Mid-morning in Harare: inside the posting window.
    $this->flyers = socialSetUp('2026-11-16 10:00');
    Http::preventStrayRequests();
});

it('shows an admin the queue and the history, with the flyer and the live link', function () {
    panelAdmin();
    $queued = socialPost(socialJob(['title' => 'Mine Surveyor']));
    $posted = socialPost(socialJob(['title' => 'Bank Teller']), SocialPost::LINKEDIN, [
        'status' => SocialPost::POSTED,
        'posted_at' => now()->subHour(),
        'external_url' => 'https://www.linkedin.com/feed/update/urn:li:share:7001/',
    ]);

    $this->get(SocialPostResource::getUrl('index'))
        ->assertOk()
        ->assertSee('Social posts')
        ->assertSee('Mine Surveyor')
        ->assertSee('Bank Teller')
        ->assertSee('Facebook: not connected')
        ->assertSee('storage/'.$queued->flyer_path)
        ->assertSee('https://www.linkedin.com/feed/update/urn:li:share:7001/');

    Livewire::test(ListSocialPosts::class)
        ->assertCanSeeTableRecords([$queued, $posted])
        ->assertTableActionVisible('post_now', $queued)
        ->assertTableActionHidden('post_now', $posted)
        ->assertTableActionVisible('view_post', $posted)
        ->assertTableActionHidden('view_post', $queued)
        ->assertTableActionHidden('requeue', $queued);
});

it('keeps everyone but admins out', function () {
    $this->get(SocialPostResource::getUrl('index'))->assertRedirect();

    $this->actingAs(User::factory()->create());
    $this->get(SocialPostResource::getUrl('index'))->assertForbidden();
});

it('filters by platform and by status', function () {
    panelAdmin();
    $facebook = socialPost(socialJob());
    $linkedin = socialPost(socialJob(), SocialPost::LINKEDIN, ['status' => SocialPost::FAILED, 'error' => 'LinkedIn refused the post: nope']);

    Livewire::test(ListSocialPosts::class)
        ->filterTable('platform', SocialPost::LINKEDIN)
        ->assertCanSeeTableRecords([$linkedin])
        ->assertCanNotSeeTableRecords([$facebook])
        ->resetTableFilters()
        ->filterTable('status', SocialPost::QUEUED)
        ->assertCanSeeTableRecords([$facebook])
        ->assertCanNotSeeTableRecords([$linkedin]);
});

it('posts a queued flyer straight away with Post now', function () {
    panelAdmin();
    connectFacebook();
    $post = socialPost(socialJob(), SocialPost::FACEBOOK, ['scheduled_for' => now()->addHours(4)]);
    Http::fake(['graph.facebook.com/*' => Http::response(['id' => '9001', 'post_id' => '1234567890_9002'])]);

    Livewire::test(ListSocialPosts::class)
        ->callTableAction('post_now', $post)
        ->assertNotified('Posted on Facebook');

    expect($post->fresh()->status)->toBe(SocialPost::POSTED)
        ->and($post->fresh()->external_url)->toBe('https://www.facebook.com/1234567890_9002');
});

it('says the page is not connected, and leaves the post queued, when Post now has no credentials', function () {
    panelAdmin();
    $post = socialPost(socialJob());
    Http::fake();

    Livewire::test(ListSocialPosts::class)
        ->callTableAction('post_now', $post)
        ->assertNotified('Facebook is not connected yet');

    expect($post->fresh()->only(['status', 'attempts']))->toBe(['status' => SocialPost::QUEUED, 'attempts' => 0]);
    Http::assertNothingSent();
});

it('skips a queued post and brings a skipped or failed one back', function () {
    panelAdmin();
    $post = socialPost(socialJob());
    $failed = socialPost(socialJob(), SocialPost::FACEBOOK, ['status' => SocialPost::FAILED, 'attempts' => 3, 'error' => 'Facebook refused the post']);

    Livewire::test(ListSocialPosts::class)->callTableAction('skip', $post);
    expect($post->fresh()->status)->toBe(SocialPost::SKIPPED);

    Livewire::test(ListSocialPosts::class)
        ->callTableAction('requeue', $post->fresh())
        ->callTableAction('requeue', $failed);

    expect($post->fresh()->status)->toBe(SocialPost::QUEUED)
        ->and($post->fresh()->error)->toBeNull()
        ->and($failed->fresh()->only(['status', 'attempts', 'error', 'pinned']))
        ->toBe(['status' => SocialPost::QUEUED, 'attempts' => 0, 'error' => null, 'pinned' => true])
        ->and($failed->fresh()->scheduled_for->greaterThanOrEqualTo(now()))->toBeTrue();
});

it('lets an admin reword a queued post and move its time', function () {
    panelAdmin();
    $post = socialPost(socialJob());

    Livewire::test(ListSocialPosts::class)
        ->callTableAction('edit', $post, data: ['caption' => 'A better caption https://example.test/jobs/x', 'scheduled_for' => '2026-11-16 15:30:00'])
        ->assertHasNoTableActionErrors();

    $post->refresh();
    expect($post->caption)->toBe('A better caption https://example.test/jobs/x')
        ->and($post->scheduled_for->copy()->timezone('Africa/Harare')->format('Y-m-d H:i'))->toBe('2026-11-16 15:30');
});

it('queues any job from the header action, at the front, on the chosen platforms', function () {
    panelAdmin();
    $job = socialJob(['title' => 'Head of Finance', 'flyer_url' => 'https://cdn.example.test/own.jpg']);

    Livewire::test(ListSocialPosts::class)
        ->callAction('queue_job', data: ['job_id' => $job->id, 'platforms' => [SocialPost::FACEBOOK, SocialPost::LINKEDIN], 'front' => true])
        ->assertHasNoActionErrors()
        ->assertNotified('Job queued');

    $posts = SocialPost::query()->where('job_id', $job->id)->get();
    expect($posts)->toHaveCount(2)
        ->and($posts->pluck('platform')->all())->toEqualCanonicalizing(SocialPost::PLATFORMS)
        ->and($posts->every(fn (SocialPost $post) => $post->pinned && $post->flyer_original && $post->status === SocialPost::QUEUED))->toBeTrue()
        ->and($posts->every(fn (SocialPost $post) => $post->scheduled_for->equalTo(now())))->toBeTrue()
        ->and($posts->every(fn (SocialPost $post) => str_contains($post->caption, 'Head of Finance')))->toBeTrue();
});

it('will not queue a listing from a source that forbids reposting', function () {
    panelAdmin();
    $job = socialJob(['source_name' => 'Remotive'], 'remote');

    Livewire::test(ListSocialPosts::class)
        ->callAction('queue_job', data: ['job_id' => $job->id, 'platforms' => [SocialPost::FACEBOOK], 'front' => false])
        ->assertNotified('Could not queue the job');

    expect(SocialPost::count())->toBe(0);
});

it('plans today from the header action', function () {
    panelAdmin();
    $this->travelTo(Carbon::parse('2026-11-16 05:00', 'Africa/Harare'));
    socialJobIn('Mining');
    socialJobIn('Banking');

    Livewire::test(ListSocialPosts::class)
        ->callAction('plan_today')
        ->assertNotified('4 posts queued');

    expect(SocialPost::count())->toBe(4);
});
