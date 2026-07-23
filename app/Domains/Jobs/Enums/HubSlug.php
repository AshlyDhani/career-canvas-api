<?php

namespace App\Domains\Jobs\Enums;

/**
 * The three fixed hubs (docs/BACKEND_PLAN.md §5, Stream A). These slugs are
 * stable, seeded, and used for hub-scoped routing (/api/hubs/{hub}/jobs).
 */
enum HubSlug: string
{
    case Zimbabwe = 'zimbabwe';
    case CruiseShip = 'cruise-ship';
    case Remote = 'remote';

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(fn (self $h) => $h->value, self::cases());
    }
}
