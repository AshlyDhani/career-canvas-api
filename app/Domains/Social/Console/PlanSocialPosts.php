<?php

namespace App\Domains\Social\Console;

use App\Domains\Social\Models\SocialPost;
use App\Domains\Social\Publishers\PublisherManager;
use App\Domains\Social\Services\PlannedPost;
use App\Domains\Social\Services\SocialPlanner;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Throwable;

/**
 * Builds the day's social media queue (see SocialPlanner for how jobs are
 * chosen). Runs every morning before the posting window opens; running it
 * again the same day adds nothing.
 */
class PlanSocialPosts extends Command
{
    protected $signature = 'social:plan
        {--date= : The day to plan, as YYYY-MM-DD in the social timezone (default: today)}
        {--dry-run : Show the picks and why each was chosen, without queueing anything or making flyers}';

    protected $description = 'Choose and queue the jobs that go out on social media for a day';

    public function handle(SocialPlanner $planner, PublisherManager $publishers): int
    {
        if (! config('social.enabled')) {
            $this->info('Social posting is switched off (SOCIAL_ENABLED). Nothing planned.');

            return self::SUCCESS;
        }

        $timezone = (string) config('social.timezone', 'UTC');
        try {
            $day = $this->option('date')
                ? CarbonImmutable::createFromFormat('!Y-m-d', (string) $this->option('date'), $timezone)
                : CarbonImmutable::now($timezone)->startOfDay();
        } catch (Throwable) {
            $day = null;
        }
        if (! $day) {
            $this->error('--date must look like 2026-12-31.');

            return self::INVALID;
        }

        $dry = (bool) $this->option('dry-run');
        $this->line(($dry ? 'Dry run for ' : 'Plan for ').$day->format('l j F Y')." ({$timezone})");

        foreach ($planner->plan($day, $dry) as $platform => $posts) {
            $label = SocialPost::platformLabel($platform);
            $connected = $publishers->for($platform)->isConfigured() ? 'connected' : 'not connected yet, posts will wait in the queue';
            $this->newLine();
            $this->line("<info>{$label}</info> ({$connected}): ".count($posts).' '.Str::plural('post', count($posts)).($dry ? ' would be queued' : ' queued'));

            if ($posts === []) {
                $this->line('  Nothing to add: the day is already planned, or no eligible job is waiting.');

                continue;
            }

            $this->table(['Time', 'Job', 'Company', 'Flyer', 'Why'], array_map(fn (PlannedPost $post) => [
                $post->scheduledFor->format('H:i'),
                Str::limit((string) $post->job->title, 42),
                Str::limit((string) ($post->job->company?->name ?? '-'), 24),
                $post->original ? 'own flyer' : ($post->template ?? ($post->post?->template ?: 'hub template')),
                $post->reason,
            ], $posts));
        }

        return self::SUCCESS;
    }
}
