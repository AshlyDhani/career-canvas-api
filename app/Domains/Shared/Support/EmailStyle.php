<?php

namespace App\Domains\Shared\Support;

use App\Domains\Jobs\Models\Company;
use Illuminate\Support\Str;

/**
 * The few values every branded email shares (resources/views/emails): the
 * font stack, the brand colours, the logo, and the coloured initials tile a
 * company gets in place of a logo.
 *
 * Email clients read only inline styles, so the views print these straight
 * into their style attributes.
 */
final class EmailStyle
{
    public const FONT = "-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif";

    public const NAVY = '#0a1930';

    public const LIME = '#c6f24e';

    public const TEAL = '#0d7a6f';

    /** The page behind the cards. */
    public const CANVAS = '#eef1f6';

    public const TEXT = '#1e293b';

    public const MUTED = '#64748b';

    public const LINE = '#e8ecf2';

    /** Soft background and matching text colour for a company's initials. */
    private const TILES = [
        ['#e8f0fe', '#1d4ed8'],
        ['#e6f6ee', '#15803d'],
        ['#fff1df', '#b45309'],
        ['#f1eafe', '#6d28d9'],
        ['#e2f5f4', '#0f766e'],
        ['#fdebec', '#b91c1c'],
        ['#eef2f7', '#0a1930'],
    ];

    /**
     * The logo, served by this app. An email cannot fall back to another
     * image, so the views give it alt text styled like the wordmark.
     */
    public static function logoUrl(bool $onDark = false): string
    {
        return rtrim((string) config('app.url'), '/').'/images/email/'.($onDark ? 'logo-light' : 'logo').'.png';
    }

    /**
     * A company's tile: its initials and two colours. Company logos are files
     * on other people's servers, and an image that fails to load cannot be
     * replaced in an email, so a mail never depends on them. The colours are
     * the company's own when it has them, otherwise always the same pair for
     * the same name.
     *
     * @return array{initials: string, bg: string, fg: string}
     */
    public static function tile(?Company $company, string $fallback = ''): array
    {
        $name = trim((string) ($company?->name ?: $fallback));
        $words = preg_split('/\s+/', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $initials = match (true) {
            filled($company?->logo) && Str::length((string) $company->logo) <= 3 => (string) $company->logo,
            count($words) > 1 => Str::substr($words[0], 0, 1).Str::substr($words[1], 0, 1),
            default => Str::substr($name, 0, 2),
        };

        [$bg, $fg] = self::TILES[abs(crc32(Str::lower($name))) % count(self::TILES)];

        if (self::isColour($company?->logo_bg) && self::isColour($company?->logo_fg)) {
            [$bg, $fg] = [$company->logo_bg, $company->logo_fg];
        }

        return ['initials' => Str::upper($initials) ?: 'J', 'bg' => $bg, 'fg' => $fg];
    }

    private static function isColour(mixed $value): bool
    {
        return is_string($value) && preg_match('/^#[0-9a-f]{3,8}$/i', $value) === 1;
    }
}
