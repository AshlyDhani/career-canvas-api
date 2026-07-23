<?php

namespace App\Domains\Monetization\Enums;

/** Stream D — kind of paid promotion over a job (Module 10). */
enum PlacementType: string
{
    case Featured = 'featured';   // badged + boosted within its hub/category
    case Sponsored = 'sponsored'; // paid top-of-results slot, ordered by priority

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(fn (self $t) => $t->value, self::cases());
    }
}
