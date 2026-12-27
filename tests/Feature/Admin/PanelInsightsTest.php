<?php

use App\Domains\Admin\Models\AdminAction;
use App\Domains\Admin\Models\SiteSetting;
use App\Domains\Admin\Services\GoogleAnalytics;
use App\Domains\Admin\Services\GoogleAnalyticsException;
use App\Domains\Admin\Services\SiteSettings;
use App\Filament\Pages\Insights;
use App\Filament\Pages\ManageSiteSettings;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

require_once __DIR__.'/PanelHelpers.php';

/*
| Google Analytics in the admin panel: the settings that connect it, the
| tracking tag on public pages, the service that reads the GA4 Data API (always
| faked here: no test talks to Google) and the Insights page.
*/

// A request no fake covers fails the test instead of reaching Google.
beforeEach(fn () => Http::preventStrayRequests());

/** A service-account key file, with a throwaway private key made for the test run. */
function analyticsKeyFile(): string
{
    static $json = null;

    if ($json === null) {
        // OpenSSL on Windows needs to be pointed at a config file to make a key.
        $config = tempnam(sys_get_temp_dir(), 'cnf');
        file_put_contents($config, "[req]\ndistinguished_name=dn\n[dn]\n");
        $options = ['config' => $config, 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        openssl_pkey_export(openssl_pkey_new($options), $pem, null, $options);
        @unlink($config);

        $json = json_encode([
            'type' => 'service_account',
            'project_id' => 'jobs-test',
            'private_key' => $pem,
            'client_email' => 'insights@jobs-test.iam.gserviceaccount.com',
            'token_uri' => 'https://oauth2.googleapis.com/token',
        ]);
    }

    return $json;
}

/** Connect Analytics the way an admin would have: property id set, key on file. */
function connectAnalytics(): GoogleAnalytics
{
    config(['site.ga.property_id' => '123456789']);

    $analytics = app(GoogleAnalytics::class);
    $analytics->saveCredentials(analyticsKeyFile());

    return $analytics;
}

/** Google's answers, faked. */
function fakeAnalytics(): void
{
    $row = fn (array $dimensions, array $metrics): array => [
        'dimensionValues' => array_map(fn ($value) => ['value' => (string) $value], $dimensions),
        'metricValues' => array_map(fn ($value) => ['value' => (string) $value], $metrics),
    ];

    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.test-token', 'expires_in' => 3600, 'token_type' => 'Bearer']),
        'analyticsdata.googleapis.com/*:runRealtimeReport' => Http::response(['rows' => [$row([], [7])]]),
        'analyticsdata.googleapis.com/*:batchRunReports' => Http::response(['reports' => [
            ['rows' => [
                $row(['current'], [1200, 1500, 4800, 900, 95.4, 0.61]),
                $row(['previous'], [1000, 1300, 4000, 800, 80, 0.5]),
            ]],
            ['rows' => [
                $row([now()->subDay()->format('Ymd')], [35, 140]),
                $row([now()->format('Ymd')], [40, 160]),
            ]],
            ['rows' => [
                $row(['/jobs', 'Jobs in Zimbabwe'], [2000, 700]),
                $row(['/zimbabwe', '<script>alert(1)</script>'], [900, 300]),
            ]],
            ['rows' => [
                $row(['Organic Search'], [800]),
                $row(['(not set)'], [5]),
            ]],
            ['rows' => [
                $row(['Zimbabwe'], [1000]),
                $row(['South Africa'], [120]),
            ]],
        ]]),
    ]);
}

it('saves the Analytics ids from Site settings and rejects ones that are not', function () {
    panelAdmin();

    Livewire::test(ManageSiteSettings::class)
        ->fillForm(['ga_measurement_id' => 'UA-12345-1', 'ga_property_id' => 'G-AB12CD34EF'])
        ->call('save')
        ->assertHasFormErrors(['ga_measurement_id', 'ga_property_id']);

    Livewire::test(ManageSiteSettings::class)
        ->fillForm(['ga_measurement_id' => 'g-ab12cd34ef', 'ga_property_id' => '123456789'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(SiteSetting::pluck('value', 'key')->all())->toEqualCanonicalizing([
        'ga_measurement_id' => 'G-AB12CD34EF',
        'ga_property_id' => '123456789',
    ]);

    app(SiteSettings::class)->apply();
    expect(app(GoogleAnalytics::class)->propertyId())->toBe('123456789')
        ->and(app(GoogleAnalytics::class)->configured())->toBeFalse();   // no key yet
});

it('keeps an uploaded key encrypted and out of the ordinary settings', function () {
    $admin = panelAdmin();

    Livewire::test(ManageSiteSettings::class)
        ->assertSee('No key file yet.')
        ->assertActionHidden('remove_analytics_key')
        ->fillForm(['ga_key_file' => [UploadedFile::fake()->createWithContent('key.json', analyticsKeyFile())]])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertSee('insights@jobs-test.iam.gserviceaccount.com');

    $stored = SiteSetting::where('key', GoogleAnalytics::CREDENTIALS_KEY)->sole()->value;

    expect($stored)->not->toContain('PRIVATE KEY')
        ->and($stored)->not->toContain('jobs-test')
        ->and(app(GoogleAnalytics::class)->clientEmail())->toBe('insights@jobs-test.iam.gserviceaccount.com')
        ->and(app(SiteSettings::class)->all())->not->toHaveKey(GoogleAnalytics::CREDENTIALS_KEY)
        ->and(AdminAction::where('admin_user_id', $admin->id)->latest('id')->first()->metadata)->toBe(['set' => ['ga_key_file']]);

    // The key never comes back to the browser.
    $this->get('/admin/site-settings')->assertOk()->assertDontSee('PRIVATE KEY')->assertSee('insights@jobs-test.iam.gserviceaccount.com');

    Livewire::test(ManageSiteSettings::class)->callAction('remove_analytics_key')->assertNotified('Key removed');

    expect(SiteSetting::where('key', GoogleAnalytics::CREDENTIALS_KEY)->exists())->toBeFalse()
        ->and(app(GoogleAnalytics::class)->clientEmail())->toBeNull();
});

it('refuses a file that is not a service-account key', function (string $content) {
    panelAdmin();

    Livewire::test(ManageSiteSettings::class)
        ->fillForm(['ga_key_file' => [UploadedFile::fake()->createWithContent('key.json', $content)], 'ga_property_id' => '123456789'])
        ->call('save')
        ->assertHasFormErrors(['ga_key_file']);

    // Nothing is half saved.
    expect(SiteSetting::count())->toBe(0);
})->with([
    'not json' => ['hello'],
    'an OAuth client file' => ['{"web":{"client_id":"abc","client_secret":"def"}}'],
    'a key with no private key' => ['{"type":"service_account","client_email":"a@b.iam.gserviceaccount.com"}'],
]);

it('adds the Analytics tag to public pages only when a measurement id is set', function () {
    config(['site.page_cache_ttl' => 0, 'site.ga.measurement_id' => null]);
    $this->get('/privacy')->assertOk()->assertDontSee('gtag/js', false);

    config(['site.ga.measurement_id' => 'G-AB12CD34EF']);
    $this->get('/privacy')
        ->assertOk()
        ->assertSee('https://www.googletagmanager.com/gtag/js?id=G-AB12CD34EF', false)
        ->assertSee('gtag(\'config\',"G-AB12CD34EF")', false);
});

it('reads a report from the Data API, signing in with the key, and reuses it', function () {
    fakeAnalytics();
    $analytics = connectAnalytics();

    $report = $analytics->report(28);

    expect($report['days'])->toBe(28)
        ->and($report['totals']['visitors'])->toBe(1200.0)
        ->and($report['totals']['views'])->toBe(4800.0)
        ->and($report['totals']['seconds_per_visit'])->toBe(95.4)
        ->and($report['previous']['visitors'])->toBe(1000.0)
        ->and($report['timeline'])->toHaveCount(28)          // quiet days filled in
        ->and(end($report['timeline']))->toBe(['date' => now()->format('Y-m-d'), 'visitors' => 40, 'views' => 160])
        ->and($report['timeline'][0]['visitors'])->toBe(0)
        ->and($report['pages'][0])->toBe(['label' => '/jobs', 'title' => 'Jobs in Zimbabwe', 'value' => 2000, 'visitors' => 700])
        ->and($report['channels'])->toBe([['label' => 'Organic Search', 'value' => 800], ['label' => 'Unknown', 'value' => 5]])
        ->and($report['countries'][1])->toBe(['label' => 'South Africa', 'value' => 120])
        ->and($analytics->live())->toBe(7);

    // Signed in with a JWT made from the key, then asked for the property's reports.
    Http::assertSent(function (Request $request): bool {
        if (! str_contains($request->url(), 'oauth2.googleapis.com/token')) {
            return false;
        }

        [$header, $claims] = array_map(
            fn (string $part) => json_decode(base64_decode(strtr($part, '-_', '+/')), true),
            array_slice(explode('.', (string) $request['assertion']), 0, 2),
        );

        return $request['grant_type'] === 'urn:ietf:params:oauth:grant-type:jwt-bearer'
            && $header === ['alg' => 'RS256', 'typ' => 'JWT']
            && $claims['iss'] === 'insights@jobs-test.iam.gserviceaccount.com'
            && $claims['scope'] === 'https://www.googleapis.com/auth/analytics.readonly';
    });
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://analyticsdata.googleapis.com/v1beta/properties/123456789:batchRunReports'
        && $request->hasHeader('Authorization', 'Bearer ya29.test-token')
        && count($request['requests']) === 5
        && $request['requests'][0]['dateRanges'][0] === ['startDate' => '27daysAgo', 'endDate' => 'today', 'name' => 'current']
        && $request['requests'][0]['dateRanges'][1] === ['startDate' => '55daysAgo', 'endDate' => '28daysAgo', 'name' => 'previous']);

    // Asked again, the cached report and token are used: one sign-in, one
    // report call and one realtime call so far.
    $analytics->report(28);
    $analytics->live();
    Http::assertSentCount(3);

    // Another period, or a forced refresh, asks Google again (token still good).
    $analytics->report(7);
    $analytics->report(28, fresh: true);
    Http::assertSentCount(5);
});

it('explains what to do when Google says no', function (string $endpoint, int $status, array $body, string $expected) {
    Http::fake([$endpoint => Http::response($body, $status)] + [
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.test-token', 'expires_in' => 3600]),
    ]);
    $analytics = connectAnalytics();

    expect(fn () => $analytics->report(28))->toThrow(GoogleAnalyticsException::class, $expected)
        ->and($analytics->live())->toBeNull();
})->with([
    'the account has no access to the property' => [
        'analyticsdata.googleapis.com/*', 403,
        ['error' => ['code' => 403, 'message' => 'User does not have sufficient permissions for this property.', 'status' => 'PERMISSION_DENIED']],
        'add insights@jobs-test.iam.gserviceaccount.com with the Viewer role',
    ],
    'the Data API is switched off' => [
        'analyticsdata.googleapis.com/*', 403,
        ['error' => ['code' => 403, 'message' => 'Google Analytics Data API has not been used in project 1 before or it is disabled.', 'status' => 'PERMISSION_DENIED']],
        'press Enable',
    ],
    'the property id is wrong' => [
        'analyticsdata.googleapis.com/*', 404,
        ['error' => ['code' => 404, 'message' => 'Not found', 'status' => 'NOT_FOUND']],
        'does not know property 123456789',
    ],
    'the key was deleted in Google Cloud' => [
        'oauth2.googleapis.com/token', 400,
        ['error' => 'invalid_grant', 'error_description' => 'Invalid JWT Signature.'],
        'Google did not accept the key file (Invalid JWT Signature.)',
    ],
]);

it('says it is not connected rather than calling Google without a key', function () {
    Http::fake();
    config(['site.ga.property_id' => '123456789']);

    expect(fn () => app(GoogleAnalytics::class)->report(28))->toThrow(GoogleAnalyticsException::class, 'not connected yet')
        ->and(app(GoogleAnalytics::class)->live())->toBeNull();

    Http::assertNothingSent();
});

it('shows how to connect on the Insights page until Analytics is connected', function () {
    Http::fake();
    panelAdmin();

    $this->get('/admin/insights')
        ->assertOk()
        ->assertSee('Connect Google Analytics')
        ->assertSee('Property access management')
        ->assertDontSee('Most viewed pages');

    Http::assertNothingSent();
});

it('shows the numbers on the Insights page once connected', function () {
    fakeAnalytics();
    connectAnalytics();
    panelAdmin();

    $this->get('/admin/insights')
        ->assertOk()
        ->assertSeeInOrder(['Visitors', '1,200', '20% more than the 28 days before'])
        ->assertSee('4,800')
        ->assertSee('1 min 35 s')
        ->assertSee('On the site now')
        ->assertSee('Visitors and page views by day')
        ->assertSee('Most viewed pages')
        ->assertSee('/jobs')
        ->assertSee('Organic Search')
        ->assertSee('South Africa')
        ->assertSee('Day by day')
        // A page title is whatever a page (or a visitor) sent Google: shown as text.
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertDontSee('Connect Google Analytics');

    // The page and its six widgets shared one report: sign-in, report, realtime.
    Http::assertSentCount(3);

    // The dashboard keeps to its own widgets.
    $this->get('/admin')->assertOk()->assertDontSee('Most viewed pages');
});

it('asks Google again when the period changes and when refreshed', function () {
    fakeAnalytics();
    connectAnalytics();
    panelAdmin();

    $page = Livewire::test(Insights::class)->assertOk();
    $page->set('filters.days', 7);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), ':batchRunReports')
        && $request['requests'][0]['dateRanges'][0]['startDate'] === '6daysAgo');

    $before = Http::recorded()->count();
    $page->callAction('refresh')->assertNotified('Numbers refreshed from Google Analytics')->assertRedirect('/admin/insights');
    app(GoogleAnalytics::class)->report(7);

    expect(Http::recorded()->count())->toBeGreaterThan($before);
});

it('shows what Google said when the report fails', function () {
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.test-token', 'expires_in' => 3600]),
        'analyticsdata.googleapis.com/*' => Http::response(['error' => ['code' => 403, 'message' => 'User does not have sufficient permissions for this property.']], 403),
    ]);
    connectAnalytics();
    panelAdmin();

    $this->get('/admin/insights')
        ->assertOk()
        ->assertSee('Google Analytics did not answer')
        ->assertSee('insights@jobs-test.iam.gserviceaccount.com')
        ->assertDontSee('Most viewed pages');
});

it('tests the connection from Site settings', function () {
    panelAdmin();
    fakeAnalytics();
    connectAnalytics();

    Livewire::test(ManageSiteSettings::class)->callAction('test_analytics')->assertNotified('Google Analytics is connected');
});

it('says so when the connection test has nothing to test', function () {
    panelAdmin();

    Livewire::test(ManageSiteSettings::class)->callAction('test_analytics')->assertNotified('Google Analytics is not connected');

    Http::assertNothingSent();
});

it('keeps Insights for admins', function () {
    $this->get('/admin/insights')->assertRedirect('/admin/login');

    $this->actingAs(User::factory()->employer()->create());
    $this->get('/admin/insights')->assertForbidden();
});
