<?php

namespace App\Domains\Aggregation\Support;

use Illuminate\Support\Str;

/**
 * The dedup identity for an aggregated listing: sha1 of the normalized
 * title + company + location (docs/BACKEND_PLAN.md §5 "title+company+location
 * hash"). Normalization (lowercase, collapse whitespace, strip punctuation) is
 * what makes "Senior Engineer  @ DPO" and "senior engineer at DPO" collapse to
 * one listing across sources.
 */
final class Fingerprint
{
    public static function make(?string $title, ?string $company, ?string $location): string
    {
        $parts = array_map(
            static fn (?string $v) => self::normalize($v),
            [$title, $company, $location],
        );

        return sha1(implode('|', $parts));
    }

    private static function normalize(?string $value): string
    {
        $value = Str::lower(trim((string) $value));

        // Drop everything but letters/numbers/spaces, then collapse whitespace.
        $value = preg_replace('/[^a-z0-9\s]/u', ' ', $value) ?? '';
        $value = preg_replace('/\s+/', ' ', $value) ?? '';

        return trim($value);
    }
}
