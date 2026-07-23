<?php

namespace App\Domains\Admin\Enums;

/** Stream D — state of a moderation-queue item (Module 12). */
enum ModerationStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Resolved = 'resolved';

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(fn (self $s) => $s->value, self::cases());
    }
}
