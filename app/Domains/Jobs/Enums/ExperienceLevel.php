<?php

namespace App\Domains\Jobs\Enums;

/**
 * Experience levels — mirrors the frontend `level` filter (src/routes/jobs.tsx).
 */
enum ExperienceLevel: string
{
    case Entry = 'Entry';
    case Mid = 'Mid';
    case Senior = 'Senior';
    case LeadStaff = 'Lead / Staff';

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(fn (self $l) => $l->value, self::cases());
    }
}
