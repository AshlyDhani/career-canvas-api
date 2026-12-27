<?php

namespace App\Domains\Aggregation\Scrapers\Support;

use Illuminate\Support\Arr;

/**
 * Extracts a schema.org `JobPosting` from a page's JSON-LD blocks and normalizes
 * it into the flat `detail` array shape JobDetailFetcher merges onto a listing.
 *
 * JSON-LD is the single most reliable signal on modern job boards: Google for
 * Jobs eligibility pushed almost every WordPress job plugin (WP Job Manager,
 * etc.) to emit a `<script type="application/ld+json">` JobPosting with
 * structured title, description, salary, dates, employment type, company and
 * location. When present it beats every CSS/XPath heuristic, so JobDetailFetcher
 * tries this first and falls back to markup selectors only when it's absent.
 *
 * @phpstan-type Detail array{
 *   title?: ?string, company?: ?string, location?: ?string, description?: ?string,
 *   category?: ?string, employmentType?: ?string, salaryDisplay?: ?string,
 *   publishedAt?: ?string, deadlineAt?: ?string
 * }
 */
final class JobPostingSchema
{
    /**
     * Parse the first JobPosting found in the given JSON-LD blocks.
     *
     * @param  array<int, string>  $blocks  raw JSON-LD script contents
     * @return array<string, string>|null normalized detail fields, or null when no JobPosting present
     */
    public static function fromBlocks(array $blocks): ?array
    {
        foreach ($blocks as $raw) {
            $decoded = json_decode($raw, true);

            if (! is_array($decoded)) {
                continue;
            }

            $posting = self::findJobPosting($decoded);

            if ($posting !== null) {
                return self::normalize($posting);
            }
        }

        return null;
    }

    /**
     * Depth-first search for the first node whose @type is (or includes)
     * "JobPosting". Handles a bare object, a top-level array, and the common
     * `@graph` container.
     *
     * @param  array<mixed>  $node
     * @return array<string, mixed>|null
     */
    private static function findJobPosting(array $node): ?array
    {
        $type = $node['@type'] ?? null;
        $types = is_array($type) ? $type : [$type];

        if (in_array('JobPosting', $types, true)) {
            return $node;
        }

        foreach ($node as $value) {
            if (is_array($value)) {
                $found = self::findJobPosting($value);

                if ($found !== null) {
                    return $found;
                }
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $p
     * @return array<string, string>
     */
    private static function normalize(array $p): array
    {
        $detail = array_filter([
            'title' => self::str($p['title'] ?? null),
            'company' => self::str(Arr::get($p, 'hiringOrganization.name')),
            'location' => self::location($p),
            'description' => self::description($p['description'] ?? null),
            'category' => self::str($p['industry'] ?? $p['occupationalCategory'] ?? null),
            'employmentType' => self::employmentType($p['employmentType'] ?? null),
            'salaryDisplay' => self::salary($p['baseSalary'] ?? $p['estimatedSalary'] ?? null),
            'publishedAt' => self::str($p['datePosted'] ?? null),
            'deadlineAt' => self::str($p['validThrough'] ?? null),
        ], fn ($v) => $v !== null && $v !== '');

        // A closing date before the posting date is a source typo (e.g. last year),
        // not a real deadline: ignore it rather than hiding a live vacancy.
        if (isset($detail['deadlineAt'], $detail['publishedAt'])) {
            $closes = strtotime($detail['deadlineAt']);
            $posted = strtotime($detail['publishedAt']);
            if ($closes !== false && $posted !== false && $closes < $posted) {
                unset($detail['deadlineAt']);
            }
        }

        return $detail;
    }

    private static function str(mixed $value): ?string
    {
        if (is_string($value)) {
            $value = trim($value);

            return $value !== '' ? $value : null;
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        return null;
    }

    private static function description(mixed $value): ?string
    {
        $text = self::str($value);

        if ($text === null) {
            return null;
        }

        // Some job plugins entity-encode the HTML ("&lt;strong&gt;Role&lt;/strong&gt;").
        // Decode it first, or the tags survive the strip below as visible text.
        if (preg_match('#&lt;/?[a-z][a-z0-9]*\b[^&]*&gt;#i', $text) === 1) {
            $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        // JobPosting.description is HTML per the spec - strip to plain text and
        // decode entities, mirroring how the RSS path treats descriptions.
        $text = preg_replace('#<(/p|/li|/h[1-6]|br\s*/?)\s*>#i', "$0\n", $text) ?? $text;
        $text = trim(strip_tags($text));
        $text = preg_replace('/[ \t]+/', ' ', $text) ?? $text;
        $text = preg_replace('/\n{3,}/', "\n\n", $text) ?? $text;

        return html_entity_decode(trim($text), ENT_QUOTES | ENT_HTML5, 'UTF-8') ?: null;
    }

    /**
     * @param  array<string, mixed>  $p
     */
    private static function location(array $p): ?string
    {
        if (($p['jobLocationType'] ?? null) === 'TELECOMMUTE') {
            return 'Remote';
        }

        $address = Arr::get($p, 'jobLocation.address')
            ?? Arr::get($p, 'jobLocation.0.address');

        if (! is_array($address)) {
            return self::str(Arr::get($p, 'jobLocation.address'));
        }

        $city = self::str($address['addressLocality'] ?? null);
        $region = self::str($address['addressRegion'] ?? null);
        $country = self::str($address['addressCountry'] ?? null);

        $second = $region ?: $country;
        if ($city !== null && $second !== null && strcasecmp($city, $second) === 0) {
            $second = null;
        }
        $parts = array_filter([$city, $second]);

        return $parts !== [] ? implode(', ', $parts) : null;
    }

    private static function employmentType(mixed $value): ?string
    {
        $value = is_array($value) ? ($value[0] ?? null) : $value;
        $value = self::str($value);

        if ($value === null) {
            return null;
        }

        // schema.org uses UPPER_SNAKE (FULL_TIME); present it human-readable.
        return match (strtoupper($value)) {
            'FULL_TIME' => 'Full-time',
            'PART_TIME' => 'Part-time',
            'CONTRACTOR', 'CONTRACT' => 'Contract',
            'TEMPORARY' => 'Temporary',
            'INTERN', 'INTERNSHIP' => 'Internship',
            'VOLUNTEER' => 'Volunteer',
            'PER_DIEM' => 'Per diem',
            default => ucfirst(strtolower(str_replace('_', ' ', $value))),
        };
    }

    private static function isZero(?string $value): bool
    {
        return $value !== null && (float) preg_replace('/[^\d.]/', '', $value) === 0.0;
    }

    private static function salary(mixed $value): ?string
    {
        if (! is_array($value)) {
            $value = self::str($value);

            // A bare currency code with no figure (e.g. "USD") is not a salary -
            // some feeds emit baseSalary as just the currency. Require a number.
            return $value !== null && preg_match('/\d/', $value) ? $value : null;
        }

        $currency = self::str($value['currency'] ?? Arr::get($value, 'value.currency'));
        $amount = Arr::get($value, 'value.value')
            ?? Arr::get($value, 'value.minValue')
            ?? ($value['minValue'] ?? null);
        $max = Arr::get($value, 'value.maxValue') ?? ($value['maxValue'] ?? null);
        $unit = self::str(Arr::get($value, 'value.unitText'));

        $amount = self::str($amount);
        $max = self::str($max);

        // A zero figure is a placeholder (some boards emit value 0 for "unspecified").
        $amount = self::isZero($amount) ? null : $amount;
        $max = self::isZero($max) ? null : $max;

        if ($amount === null && $max === null) {
            return null;
        }

        $range = $max !== null && $max !== $amount && $amount !== null
            ? "{$amount}–{$max}"
            : ($amount ?? $max);

        $display = trim(($currency ? $currency.' ' : '').$range);

        if ($unit !== null) {
            $display .= ' / '.strtolower($unit);
        }

        return preg_match('/\d/', $display) ? $display : null;
    }
}
