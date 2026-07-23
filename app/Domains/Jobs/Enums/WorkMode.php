<?php

namespace App\Domains\Jobs\Enums;

/**
 * Work modes — mirrors the frontend `Work mode` filter (src/routes/jobs.tsx).
 */
enum WorkMode: string
{
    case Remote = 'Remote';
    case Hybrid = 'Hybrid';
    case OnSite = 'On-site';

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(fn (self $m) => $m->value, self::cases());
    }
}
