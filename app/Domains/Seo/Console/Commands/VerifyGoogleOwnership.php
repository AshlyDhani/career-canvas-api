<?php

namespace App\Domains\Seo\Console\Commands;

use App\Domains\Seo\Services\SearchEngineNotifier;
use App\Domains\Seo\Support\SiteUrl;
use Illuminate\Console\Command;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Makes the Indexing API service account a verified owner of the domain through
 * the Site Verification API. Needed when Search Console refuses to add the
 * account as a user ("email not found"). Existing owners are not affected.
 */
class VerifyGoogleOwnership extends Command
{
    protected $signature = 'seo:google-verify {--confirm : Ask Google to check the DNS record}';

    protected $description = 'Verify the Google service account as an owner of this domain (DNS TXT)';

    private const SCOPE = 'https://www.googleapis.com/auth/siteverification';

    private const API = 'https://www.googleapis.com/siteVerification/v1/';

    public function handle(SearchEngineNotifier $notifier): int
    {
        if (! $notifier->googleEnabled()) {
            $this->error('SEO_GOOGLE_INDEXING_CREDENTIALS is not set, or the file does not exist.');

            return self::FAILURE;
        }

        $token = $notifier->googleToken(self::SCOPE);
        if ($token === null) {
            $this->error('Google rejected the key file. See storage/logs/laravel.log.');

            return self::FAILURE;
        }

        $domain = (string) preg_replace('/^www\./', '', (string) parse_url(SiteUrl::base(), PHP_URL_HOST));
        $site = ['type' => 'INET_DOMAIN', 'identifier' => $domain];
        $http = Http::withToken($token)->acceptJson()->timeout(30);

        if (! $this->option('confirm')) {
            $response = $http->post(self::API.'token', ['site' => $site, 'verificationMethod' => 'DNS_TXT']);
            if (! $response->successful()) {
                return $this->reject($response);
            }

            $this->info("Add this DNS record for {$domain}:");
            $this->line('  Type:  TXT');
            $this->line("  Name:  {$domain}.");
            $this->line('  Value: '.$response->json('token'));
            $this->line('Then run: php artisan seo:google-verify --confirm');

            return self::SUCCESS;
        }

        $response = $http->post(self::API.'webResource?verificationMethod=DNS_TXT', ['site' => $site]);
        if (! $response->successful()) {
            return $this->reject($response);
        }

        $this->info("Verified. The service account is now an owner of {$domain}. Keep the TXT record in place.");

        return self::SUCCESS;
    }

    private function reject(Response $response): int
    {
        $this->error("Google answered {$response->status()}: ".($response->json('error.message') ?? 'no details'));

        return self::FAILURE;
    }
}
