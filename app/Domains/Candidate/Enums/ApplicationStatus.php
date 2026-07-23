<?php

namespace App\Domains\Candidate\Enums;

/**
 * Stages in the candidate's personal application tracker (Module 5).
 *
 * The pipeline is linear: Saved → Applied → Interview → Offer → Rejected.
 * A candidate can move an entry to any stage (they may, e.g., be rejected
 * straight after applying), but `rejected` is terminal.
 */
enum ApplicationStatus: string
{
    case Saved = 'saved';
    case Applied = 'applied';
    case Interview = 'interview';
    case Offer = 'offer';
    case Rejected = 'rejected';

    /**
     * The canonical order used for sorting / pipeline display.
     */
    public function order(): int
    {
        return match ($this) {
            self::Saved => 0,
            self::Applied => 1,
            self::Interview => 2,
            self::Offer => 3,
            self::Rejected => 4,
        };
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(fn (self $s) => $s->value, self::cases());
    }
}
