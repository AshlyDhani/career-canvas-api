<?php

namespace App\Domains\Admin\Enums;

/** Stream D — why a visitor flagged a job (Module 13, Trust & Safety). */
enum ReportReason: string
{
    case Scam = 'scam';
    case Spam = 'spam';
    case Expired = 'expired';
    case Misleading = 'misleading';
    case Duplicate = 'duplicate';
    case Other = 'other';

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(fn (self $r) => $r->value, self::cases());
    }
}
