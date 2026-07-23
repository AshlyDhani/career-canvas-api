<?php

namespace App\Domains\Candidate\Enums;

/**
 * Delivery cadence for a per-hub job alert (Module 5).
 */
enum AlertFrequency: string
{
    case Instant = 'instant';
    case Daily = 'daily';
    case Weekly = 'weekly';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(fn (self $f) => $f->value, self::cases());
    }
}
