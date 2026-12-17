<?php

namespace App\Domains\Aggregation\Scrapers;

use App\Domains\Aggregation\Models\Source;
use App\Domains\Aggregation\Support\NormalizedListing;
use App\Support\SafeHtml;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Remote-job boards that publish a public JSON (or RSS) API.
 *
 * `sources.config.driver` selects the payload shape: remotive | jobicy |
 * remoteok | himalayas | wwr. Every driver applies the same eligibility rule:
 * a posting is kept ONLY when it is open to someone living in Zimbabwe
 * (worldwide / anywhere / Africa / Zimbabwe, or an explicit country list that
 * includes Zimbabwe). "US only", "EU only" and the like are dropped, because a
 * remote hub that lists jobs a Zimbabwean cannot take is worse than a short one.
 *
 * The full text is kept (sanitised) but the apply URL is always the source's
 * own posting, and attribution is carried by sources.name + source_url.
 */
class ApiSourceScraper implements SourceScraper
{
    public const USER_AGENT = 'ZimVacanciesBot/1.0 (+https://zimvacancies.co.zw/aggregation; jobs aggregator)';

    /** Hard cap per run so a huge feed cannot flood the hub. */
    private const MAX_PER_RUN = 150;

    public function fetch(Source $source): array
    {
        if (empty($source->feed_url)) {
            throw new RuntimeException("Source [{$source->slug}] has no feed_url.");
        }

        $driver = (string) (((array) $source->config)['driver'] ?? $source->slug);

        $response = Http::withHeaders(['User-Agent' => self::USER_AGENT])
            ->timeout(40)
            ->retry(2, 800)
            ->get($source->feed_url)
            ->throw();

        $items = match ($driver) {
            'remotive' => $this->remotive($response->json() ?? []),
            'jobicy' => $this->jobicy($response->json() ?? []),
            'remoteok' => $this->remoteOk($response->json() ?? []),
            'himalayas' => $this->himalayas($response->json() ?? []),
            'wwr' => $this->weWorkRemotely($response->body()),
            default => throw new RuntimeException("Unknown API driver [{$driver}] for source [{$source->slug}]."),
        };

        return array_slice(array_values(array_filter($items)), 0, self::MAX_PER_RUN);
    }

    /**
     * Who is this role open to, from a free-text location restriction? Returns a
     * short label, or null when a Zimbabwean could not take it.
     *
     * @param  string|array<int, string>|null  $geo
     */
    public static function eligibility(string|array|null $geo): ?string
    {
        $text = strtolower(trim(is_array($geo) ? implode(', ', $geo) : (string) $geo));

        if ($text === '') {
            return 'Worldwide'; // no stated restriction
        }

        if (str_contains($text, 'zimbabwe')) {
            return 'Zimbabwe';
        }

        // "Worldwide, US only" style contradictions are restrictions.
        if (preg_match('/\bonly\b/', $text) && ! str_contains($text, 'africa')) {
            return null;
        }

        if (preg_match('/\bafrica\b/', $text)) {
            return 'Africa';
        }

        if (preg_match('/\b(worldwide|anywhere|global|world|any country|all countries)\b/', $text)) {
            return 'Worldwide';
        }

        return null;
    }

    /** @param  array<string, mixed>  $p */
    private function remotive(array $p): array
    {
        $out = [];

        foreach ((array) ($p['jobs'] ?? []) as $j) {
            $label = self::eligibility($j['candidate_required_location'] ?? '');
            if ($label === null) {
                continue;
            }

            $out[] = $this->listing(
                title: $j['title'] ?? '',
                company: $j['company_name'] ?? null,
                url: $j['url'] ?? null,
                html: $j['description'] ?? '',
                category: $j['category'] ?? null,
                type: $j['job_type'] ?? null,
                salary: ($j['salary'] ?? '') ?: null,
                published: $j['publication_date'] ?? null,
                deadline: null,
                eligibility: $label,
                id: 'remotive-'.($j['id'] ?? ''),
                raw: ['source_geo' => $j['candidate_required_location'] ?? null],
                logo: $j['company_logo'] ?? ($j['company_logo_url'] ?? null),
            );
        }

        return $out;
    }

    /** @param  array<string, mixed>  $p */
    private function jobicy(array $p): array
    {
        $out = [];

        foreach ((array) ($p['jobs'] ?? []) as $j) {
            $label = self::eligibility($j['jobGeo'] ?? '');
            if ($label === null) {
                continue;
            }

            $industry = $j['jobIndustry'] ?? null;
            $type = $j['jobType'] ?? null;

            $out[] = $this->listing(
                title: $j['jobTitle'] ?? '',
                company: $j['companyName'] ?? null,
                url: $j['url'] ?? null,
                html: ($j['jobDescription'] ?? '') ?: ($j['jobExcerpt'] ?? ''),
                category: is_array($industry) ? ($industry[0] ?? null) : $industry,
                type: is_array($type) ? ($type[0] ?? null) : $type,
                salary: $this->salary($j['salaryMin'] ?? null, $j['salaryMax'] ?? null, $j['salaryCurrency'] ?? null, $j['salaryPeriod'] ?? null),
                published: $j['pubDate'] ?? null,
                deadline: $j['expiryDate'] ?? null,
                eligibility: $label,
                id: 'jobicy-'.($j['id'] ?? ''),
                raw: ['source_geo' => $j['jobGeo'] ?? null],
                logo: $j['companyLogo'] ?? null,
            );
        }

        return $out;
    }

    /** @param  array<int, mixed>  $p */
    private function remoteOk(array $p): array
    {
        $out = [];

        foreach ($p as $j) {
            // First element is a legal notice, not a job.
            if (! is_array($j) || empty($j['position'])) {
                continue;
            }

            $label = self::eligibility($j['location'] ?? '');
            if ($label === null) {
                continue;
            }

            $out[] = $this->listing(
                title: $j['position'],
                company: $j['company'] ?? null,
                url: $j['url'] ?? ($j['apply_url'] ?? null),
                html: $j['description'] ?? '',
                category: null,
                type: null,
                salary: $this->salary($j['salary_min'] ?? null, $j['salary_max'] ?? null, 'USD', 'year'),
                published: $j['date'] ?? null,
                deadline: null,
                eligibility: $label,
                id: 'remoteok-'.($j['id'] ?? ''),
                raw: ['source_geo' => $j['location'] ?? null, 'tags' => $j['tags'] ?? []],
                logo: ($j['company_logo'] ?? '') ?: ($j['logo'] ?? null),
            );
        }

        return $out;
    }

    /** @param  array<string, mixed>  $p */
    private function himalayas(array $p): array
    {
        $out = [];

        foreach ((array) ($p['jobs'] ?? []) as $j) {
            $restrictions = (array) ($j['locationRestrictions'] ?? []);
            // Himalayas lists the countries a role IS open to; empty means anywhere.
            $label = $restrictions === [] ? 'Worldwide' : (in_array('Zimbabwe', $restrictions, true) ? 'Zimbabwe' : null);
            if ($label === null) {
                continue;
            }

            $cats = (array) ($j['categories'] ?? []);

            $out[] = $this->listing(
                title: $j['title'] ?? '',
                company: $j['companyName'] ?? null,
                url: $j['applicationLink'] ?? ($j['guid'] ?? null),
                html: ($j['description'] ?? '') ?: ($j['excerpt'] ?? ''),
                category: $cats[0] ?? null,
                type: $j['employmentType'] ?? null,
                salary: $this->salary($j['minSalary'] ?? null, $j['maxSalary'] ?? null, $j['currency'] ?? null, $j['salaryPeriod'] ?? null),
                published: isset($j['pubDate']) ? (is_numeric($j['pubDate']) ? '@'.$j['pubDate'] : $j['pubDate']) : null,
                deadline: isset($j['expiryDate']) ? (is_numeric($j['expiryDate']) ? '@'.$j['expiryDate'] : $j['expiryDate']) : null,
                eligibility: $label,
                id: 'himalayas-'.($j['guid'] ?? ''),
                raw: [],
                logo: $j['companyLogo'] ?? null,
            );
        }

        return $out;
    }

    private function weWorkRemotely(string $xmlBody): array
    {
        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($xmlBody);
        libxml_use_internal_errors($previous);

        if ($xml === false) {
            throw new RuntimeException('Failed to parse We Work Remotely feed.');
        }

        $out = [];

        foreach ($xml->channel->item ?? [] as $item) {
            $label = self::eligibility((string) ($item->region ?? '').' '.(string) ($item->country ?? ''));
            if ($label === null) {
                continue;
            }

            // WWR titles are "Company: Job Title".
            $title = trim((string) $item->title);
            $company = null;
            if (str_contains($title, ': ')) {
                [$company, $title] = array_map('trim', explode(': ', $title, 2));
            }

            $out[] = $this->listing(
                title: $title,
                company: $company,
                url: trim((string) $item->link) ?: null,
                html: (string) $item->description,
                category: trim((string) ($item->category ?? '')) ?: null,
                type: trim((string) ($item->type ?? '')) ?: null,
                salary: null,
                published: trim((string) ($item->pubDate ?? '')) ?: null,
                deadline: trim((string) ($item->expires_at ?? '')) ?: null,
                eligibility: $label,
                id: 'wwr-'.trim((string) ($item->guid ?? $item->link)),
                raw: ['source_geo' => trim((string) ($item->region ?? ''))],
                logo: $this->wwrLogo($item),
            );
        }

        return $out;
    }

    /** @param  array<string, mixed>  $raw */
    private function listing(
        string $title,
        ?string $company,
        ?string $url,
        string $html,
        ?string $category,
        ?string $type,
        ?string $salary,
        ?string $published,
        ?string $deadline,
        string $eligibility,
        string $id,
        array $raw,
        ?string $logo = null,
    ): ?NormalizedListing {
        $title = trim(html_entity_decode(strip_tags($title), ENT_QUOTES | ENT_HTML5));
        $body = SafeHtml::clean($html);

        // Without a title, a link or a real body there is nothing worth showing.
        if ($title === '' || ! $url || mb_strlen(SafeHtml::toText($body)) < 80) {
            return null;
        }

        return new NormalizedListing(
            title: $title,
            company: $company !== null && trim($company) !== '' ? trim(html_entity_decode($company, ENT_QUOTES | ENT_HTML5)) : null,
            location: 'Remote',
            url: $url,
            applyUrl: $url,
            description: $body,
            category: $category !== null && trim($category) !== '' ? trim($category) : null,
            employmentType: $type,
            salaryDisplay: $salary,
            publishedAt: $this->date($published),
            deadlineAt: $this->date($deadline),
            externalId: $id,
            raw: $raw,
            eligibility: $eligibility,
            logoUrl: $logo,
        );
    }

    private function wwrLogo(\SimpleXMLElement $item): ?string
    {
        $media = $item->children('media', true);
        $url = (string) ($media->content?->attributes()['url'] ?? '');

        return $url !== '' ? $url : null;
    }

    private function salary(mixed $min, mixed $max, ?string $currency, ?string $period): ?string
    {
        $min = is_numeric($min) ? (float) $min : 0.0;
        $max = is_numeric($max) ? (float) $max : 0.0;

        if ($min <= 0 && $max <= 0) {
            return null;
        }

        $fmt = fn (float $n) => number_format($n, 0);
        $range = ($min > 0 && $max > 0 && $max !== $min) ? $fmt($min).' - '.$fmt($max) : $fmt($max > 0 ? $max : $min);
        $per = $period ? ' / '.strtolower(rtrim(preg_replace('/^per\s+/i', '', $period) ?? $period, 'ly')) : '';

        return trim(($currency ?: 'USD').' '.$range.$per);
    }

    private function date(?string $value): ?Carbon
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
