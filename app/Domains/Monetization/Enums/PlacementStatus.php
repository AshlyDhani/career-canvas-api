<?php

namespace App\Domains\Monetization\Enums;

/** Stream D — state of a featured/sponsored placement or contact-access purchase. */
enum PlacementStatus: string
{
    case Pending = 'pending';     // awaiting payment confirmation
    case Active = 'active';       // live within its window
    case Expired = 'expired';     // window elapsed
    case Cancelled = 'cancelled'; // pulled by admin / refunded

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(fn (self $s) => $s->value, self::cases());
    }
}
