<?php

namespace App\Domains\Candidate\Enums;

/**
 * The three fixed platform hubs (blueprint / Stream A `hubs` table).
 *
 * Stream A OWNS the `hubs` table; this enum is a local, read-only mirror of the
 * fixed slugs so the Candidate stream can validate `hub` on saved jobs, alerts
 * and tracker entries WITHOUT a cross-stream FK (docs/BACKEND_PLAN.md §3/§5).
 * If Stream A ever changes the hub set it must be announced; this enum follows.
 */
enum Hub: string
{
    case Zimbabwe = 'zimbabwe';
    case CruiseShip = 'cruise-ship';
    case Remote = 'remote';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(fn (self $h) => $h->value, self::cases());
    }
}
