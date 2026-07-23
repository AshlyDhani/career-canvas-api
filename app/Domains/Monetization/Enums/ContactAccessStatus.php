<?php

namespace App\Domains\Monetization\Enums;

/** Stream D — state of a contact-access purchase (the paid half of the consent gate). */
enum ContactAccessStatus: string
{
    case Pending = 'pending';     // paid/awaiting confirmation; contact still hidden
    case Active = 'active';       // paid AND consented → contact revealable
    case Expired = 'expired';
    case Refunded = 'refunded';

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(fn (self $s) => $s->value, self::cases());
    }
}
