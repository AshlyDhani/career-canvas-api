<?php

namespace App\Domains\Candidate\Enums;

/**
 * How a candidate's CV may be exposed to employers (Module 4).
 *
 * - visible:   full CV, including name + contact, shown to consenting viewers.
 * - anonymous: CV content shown but identity masked (no name/contact) — mirrors
 *              the `talent-data.ts` ref-handle model on the frontend.
 * - hidden:    owner-only; never returned in any public/anonymous response.
 *
 * The consent contract (docs/BACKEND_PLAN.md §5, Stream B) is enforced in the
 * resources: contact details are never serialized for `anonymous` or `hidden`.
 */
enum CvVisibility: string
{
    case Visible = 'visible';
    case Anonymous = 'anonymous';
    case Hidden = 'hidden';

    /** Visibilities a viewer other than the owner may ever see. */
    public function isPublic(): bool
    {
        return $this === self::Visible || $this === self::Anonymous;
    }

    /** Whether identity (name + contact) may be serialized for this visibility. */
    public function revealsIdentity(): bool
    {
        return $this === self::Visible;
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(fn (self $v) => $v->value, self::cases());
    }
}
