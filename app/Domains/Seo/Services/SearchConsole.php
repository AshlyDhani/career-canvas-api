<?php

namespace App\Domains\Seo\Services;

use App\Domains\Admin\Services\GoogleAnalytics;
use App\Domains\Admin\Services\GoogleAnalyticsException;
use App\Domains\Seo\Support\SiteUrl;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * How the site does in Google Search, for the admin's Search performance
 * page: clicks, impressions, position, and the searches and pages behind them.
 *
 * Reads the Search Console API with the same Google key the Insights page
 * uses (GoogleAnalytics keeps it, encrypted). The key's service-account email
 * has to be added as a user on the Search Console property. Reports are
 * cached: Google's numbers only change a few times a day.
 */
class SearchConsole
{
    /** Days => label, for the period picker. Search Console keeps 16 months. */
    public const PERIODS = [
        7 => 'Last 7 days',
        28 => 'Last 28 days',
        90 => 'Last 3 months',
        180 => 'Last 6 months',
    ];

    /** Google's numbers settle about two days behind today. */
    public const LAG_DAYS = 2;

    private const REPORT_TTL = 3600;

    private const API = 'https://www.googleapis.com/webmasters/v3/sites/';

    public function __construct(private readonly GoogleAnalytics $google) {}

    /**
     * The Search Console property: what an admin entered, or the site's own
     * address (a "URL prefix" property). A "Domain" property is written
     * sc-domain:example.co.zw.
     */
    public function property(): string
    {
        $property = trim((string) config('seo.search_console.property'));

        return $property !== '' ? $property : SiteUrl::home();
    }

    /** The service account's address: what gets added to the property as a user. */
    public function clientEmail(): ?string
    {
        return $this->google->clientEmail();
    }

    public function configured(): bool
    {
        return $this->clientEmail() !== null;
    }

    /**
     * Everything the Search performance page shows for one period.
     *
     * @return array{
     *     days: int,
     *     from: string,
     *     to: string,
     *     fetched_at: string,
     *     totals: array{clicks: int, impressions: int, ctr: float, position: float},
     *     previous: array{clicks: int, impressions: int, ctr: float, position: float},
     *     timeline: list<array{date: string, clicks: int, impressions: int}>,
     *     queries: list<array{label: string, clicks: int, impressions: int, ctr: float, position: float}>,
     *     pages: list<array{label: string, clicks: int, impressions: int, ctr: float, position: float}>,
     *     devices: list<array{label: string, clicks: int, impressions: int, ctr: float, position: float}>,
     * }
     *
     * @throws SearchConsoleException
     */
    public function report(int $days = 28, bool $fresh = false): array
    {
        $days = array_key_exists($days, self::PERIODS) ? $days : 28;

        if (! $this->configured()) {
            throw new SearchConsoleException('Search Console is not connected yet. Upload the Google key file in SEO settings.');
        }

        $cacheKey = $this->reportKey($days);

        if (! $fresh && is_array($cached = Cache::get($cacheKey))) {
            return $cached;
        }

        $to = now()->subDays(self::LAG_DAYS)->startOfDay();
        $from = $to->copy()->subDays($days - 1);
        $before = [$from->copy()->subDays($days), $from->copy()->subDay()];

        $report = [
            'days' => $days,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'fetched_at' => now()->toIso8601String(),
            'totals' => $this->totals($this->query($from, $to)),
            'previous' => $this->totals($this->query(...$before)),
            'timeline' => $this->timeline($this->query($from, $to, 'date', 500), $from, $to),
            'queries' => $this->rows($this->query($from, $to, 'query', 25)),
            'pages' => array_map(function (array $row): array {
                // The address without the site in front, as an admin reads it.
                $row['label'] = (string) (parse_url($row['label'], PHP_URL_PATH) ?: $row['label']);

                return $row;
            }, $this->rows($this->query($from, $to, 'page', 25))),
            'devices' => array_map(function (array $row): array {
                $row['label'] = ucfirst(strtolower($row['label']));

                return $row;
            }, $this->rows($this->query($from, $to, 'device', 5))),
        ];

        Cache::put($cacheKey, $report, self::REPORT_TTL);

        return $report;
    }

    /**
     * The sitemaps Google has been given for the property, and what it made
     * of them.
     *
     * @return list<array{path: string, last_read: ?string, pending: bool, errors: int, warnings: int, submitted: int}>
     *
     * @throws SearchConsoleException
     */
    public function sitemaps(bool $fresh = false): array
    {
        if (! $this->configured()) {
            throw new SearchConsoleException('Search Console is not connected yet. Upload the Google key file in SEO settings.');
        }

        $cacheKey = 'gsc.sitemaps.v1.'.sha1($this->property());

        if (! $fresh && is_array($cached = Cache::get($cacheKey))) {
            return $cached;
        }

        $body = $this->send('get', 'sitemaps');

        $sitemaps = array_map(fn (array $row): array => [
            'path' => (string) ($row['path'] ?? ''),
            'last_read' => isset($row['lastDownloaded']) ? Carbon::parse($row['lastDownloaded'])->toIso8601String() : null,
            'pending' => (bool) ($row['isPending'] ?? false),
            'errors' => (int) ($row['errors'] ?? 0),
            'warnings' => (int) ($row['warnings'] ?? 0),
            'submitted' => (int) array_sum(array_map(fn (array $c): int => (int) ($c['submitted'] ?? 0), (array) ($row['contents'] ?? []))),
        ], array_values(array_filter((array) ($body['sitemap'] ?? []), 'is_array')));

        Cache::put($cacheKey, $sitemaps, self::REPORT_TTL);

        return $sitemaps;
    }

    /** Drop every cached report, so the next read asks Google. */
    public function flush(): void
    {
        foreach (array_keys(self::PERIODS) as $days) {
            Cache::forget($this->reportKey($days));
        }

        Cache::forget('gsc.sitemaps.v1.'.sha1($this->property()));
    }

    /**
     * One searchAnalytics query: totals when no dimension is given.
     *
     * @return list<array<string, mixed>>
     */
    private function query(Carbon $from, Carbon $to, ?string $dimension = null, int $limit = 1): array
    {
        $body = $this->send('post', 'searchAnalytics/query', array_filter([
            'startDate' => $from->toDateString(),
            'endDate' => $to->toDateString(),
            'dimensions' => $dimension !== null ? [$dimension] : null,
            'rowLimit' => $limit,
        ]));

        return array_values(array_filter((array) ($body['rows'] ?? []), 'is_array'));
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{clicks: int, impressions: int, ctr: float, position: float}
     */
    private function totals(array $rows): array
    {
        $row = $rows[0] ?? [];

        return [
            'clicks' => (int) ($row['clicks'] ?? 0),
            'impressions' => (int) ($row['impressions'] ?? 0),
            'ctr' => (float) ($row['ctr'] ?? 0),
            'position' => (float) ($row['position'] ?? 0),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{label: string, clicks: int, impressions: int, ctr: float, position: float}>
     */
    private function rows(array $rows): array
    {
        return array_map(fn (array $row): array => ['label' => (string) ($row['keys'][0] ?? '')] + $this->totals([$row]), $rows);
    }

    /**
     * One entry per day of the period, quiet days included.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{date: string, clicks: int, impressions: int}>
     */
    private function timeline(array $rows, Carbon $from, Carbon $to): array
    {
        $byDate = [];
        for ($day = $from->copy(); $day->lte($to); $day->addDay()) {
            $byDate[$day->toDateString()] = ['clicks' => 0, 'impressions' => 0];
        }

        foreach ($rows as $row) {
            $date = (string) ($row['keys'][0] ?? '');
            if (isset($byDate[$date])) {
                $byDate[$date] = ['clicks' => (int) ($row['clicks'] ?? 0), 'impressions' => (int) ($row['impressions'] ?? 0)];
            }
        }

        return array_map(fn (string $date, array $day): array => ['date' => $date] + $day, array_keys($byDate), array_values($byDate));
    }

    /**
     * Call the API for this property and return the decoded body.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function send(string $method, string $path, array $payload = []): array
    {
        try {
            $token = $this->google->token(GoogleAnalytics::SEARCH_CONSOLE_SCOPE);
        } catch (GoogleAnalyticsException $e) {
            throw new SearchConsoleException($e->getMessage());
        }

        $url = self::API.rawurlencode($this->property()).'/'.$path;

        try {
            $request = Http::withToken($token)->acceptJson()->timeout(20);
            $response = $method === 'get' ? $request->get($url) : $request->post($url, $payload);
        } catch (ConnectionException) {
            throw new SearchConsoleException('Search Console could not be reached. Check the server can reach the internet and try again.');
        }

        if ($response->failed()) {
            throw new SearchConsoleException($this->explain($response));
        }

        return (array) $response->json();
    }

    /** Google's error, turned into what to do about it. */
    private function explain(Response $response): string
    {
        $message = (string) ($response->json('error.message') ?? '');
        $property = $this->property();
        $email = (string) $this->clientEmail();

        if (str_contains($message, 'has not been used in project') || str_contains($message, 'is disabled')) {
            return 'The "Google Search Console API" is switched off for the key\'s Google Cloud project. In Google Cloud open APIs and services, Library, search for Google Search Console API and press Enable. Then wait a minute and try again.';
        }

        return match ($response->status()) {
            401 => 'Google rejected the sign-in. Upload a fresh key file in SEO settings.',
            403 => "Search Console refused access to {$property}. In Search Console open Settings, Users and permissions, and add {$email} (Restricted is enough). If the property there is a \"Domain\" property, enter it in SEO settings as sc-domain:yourdomain.",
            400, 404 => "Search Console does not know the property {$property}. Enter it in SEO settings exactly as Search Console lists it: the full address with its trailing slash, or sc-domain:yourdomain for a Domain property.",
            429 => 'Search Console is rate limiting this property for now. Try again in an hour.',
            default => 'Search Console answered with an error'.($message !== '' ? ': '.$message : ' ('.$response->status().').'),
        };
    }

    private function reportKey(int $days): string
    {
        return 'gsc.report.v1.'.sha1($this->property()).'.'.$days;
    }
}
