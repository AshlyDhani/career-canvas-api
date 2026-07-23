<?php

namespace App\Domains\Monetization\Enums;

/** Stream D — kind of ad occupying a slot (Module 10). */
enum AdType: string
{
    case AdSense = 'adsense'; // Google AdSense unit (client + slot ids)
    case Banner = 'banner';   // self-served paid banner (image + target)
    case House = 'house';     // internal/house promo

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(fn (self $t) => $t->value, self::cases());
    }
}
