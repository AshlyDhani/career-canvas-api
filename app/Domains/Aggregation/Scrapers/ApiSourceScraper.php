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
    public const USER_AGENT = 'ZimbabweJobsBot/1.0 (+https://zimbabwejobs.co.zw/aggregation; jobs aggregator)';

    /** Hard cap per run so a huge feed cannot flood the hub. */
    private const MAX_PER_RUN = 150;

    public function __construct(private readonly JobDetailFetcher $details) {}

    public function fetch(Source $source): array
    {
        if (empty($source->feed_url)) {
            throw new RuntimeException("Source [{$source->slug}] has no feed_url.");
        }

        $driver = (string) (((array) $source->config)['driver'] ?? $source->slug);

        // Employer career-site ATS drivers: these make their own calls.
        $ats = match ($driver) {
            'smartrecruiters' => fn () => $this->smartRecruiters($source),
            'pinpoint' => fn () => $this->pinpoint($source),
            'phenom' => fn () => $this->phenom($source),
            'workday' => fn () => $this->workday($source),
            default => null,
        };

        if ($ats !== null) {
            // No configured label = no eligibility row (local or on-site roles).
            $items = array_map(
                fn (NormalizedListing $l) => $l->eligibility === '' ? $l->withEligibility(null) : $l,
                array_values(array_filter($ats())),
            );

            return array_slice($items, 0, self::MAX_PER_RUN);
        }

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

    /**
     * SmartRecruiters' public Posting API (built for job boards): one list call
     * filtered by country, then one call per posting for the full text.
     *
     * Config: `company_id` (SmartRecruiters identifier), `country` (ISO-2, default
     * zw), optional `company` (display name overriding the ATS company name).
     * These are local, on-site roles, so they carry no remote eligibility label.
     *
     * @return array<int, NormalizedListing>
     */
    private function smartRecruiters(Source $source): array
    {
        $config = (array) $source->config;
        $company = (string) ($config['company_id'] ?? '');
        $country = strtolower((string) ($config['country'] ?? 'zw'));

        if ($company === '') {
            throw new RuntimeException("Source [{$source->slug}] needs config.company_id.");
        }

        $base = 'https://api.smartrecruiters.com/v1/companies/'.rawurlencode($company).'/postings';
        $http = fn () => Http::withHeaders(['User-Agent' => self::USER_AGENT])->timeout(30)->retry(2, 800);

        $list = $http()->get($base, ['country' => $country, 'limit' => 100])->throw()->json('content') ?? [];
        $out = [];

        foreach ($list as $row) {
            $id = (string) ($row['id'] ?? '');
            if ($id === '') {
                continue;
            }

            usleep(300000);
            $detail = $http()->get($base.'/'.$id);
            if ($detail->failed()) {
                continue;
            }
            $d = $detail->json();

            $sections = (array) ($d['jobAd']['sections'] ?? []);
            $html = '';
            foreach (['jobDescription', 'qualifications', 'additionalInformation'] as $key) {
                if (! empty($sections[$key]['text'])) {
                    $html .= '<h3>'.e((string) ($sections[$key]['title'] ?? '')).'</h3>'.$sections[$key]['text'];
                }
            }

            $city = trim((string) ($d['location']['city'] ?? ''));
            $listing = $this->listing(
                title: (string) ($d['name'] ?? ''),
                company: $config['company'] ?? ($d['company']['name'] ?? null),
                url: $d['postingUrl'] ?? null,
                html: $html,
                category: $d['function']['label'] ?? ($d['industry']['label'] ?? null),
                type: $d['typeOfEmployment']['label'] ?? null,
                salary: null,
                published: $d['releasedDate'] ?? null,
                deadline: null,
                eligibility: '',
                id: 'sr-'.$id,
                raw: ['ats' => 'smartrecruiters', 'ref' => $d['refNumber'] ?? null],
                location: $city !== '' ? $city.', Zimbabwe' : 'Zimbabwe',
            );

            if ($listing !== null) {
                $out[] = $listing->withEligibility(null);
            }
        }

        return $out;
    }

    /**
     * Pinpoint ATS (used by Princess Cruises for shipboard crew): one public
     * `postings.json` call returns every posting with its full text.
     *
     * Config: `company` (display name), optional `locations` (posting location
     * names to keep, e.g. ["GLOBAL"]: Princess repeats each role once per
     * regional hiring partner), `location` (label, default "Cruise ship"),
     * `eligibility` (label stored on every kept posting).
     *
     * @return array<int, NormalizedListing|null>
     */
    private function pinpoint(Source $source): array
    {
        $config = (array) $source->config;
        $keep = array_map(fn ($l) => strtolower(trim((string) $l)), (array) ($config['locations'] ?? []));

        $rows = Http::withHeaders(['User-Agent' => self::USER_AGENT])
            ->timeout(40)->retry(2, 800)
            ->get($source->feed_url)->throw()->json('data') ?? [];

        $out = [];

        foreach ((array) $rows as $j) {
            $where = strtolower(trim((string) ($j['location']['name'] ?? '')));
            if ($keep !== [] && ! in_array($where, $keep, true)) {
                continue;
            }

            $html = (string) ($j['description'] ?? '');
            foreach (['key_responsibilities', 'skills_knowledge_expertise', 'benefits'] as $key) {
                if (! empty($j[$key])) {
                    $html .= '<h3>'.e((string) ($j[$key.'_header'] ?? '')).'</h3>'.$j[$key];
                }
            }

            $salary = ! empty($j['compensation_visible'])
                ? $this->salary($j['compensation_minimum'] ?? null, $j['compensation_maximum'] ?? null, $j['compensation_currency'] ?? null, $j['compensation_frequency'] ?? null)
                : null;

            $out[] = $this->listing(
                title: (string) ($j['title'] ?? ''),
                company: $config['company'] ?? null,
                url: $j['url'] ?? null,
                html: $html,
                category: $j['job']['department']['name'] ?? ($j['job']['division']['name'] ?? null),
                type: $j['employment_type_text'] ?? null,
                salary: $salary,
                published: null,
                deadline: $j['deadline_at'] ?? null,
                eligibility: (string) ($config['eligibility'] ?? ''),
                id: 'pinpoint-'.($j['id'] ?? ''),
                raw: ['ats' => 'pinpoint', 'requisition' => $j['job']['requisition_id'] ?? null],
                location: (string) ($config['location'] ?? 'Cruise ship'),
            );
        }

        return $out;
    }

    /**
     * Phenom career sites (used by MSC Cruises): the site's own `widgets`
     * search endpoint lists postings (title, category, a teaser); each posting
     * page is then opened for its JobPosting JSON-LD, which has the full text.
     *
     * Config: `widgets_url`, `lang` (e.g. en_gb), `country` (site country, e.g.
     * gb), `job_url_template` with {jobSeqNo} and {slug}, optional `onboard_only`
     * (keep AShoreOrOnboard = Onboard), `page_size`, `max_jobs`, `company`,
     * `location`, `eligibility`, `request_delay_ms` between posting pages.
     * `feed_url` is the public search page, kept for attribution.
     *
     * @return array<int, NormalizedListing|null>
     */
    private function phenom(Source $source): array
    {
        $config = (array) $source->config;
        $size = max(10, min(100, (int) ($config['page_size'] ?? 50)));
        $max = max(1, min(self::MAX_PER_RUN, (int) ($config['max_jobs'] ?? self::MAX_PER_RUN)));
        $template = (string) ($config['job_url_template'] ?? '');
        $delayMs = max(0, (int) ($config['request_delay_ms'] ?? 300));

        if (empty($config['widgets_url']) || $template === '') {
            throw new RuntimeException("Source [{$source->slug}] needs config.widgets_url and config.job_url_template.");
        }

        $jobs = [];

        for ($from = 0; count($jobs) < $max && $from < 2000; $from += $size) {
            $page = Http::withHeaders(['User-Agent' => self::USER_AGENT])
                ->timeout(40)->retry(2, 800)
                ->post((string) $config['widgets_url'], [
                    'lang' => $config['lang'] ?? 'en_gb',
                    'deviceType' => 'desktop',
                    'country' => $config['country'] ?? 'gb',
                    'pageName' => 'search-results',
                    'ddoKey' => 'refineSearch',
                    'sortBy' => 'Most recent',
                    'from' => $from,
                    'jobs' => true,
                    'counts' => true,
                    'size' => $size,
                    'clearAll' => false,
                    'jdsource' => 'facets',
                    'isSliderEnable' => false,
                    'siteType' => 'external',
                    'keywords' => '',
                    'global' => true,
                    'selected_fields' => (object) [],
                    'locationData' => (object) [],
                ])->throw()->json('refineSearch.data.jobs') ?? [];

            if ($page === []) {
                break;
            }

            foreach ($page as $j) {
                if (! empty($config['onboard_only']) && strcasecmp((string) ($j['AShoreOrOnboard'] ?? ''), 'Onboard') !== 0) {
                    continue;
                }
                $jobs[] = $j;
            }
        }

        $out = [];

        foreach (array_slice($jobs, 0, $max) as $j) {
            $title = (string) ($j['title'] ?? '');
            $url = str_replace(
                ['{jobSeqNo}', '{slug}'],
                [rawurlencode((string) ($j['jobSeqNo'] ?? '')), rawurlencode(trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', $title), '-'))],
                $template,
            );

            $listing = $this->listing(
                title: $title,
                company: $config['company'] ?? ($j['brand'] ?? null),
                url: $url,
                html: '<p>'.e((string) ($j['descriptionTeaser'] ?? '')).'</p>',
                category: $j['category'] ?? null,
                type: null,
                salary: null,
                // The search result's postedDate is when the requisition first
                // opened (often months back) for roles MSC keeps open; the
                // posting page's own datePosted is current, so let it fill this.
                published: null,
                deadline: null,
                eligibility: (string) ($config['eligibility'] ?? ''),
                id: 'phenom-'.($j['jobSeqNo'] ?? $j['jobId'] ?? ''),
                raw: ['ats' => 'phenom', 'brand' => $j['brand'] ?? null],
                location: (string) ($config['location'] ?? 'Cruise ship'),
            );

            if ($listing === null) {
                continue;
            }

            if ($delayMs > 0) {
                usleep($delayMs * 1000);
            }

            // The posting page carries the full description (JSON-LD JobPosting).
            $out[] = $this->details->enrich($source, $listing);
        }

        return $out;
    }

    /**
     * Workday career sites (used by Norwegian Cruise Line Holdings): the site's
     * public CXS JSON API lists postings, then one call per posting returns the
     * full description.
     *
     * Config: `country` (keep postings whose Workday country descriptor matches,
     * e.g. "Maritime" for shipboard roles), `location`, `eligibility`, optional
     * `company` (default: the posting's location text when it names a brand).
     * `feed_url` is the CXS base, e.g.
     * https://nclh.wd108.myworkdayjobs.com/wday/cxs/nclh/NCLH_Careers
     *
     * @return array<int, NormalizedListing|null>
     */
    private function workday(Source $source): array
    {
        $config = (array) $source->config;
        $base = rtrim((string) $source->feed_url, '/');
        $http = fn () => Http::withHeaders(['User-Agent' => self::USER_AGENT, 'Accept' => 'application/json'])
            ->timeout(30)->retry(2, 800);

        $rows = [];
        for ($offset = 0; $offset < 500; $offset += 20) {
            $page = $http()->post($base.'/jobs', ['appliedFacets' => (object) [], 'limit' => 20, 'offset' => $offset, 'searchText' => ''])
                ->throw()->json('jobPostings') ?? [];
            $rows = array_merge($rows, $page);
            if (count($page) < 20) {
                break;
            }
        }

        $wantCountry = isset($config['country']) ? strtolower((string) $config['country']) : null;
        $out = [];

        foreach ($rows as $row) {
            $path = (string) ($row['externalPath'] ?? '');
            if ($path === '') {
                continue;
            }

            usleep(300000);
            $detail = $http()->get($base.$path);
            if ($detail->failed()) {
                continue;
            }
            $d = (array) $detail->json('jobPostingInfo');

            if ($wantCountry !== null && strtolower((string) ($d['country']['descriptor'] ?? '')) !== $wantCountry) {
                continue;
            }

            $brand = trim((string) ($row['locationsText'] ?? ''));
            $company = $config['company'] ?? (preg_match('/cruise|line|regent|oceania/i', $brand) ? $brand : null);

            $out[] = $this->listing(
                title: (string) ($d['title'] ?? $row['title'] ?? ''),
                company: $company,
                url: $d['externalUrl'] ?? null,
                html: (string) ($d['jobDescription'] ?? ''),
                category: null,
                type: $d['timeType'] ?? null,
                salary: null,
                published: $d['startDate'] ?? null,
                deadline: $d['endDate'] ?? null,
                eligibility: (string) ($config['eligibility'] ?? ''),
                id: 'workday-'.($d['jobReqId'] ?? $path),
                raw: ['ats' => 'workday', 'path' => $path],
                location: (string) ($config['location'] ?? 'Cruise ship'),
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
        string $location = 'Remote',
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
            location: $location,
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
