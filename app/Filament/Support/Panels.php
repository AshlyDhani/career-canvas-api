<?php

namespace App\Filament\Support;

use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Shared\Enums\Role;
use App\Models\User;

/**
 * The panels and who belongs in which. One place, so the sign-in pages,
 * the session bridge and the site header all agree.
 */
final class Panels
{
    public const ADMIN = 'admin';

    public const EMPLOYER = 'employer';

    public const CANDIDATE = 'candidate';

    /** Advertisers' own panel. Unlike the others it is open to every account: an employer can book adverts too. */
    public const ADVERTISER = 'advertiser';

    /** Panel id => URL path. */
    public const PATHS = [
        self::ADMIN => 'admin',
        self::EMPLOYER => 'recruit',
        self::CANDIDATE => 'account',
        self::ADVERTISER => 'advertiser',
    ];

    public static function idFor(User $user): string
    {
        return match ($user->role) {
            Role::Admin => self::ADMIN,
            Role::Employer => self::EMPLOYER,
            Role::Advertiser => self::ADVERTISER,
            default => self::CANDIDATE,
        };
    }

    /** "/recruit" for an employer, "/account" for a candidate, "/admin" for an admin. */
    public static function homeFor(User $user): string
    {
        return '/'.self::PATHS[self::idFor($user)];
    }

    /** True when a path sits inside the user's own panel. */
    public static function owns(User $user, ?string $path): bool
    {
        $path = '/'.ltrim((string) parse_url((string) $path, PHP_URL_PATH), '/');

        // Everyone's own panel, and the advertiser panel, which any account may open.
        foreach ([self::homeFor($user), '/'.self::PATHS[self::ADVERTISER]] as $home) {
            if ($path === $home || str_starts_with($path, $home.'/')) {
                return true;
            }
        }

        return false;
    }

    /** The signed-in employer's company, or null before they have set one up. */
    public static function employerProfile(): ?EmployerProfile
    {
        $user = auth()->user();

        return $user instanceof User ? $user->employerProfile : null;
    }

    /** The signed-in employer's company id; 0 matches nothing in a query. */
    public static function employerProfileId(): int
    {
        return (int) (self::employerProfile()?->id ?? 0);
    }
}
