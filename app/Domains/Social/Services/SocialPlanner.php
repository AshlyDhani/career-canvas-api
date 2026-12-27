<?php

namespace App\Domains\Social\Services;

use App\Domains\Jobs\Enums\HubSlug;
use App\Domains\Jobs\Models\Hub;
use App\Domains\Jobs\Models\Job;
use App\Domains\Social\Contracts\MakesFlyers;
use App\Domains\Social\Models\SocialPost;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Chooses which jobs go out on each platform on a given day and queues them.
 *
 * The order of a day:
 *   1. Every eligible job that arrived with its own flyer, newest first. They
 *      take the front of the day; whatever does not fit leads the next day.
 *   2. The best local (Zimbabwe hub) job of each category, one per category,
 *      so every field of work gets a turn. See score() for "best".
 *   3. One remote job and one cruise ship job, when that hub has something
 *      that has not been posted yet.
 * The second and third groups are interleaved (strongest local job, remote,
 * cruise, then the other categories) so a platform with a small daily limit
 * still gets the strongest job plus the remote one.
 *
 * A job is eligible when it is published and open, its deadline is at least
 * `social.min_days_to_deadline` days away, its source is not one we may not
 * repost, and it has never been queued on that platform. Planning is safe to
 * run twice: the second run finds the day full, or its categories covered.
 */
class SocialPlanner
{
    public function __construct(private readonly CaptionWriter $captions) {}

    /**
     * Plan one day for every platform.
     *
     * @return array<string, list<PlannedPost>>
     */
    public function plan(?CarbonInterface $day = null, bool $dryRun = false): array
    {
        $plans = [];
        foreach (SocialPost::PLATFORMS as $platform) {
            $plans[$platform] = $this->planPlatform($platform, $day, $dryRun);
        }

        return $plans;
    }

    /**
     * Plan one day for one platform. With $dryRun nothing is written and no
     * flyer is made: the picks come back with the reason each was chosen.
     *
     * @return list<PlannedPost>
     */
    public function planPlatform(string $platform, ?CarbonInterface $day = null, bool $dryRun = false): array
    {
        $day = $this->day($day);
        $dayStart = $this->stored($day);
        $dayEnd = $this->stored($day->addDay());

        // Posts queued for an earlier day that never went out (the platform was
        // not connected, or the server was down) are dropped so their jobs are
        // chosen afresh. Posts an admin queued by hand are kept and moved up.
        $stale = SocialPost::query()
            ->where('platform', $platform)
            ->where('status', SocialPost::QUEUED)
            ->where('scheduled_for', '<', $dayStart);
        $ignore = [];
        if ($dryRun) {
            $ignore = (clone $stale)->where('pinned', false)->pluck('id')->all();
        } else {
            (clone $stale)->where('pinned', false)->delete();
            $this->carryOver((clone $stale)->where('pinned', true)->orderBy('scheduled_for')->get(), $platform, $day);
        }

        $today = SocialPost::query()
            ->where('platform', $platform)
            ->where('status', '!=', SocialPost::SKIPPED)
            ->whereNotIn('id', $ignore)
            ->where(function (Builder $q) use ($dayStart, $dayEnd, $dryRun) {
                $q->where(fn (Builder $w) => $w->where('scheduled_for', '>=', $dayStart)->where('scheduled_for', '<', $dayEnd))
                    ->orWhere(fn (Builder $w) => $w->where('posted_at', '>=', $dayStart)->where('posted_at', '<', $dayEnd));
                if ($dryRun) {
                    // A real run would move these to today first.
                    $q->orWhere(fn (Builder $w) => $w->where('status', SocialPost::QUEUED)->where('pinned', true)->where('scheduled_for', '<', $dayStart));
                }
            })
            ->with('job:id,hub_id,category_id')
            ->get();

        $limit = max(0, (int) config("social.platforms.{$platform}.daily_limit", 0));
        $remaining = $limit - $today->count();
        if ($remaining < 1) {
            return [];
        }

        $hubs = Hub::query()->pluck('id', 'slug')->map(fn ($id) => (int) $id);
        $localHub = $hubs[HubSlug::Zimbabwe->value] ?? null;
        $relations = ['company', 'category', 'location', 'hub', 'jobPost'];

        // 1. Jobs with their own flyer, newest first.
        $originals = $this->eligible($platform, $day, $ignore)
            ->where(fn (Builder $q) => $this->whereOwnFlyer($q))
            ->with($relations)
            ->orderByDesc('published_at')->orderByDesc('id')
            ->limit($remaining)
            ->get();

        $picks = [];
        foreach ($originals as $job) {
            $picks[] = ['job' => $job, 'reason' => 'has its own flyer', 'original' => true, 'score' => null, 'kind' => 'original'];
        }

        // 2 and 3. The scored picks, from everything that has no flyer of its own.
        $room = $remaining - count($picks);
        if ($room > 0) {
            $pool = $this->eligible($platform, $day, $ignore)
                ->where(fn (Builder $q) => $q->whereNot(fn (Builder $w) => $this->whereOwnFlyer($w)))
                ->with($relations)
                ->get();
            $liveJobs = Job::query()->published()->whereNotNull('company_id')
                ->selectRaw('company_id, count(*) as live')->groupBy('company_id')
                ->pluck('live', 'company_id');

            $scored = $pool->map(function (Job $job) use ($liveJobs) {
                $score = $this->score($job, (int) ($liveJobs[$job->company_id] ?? 0));

                return ['job' => $job, 'score' => $score['points'], 'why' => $score['why']];
            })->sort(fn (array $a, array $b) => [$b['score'], $b['job']->published_at?->getTimestamp() ?? 0, $b['job']->id]
                <=> [$a['score'], $a['job']->published_at?->getTimestamp() ?? 0, $a['job']->id])->values();

            $coveredHubs = $today->toBase()->map(fn (SocialPost $post) => $post->job?->hub_id)
                ->merge($originals->pluck('hub_id'))->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
            $coveredCategories = $today->toBase()->filter(fn (SocialPost $post) => (int) $post->job?->hub_id === $localHub)
                ->map(fn (SocialPost $post) => (int) $post->job?->category_id)
                ->merge($originals->toBase()->where('hub_id', $localHub)->map(fn (Job $job) => (int) $job->category_id))
                ->unique()->values()->all();

            $locals = $this->localPicks($scored->where('job.hub_id', $localHub), $coveredCategories, $platform, $ignore);
            $sequence = array_filter([
                array_shift($locals),
                $this->hubPick($scored, $hubs[HubSlug::Remote->value] ?? null, $coveredHubs, 'the day\'s remote job', 'remote'),
                $this->hubPick($scored, $hubs[HubSlug::CruiseShip->value] ?? null, $coveredHubs, 'the day\'s cruise ship job', 'cruise'),
                ...$locals,
            ]);
            $picks = [...$picks, ...array_slice(array_values($sequence), 0, $room)];
        }

        // Times of day. Picks that do not fit the window are left for tomorrow.
        $slots = $this->slots($day, count($picks), $today->pluck('scheduled_for')->filter()->all());
        $picks = array_slice($picks, 0, count($slots));

        $rotation = array_values((array) config('social.flyers.rotation', []));
        $turn = $rotation === [] ? 0 : SocialPost::query()->where('platform', $platform)
            ->where('flyer_original', false)->whereIn('template', $rotation)->count();
        $variant = SocialPost::query()->where('platform', $platform)->count();

        $planned = [];
        foreach ($picks as $i => $pick) {
            /** @var Job $job */
            $job = $pick['job'];
            $template = null;
            if ($pick['kind'] === 'local' && $rotation !== []) {
                $template = $rotation[$turn++ % count($rotation)];
            }

            $plannedPost = new PlannedPost(
                job: $job,
                platform: $platform,
                scheduledFor: $slots[$i],
                reason: $pick['reason'],
                original: $pick['original'],
                template: $template,
                score: $pick['score'],
            );

            if (! $dryRun) {
                $plannedPost->post = $this->store($job, $platform, $slots[$i], $template, $variant++);
            }

            $planned[] = $plannedPost;
        }

        return $planned;
    }

    /**
     * How strong a job is as a flyer. Big, known employers win:
     *   - company size: 12 x log2(1 + the company's live jobs), at most 40
     *   - the employer posted it on the site themselves: +30
     *   - featured job: +25, featured company: +10
     *   - the company has a logo: +10 (the flyer looks better)
     *   - the salary is stated: +10
     *   - freshness: published within a day +20, three days +12, a week +6
     * Ties go to the newer job.
     *
     * @return array{points: int, why: list<string>}
     */
    public function score(Job $job, int $liveJobs): array
    {
        $points = 0;
        $why = [];

        if ($liveJobs > 0) {
            $points += min(40, (int) round(12 * log(1 + $liveJobs, 2)));
            $why[] = $liveJobs === 1 ? '1 live job' : "{$liveJobs} live jobs";
        }
        if ($job->job_post_id !== null) {
            $points += 30;
            $why[] = 'posted by the employer';
        }
        if ($job->is_featured) {
            $points += 25;
            $why[] = 'featured';
        }
        if ($job->company?->is_featured) {
            $points += 10;
            $why[] = 'featured company';
        }
        if (filled($job->company?->logo_url)) {
            $points += 10;
            $why[] = 'logo';
        }
        if (filled($job->salary_display) || $job->salary_min) {
            $points += 10;
            $why[] = 'salary';
        }

        $age = $job->published_at ? $job->published_at->diffInHours(now(), true) : null;
        if ($age !== null && $age <= 24) {
            $points += 20;
            $why[] = 'new today';
        } elseif ($age !== null && $age <= 72) {
            $points += 12;
            $why[] = 'new this week';
        } elseif ($age !== null && $age <= 168) {
            $points += 6;
        }

        return ['points' => $points, 'why' => $why];
    }

    /**
     * Queue one job by hand (the admin's "Queue this job"). $front sends it
     * out at the next run of the publisher; otherwise it takes the next free
     * time after everything already queued. Such a post is pinned: the
     * planner never drops it.
     *
     * @throws DomainException for a listing whose source forbids reposting
     */
    public function queue(Job $job, string $platform, bool $front = false): SocialPost
    {
        if ($this->mayNotRepost($job)) {
            throw new DomainException("Listings from {$job->source_name} may not be reposted.");
        }

        $post = SocialPost::query()->firstOrNew(['job_id' => $job->id, 'platform' => $platform]);
        if ($post->exists && $post->status === SocialPost::POSTED) {
            return $post;
        }

        $job->loadMissing(['hub', 'jobPost']);
        $template = null;
        $rotation = array_values((array) config('social.flyers.rotation', []));
        if (! $this->hasOwnFlyer($job) && $job->hub?->slug === HubSlug::Zimbabwe->value && $rotation !== []) {
            $turn = SocialPost::query()->where('platform', $platform)
                ->where('flyer_original', false)->whereIn('template', $rotation)->count();
            $template = $rotation[$turn % count($rotation)];
        }

        $post->fill([
            'status' => SocialPost::QUEUED,
            'scheduled_for' => $front ? now() : $this->stored($this->nextFreeTime($platform)),
            'pinned' => true,
            'attempts' => 0,
            'error' => null,
        ]);
        if (blank($post->flyer_path) && blank($post->flyer_url)) {
            $this->attachFlyer($post, $job, $template);
        }
        if (blank($post->caption)) {
            $post->caption = $this->captions->write($job, $platform, SocialPost::query()->where('platform', $platform)->count());
        }
        $post->save();

        return $post;
    }

    /** True for a listing from a source whose terms forbid redistribution. */
    public function mayNotRepost(Job $job): bool
    {
        $excluded = array_map(fn ($source) => mb_strtolower(trim((string) $source)), (array) config('social.excluded_sources', []));

        return in_array(mb_strtolower(trim((string) $job->source_name)), $excluded, true);
    }

    /** The cheap signal that a job arrived with a flyer (no download, no image check). */
    public function hasOwnFlyer(Job $job): bool
    {
        return filled($job->flyer_url) || ($job->job_post_id !== null && filled($job->jobPost?->flyer_url));
    }

    /**
     * Times for $count posts on $day: spread evenly over what is left of the
     * posting window, at least the configured gap apart from each other and
     * from the posts already there ($taken). Fewer come back when the window
     * cannot hold them all.
     *
     * @param  array<int, CarbonInterface>  $taken
     * @return list<CarbonImmutable>
     */
    public function slots(CarbonInterface $day, int $count, array $taken = []): array
    {
        [$from, $to] = $this->window($this->day($day));
        $gap = max(1, (int) config('social.window.gap_minutes', 90)) * 60;

        $start = $from->getTimestamp();
        $end = $to->getTimestamp();
        $now = (int) (ceil(now()->getTimestamp() / 300) * 300);
        if ($now > $start) {
            $start = $now;
        }
        if ($count < 1 || $start >= $end) {
            return [];
        }

        $count = min($count, max(1, intdiv($end - $start, $gap)));
        $step = ($end - $start) / $count;
        $busy = array_map(fn (CarbonInterface $time) => $time->getTimestamp(), array_values($taken));

        $slots = [];
        $last = null;
        for ($i = 0; $i < $count; $i++) {
            $at = (int) (round(($start + ($i + 0.5) * $step) / 300) * 300);
            if ($last !== null && $at < $last + $gap) {
                $at = $last + $gap;
            }
            do {
                $moved = false;
                foreach ($busy as $other) {
                    if (abs($at - $other) < $gap) {
                        $at = $other + $gap;
                        $moved = true;
                    }
                }
            } while ($moved);

            if ($at > $end) {
                break;
            }
            $slots[] = CarbonImmutable::createFromTimestamp($at, $from->getTimezone());
            $last = $at;
        }

        return $slots;
    }

    /**
     * Jobs that may be posted on this platform on this day.
     *
     * @param  array<int, int>  $ignore  ids of queued posts a real run would drop first
     * @return Builder<Job>
     */
    private function eligible(string $platform, CarbonImmutable $day, array $ignore = []): Builder
    {
        $excluded = array_map(fn ($source) => mb_strtolower(trim((string) $source)), (array) config('social.excluded_sources', []));
        $deadline = $this->stored($day->addDays(max(0, (int) config('social.min_days_to_deadline', 2))));

        return Job::query()
            ->published()
            ->where(fn (Builder $q) => $q->whereNull('deadline_at')->orWhere('deadline_at', '>=', $deadline))
            ->when($excluded !== [], fn (Builder $q) => $q->whereNotIn(DB::raw("lower(coalesce(source_name, ''))"), $excluded))
            ->whereNotIn('id', SocialPost::query()->where('platform', $platform)->whereNotIn('id', $ignore)->select('job_id'));
    }

    /** @param  Builder<Job>  $query */
    private function whereOwnFlyer(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereNotNull('flyer_url')->where('flyer_url', '!=', ''))
            ->orWhereHas('jobPost', fn (Builder $q) => $q->whereNotNull('flyer_url')->where('flyer_url', '!=', ''));
    }

    /**
     * The best job of each category, one per category. Categories that have
     * waited longest for a post come first (never posted before any other),
     * then the stronger job. A platform set to `pick: strongest` skips the
     * waiting order and simply takes the strongest jobs.
     *
     * @param  Collection<int, array{job: Job, score: int, why: list<string>}>  $scored  strongest first
     * @param  array<int, int>  $covered  categories that already have a post today
     * @param  array<int, int>  $ignore
     * @return list<array<string, mixed>>
     */
    private function localPicks(Collection $scored, array $covered, string $platform, array $ignore): array
    {
        $best = [];
        foreach ($scored as $row) {
            $category = (int) $row['job']->category_id;
            if (! in_array($category, $covered, true) && ! isset($best[$category])) {
                $best[$category] = $row;
            }
        }

        $waiting = [];
        if (config("social.platforms.{$platform}.pick", 'rotate') !== 'strongest') {
            $timezone = (string) config('social.timezone', 'UTC');
            $waiting = SocialPost::query()
                ->join('job_listings', 'job_listings.id', '=', 'social_posts.job_id')
                ->where('social_posts.platform', $platform)
                ->whereIn('social_posts.status', [SocialPost::QUEUED, SocialPost::POSTED])
                ->whereNotIn('social_posts.id', $ignore)
                ->selectRaw('job_listings.category_id as category_id, max(social_posts.scheduled_for) as last_at')
                ->groupBy('job_listings.category_id')
                ->get()
                ->mapWithKeys(fn ($row) => [(int) $row->category_id => CarbonImmutable::parse($row->last_at, config('app.timezone'))->setTimezone($timezone)->toDateString()])
                ->all();
        }

        // $best is already strongest first; a stable sort by "last posted" keeps that order within a day.
        $order = array_keys($best);
        usort($order, fn (int $a, int $b) => [$waiting[$a] ?? '', array_search($a, array_keys($best), true)]
            <=> [$waiting[$b] ?? '', array_search($b, array_keys($best), true)]);

        return array_map(function (int $category) use ($best) {
            $row = $best[$category];
            $name = $row['job']->category?->name ?? 'uncategorised jobs';

            return [
                'job' => $row['job'],
                'reason' => "best in {$name}: score {$row['score']}".($row['why'] !== [] ? ' ('.implode(', ', $row['why']).')' : ''),
                'original' => false,
                'score' => $row['score'],
                'kind' => 'local',
            ];
        }, $order);
    }

    /**
     * The strongest unposted job of a hub, unless the hub already has a post today.
     *
     * @param  Collection<int, array{job: Job, score: int, why: list<string>}>  $scored  strongest first
     * @param  array<int, int>  $coveredHubs
     * @return array<string, mixed>|null
     */
    private function hubPick(Collection $scored, ?int $hubId, array $coveredHubs, string $label, string $kind): ?array
    {
        if ($hubId === null || in_array($hubId, $coveredHubs, true)) {
            return null;
        }

        $row = $scored->first(fn (array $row) => (int) $row['job']->hub_id === $hubId);
        if ($row === null) {
            return null;
        }

        return [
            'job' => $row['job'],
            'reason' => "{$label}: score {$row['score']}".($row['why'] !== [] ? ' ('.implode(', ', $row['why']).')' : ''),
            'original' => false,
            'score' => $row['score'],
            'kind' => $kind,
        ];
    }

    private function store(Job $job, string $platform, CarbonImmutable $at, ?string $template, int $variant): SocialPost
    {
        $post = new SocialPost([
            'job_id' => $job->id,
            'platform' => $platform,
            'status' => SocialPost::QUEUED,
            'scheduled_for' => $this->stored($at),
            'caption' => $this->captions->write($job, $platform, $variant),
            'template' => $template,
        ]);
        $this->attachFlyer($post, $job, $template);
        $post->save();

        return $post;
    }

    /**
     * Give the post its image: the one another platform's post of the same job
     * already has, or a fresh one from the flyer maker (which hands back the
     * job's own flyer when it has one). A failure here is not fatal: the
     * publisher tries again when the post is due.
     */
    private function attachFlyer(SocialPost $post, Job $job, ?string $template): void
    {
        $sibling = SocialPost::query()->where('job_id', $job->id)->where('platform', '!=', $post->platform)
            ->whereNotNull('flyer_path')->latest('id')->first();
        if ($sibling !== null) {
            $post->fill($sibling->only(['flyer_path', 'flyer_url', 'flyer_original', 'template']));

            return;
        }

        try {
            $post->useFlyer(app(MakesFlyers::class)->for($job, $template));
        } catch (Throwable $e) {
            Log::warning('Social: no flyer could be made at planning time.', ['job' => $job->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Move hand-queued posts that missed their day to the front of this one.
     *
     * @param  Collection<int, SocialPost>  $posts
     */
    private function carryOver(Collection $posts, string $platform, CarbonImmutable $day): void
    {
        if ($posts->isEmpty()) {
            return;
        }

        [$from] = $this->window($day);
        $gap = max(1, (int) config('social.window.gap_minutes', 90));
        $at = $from->max(CarbonImmutable::now($from->getTimezone()));
        foreach ($posts as $post) {
            $post->update(['scheduled_for' => $this->stored($at)]);
            $at = $at->addMinutes($gap);
        }
    }

    /** The next time a hand-queued post can go out without crowding the queue. */
    private function nextFreeTime(string $platform): CarbonImmutable
    {
        $timezone = (string) config('social.timezone', 'UTC');
        $gap = max(1, (int) config('social.window.gap_minutes', 90));
        $now = CarbonImmutable::now($timezone);

        $latest = SocialPost::query()->where('platform', $platform)
            ->whereIn('status', [SocialPost::QUEUED, SocialPost::POSTED])
            ->max(DB::raw('coalesce(posted_at, scheduled_for)'));
        $at = $now;
        if ($latest !== null) {
            $after = CarbonImmutable::parse($latest, config('app.timezone'))->setTimezone($timezone)->addMinutes($gap);
            $at = $after->max($now);
        }

        [$from, $to] = $this->window($at->startOfDay());
        if ($at->lessThan($from)) {
            return $from;
        }
        if ($at->greaterThan($to)) {
            return $this->window($at->addDay()->startOfDay())[0];
        }

        return $at;
    }

    /** Midnight of the day being planned, in the social timezone. */
    private function day(?CarbonInterface $day): CarbonImmutable
    {
        $timezone = (string) config('social.timezone', 'UTC');

        return $day === null
            ? CarbonImmutable::now($timezone)->startOfDay()
            : CarbonImmutable::parse($day->format('Y-m-d'), $timezone)->startOfDay();
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} the posting window of a day */
    private function window(CarbonImmutable $day): array
    {
        return [
            $day->setTimeFromTimeString((string) config('social.window.from', '07:00')),
            $day->setTimeFromTimeString((string) config('social.window.to', '20:00')),
        ];
    }

    /** A moment in the timezone the database stores (binding a Carbon does not convert it). */
    private function stored(CarbonInterface $moment): CarbonImmutable
    {
        return CarbonImmutable::instance($moment)->setTimezone((string) config('app.timezone', 'UTC'));
    }
}
