<?php

namespace App\Domains\Seo\Services;

use App\Domains\Admin\Services\GoogleAnalytics;
use App\Domains\Admin\Services\GoogleAnalyticsException;
use App\Domains\Seo\Support\SiteUrl;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pushes changed job URLs to search engines instead of waiting for a crawl:
 *
 *  - IndexNow (Bing, Yandex, Seznam, Naver): batch POST, no quota to speak of.
 *  - Google Indexing API: officially supported for JobPosting pages only, so the
 *    caller must pass only URLs that carry JobPosting markup. Quota-limited
 *    (default 200/day), so a daily counter caps what is sent.
 *
 * Each channel is a no-op until its credentials are configured (config/seo.php).
 * Google signs in with a key file on the server, or, when an admin switched that
 * on in SEO settings, with the Google key they uploaded in the panel.
 *
 * Every run leaves a short record (lastRun()) for the admin's SEO overview.
 */
final class SearchEngineNotifier
{
    private const GOOGLE_SCOPE = 'https://www.googleapis.com/auth/indexing';

    private const GOOGLE_PUBLISH = 'https://indexing.googleapis.com/v3/urlNotifications:publish';

    private const LAST_RUN = 'seo:indexing:last';

    public function indexNowEnabled(): bool
    {
        return (string) config('seo.indexing.indexnow_key') !== '';
    }

    public function googleEnabled(): bool
    {
        return $this->googleKeyFile() !== null || $this->usesSiteKey();
    }

    /** The key file on the server (env), when there is one. */
    private function googleKeyFile(): ?string
    {
        $path = (string) config('seo.indexing.google_credentials');

        return $path !== '' && is_file($path) ? $path : null;
    }

    /** Sign in with the key uploaded in the admin panel instead. */
    private function usesSiteKey(): bool
    {
        return filter_var(config('seo.indexing.google_use_site_key'), FILTER_VALIDATE_BOOLEAN)
            && app(GoogleAnalytics::class)->clientEmail() !== null;
    }

    /** Google Indexing API calls made today, against the daily limit. */
    public function googleUsedToday(): int
    {
        return (int) Cache::get('seo:google-indexing:'.now()->utc()->format('Y-m-d'), 0);
    }

    /**
     * Keep what the last run sent, for the admin's SEO overview.
     *
     * @param  array<string, int>  $counts
     */
    public function rememberRun(array $counts): void
    {
        Cache::forever(self::LAST_RUN, ['at' => now()->toIso8601String()] + $counts);
    }

    /** @return array<string, mixed>|null */
    public function lastRun(): ?array
    {
        $run = Cache::get(self::LAST_RUN);

        return is_array($run) ? $run : null;
    }

    /**
     * @param  list<string>  $urls  Absolute URLs on the public site.
     */
    public function indexNow(array $urls): int
    {
        $key = (string) config('seo.indexing.indexnow_key');
        if ($key === '' || $urls === []) {
            return 0;
        }

        $host = parse_url(SiteUrl::base(), PHP_URL_HOST);
        $sent = 0;

        foreach (array_chunk(array_values(array_unique($urls)), 10000) as $chunk) {
            try {
                $response = Http::timeout(15)->post('https://api.indexnow.org/indexnow', [
                    'host' => $host,
                    'key' => $key,
                    'keyLocation' => SiteUrl::to('/indexnow-key.txt'),
                    'urlList' => $chunk,
                ]);
                // 200 = accepted, 202 = accepted pending key validation.
                if (in_array($response->status(), [200, 202], true)) {
                    $sent += count($chunk);
                } else {
                    Log::warning('IndexNow rejected a batch', ['status' => $response->status()]);
                }
            } catch (Throwable $e) {
                Log::warning('IndexNow request failed', ['error' => $e->getMessage()]);
            }
        }

        return $sent;
    }

    /**
     * @param  list<string>  $urls
     * @param  'URL_UPDATED'|'URL_DELETED'  $type
     * @return int URLs accepted by Google.
     */
    public function google(array $urls, string $type = 'URL_UPDATED'): int
    {
        if (! $this->googleEnabled() || $urls === []) {
            return 0;
        }

        $token = $this->googleToken();
        if ($token === null) {
            return 0;
        }

        $sent = 0;
        foreach (array_values(array_unique($urls)) as $url) {
            if (! $this->takeGoogleQuota()) {
                Log::info('Google Indexing API daily limit reached; remaining URLs wait for the sitemap.');
                break;
            }
            try {
                $response = Http::withToken($token)->timeout(15)
                    ->post(self::GOOGLE_PUBLISH, ['url' => $url, 'type' => $type]);
                if ($response->successful()) {
                    $sent++;
                } else {
                    Log::warning('Google Indexing API rejected a URL', [
                        'url' => $url,
                        'status' => $response->status(),
                        'body' => mb_substr($response->body(), 0, 300),
                    ]);
                    if (in_array($response->status(), [401, 403, 429], true)) {
                        break; // Auth or quota problem: retrying every URL won't help.
                    }
                }
            } catch (Throwable $e) {
                Log::warning('Google Indexing API request failed', ['error' => $e->getMessage()]);
                break;
            }
        }

        return $sent;
    }

    private function takeGoogleQuota(): bool
    {
        $key = 'seo:google-indexing:'.now()->utc()->format('Y-m-d');
        $limit = (int) config('seo.indexing.google_daily_limit', 180);
        $used = (int) Cache::get($key, 0);
        if ($used >= $limit) {
            return false;
        }
        Cache::put($key, $used + 1, now()->addDay());

        return true;
    }

    /** OAuth2 access token via the service-account JWT bearer flow (cached ~50 min). */
    public function googleToken(string $scope = self::GOOGLE_SCOPE): ?string
    {
        if ($this->googleKeyFile() === null && $this->usesSiteKey()) {
            try {
                return app(GoogleAnalytics::class)->token($scope);
            } catch (GoogleAnalyticsException $e) {
                Log::warning('Google refused the key uploaded in the admin panel', ['error' => $e->getMessage()]);

                return null;
            }
        }

        return Cache::remember('seo:google-token:'.md5($scope), now()->addMinutes(50), function () use ($scope): ?string {
            $creds = json_decode((string) @file_get_contents((string) config('seo.indexing.google_credentials')), true);
            if (! is_array($creds) || empty($creds['client_email']) || empty($creds['private_key'])) {
                Log::warning('Google Indexing credentials file is missing client_email/private_key.');

                return null;
            }

            $now = time();
            $b64 = static fn (string $v): string => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
            $unsigned = $b64((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'.$b64((string) json_encode([
                'iss' => $creds['client_email'],
                'scope' => $scope,
                'aud' => $creds['token_uri'] ?? 'https://oauth2.googleapis.com/token',
                'iat' => $now,
                'exp' => $now + 3600,
            ]));

            if (! openssl_sign($unsigned, $signature, $creds['private_key'], OPENSSL_ALGO_SHA256)) {
                Log::warning('Could not sign the Google Indexing JWT.');

                return null;
            }

            try {
                $response = Http::asForm()->timeout(15)->post($creds['token_uri'] ?? 'https://oauth2.googleapis.com/token', [
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                    'assertion' => $unsigned.'.'.$b64($signature),
                ]);

                if (! $response->successful()) {
                    Log::warning('Google refused the service-account token request', [
                        'status' => $response->status(),
                        'error' => $response->json('error_description') ?? $response->json('error'),
                    ]);

                    return null;
                }

                return (string) $response->json('access_token');
            } catch (Throwable $e) {
                Log::warning('Google token request failed', ['error' => $e->getMessage()]);

                return null;
            }
        });
    }
}
