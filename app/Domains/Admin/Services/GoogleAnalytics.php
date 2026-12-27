<?php

namespace App\Domains\Admin\Services;

use App\Domains\Admin\Models\SiteSetting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Visitor numbers from Google Analytics 4, for the admin Insights page.
 *
 * Reads the GA4 Data API as a Google "service account": a robot account whose
 * key file an admin uploads once in Site settings, and whose email address is
 * added to the Analytics property as a Viewer. The key is stored encrypted and
 * is never shown again. Reports are cached, so the page stays fast and well
 * inside Google's quota.
 */
class GoogleAnalytics
{
    /** The site_settings row holding the encrypted key. Not in SiteSettings::MAP, so it never reaches config. */
    public const CREDENTIALS_KEY = 'ga_service_account';

    /** Days => label, for the period picker. */
    public const PERIODS = [
        7 => 'Last 7 days',
        28 => 'Last 28 days',
        90 => 'Last 90 days',
        365 => 'Last 12 months',
    ];

    /** Seconds a report is reused before Google is asked again. */
    private const REPORT_TTL = 900;

    private const SCOPE = 'https://www.googleapis.com/auth/analytics.readonly';

    /** The other Google services the same key signs in to (token()). */
    public const SEARCH_CONSOLE_SCOPE = 'https://www.googleapis.com/auth/webmasters.readonly';

    public const INDEXING_SCOPE = 'https://www.googleapis.com/auth/indexing';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const API = 'https://analyticsdata.googleapis.com/v1beta/properties/';

    /** @var array{client_email: string, private_key: string, token_uri: string}|false|null */
    private array|false|null $credentials = null;

    /** The numeric GA4 property id, or null when none is set. */
    public function propertyId(): ?string
    {
        $id = preg_replace('/\D+/', '', (string) config('site.ga.property_id'));

        return $id !== '' ? $id : null;
    }

    /** The service account's address: what gets added to the property as a Viewer. */
    public function clientEmail(): ?string
    {
        return $this->credentials()['client_email'] ?? null;
    }

    public function configured(): bool
    {
        return $this->propertyId() !== null && $this->credentials() !== null;
    }

    /**
     * Keep the uploaded key file (encrypted). Returns the account's email.
     *
     * @throws GoogleAnalyticsException when the file is not a service-account key
     */
    public function saveCredentials(string $json): string
    {
        $key = json_decode($json, true);

        if (! is_array($key) || ($key['type'] ?? null) !== 'service_account'
            || ! is_string($key['client_email'] ?? null) || ! is_string($key['private_key'] ?? null)
            || ! filter_var($key['client_email'], FILTER_VALIDATE_EMAIL)
            || ! str_contains($key['private_key'], 'PRIVATE KEY')) {
            throw new GoogleAnalyticsException('That is not a service-account key file. In Google Cloud, open the service account, then Keys, Add key, Create new key, JSON, and upload the file it downloads.');
        }

        $tokenUri = is_string($key['token_uri'] ?? null) && str_starts_with($key['token_uri'], 'https://oauth2.googleapis.com/')
            ? $key['token_uri']
            : self::TOKEN_URL;

        SiteSetting::updateOrCreate(['key' => self::CREDENTIALS_KEY], ['value' => Crypt::encryptString((string) json_encode([
            'client_email' => $key['client_email'],
            'private_key' => $key['private_key'],
            'token_uri' => $tokenUri,
        ]))]);

        $this->credentials = null;
        $this->flush();

        return $key['client_email'];
    }

    public function forgetCredentials(): void
    {
        $this->flush();
        SiteSetting::where('key', self::CREDENTIALS_KEY)->delete();
        $this->credentials = null;
    }

    /**
     * Everything the Insights page shows for one period.
     *
     * @return array{
     *     days: int,
     *     fetched_at: string,
     *     totals: array<string, float>,
     *     previous: array<string, float>,
     *     timeline: list<array{date: string, visitors: int, views: int}>,
     *     pages: list<array{label: string, title: string, value: int, visitors: int}>,
     *     channels: list<array{label: string, value: int}>,
     *     countries: list<array{label: string, value: int}>,
     * }
     *
     * @throws GoogleAnalyticsException
     */
    public function report(int $days = 28, bool $fresh = false): array
    {
        $days = array_key_exists($days, self::PERIODS) ? $days : 28;
        $property = $this->propertyId();

        if ($property === null || $this->credentials() === null) {
            throw new GoogleAnalyticsException('Google Analytics is not connected yet. Add the Property ID and the key file in Site settings.');
        }

        $cacheKey = $this->reportKey($days);

        if (! $fresh && is_array($cached = Cache::get($cacheKey))) {
            return $cached;
        }

        $current = ['startDate' => ($days - 1).'daysAgo', 'endDate' => 'today', 'name' => 'current'];
        $previous = ['startDate' => (2 * $days - 1).'daysAgo', 'endDate' => $days.'daysAgo', 'name' => 'previous'];
        $metrics = fn (string ...$names): array => array_map(fn (string $name): array => ['name' => $name], $names);
        $top = fn (string $metric): array => [['metric' => ['metricName' => $metric], 'desc' => true]];

        $body = $this->call($property.':batchRunReports', ['requests' => [
            [
                'dateRanges' => [$current, $previous],
                'metrics' => $metrics('activeUsers', 'sessions', 'screenPageViews', 'newUsers', 'averageSessionDuration', 'engagementRate'),
            ],
            [
                'dateRanges' => [$current],
                'dimensions' => [['name' => 'date']],
                'metrics' => $metrics('activeUsers', 'screenPageViews'),
                'orderBys' => [['dimension' => ['dimensionName' => 'date']]],
                'limit' => 400,
            ],
            [
                'dateRanges' => [$current],
                'dimensions' => [['name' => 'pagePath'], ['name' => 'pageTitle']],
                'metrics' => $metrics('screenPageViews', 'activeUsers'),
                'orderBys' => $top('screenPageViews'),
                'limit' => 10,
            ],
            [
                'dateRanges' => [$current],
                'dimensions' => [['name' => 'sessionDefaultChannelGroup']],
                'metrics' => $metrics('sessions'),
                'orderBys' => $top('sessions'),
                'limit' => 8,
            ],
            [
                'dateRanges' => [$current],
                'dimensions' => [['name' => 'country']],
                'metrics' => $metrics('activeUsers'),
                'orderBys' => $top('activeUsers'),
                'limit' => 8,
            ],
        ]]);

        $reports = array_values((array) ($body['reports'] ?? []));
        $rows = fn (int $index): array => array_map(fn (array $row): array => [
            array_column((array) ($row['dimensionValues'] ?? []), 'value'),
            array_map('floatval', array_column((array) ($row['metricValues'] ?? []), 'value')),
        ], (array) ($reports[$index]['rows'] ?? []));

        $totals = ['current' => $this->totals([]), 'previous' => $this->totals([])];
        foreach ($rows(0) as [$dimensions, $values]) {
            // With two date ranges Google adds the range's name as the last dimension.
            $range = (string) (end($dimensions) ?: 'current');
            $totals[$range === 'previous' ? 'previous' : 'current'] = $this->totals($values);
        }

        $report = [
            'days' => $days,
            'fetched_at' => now()->toIso8601String(),
            'totals' => $totals['current'],
            'previous' => $totals['previous'],
            'timeline' => $this->timeline($rows(1), $days),
            'pages' => array_map(fn (array $row): array => [
                'label' => (string) ($row[0][0] ?? ''),
                'title' => (string) ($row[0][1] ?? ''),
                'value' => (int) ($row[1][0] ?? 0),
                'visitors' => (int) ($row[1][1] ?? 0),
            ], $rows(2)),
            'channels' => array_map(fn (array $row): array => ['label' => $this->named($row[0][0] ?? ''), 'value' => (int) ($row[1][0] ?? 0)], $rows(3)),
            'countries' => array_map(fn (array $row): array => ['label' => $this->named($row[0][0] ?? ''), 'value' => (int) ($row[1][0] ?? 0)], $rows(4)),
        ];

        Cache::put($cacheKey, $report, self::REPORT_TTL);

        return $report;
    }

    /**
     * People on the site in the last half hour, or null when Google will not
     * say. Never throws: it is a nice-to-have beside the real report.
     */
    public function live(): ?int
    {
        $property = $this->propertyId();

        if ($property === null || $this->credentials() === null) {
            return null;
        }

        try {
            return (int) Cache::remember('ga.live.'.$property, 60, function () use ($property): int {
                $body = $this->call($property.':runRealtimeReport', ['metrics' => [['name' => 'activeUsers']]]);

                return (int) ($body['rows'][0]['metricValues'][0]['value'] ?? 0);
            });
        } catch (Throwable) {
            return null;
        }
    }

    /** Drop every cached report and the sign-in token, so the next read asks Google. */
    public function flush(): void
    {
        foreach (array_keys(self::PERIODS) as $days) {
            Cache::forget($this->reportKey($days));
        }

        Cache::forget('ga.live.'.$this->propertyId());

        if (($email = $this->clientEmail()) !== null) {
            foreach ([self::SCOPE, self::SEARCH_CONSOLE_SCOPE, self::INDEXING_SCOPE] as $scope) {
                Cache::forget($this->tokenKey($email, $scope));
            }
        }
    }

    /**
     * A sign-in token for another Google service, from the same uploaded key:
     * Search Console (the Search performance page) and the Indexing API.
     *
     * @throws GoogleAnalyticsException when there is no key or Google refuses it
     */
    public function token(string $scope): string
    {
        return $this->accessToken($scope);
    }

    /**
     * @param  array<int, float>  $values  in the order the totals request asks for them
     * @return array<string, float>
     */
    private function totals(array $values): array
    {
        return [
            'visitors' => (float) ($values[0] ?? 0),
            'sessions' => (float) ($values[1] ?? 0),
            'views' => (float) ($values[2] ?? 0),
            'new_visitors' => (float) ($values[3] ?? 0),
            'seconds_per_visit' => (float) ($values[4] ?? 0),
            'engagement_rate' => (float) ($values[5] ?? 0),
        ];
    }

    /**
     * One entry per day of the period, quiet days included (Google leaves
     * days with no visits out).
     *
     * @param  list<array{0: array<int, string>, 1: array<int, float>}>  $rows
     * @return list<array{date: string, visitors: int, views: int}>
     */
    private function timeline(array $rows, int $days): array
    {
        $byDate = [];
        for ($ago = $days - 1; $ago >= 0; $ago--) {
            $byDate[now()->subDays($ago)->format('Y-m-d')] = ['visitors' => 0, 'views' => 0];
        }

        foreach ($rows as [$dimensions, $values]) {
            $raw = (string) ($dimensions[0] ?? '');
            if (preg_match('/^\d{8}$/', $raw) !== 1) {
                continue;
            }
            $date = Carbon::createFromFormat('Ymd', $raw)->format('Y-m-d');
            $byDate[$date] = ['visitors' => (int) ($values[0] ?? 0), 'views' => (int) ($values[1] ?? 0)];
        }

        ksort($byDate);

        return array_map(fn (string $date, array $day): array => ['date' => $date] + $day, array_keys($byDate), array_values($byDate));
    }

    /** Google's placeholders for "unknown", in plain words. */
    private function named(mixed $value): string
    {
        $value = trim((string) $value);

        return in_array($value, ['', '(not set)', '(other)', 'Unassigned'], true) ? 'Unknown' : $value;
    }

    /**
     * POST to the Data API and return the decoded body.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function call(string $path, array $payload): array
    {
        $token = $this->accessToken();

        try {
            $response = Http::withToken($token)->acceptJson()->timeout(20)->post(self::API.$path, $payload);
        } catch (ConnectionException) {
            throw new GoogleAnalyticsException('Google Analytics could not be reached. Check the server can reach the internet and try again.');
        }

        if ($response->failed()) {
            throw new GoogleAnalyticsException($this->explain($response));
        }

        return (array) $response->json();
    }

    /** A short-lived access token, signed for with the service account's key. */
    private function accessToken(string $scope = self::SCOPE): string
    {
        $credentials = $this->credentials();

        if ($credentials === null) {
            throw new GoogleAnalyticsException('Google Analytics is not connected yet. Upload the key file in Site settings.');
        }

        $cacheKey = $this->tokenKey($credentials['client_email'], $scope);

        if (is_string($cached = Cache::get($cacheKey)) && $cached !== '') {
            return $cached;
        }

        $encode = fn (string $data): string => rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
        $now = time();
        $unsigned = $encode((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'.$encode((string) json_encode([
            'iss' => $credentials['client_email'],
            'scope' => $scope,
            'aud' => $credentials['token_uri'],
            'iat' => $now,
            'exp' => $now + 3600,
        ]));

        $signature = '';
        if (! function_exists('openssl_sign') || ! @openssl_sign($unsigned, $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new GoogleAnalyticsException('The key file\'s private key could not be read. Create a new JSON key for the service account and upload it again.');
        }

        try {
            $response = Http::asForm()->acceptJson()->timeout(20)->post($credentials['token_uri'], [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $unsigned.'.'.$encode($signature),
            ]);
        } catch (ConnectionException) {
            throw new GoogleAnalyticsException('Google could not be reached to sign in. Check the server can reach the internet and try again.');
        }

        $token = $response->json('access_token');

        if ($response->failed() || ! is_string($token) || $token === '') {
            $why = (string) ($response->json('error_description') ?? $response->json('error') ?? 'no reason given');

            throw new GoogleAnalyticsException('Google did not accept the key file ('.$why.'). It may have been deleted in Google Cloud: create a new key and upload it.');
        }

        Cache::put($cacheKey, $token, max(60, (int) $response->json('expires_in', 3600) - 120));

        return $token;
    }

    /** Google's error, turned into what to do about it. */
    private function explain(Response $response): string
    {
        $message = (string) ($response->json('error.message') ?? '');
        $property = (string) $this->propertyId();
        $email = (string) $this->clientEmail();

        if (str_contains($message, 'has not been used in project') || str_contains($message, 'is disabled')) {
            return 'The "Google Analytics Data API" is switched off for the key\'s Google Cloud project. In Google Cloud open APIs and services, Library, search for Google Analytics Data API and press Enable. Then wait a minute and try again.';
        }

        return match ($response->status()) {
            401 => 'Google rejected the sign-in. Upload a fresh key file in Site settings.',
            403 => "Google Analytics refused access to property {$property}. In Google Analytics open Admin, Property access management, and add {$email} with the Viewer role.",
            400, 404 => "Google Analytics does not know property {$property}. Use the numeric Property ID shown under Admin, Property details (not the G- measurement id).",
            429 => 'Google Analytics is rate limiting this property for now. Try again in an hour.',
            default => 'Google Analytics answered with an error'.($message !== '' ? ': '.$message : ' ('.$response->status().').'),
        };
    }

    /** @return array{client_email: string, private_key: string, token_uri: string}|null */
    private function credentials(): ?array
    {
        if ($this->credentials === null) {
            $this->credentials = false;

            try {
                $stored = SiteSetting::where('key', self::CREDENTIALS_KEY)->value('value');
                $key = filled($stored) ? json_decode(Crypt::decryptString((string) $stored), true) : null;

                if (is_array($key) && isset($key['client_email'], $key['private_key'])) {
                    $this->credentials = [
                        'client_email' => (string) $key['client_email'],
                        'private_key' => (string) $key['private_key'],
                        'token_uri' => (string) ($key['token_uri'] ?? self::TOKEN_URL),
                    ];
                }
            } catch (Throwable) {
                // No table yet, or the key was encrypted under another APP_KEY:
                // either way there is no usable key, and uploading again fixes it.
            }
        }

        return $this->credentials ?: null;
    }

    private function reportKey(int $days): string
    {
        return 'ga.report.v1.'.$this->propertyId().'.'.$days;
    }

    private function tokenKey(string $email, string $scope = self::SCOPE): string
    {
        return 'ga.token.'.sha1($email).($scope === self::SCOPE ? '' : '.'.sha1($scope));
    }
}
