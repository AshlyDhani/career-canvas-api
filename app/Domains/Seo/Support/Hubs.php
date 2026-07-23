<?php

namespace App\Domains\Seo\Support;

/**
 * The three fixed hubs (docs/BACKEND_PLAN.md §5 / Stream A). Stream A owns the
 * `hubs` table, but the set is fixed and SEO must keep working before that
 * table exists — so the canonical facts live here as read-only value objects.
 */
final class Hubs
{
    public const ZIMBABWE = 'zimbabwe';

    public const CRUISE_SHIP = 'cruise-ship';

    public const REMOTE = 'remote';

    /**
     * @return array<string, Hub>
     */
    public static function all(): array
    {
        static $hubs = null;

        return $hubs ??= [
            self::ZIMBABWE => new Hub(
                slug: self::ZIMBABWE,
                name: 'Zimbabwe',
                title: 'Jobs in Zimbabwe',
                description: 'Current vacancies across Zimbabwe — Harare, Bulawayo and nationwide. Graduate roles, NGO jobs, government and private sector.',
                isRemote: false,
                eligibilityDefaults: ['Zimbabwe'],
            ),
            self::CRUISE_SHIP => new Hub(
                slug: self::CRUISE_SHIP,
                name: 'Cruise Ship',
                title: 'Cruise Ship Jobs for Zimbabweans',
                description: 'Cruise-line contracts open to Zimbabwean applicants — hospitality, deck, galley and entertainment roles with major cruise lines.',
                isRemote: false,
                eligibilityDefaults: ['Zimbabwe'],
            ),
            self::REMOTE => new Hub(
                slug: self::REMOTE,
                name: 'Remote',
                title: 'Remote Jobs Open to Zimbabweans',
                description: 'Work-from-anywhere roles that hire in Zimbabwe — engineering, support, design and operations with global and pan-African teams.',
                isRemote: true,
                eligibilityDefaults: ['Zimbabwe'],
            ),
        ];
    }

    public static function find(?string $slug): ?Hub
    {
        return $slug === null ? null : (self::all()[$slug] ?? null);
    }

    public static function exists(?string $slug): bool
    {
        return $slug !== null && isset(self::all()[$slug]);
    }

    /**
     * @return list<string>
     */
    public static function slugs(): array
    {
        return array_keys(self::all());
    }
}
