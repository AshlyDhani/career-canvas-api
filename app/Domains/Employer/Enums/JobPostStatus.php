<?php

namespace App\Domains\Employer\Enums;

/**
 * Lifecycle of a direct employer job post (BACKEND_PLAN §5):
 * draft → pending (awaiting admin approval) → live → closed / expired.
 */
enum JobPostStatus: string
{
    case Draft = 'draft';
    case Pending = 'pending';
    case Live = 'live';
    case Closed = 'closed';
    case Expired = 'expired';

    /**
     * Statuses whose posts are publicly visible (embed + public listings).
     *
     * @return array<int, self>
     */
    public static function publiclyVisible(): array
    {
        return [self::Live];
    }

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(fn (self $c) => $c->value, self::cases());
    }
}
