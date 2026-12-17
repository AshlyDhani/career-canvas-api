<?php

namespace App\Domains\Jobs\Enums;

/**
 * Employment types — mirrors the frontend `type` filter (src/routes/jobs.tsx).
 */
enum EmploymentType: string
{
    case FullTime = 'Full-time';
    case Contract = 'Contract';
    case PartTime = 'Part-time';
    case Internship = 'Internship';

    /**
     * Map a free-text label from a source page ("Full Time", "part-time",
     * "Temporary") onto the canonical value the site's type filter matches on.
     * Anything unrecognised returns null rather than leaking a label the filter
     * can never select.
     */
    public static function fromLabel(?string $label): ?self
    {
        $key = preg_replace('/[^a-z]/', '', strtolower((string) $label)) ?? '';

        return match (true) {
            $key === '' => null,
            str_contains($key, 'fulltime'), $key === 'permanent' => self::FullTime,
            str_contains($key, 'parttime') => self::PartTime,
            str_contains($key, 'intern'), str_contains($key, 'attach'), str_contains($key, 'trainee') => self::Internship,
            str_contains($key, 'contract'), str_contains($key, 'temp'), str_contains($key, 'casual'), str_contains($key, 'consult') => self::Contract,
            default => null,
        };
    }

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(fn (self $t) => $t->value, self::cases());
    }
}
