<?php

namespace App\Domains\Social\Publishers;

use App\Domains\Social\Models\SocialPost;

/** One social platform a job flyer can be posted to. */
interface Publisher
{
    /** The platform key stored on social_posts.platform. */
    public function platform(): string;

    /** False until the platform's credentials are set: nothing is sent, nothing is counted as a failure. */
    public function isConfigured(): bool;

    /**
     * Post the flyer and caption. Returns what the platform called the post.
     *
     * @throws PublishFailed when the platform refuses or cannot be reached
     */
    public function publish(SocialPost $post): PublishedPost;
}
