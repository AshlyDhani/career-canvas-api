<?php

use App\Domains\Jobs\Models\Category;
use App\Domains\Jobs\Models\Company;
use App\Domains\Jobs\Models\Job;
use App\Domains\Social\Models\SocialPost;
use App\Domains\Social\Services\SocialPlanner;
use Illuminate\Support\Carbon;

require_once __DIR__.'/SocialHelpers.php';

beforeEach(function () {
    $this->flyers = socialSetUp();
    $this->planner = app(SocialPlanner::class);
});

/** Job ids of a platform's queue, in the order they go out. */
function queuedJobIds(string $platform = SocialPost::FACEBOOK): array
{
    return SocialPost::query()->where('platform', $platform)->orderBy('scheduled_for')->pluck('job_id')->all();
}

/** Pretend everything queued so far went out at its time. */
function markAllPosted(): void
{
    SocialPost::query()->where('status', SocialPost::QUEUED)->get()
        ->each(fn (SocialPost $post) => $post->update(['status' => SocialPost::POSTED, 'posted_at' => $post->scheduled_for]));
}

it('puts jobs that have their own flyer at the front of the day, newest first, with that flyer', function () {
    socialJobIn('Mining', ['is_featured' => true]);
    socialJobIn('Banking', ['is_featured' => true]);
    $older = socialJobIn('Farming', ['flyer_url' => 'https://cdn.example.test/older.jpg', 'published_at' => now()->subDays(6)]);
    $newer = socialJobIn('Retail', ['flyer_url' => 'https://cdn.example.test/newer.jpg', 'published_at' => now()->subDay()]);

    $this->planner->planPlatform(SocialPost::FACEBOOK);

    $queue = SocialPost::query()->where('platform', SocialPost::FACEBOOK)->orderBy('scheduled_for')->get();
    expect($queue)->toHaveCount(4)
        ->and($queue[0]->job_id)->toBe($newer->id)
        ->and($queue[1]->job_id)->toBe($older->id)
        ->and($queue[0]->flyer_original)->toBeTrue()
        ->and($queue[0]->template)->toBeNull()
        ->and($queue[2]->flyer_original)->toBeFalse();

    // The job's own flyer is asked for without a template.
    $asked = collect($this->flyers->made)->keyBy('job');
    expect($asked[$newer->id]['template'])->toBeNull()
        ->and($asked[$older->id]['template'])->toBeNull();
});

it('lets own-flyer jobs that do not fit today lead the next day', function () {
    config(['social.platforms.facebook.daily_limit' => 3]);
    $withFlyer = collect(range(1, 5))->map(fn (int $n) => socialJobIn("Field {$n}", [
        'flyer_url' => "https://cdn.example.test/{$n}.jpg",
        'published_at' => now()->subHours($n),
    ]));
    $plain = socialJobIn('Mining', ['is_featured' => true]);

    $this->planner->planPlatform(SocialPost::FACEBOOK);
    expect(queuedJobIds())->toBe($withFlyer->take(3)->pluck('id')->all());
    markAllPosted();

    $this->travelTo(Carbon::parse('2026-11-17 05:00', 'Africa/Harare'));
    $this->planner->planPlatform(SocialPost::FACEBOOK);

    $second = SocialPost::query()->where('scheduled_for', '>=', now())->orderBy('scheduled_for')->pluck('job_id')->all();
    expect($second)->toBe([$withFlyer[3]->id, $withFlyer[4]->id, $plain->id]);
});

it('picks one job per category, the strongest of each', function () {
    $mining = Category::factory()->create(['name' => 'Mining']);
    $banking = Category::factory()->create(['name' => 'Banking']);
    $small = Company::factory()->create(['logo_url' => null]);

    socialJob(['category_id' => $mining->id, 'company_id' => $small->id, 'salary_display' => null, 'salary_min' => null]);
    $bestMining = socialJob(['category_id' => $mining->id, 'company_id' => $small->id, 'is_featured' => true]);
    socialJob(['category_id' => $mining->id, 'company_id' => $small->id]);
    socialJob(['category_id' => $banking->id, 'company_id' => $small->id, 'published_at' => now()->subDays(10)]);
    $bestBanking = socialJob(['category_id' => $banking->id, 'company_id' => $small->id, 'published_at' => now()->subHours(3)]);

    $this->planner->planPlatform(SocialPost::FACEBOOK);

    expect(queuedJobIds())->toHaveCount(2)->toEqualCanonicalizing([$bestMining->id, $bestBanking->id]);
});

it('favours the big employer over a small one', function () {
    $category = Category::factory()->create(['name' => 'Engineering']);
    $big = Company::factory()->create(['name' => 'Big Mine Holdings', 'logo_url' => 'https://cdn.example.test/logo.png']);
    $small = Company::factory()->create(['logo_url' => null]);

    $fromBig = collect(range(1, 6))->map(fn () => socialJob(['category_id' => $category->id, 'company_id' => $big->id]));
    socialJob(['category_id' => $category->id, 'company_id' => $small->id]);

    $score = $this->planner->score($fromBig[0]->load('company'), 6);
    $picks = $this->planner->planPlatform(SocialPost::FACEBOOK, dryRun: true);

    expect($picks)->toHaveCount(1)
        ->and($picks[0]->job->company_id)->toBe($big->id)
        ->and($picks[0]->reason)->toContain('best in Engineering')->toContain('6 live jobs')
        ->and($score['points'])->toBeGreaterThan($this->planner->score($fromBig[0], 1)['points']);
});

it('adds one remote and one cruise ship job a day, and none for a hub with nothing new', function () {
    socialJobIn('Mining');
    $remote = collect(range(1, 3))->map(fn () => socialJob([], 'remote'));
    $cruise = collect(range(1, 2))->map(fn () => socialJob([], 'cruise'));

    $this->planner->planPlatform(SocialPost::FACEBOOK);

    $queued = queuedJobIds();
    expect($queued)->toHaveCount(3)
        ->and(array_intersect($queued, $remote->pluck('id')->all()))->toHaveCount(1)
        ->and(array_intersect($queued, $cruise->pluck('id')->all()))->toHaveCount(1);

    // Remote and cruise flyers have their own templates: none is passed.
    $asked = collect($this->flyers->made)->keyBy('job');
    expect($asked[array_values(array_intersect($queued, $remote->pluck('id')->all()))[0]]['template'])->toBeNull();

    // Next day: the last cruise job goes, then that hub has nothing left and is skipped.
    markAllPosted();
    $this->travelTo(Carbon::parse('2026-11-17 05:00', 'Africa/Harare'));
    $this->planner->planPlatform(SocialPost::FACEBOOK);
    markAllPosted();
    $this->travelTo(Carbon::parse('2026-11-18 05:00', 'Africa/Harare'));
    $third = $this->planner->planPlatform(SocialPost::FACEBOOK);

    expect($third)->toHaveCount(1)
        ->and($third[0]->job->hub->slug)->toBe('remote');
});

it('never queues a listing from a source that forbids reposting', function () {
    $remotive = socialJob(['source_name' => 'Remotive', 'is_featured' => true], 'remote');
    $remoteOk = socialJob(['source_name' => 'remote ok', 'flyer_url' => 'https://cdn.example.test/x.jpg'], 'remote');
    $allowed = socialJob(['source_name' => 'We Work Remotely'], 'remote');

    $this->planner->plan();

    expect(SocialPost::query()->whereIn('job_id', [$remotive->id, $remoteOk->id])->exists())->toBeFalse()
        ->and(queuedJobIds())->toBe([$allowed->id])
        ->and(fn () => $this->planner->queue($remotive, SocialPost::FACEBOOK))->toThrow(DomainException::class);
});

it('leaves out closed jobs and jobs whose deadline is under two days away', function () {
    $open = socialJobIn('Mining');
    socialJobIn('Banking', ['deadline_at' => now()->addHours(30)]);
    socialJobIn('Retail', ['deadline_at' => now()->subDay()]);
    Job::factory()->draft()->create();
    $noDeadline = socialJobIn('Farming', ['deadline_at' => null]);

    $this->planner->planPlatform(SocialPost::FACEBOOK);

    expect(queuedJobIds())->toEqualCanonicalizing([$open->id, $noDeadline->id]);
});

it('respects each platform\'s daily limit and gives LinkedIn the strongest job plus the remote one', function () {
    $strongest = socialJobIn('Mining', ['is_featured' => true, 'published_at' => now()->subHours(2)]);
    foreach (range(1, 11) as $n) {
        socialJobIn("Field {$n}");
    }
    $remote = socialJob([], 'remote');
    socialJob([], 'cruise');

    $this->planner->plan();

    $facebook = queuedJobIds(SocialPost::FACEBOOK);
    expect($facebook)->toHaveCount(8)
        ->and($facebook[0])->toBe($strongest->id)
        ->and(queuedJobIds(SocialPost::LINKEDIN))->toBe([$strongest->id, $remote->id]);

    // The LinkedIn post of a job reuses the flyer made for Facebook.
    $pair = SocialPost::query()->where('job_id', $strongest->id)->pluck('flyer_path', 'platform');
    expect($pair[SocialPost::LINKEDIN])->toBe($pair[SocialPost::FACEBOOK])
        ->and(collect($this->flyers->made)->where('job', $strongest->id))->toHaveCount(1);
});

it('adds nothing when it runs a second time the same day', function () {
    foreach (range(1, 4) as $n) {
        socialJobIn("Field {$n}");
    }
    // A second job in a category that already has its pick: it must wait for another day.
    socialJob(['category_id' => Category::query()->where('name', 'Field 1')->value('id')]);
    socialJob([], 'remote');
    socialJob([], 'remote');

    $this->planner->plan();
    $first = SocialPost::query()->orderBy('id')->get(['id', 'job_id', 'platform', 'scheduled_for'])->toArray();

    $again = $this->planner->plan();

    expect($again[SocialPost::FACEBOOK])->toBe([])
        ->and($again[SocialPost::LINKEDIN])->toBe([])
        ->and(SocialPost::query()->orderBy('id')->get(['id', 'job_id', 'platform', 'scheduled_for'])->toArray())->toBe($first)
        ->and($first)->toHaveCount(5 + 2);
});

it('schedules posts inside the window, at least the gap apart, spread across the day', function () {
    foreach (range(1, 12) as $n) {
        socialJobIn("Field {$n}");
    }

    $this->planner->planPlatform(SocialPost::FACEBOOK);

    $times = SocialPost::query()->orderBy('scheduled_for')->get()->map(fn (SocialPost $post) => harareMinutes($post->scheduled_for))->all();
    expect($times)->toHaveCount(8)
        ->and(min($times))->toBeGreaterThanOrEqual(7 * 60)
        ->and(max($times))->toBeLessThanOrEqual(20 * 60)
        ->and(min($times))->toBeLessThan(9 * 60)
        ->and(max($times))->toBeGreaterThan(18 * 60);

    foreach (range(1, count($times) - 1) as $i) {
        expect($times[$i] - $times[$i - 1])->toBeGreaterThanOrEqual(90);
    }
    foreach (SocialPost::all() as $post) {
        expect($post->scheduled_for->copy()->timezone('Africa/Harare')->toDateString())->toBe('2026-11-16');
    }
});

it('fits a late plan into what is left of the day and keeps clear of posts already there', function () {
    $this->travelTo(Carbon::parse('2026-11-16 15:10', 'Africa/Harare'));
    foreach (range(1, 6) as $n) {
        socialJobIn("Field {$n}");
    }
    $existing = socialPost(socialJobIn('Pinned'), SocialPost::FACEBOOK, ['scheduled_for' => Carbon::parse('2026-11-16 17:00', 'Africa/Harare')->utc()]);

    $this->planner->planPlatform(SocialPost::FACEBOOK);

    $times = SocialPost::query()->orderBy('scheduled_for')->get()->map(fn (SocialPost $post) => harareMinutes($post->scheduled_for))->all();
    expect(count($times))->toBeGreaterThan(1)->toBeLessThanOrEqual(4)
        ->and(min($times))->toBeGreaterThanOrEqual(15 * 60 + 10)
        ->and(max($times))->toBeLessThanOrEqual(20 * 60)
        ->and($existing->fresh()->scheduled_for->equalTo($existing->scheduled_for))->toBeTrue();
    foreach (range(1, count($times) - 1) as $i) {
        expect($times[$i] - $times[$i - 1])->toBeGreaterThanOrEqual(90);
    }
});

it('rotates the templates across the day\'s generated flyers', function () {
    foreach (range(1, 5) as $n) {
        socialJobIn("Field {$n}");
    }

    $this->planner->planPlatform(SocialPost::FACEBOOK);

    expect(SocialPost::query()->orderBy('scheduled_for')->pluck('template')->all())
        ->toBe(['navy-bold', 'lime-split', 'clean-card', 'navy-bold', 'lime-split']);
});

it('gives every category a turn: one posted yesterday waits behind those never posted', function () {
    config(['social.platforms.facebook.daily_limit' => 1]);
    $mining = Category::factory()->create(['name' => 'Mining']);
    $company = Company::factory()->create();
    socialJob(['category_id' => $mining->id, 'company_id' => $company->id, 'is_featured' => true]);
    socialJob(['category_id' => $mining->id, 'company_id' => $company->id, 'is_featured' => true]);
    $banking = socialJobIn('Banking');

    $first = $this->planner->planPlatform(SocialPost::FACEBOOK);
    markAllPosted();
    $this->travelTo(Carbon::parse('2026-11-17 05:00', 'Africa/Harare'));
    $second = $this->planner->planPlatform(SocialPost::FACEBOOK);

    expect($first[0]->job->category_id)->toBe($mining->id)
        ->and($second[0]->job->id)->toBe($banking->id);
});

it('drops yesterday\'s unsent posts so the jobs are chosen afresh, but keeps posts queued by hand', function () {
    $stale = socialJobIn('Mining');
    $pinned = socialJobIn('Banking');
    $yesterday = now()->subDay()->addHours(6);
    socialPost($stale, SocialPost::FACEBOOK, ['scheduled_for' => $yesterday]);
    socialPost($pinned, SocialPost::FACEBOOK, ['scheduled_for' => $yesterday, 'pinned' => true]);

    $this->planner->planPlatform(SocialPost::FACEBOOK);

    $posts = SocialPost::query()->orderBy('scheduled_for')->get();
    expect($posts)->toHaveCount(2)
        ->and($posts[0]->job_id)->toBe($pinned->id)
        ->and($posts[0]->pinned)->toBeTrue()
        ->and(harareMinutes($posts[0]->scheduled_for))->toBe(7 * 60)
        ->and($posts[1]->job_id)->toBe($stale->id)
        ->and($posts[1]->scheduled_for->isAfter($posts[0]->scheduled_for->copy()->addMinutes(89)))->toBeTrue();
});

it('writes nothing and makes no flyer on a dry run', function () {
    socialJobIn('Mining', ['flyer_url' => 'https://cdn.example.test/own.jpg']);
    socialJobIn('Banking');

    $picks = $this->planner->plan(dryRun: true);

    expect($picks[SocialPost::FACEBOOK])->toHaveCount(2)
        ->and($picks[SocialPost::FACEBOOK][0]->original)->toBeTrue()
        ->and($picks[SocialPost::FACEBOOK][0]->reason)->toBe('has its own flyer')
        ->and($picks[SocialPost::FACEBOOK][1]->template)->toBe('navy-bold')
        ->and(SocialPost::count())->toBe(0)
        ->and($this->flyers->made)->toBe([]);
});

it('queues a job by hand at the front or after the queue, and pins it', function () {
    foreach (range(1, 3) as $n) {
        socialJobIn("Field {$n}");
    }
    $this->planner->planPlatform(SocialPost::FACEBOOK);
    $last = SocialPost::query()->max('scheduled_for');

    $front = $this->planner->queue(socialJobIn('Urgent'), SocialPost::FACEBOOK, front: true);
    $back = $this->planner->queue(socialJobIn('Later'), SocialPost::FACEBOOK);

    expect($front->pinned)->toBeTrue()
        ->and($front->scheduled_for->equalTo(now()))->toBeTrue()
        ->and($front->flyer_path)->not->toBeNull()
        ->and($front->caption)->not->toBeEmpty()
        ->and($back->scheduled_for->greaterThanOrEqualTo(Carbon::parse($last)->addMinutes(90)))->toBeTrue();
});
