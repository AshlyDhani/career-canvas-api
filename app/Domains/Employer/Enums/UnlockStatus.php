<?php

namespace App\Domains\Employer\Enums;

/**
 * Consent state of a contact-unlock request. Contact details are revealed to
 * the employer ONLY while Accepted (server-enforced; see BACKEND_PLAN §5).
 */
enum UnlockStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Declined = 'declined';

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(fn (self $c) => $c->value, self::cases());
    }
}
