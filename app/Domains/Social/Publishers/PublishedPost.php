<?php

namespace App\Domains\Social\Publishers;

/** What a platform returned for a post that went out. */
final readonly class PublishedPost
{
    public function __construct(
        public string $id,
        public ?string $url = null,
    ) {}
}
