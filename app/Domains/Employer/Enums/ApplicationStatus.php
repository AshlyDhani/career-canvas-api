<?php

namespace App\Domains\Employer\Enums;

/**
 * Applications-inbox pipeline (BACKEND_PLAN §5):
 * new → reviewed → shortlisted → rejected / hired.
 */
enum ApplicationStatus: string
{
    case New = 'new';
    case Reviewed = 'reviewed';
    case Shortlisted = 'shortlisted';
    case Rejected = 'rejected';
    case Hired = 'hired';

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(fn (self $c) => $c->value, self::cases());
    }
}
