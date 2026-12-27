<?php

namespace App\Domains\Jobs\Support;

use App\Domains\Jobs\Models\Company;

/**
 * Government, ministry and other public sector employers. One that has no logo
 * of its own is shown with the national coat of arms in place of the initials
 * tile; a real logo always wins as soon as the employer has one.
 *
 * An employer counts as public sector when:
 *   - its `industry` says so ("Government", "Public sector", "Local
 *     government"): set by hand in the admin, or by a source marked
 *     `config.public_sector` when it first sees the employer; or
 *   - its name is plainly a Zimbabwean state body (a ministry, a service
 *     commission, Parliament, a city, town or rural district council).
 *
 * State companies and universities trade under their own brands, so they are
 * matched by industry only, never guessed from the name.
 */
final class PublicSector
{
    /** Site path of the coat of arms (public/images). */
    public const LOGO = '/images/zimbabwe-coat-of-arms.webp';

    /** The industry written on an employer first seen on a public sector source. */
    public const INDUSTRY = 'Government';

    private const INDUSTRY_PATTERN = '/\b(?:government|public (?:sector|service))\b/i';

    private const NAME_PATTERN = '/\b(?:'
        .'ministry of'
        .'|government of (?:the republic of )?zimbabwe'
        .'|parliament of zimbabwe'
        .'|office of the president'
        .'|(?:public|civil|judicial|health|parliamentary|police|defence forces|prisons(?: and correctional)?) service commission'
        .'|zimbabwe (?:gender|electoral|human rights|media|anti[- ]corruption|land) commission'
        .'|national peace and reconciliation commission'
        .'|zimbabwe republic police|zimbabwe national army|zimbabwe defence forces|air force of zimbabwe'
        .'|zimbabwe prisons and correctional service'
        .'|attorney[- ]general|auditor[- ]general|registrar[- ]general|national prosecuting authority'
        .'|(?:rural district|town|city|municipal) council'
        .'|municipality of'
        .'|city of (?:harare|bulawayo|mutare|gweru|kwekwe|masvingo|kadoma|chinhoyi|victoria falls)'
        .'|(?:town|local) board'
        .')\b/i';

    public static function is(?Company $company): bool
    {
        if ($company === null) {
            return false;
        }

        return preg_match(self::INDUSTRY_PATTERN, (string) $company->industry) === 1
            || self::isName($company->name);
    }

    public static function isName(?string $name): bool
    {
        return preg_match(self::NAME_PATTERN, (string) $name) === 1;
    }

    /** Whether the employer has a logo of its own that the site shows. */
    public static function hasOwnLogo(?Company $company): bool
    {
        return preg_match('#^https://#i', trim((string) $company?->logo_url)) === 1;
    }

    /**
     * The coat of arms path for a public sector employer WITHOUT its own
     * logo; null for everyone else.
     */
    public static function logoFor(?Company $company): ?string
    {
        return ! self::hasOwnLogo($company) && self::is($company) ? self::LOGO : null;
    }

    /** The same as an absolute address, for the API and other off-page uses. */
    public static function logoUrlFor(?Company $company): ?string
    {
        $path = self::logoFor($company);

        return $path !== null ? url($path) : null;
    }
}
