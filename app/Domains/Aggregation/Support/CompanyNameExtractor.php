<?php

namespace App\Domains\Aggregation\Support;

use App\Support\SafeHtml;

/**
 * Reads an employer's name out of a posting's own text when the source did not
 * supply one. Precision over recall: it only accepts an explicit statement such
 * as "Acme Ltd is hiring" or a legal-entity line at the top, and returns null
 * for anonymous adverts ("our client in the energy sector").
 */
final class CompanyNameExtractor
{
    /** A capitalised name: 1-6 words, allowing &, digits, apostrophes and a (Pvt) tag. */
    private const WORD = "[A-Z][A-Za-z0-9&'’\\-]*(?:\\.[A-Za-z0-9][A-Za-z0-9&'’\\-]*)*";

    private const NAME = "(?:[A-Z][A-Za-z0-9&'’\\-]*(?:\\.[A-Za-z0-9][A-Za-z0-9&'’\\-]*)*)(?:[ ]+(?:[A-Z0-9][A-Za-z0-9&'’\\-]*(?:\\.[A-Za-z0-9][A-Za-z0-9&'’\\-]*)*|\\((?:Pvt|PVT)\\)|&|and|of|for|the)){0,5}";

    private const STOP_FIRST = ['we', 'our', 'the', 'a', 'an', 'this', 'that', 'applications', 'application', 'client', 'company', 'organisation', 'organization', 'job', 'position', 'role', 'candidates', 'candidate', 'applicants', 'successful', 'ideal', 'please', 'interested', 'you', 'your', 'they', 'it', 'there', 'who', 'what', 'about', 'overview', 'summary', 'purpose', 'department', 'reporting', 'location', 'closing', 'deadline', 'qualifications', 'requirements', 'duties', 'responsibilities', 'key', 'main', 'as', 'if', 'to', 'for', 'and', 'or', 'with', 'all', 'are', 'is'];

    /** A place alone is not an employer. In front of more words it is part of the name: "Harare Institute of Public Health". */
    private const PLACES = ['zimbabwe', 'harare', 'bulawayo', 'mutare', 'gweru', 'masvingo', 'kwekwe', 'chinhoyi', 'africa'];

    private const STOP_ANY = ['client', 'recruit', 'recruiting', 'vacancy', 'vacancies', 'position', 'applicant', 'applicants', 'candidate', 'candidates', 'role', 'job', 'jobs', 'hiring', 'seeking', 'register', 'interest', 'opportunity', 'description', 'apply', 'email', 'cv'];

    /** A name made only of these is a category word, not an employer. */
    private const GENERIC = ['corporation', 'travel', 'group', 'company', 'holdings', 'services', 'service', 'bank', 'hospital', 'school', 'university', 'college', 'trust', 'foundation', 'industries', 'investments', 'enterprises', 'solutions', 'technologies', 'international', 'africa', 'limited', 'ltd', 'pvt', 'private', 'public', 'national', 'general', 'global', 'management', 'consulting', 'consultants', 'recruitment', 'agency', 'hotel', 'hotels', 'cruise', 'cruises', 'line', 'lines', 'ship', 'ships', 'river', 'restaurant', 'lodge', 'clinic', 'pharmacy', 'supermarket', 'shop', 'store', 'farm', 'mine', 'firm', 'organisation', 'organization'];

    public static function extract(?string $title, ?string $descriptionHtml, ?string $hubSlug = null, ?string $sourceName = null): ?string
    {
        $text = mb_substr(SafeHtml::toText((string) $descriptionHtml), 0, 2500);
        $name = self::fromText($text) ?? ($hubSlug === 'cruise-ship' ? self::fromCruise($title, $text) : null);

        if ($name === null) {
            return null;
        }

        $name = self::tidy($name);

        // "X is recruiting for ..." is an agency advertising for someone else.
        if ($name !== null && preg_match('/'.preg_quote($name, '/').'[^.\n]{0,30}\b(?:is|are)\s+(?:now\s+)?recruiting\b/iu', $text) === 1) {
            return null;
        }

        if ($name === null || ($sourceName !== null && strcasecmp($name, trim($sourceName)) === 0)) {
            return null;
        }

        return $name;
    }

    private static function fromText(string $text): ?string
    {
        $verbs = '(?:is|are)\s+(?:now\s+|currently\s+|urgently\s+|presently\s+)?(?:hiring|seeking|looking\s+for|looking\s+to|inviting|in\s+need\s+of|accepting|offering|searching)';
        // How an organisation announces a post in its own name: "The Research
        // Council of Zimbabwe (RCZ) invites applications from ...".
        $announces = 'invites?\s+(?:applications|applicants|suitably|qualified|interested)'
            .'|seeks?\s+(?:to\s+(?:recruit|appoint|engage|employ|fill|hire)|applications|suitably|the\s+services)'
            .'|wishes\s+to\s+(?:recruit|appoint|engage|employ|fill|hire)'
            .'|(?:has|have)\s+(?:(?:a|an|the|following|exciting|new|immediate)\s+){1,3}(?:vacanc(?:y|ies)|openings?)';
        // Its short name in brackets after the full one, which is not part of the name.
        $short = '(?:[ ]*\([A-Z][A-Za-z&]{1,9}\))?';

        $patterns = [
            // "...on behalf of Azamara Cruises": the real employer, not the agent.
            "/on\s+behalf\s+of\s+({NAME})/u",
            "/(?<![A-Za-z])({NAME}){$short}\s+(?:{$verbs}|{$announces})/u",
            "/(?:join|joining)\s+the\s+team\s+(?:at|of)\s+({NAME})/u",
            "/(?:member\s+of|part\s+of|join|joining)\s+({NAME})['’]s\s/u",
            // Legal-entity line near the top: "ACME HOLDINGS (PVT) LTD".
            "/(?<![A-Za-z])((?:".self::WORD."[ ]+){1,5}(?:\((?:Pvt|PVT)\)[ ]+|Pvt[ ]+)?(?:Ltd|LTD|Limited|LIMITED))\b/u",
        ];

        foreach ($patterns as $i => $pattern) {
            $haystack = $i === 4 ? mb_substr($text, 0, 500) : $text;

            if (preg_match_all(str_replace('{NAME}', self::NAME, $pattern), $haystack, $found, PREG_OFFSET_CAPTURE) < 1) {
                continue;
            }

            // The first statement that names someone: a heading caught in front
            // of the name ("Job Description The Research Council ...") is dropped
            // word by word, and "a leading Mining Company" names nobody.
            foreach ($found[1] as [$candidate, $at]) {
                if (self::anonymous(substr($haystack, 0, $at))) {
                    continue;
                }

                $words = preg_split('/[ ]+/', trim($candidate)) ?: [];

                // What is left after a heading is cut off must still be a name of
                // two words or more: one word left over is too little to go on.
                for ($skip = 0; $skip < count($words) && ($skip === 0 || count($words) - $skip >= 2); $skip++) {
                    $name = implode(' ', array_slice($words, $skip));

                    if (self::tidy($name) !== null) {
                        return $name;
                    }
                }
            }
        }

        return null;
    }

    /** Whether the words just before a name make it a description, not a name: "a well established ...". */
    private static function anonymous(string $before): bool
    {
        return preg_match('/(?<![A-Za-z])(?:[Aa]n?|[Oo]ur|[Oo]ne\s+of)\s+(?:[a-z][a-z\-]*,?\s+){0,4}$/u', $before) === 1;
    }

    private static function fromCruise(?string $title, string $text): ?string
    {
        // "Crew Purser (w/m/d) - Phoenix Reisen". With two dashes the last part
        // is a detail of the role: "P&O Cruises - Assistant Manager Production - Lights".
        if (preg_match_all('/\s[-–|]\s/u', trim((string) $title)) > 1) {
            return null;
        }

        if (preg_match('/\s[-–|]\s([A-Z][A-Za-z0-9&\' ]{2,40})$/u', trim((string) $title), $m) === 1) {
            return $m[1];
        }

        return null;
    }

    /** Whether a name could be an employer's at all: not a heading, a place or a category word. */
    public static function plausible(string $name): bool
    {
        return self::tidy($name) !== null;
    }

    private static function tidy(string $name): ?string
    {
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? $name);

        // Drop leading filler words that slipped into the capitalised run.
        while (preg_match('/^(?:the|and|of|for|join|at)\s+/i', $name) === 1) {
            $name = preg_replace('/^\S+\s+/', '', $name) ?? $name;
        }

        $first = mb_strtolower(explode(' ', $name)[0] ?? '');
        if ($name === '' || in_array($first, self::STOP_FIRST, true) || in_array(mb_strtolower($name), self::PLACES, true)) {
            return null;
        }

        // ALL CAPS reads as shouting; present it as a proper name.
        if ($name === mb_strtoupper($name) && mb_strlen($name) > 5) {
            $name = mb_convert_case($name, MB_CASE_TITLE);
        }

        // Legal suffixes are noise in a display name.
        $name = trim(preg_replace('/\s*(?:\(\s*)?pvt(?:\s*\))?\s*(?:ltd|limited)\.?$/i', '', $name) ?? $name);
        $name = trim(preg_replace('/\s*(?:ltd|limited|\(\s*pvt\s*\)|pvt)\.?$/i', '', $name) ?? $name);

        if (mb_strlen($name) < 3 || mb_strlen($name) > 60) {
            return null;
        }

        $words = preg_split('/[\s,]+/', mb_strtolower($name)) ?: [];
        if (array_diff($words, self::GENERIC) === []) {
            return null;
        }

        foreach ($words as $word) {
            if (in_array($word, self::STOP_ANY, true)) {
                return null;
            }
        }

        return $name;
    }
}
