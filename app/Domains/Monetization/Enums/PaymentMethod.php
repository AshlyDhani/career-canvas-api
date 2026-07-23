<?php

namespace App\Domains\Monetization\Enums;

/**
 * Stream D — how a manual payment was tendered. Reflects the Zimbabwe rails:
 * bank transfer, mobile money (EcoCash/OneMoney), cash on collection, or other.
 */
enum PaymentMethod: string
{
    case BankTransfer = 'bank_transfer';
    case MobileMoney = 'mobile_money';
    case Cash = 'cash';
    case Other = 'other';

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(fn (self $m) => $m->value, self::cases());
    }
}
