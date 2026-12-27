<?php

namespace App\Domains\Social\Console;

use App\Domains\Social\Models\SocialPost;
use App\Domains\Social\Services\SocialPoster;
use Illuminate\Console\Command;

/**
 * Posts the queued flyers whose time has come: at most one per platform per
 * run, inside the posting hours. A platform without credentials is left alone.
 */
class PublishSocialPosts extends Command
{
    protected $signature = 'social:publish
        {--limit= : Most posts to send in this run, across all platforms}
        {--dry-run : Show what is due and what would happen, without posting or changing anything}';

    protected $description = 'Post the queued job flyers that are due on Facebook and LinkedIn';

    public function handle(SocialPoster $poster): int
    {
        if (! config('social.enabled')) {
            $this->info('Social posting is switched off (SOCIAL_ENABLED). Nothing posted.');

            return self::SUCCESS;
        }

        $limit = $this->option('limit') !== null ? max(0, (int) $this->option('limit')) : null;
        $results = $poster->run($limit, (bool) $this->option('dry-run'));

        if ($results === []) {
            $this->info('Nothing is due.');

            return self::SUCCESS;
        }

        foreach ($results as $result) {
            $label = SocialPost::platformLabel($result['platform']);
            $post = $result['post'] ? ' #'.$result['post']->id : '';
            $this->line("{$label}{$post}: {$result['outcome']}".($result['message'] !== '' ? " - {$result['message']}" : ''));
        }

        return self::SUCCESS;
    }
}
