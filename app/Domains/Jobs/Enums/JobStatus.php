<?php

namespace App\Domains\Jobs\Enums;

/**
 * Listing lifecycle status. Only `published` listings are publicly visible.
 */
enum JobStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Expired = 'expired';
    case Closed = 'closed';

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(fn (self $s) => $s->value, self::cases());
    }
}
