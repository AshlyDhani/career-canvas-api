<?php

namespace App\Domains\Jobs\Enums;

/**
 * How a candidate applies to a listing — the routing behind the "Apply Now"
 * button (docs/API.md §2, exposed as `apply.method` on the job resource).
 *
 * Resolution is ordered: a direct employer post always wins (the platform owns
 * the application), then explicit instructions from the source/employer, then
 * a bare external link, then nothing.
 */
enum ApplyMethod: string
{
    /** Apply in-platform: POST /api/job-posts/{id}/apply, screening questions included. */
    case Internal = 'internal';

    /** The listing tells the candidate how to apply (email, deadline, subject line…). */
    case Instructions = 'instructions';

    /** Send the candidate to `apply_url` on the source/employer site. */
    case External = 'external';

    /** No route available — the listing carries neither instructions nor a link. */
    case None = 'none';

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(fn (self $m) => $m->value, self::cases());
    }
}
