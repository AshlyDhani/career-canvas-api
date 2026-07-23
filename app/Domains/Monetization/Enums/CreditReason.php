<?php

namespace App\Domains\Monetization\Enums;

/** Stream D — why a credit ledger entry was written (Module 10). */
enum CreditReason: string
{
    case Purchase = 'purchase';       // +grant from a confirmed credit_topup payment
    case AdminGrant = 'admin_grant';  // +grant issued by an admin
    case Posting = 'posting';         // -spend on a paid direct posting
    case Featured = 'featured';       // -spend on a featured/sponsored placement
    case ContactAccess = 'contact_access'; // -spend to unlock a candidate's contact
    case Refund = 'refund';           // +grant reversing a prior spend

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(fn (self $r) => $r->value, self::cases());
    }
}
