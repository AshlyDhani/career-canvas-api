<?php

namespace App\Domains\Shared\Enums;

/**
 * Account roles for the platform.
 *
 * Owned by Session 0 (Foundation). Other streams read this enum but must not
 * change its cases without announcing it in the shared channel (see
 * docs/BACKEND_PLAN.md §3).
 */
enum Role: string
{
    case Candidate = 'candidate';
    case Employer = 'employer';
    case Admin = 'admin';

    /** A business that books adverts (/advertise). Made by a booking or on the advertiser panel, never chosen at API sign-up. */
    case Advertiser = 'advertiser';

    /**
     * Roles a user is allowed to self-select at registration.
     *
     * `admin` is intentionally excluded - it is granted server-side only.
     *
     * @return array<int, string>
     */
    public static function selfAssignable(): array
    {
        return [self::Candidate->value, self::Employer->value];
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(fn (self $role) => $role->value, self::cases());
    }
}
