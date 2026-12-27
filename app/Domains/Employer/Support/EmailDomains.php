<?php

namespace App\Domains\Employer\Support;

use Illuminate\Support\Str;

/**
 * Reading a company out of an email address: the rule behind "use an email
 * at your company's domain to show the company is yours" (CompanyClaims).
 */
final class EmailDomains
{
    /** A domain shorter than this is too easy to share with another company. */
    private const MIN_NAME_LENGTH = 6;

    /** The part between the name and the country: econet.CO.zw, uz.AC.zw. */
    private const SECOND_LEVEL = ['co', 'com', 'org', 'net', 'ac', 'gov', 'edu', 'or'];

    /** Words in a registered name that no domain spells out. */
    private const LEGAL_WORDS = ['pvt', 'private', 'ltd', 'limited', 'plc', 'inc', 'llc', 'the'];

    /** Words a company's domain often leaves off the end of its name. */
    private const CLOSING_WORDS = ['zimbabwe', 'zim', 'group', 'holdings', 'international', 'africa', 'company', 'corporation'];

    /** "hr@Econet.co.zw" gives "econet.co.zw". */
    public static function ofEmail(?string $email): ?string
    {
        $email = trim((string) $email);
        $at = strrpos($email, '@');

        if ($at === false || $at === 0) {
            return null;
        }

        return self::clean(substr($email, $at + 1));
    }

    /** "https://www.econet.co.zw/careers" (or a bare "econet.co.zw") gives "econet.co.zw". */
    public static function ofUrl(?string $url): ?string
    {
        $url = trim((string) $url);

        if ($url === '') {
            return null;
        }

        $host = parse_url(preg_match('#^[a-z][a-z0-9+.\-]*://#i', $url) === 1 ? $url : 'https://'.$url, PHP_URL_HOST);

        return is_string($host) ? self::clean((string) preg_replace('/^www\./i', '', $host)) : null;
    }

    /** A mailbox anyone can open (Gmail, Yahoo, an internet provider), so no proof of an employer. */
    public static function isPersonal(?string $domain): bool
    {
        return self::listed($domain, (array) config('employer.claims.personal_email_domains', []));
    }

    /** A page on somebody else's site (a Facebook page, a LinkedIn profile). */
    public static function isSharedHost(?string $host): bool
    {
        return self::listed($host, (array) config('employer.claims.shared_website_hosts', []));
    }

    /**
     * True when a mailbox at $emailDomain belongs to whoever runs the website
     * at $websiteHost: the same domain, or one sitting under the other
     * ("mail.econet.co.zw" and "econet.co.zw").
     */
    public static function sameOrganisation(?string $emailDomain, ?string $websiteHost): bool
    {
        if ($emailDomain === null || $websiteHost === null) {
            return false;
        }

        if ($emailDomain === $websiteHost) {
            return true;
        }

        [$short, $long] = strlen($emailDomain) < strlen($websiteHost)
            ? [$emailDomain, $websiteHost]
            : [$websiteHost, $emailDomain];

        // "co.zw" sits under every Zimbabwean company: a bare suffix proves nothing.
        if (! str_contains($short, '.') || preg_match('/^(co|com|org|net|ac|gov|edu|or)\.[a-z]{2}$/', $short) === 1) {
            return false;
        }

        return str_ends_with($long, '.'.$short);
    }

    /**
     * True when the domain is the company's own name: "karibafoods.co.zw" or
     * "kariba-foods.com" for "Kariba Foods (Pvt) Ltd", "oldmutual.co.zw" for
     * "Old Mutual Zimbabwe". Used only for a company with no website on file.
     *
     * Deliberately strict: the whole name has to be there. "econet.co.zw" is
     * not taken as "Econet Wireless Zimbabwe" and "delta.co.zw" is not "Delta
     * Corporation", because one short word fits too many companies; those go
     * to an admin instead.
     */
    public static function namesCompany(?string $domain, ?string $companyName): bool
    {
        $label = self::mainLabel($domain);

        return $label !== null
            && strlen($label) >= self::MIN_NAME_LENGTH
            && in_array($label, self::nameForms($companyName), true);
    }

    /** "mail.kariba-foods.co.zw" gives "karibafoods": the registered name, without its endings. */
    public static function mainLabel(?string $domain): ?string
    {
        $parts = array_values(array_filter(explode('.', (string) $domain), fn (string $part) => $part !== ''));

        if (count($parts) < 2) {
            return null;
        }

        array_pop($parts);                                   // .zw, .com, .africa
        if (count($parts) > 1 && in_array(end($parts), self::SECOND_LEVEL, true)) {
            array_pop($parts);                               // .co, .org, .ac
        }

        $label = str_replace('-', '', (string) end($parts));

        return $label !== '' ? $label : null;
    }

    /**
     * The spellings of a company name a domain may use: the full name, and the
     * name without a closing "Zimbabwe", "Group" or "Holdings" when at least
     * two words are left.
     *
     * @return array<int, string>
     */
    private static function nameForms(?string $companyName): array
    {
        $words = array_values(array_diff(
            array_filter(explode('-', Str::slug((string) $companyName))),
            self::LEGAL_WORDS,
        ));

        $forms = [implode('', $words)];

        while (count($words) > 2 && in_array(end($words), self::CLOSING_WORDS, true)) {
            array_pop($words);
            $forms[] = implode('', $words);
        }

        return array_values(array_unique(array_filter($forms)));
    }

    /** @param  array<int, string>  $list */
    private static function listed(?string $domain, array $list): bool
    {
        if ($domain === null) {
            return false;
        }

        foreach ($list as $entry) {
            if ($domain === $entry || str_ends_with($domain, '.'.$entry)) {
                return true;
            }
        }

        return false;
    }

    private static function clean(string $domain): ?string
    {
        $domain = strtolower(trim($domain, " \t\n\r\0\x0B."));

        return $domain !== '' && str_contains($domain, '.') ? $domain : null;
    }
}
