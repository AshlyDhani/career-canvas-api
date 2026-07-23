<?php

namespace App\Domains\Jobs\Enums;

/**
 * Employment types — mirrors the frontend `type` filter (src/routes/jobs.tsx).
 */
enum EmploymentType: string
{
    case FullTime = 'Full-time';
    case Contract = 'Contract';
    case PartTime = 'Part-time';
    case Internship = 'Internship';

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(fn (self $t) => $t->value, self::cases());
    }
}
