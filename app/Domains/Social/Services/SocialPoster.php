<?php

namespace App\Domains\Social\Services;

use App\Domains\Jobs\Models\Job;
use App\Domains\Social\Contracts\MakesFlyers;
use App\Domains\Social\Models\SocialPost;
use App\Domains\Social\Publishers\PublisherManager;
use App\Domains\Social\Publishers\PublishFailed;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Sends queued posts whose time has come.
 *
 * Rules: one post per platform per run, never outside the posting window,
 * never closer than the configured gap to the platform's previous post, and
 * nothing at all on a platform that has no credentials yet (its posts stay
 * queued and no attempt is counted). A post that fails is tried again on the
 * next runs and marked failed after SocialPost::MAX_ATTEMPTS tries.
 */
class SocialPoster
{
    public const POSTED = 'posted';

    public const RETRY = 'retry';

    public const FAILED = 'failed';

    public const SKIPPED = 'skipped';

    public const NOT_CONFIGURED = 'not configured';

    public const WAITING = 'waiting';

    public function __construct(
        private readonly PublisherManager $publishers,
        private readonly CaptionWriter $captions,
    ) {}

    /**
     * Post whatever is due. With $dryRun nothing is sent or changed: the
     * result says what would happen.
     *
     * @return list<array{platform: string, post: SocialPost|null, outcome: string, message: string}>
     */
    public function run(?int $limit = null, bool $dryRun = false): array
    {
        $results = [];
        $sent = 0;

        foreach ($this->publishers->all() as $platform => $publisher) {
            $due = SocialPost::query()->due()->where('platform', $platform)
                ->orderBy('scheduled_for')->orderBy('id')->with('job.company')->get();
            if ($due->isEmpty()) {
                continue;
            }

            $hold = match (true) {
                ! $publisher->isConfigured() => [self::NOT_CONFIGURED, SocialPost::platformLabel($platform).' has no credentials yet; '.$due->count().' due '.($due->count() === 1 ? 'post stays' : 'posts stay').' queued.'],
                ! $this->insideWindow() => [self::WAITING, 'Outside the posting hours; '.$due->count().' due.'],
                ! $this->gapHasPassed($platform) => [self::WAITING, 'Too soon after the last '.SocialPost::platformLabel($platform).' post; '.$due->count().' due.'],
                $limit !== null && $sent >= $limit => [self::WAITING, 'Limit for this run reached; '.$due->count().' due.'],
                default => null,
            };
            if ($hold !== null) {
                $results[] = ['platform' => $platform, 'post' => null, 'outcome' => $hold[0], 'message' => $hold[1]];

                continue;
            }

            // One at a time; a job that has closed is passed over without using the turn.
            foreach ($due as $post) {
                if ($dryRun) {
                    $results[] = ['platform' => $platform, 'post' => $post, 'outcome' => 'would post', 'message' => (string) $post->job?->title];
                    break;
                }

                $outcome = $this->send($post);
                $results[] = ['platform' => $platform, 'post' => $post, 'outcome' => $outcome, 'message' => (string) ($post->error ?: $post->external_url ?: $post->job?->title)];
                if ($outcome !== self::SKIPPED) {
                    $sent++;
                    break;
                }
            }
        }

        return $results;
    }

    /**
     * Send one post now, whatever its scheduled time (the admin's "Post now"
     * comes straight here). Returns one of the outcome constants.
     */
    public function send(SocialPost $post): string
    {
        $publisher = $this->publishers->for($post->platform);
        if (! $publisher->isConfigured()) {
            return self::NOT_CONFIGURED;
        }
        if ($post->status === SocialPost::POSTED) {
            return self::POSTED;
        }

        $job = Job::query()->published()->with(['company', 'category', 'location', 'hub', 'jobPost'])->find($post->job_id);
        if ($job === null) {
            $post->update(['status' => SocialPost::SKIPPED, 'error' => 'The job closed before the post went out.']);

            return self::SKIPPED;
        }
        $post->setRelation('job', $job);

        try {
            $this->prepare($post, $job);
            $published = $publisher->publish($post);
        } catch (Throwable $e) {
            if (! $e instanceof PublishFailed) {
                Log::error('Social: unexpected error while posting.', ['post' => $post->id, 'error' => $e->getMessage()]);
            }

            $attempts = $post->attempts + 1;
            $final = $attempts >= SocialPost::MAX_ATTEMPTS;
            $post->update([
                'attempts' => $attempts,
                'error' => mb_substr($e->getMessage(), 0, 2000),
                'status' => $final ? SocialPost::FAILED : SocialPost::QUEUED,
            ]);

            return $final ? self::FAILED : self::RETRY;
        }

        $post->update([
            'status' => SocialPost::POSTED,
            'posted_at' => now(),
            'external_id' => $published->id,
            'external_url' => $published->url,
            'attempts' => $post->attempts + 1,
            'error' => null,
        ]);

        return self::POSTED;
    }

    /** Make sure the post has its image and its words before it goes out. */
    private function prepare(SocialPost $post, Job $job): void
    {
        $disk = Storage::disk((string) config('social.flyers.disk', 'public'));
        $onDisk = filled($post->flyer_path) && $disk->exists($post->flyer_path);

        if (! $onDisk && (blank($post->flyer_url) || filled($post->flyer_path))) {
            try {
                $post->useFlyer(app(MakesFlyers::class)->for($job, $post->flyer_original ? null : $post->template));
            } catch (Throwable $e) {
                throw new PublishFailed('The flyer could not be made: '.$e->getMessage(), previous: $e);
            }
        }
        if (blank($post->caption)) {
            $post->caption = $this->captions->write($job, $post->platform, $post->id);
        }
        if ($post->isDirty()) {
            $post->save();
        }
    }

    private function insideWindow(): bool
    {
        $now = CarbonImmutable::now((string) config('social.timezone', 'UTC'));
        $from = $now->setTimeFromTimeString((string) config('social.window.from', '07:00'));
        $to = $now->setTimeFromTimeString((string) config('social.window.to', '20:00'));

        return $now->betweenIncluded($from, $to);
    }

    private function gapHasPassed(string $platform): bool
    {
        $last = SocialPost::query()->where('platform', $platform)->where('status', SocialPost::POSTED)->max('posted_at');
        if ($last === null) {
            return true;
        }

        $gap = max(1, (int) config('social.window.gap_minutes', 90));

        // A couple of minutes of slack, so a post scheduled exactly one gap later is not held a whole run.
        return CarbonImmutable::parse($last, config('app.timezone'))->addMinutes($gap - 2)->lessThanOrEqualTo(now());
    }
}
