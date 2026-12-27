<?php

use App\Domains\Seo\Services\SearchEngineNotifier;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['seo.indexing.google_credentials' => __FILE__, 'seo.frontend_url' => 'https://zimbabwejobs.co.zw']);
    Cache::put('seo:google-token:'.md5('https://www.googleapis.com/auth/siteverification'), 'tok', 60);
});

it('prints the DNS record to add', function () {
    Http::fake(['*/siteVerification/v1/token' => Http::response(['method' => 'DNS_TXT', 'token' => 'google-site-verification=abc'])]);

    $this->artisan('seo:google-verify')->expectsOutputToContain('google-site-verification=abc')->assertSuccessful();

    Http::assertSent(fn ($r) => $r['site'] === ['type' => 'INET_DOMAIN', 'identifier' => 'zimbabwejobs.co.zw']);
});

it('confirms ownership and reports a missing record', function () {
    Http::fake(['*/siteVerification/v1/webResource*' => Http::sequence()
        ->push(['error' => ['message' => 'The verification token could not be found.']], 400)
        ->push(['id' => 'dns://zimbabwejobs.co.zw'])]);

    $this->artisan('seo:google-verify --confirm')->expectsOutputToContain('could not be found')->assertFailed();
    $this->artisan('seo:google-verify --confirm')->expectsOutputToContain('Verified')->assertSuccessful();
});

it('exchanges a signed service-account JWT for a token of the requested scope', function () {
    // Windows PHP builds need an explicit openssl.cnf to generate keys.
    $options = ['private_key_bits' => 2048];
    if (PHP_OS_FAMILY === 'Windows') {
        $cnf = collect([dirname(PHP_BINARY).'/extras/ssl/openssl.cnf', dirname(PHP_BINARY).'/extras/openssl/openssl.cnf'])
            ->first(fn (string $path) => is_file($path));
        if ($cnf !== null) {
            $options['config'] = $cnf;
        }
    }
    $key = openssl_pkey_new($options);
    if ($key === false || ! openssl_pkey_export($key, $pem, null, $options)) {
        $this->markTestSkipped('OpenSSL cannot generate keys here.');
    }

    $file = (string) tempnam(sys_get_temp_dir(), 'sa');
    file_put_contents($file, json_encode(['client_email' => 'x@y.iam.gserviceaccount.com', 'private_key' => $pem]));
    config(['seo.indexing.google_credentials' => $file]);
    Http::fake(['oauth2.googleapis.com/token' => Http::response(['access_token' => 'fresh'])]);

    $token = app(SearchEngineNotifier::class)->googleToken('scope-x');
    unlink($file);

    expect($token)->toBe('fresh');
    Http::assertSent(function ($r) use ($key) {
        [$head, $claims, $signature] = explode('.', $r['assertion']);
        $decode = fn (string $v): string => (string) base64_decode(strtr($v, '-_', '+/'));

        return json_decode($decode($claims), true)['scope'] === 'scope-x'
            && openssl_verify("{$head}.{$claims}", $decode($signature), openssl_pkey_get_details($key)['key'], OPENSSL_ALGO_SHA256) === 1;
    });
});
