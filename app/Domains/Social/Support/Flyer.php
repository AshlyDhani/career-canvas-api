<?php

namespace App\Domains\Social\Support;

/**
 * The image that goes out with a social post about a job: either the flyer the
 * job arrived with (an employer upload or the one on the source listing), or
 * one of ours rendered from a template.
 */
final readonly class Flyer
{
    public function __construct(
        /** Path on the `public` disk, e.g. social/flyers/123-navy-bold.png. */
        public string $path,
        /** Absolute public URL of the same file. */
        public string $url,
        /** True when this is the job's own flyer, not one of our templates. */
        public bool $original,
        /** Template key for a generated flyer; null for an original. */
        public ?string $template = null,
    ) {}
}
