<?php

namespace App\Domains\Employer\Console\Commands;

use App\Domains\Employer\Models\JobPost;
use App\Domains\Employer\Services\JobPostSyndicationService;
use Illuminate\Console\Command;

/**
 * Reconciles every employer post with its public listing.
 *
 * JobPostObserver keeps the two in step as posts change, so this exists for the
 * cases an observer cannot see: posts that predate syndication, and posts whose
 * `expires_at` has simply passed with no write to trigger an event. Safe to run
 * repeatedly - publish() upserts one listing per post.
 */
class SyndicateJobPosts extends Command
{
    protected $signature = 'employer:syndicate-posts';

    protected $description = 'Mirror live employer job posts into the public listing feed';

    public function handle(JobPostSyndicationService $syndication): int
    {
        $published = 0;
        $withdrawn = 0;

        JobPost::query()->chunkById(100, function ($posts) use ($syndication, &$published, &$withdrawn) {
            foreach ($posts as $post) {
                if ($post->isPubliclyVisible()) {
                    $syndication->publish($post);
                    $published++;

                    continue;
                }

                // Not public any more: sync() expires a post that ran its course
                // (it stays on the site as a closed job) and withdraws the rest.
                if ($syndication->sync($post) !== null) {
                    $withdrawn++;
                }
            }
        });

        $expired = $syndication->expireLapsed();

        $this->info("Syndicated {$published} live post(s); closed or withdrew {$withdrawn}; expired {$expired} lapsed listing(s).");

        return self::SUCCESS;
    }
}
