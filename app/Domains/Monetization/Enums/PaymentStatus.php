<?php

namespace App\Domains\Monetization\Enums;

/** Stream D — lifecycle of a manual payment (docs/BACKEND_PLAN.md §5, Module 10). */
enum PaymentStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Rejected = 'rejected';

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(fn (self $s) => $s->value, self::cases());
    }
}
