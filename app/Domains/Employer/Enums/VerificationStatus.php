<?php

namespace App\Domains\Employer\Enums;

/**
 * Admin approval state of an employer profile → drives the "verified" badge.
 */
enum VerificationStatus: string
{
    case Pending = 'pending';
    case Verified = 'verified';
    case Rejected = 'rejected';

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(fn (self $c) => $c->value, self::cases());
    }
}
