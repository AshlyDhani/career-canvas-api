<?php

namespace App\Domains\Social\Services;

use App\Domains\Jobs\Models\Job;
use App\Domains\Social\Models\SocialPost;
use Carbon\CarbonImmutable;

/** One pick of the daily plan: which job, when, and why it was chosen. */
final class PlannedPost
{
    public function __construct(
        public readonly Job $job,
        public readonly string $platform,
        public readonly CarbonImmutable $scheduledFor,
        public readonly string $reason,
        public readonly bool $original = false,
        public readonly ?string $template = null,
        public readonly ?int $score = null,
        public ?SocialPost $post = null,
    ) {}
}
