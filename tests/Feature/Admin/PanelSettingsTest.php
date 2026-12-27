<?php

use App\Domains\Admin\Models\AdminAction;
use App\Domains\Admin\Models\SiteSetting;
use App\Domains\Admin\Providers\SiteSettingsServiceProvider;
use App\Domains\Admin\Services\SiteSettings;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\ManageSiteSettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

require_once __DIR__.'/PanelHelpers.php';

beforeEach(function () {
    // Known defaults, whatever the local .env says.
    config([
        'site.gtm_id' => 'GTM-DEFAULT1',
        'site.adsense.publisher_id' => 'pub-1111111111111111',
        'site.adsense.slots' => ['leaderboard' => null, 'sidebar' => '1234567890', 'native' => null],
        'site.contact_email' => 'default@example.test',
        'site.contact_location' => 'Harare, Zimbabwe',
        'site.socials' => [],
        'seo.organization.same_as' => [],
    ]);
});

it('lays saved settings over the site config and leaves the rest alone', function () {
    SiteSetting::create(['key' => 'gtm_id', 'value' => 'GTM-PANEL99']);
    SiteSetting::create(['key' => 'adsense_slot_leaderboard', 'value' => '5555555555']);
    SiteSetting::create(['key' => 'social_facebook', 'value' => 'https://facebook.com/example']);
    SiteSetting::create(['key' => 'contact_location', 'value' => '   ']);            // blank: default stays
    SiteSetting::create(['key' => 'not_a_setting', 'value' => 'ignored']);

    $settings = app(SiteSettings::class);
    $settings->forget();
    $settings->apply();

    expect(config('site.gtm_id'))->toBe('GTM-PANEL99')
        ->and(config('site.adsense.slots.leaderboard'))->toBe('5555555555')
        ->and(config('site.adsense.slots.sidebar'))->toBe('1234567890')
        ->and(config('site.adsense.publisher_id'))->toBe('pub-1111111111111111')
        ->and(config('site.contact_location'))->toBe('Harare, Zimbabwe')
        ->and(config('site.socials.facebook'))->toBe('https://facebook.com/example')
        ->and(config('seo.organization.same_as'))->toBe(['https://facebook.com/example']);
});

it('reads the settings from the cache after the first request', function () {
    SiteSetting::create(['key' => 'gtm_id', 'value' => 'GTM-CACHED1']);

    $settings = app(SiteSettings::class);
    $settings->forget();
    expect($settings->all())->toBe(['gtm_id' => 'GTM-CACHED1'])
        ->and(Cache::get(SiteSettings::CACHE_KEY))->toBe(['gtm_id' => 'GTM-CACHED1']);

    // A change made behind the service's back is not seen until the cache is dropped.
    SiteSetting::where('key', 'gtm_id')->update(['value' => 'GTM-CHANGED']);
    expect($settings->all())->toBe(['gtm_id' => 'GTM-CACHED1']);

    $settings->forget();
    expect($settings->all())->toBe(['gtm_id' => 'GTM-CHANGED']);
});

it('boots without the settings table (fresh install, mid-migration)', function () {
    Schema::drop('site_settings');
    Cache::forget(SiteSettings::CACHE_KEY);

    $settings = app(SiteSettings::class);

    expect($settings->all())->toBe([]);

    // The provider boot itself must not throw, and config keeps its defaults.
    (new SiteSettingsServiceProvider(app()))->boot();

    expect(config('site.gtm_id'))->toBe('GTM-DEFAULT1')
        // A failed read is not cached, so the table is picked up once it exists.
        ->and(Cache::has(SiteSettings::CACHE_KEY))->toBeFalse();
});

it('saves the settings form, clears blanks and flushes the caches', function () {
    $admin = panelAdmin();
    SiteSetting::create(['key' => 'contact_email', 'value' => 'old@example.test']);
    Cache::store('file')->put('page:panel-settings-test', ['body' => 'stale', 'headers' => []], 600);

    Livewire::test(ManageSiteSettings::class)
        ->assertFormSet(['contact_email' => 'old@example.test', 'gtm_id' => null])
        ->fillForm([
            'gtm_id' => 'gtm-abc1234',
            'contact_email' => '',
            'social_linkedin' => 'https://www.linkedin.com/company/example',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(SiteSetting::pluck('value', 'key')->all())->toEqualCanonicalizing([
        'gtm_id' => 'GTM-ABC1234',
        'social_linkedin' => 'https://www.linkedin.com/company/example',
    ]);

    // Next boot picks the new values up; the stale public page is gone.
    app(SiteSettings::class)->apply();
    expect(config('site.gtm_id'))->toBe('GTM-ABC1234')
        ->and(config('site.adsense.publisher_id'))->toBe('pub-1111111111111111')   // ads are on their own page
        ->and(config('site.contact_email'))->toBe('default@example.test')
        ->and(Cache::store('file')->get('page:panel-settings-test'))->toBeNull()
        ->and(AdminAction::where('action', 'update_site_settings')->where('admin_user_id', $admin->id)->exists())->toBeTrue();
});

it('rejects malformed ids and links', function () {
    panelAdmin();

    Livewire::test(ManageSiteSettings::class)
        ->fillForm([
            'gtm_id' => 'UA-12345',
            'contact_email' => 'not-an-email',
            'social_facebook' => 'facebook',
        ])
        ->call('save')
        ->assertHasFormErrors(['gtm_id', 'contact_email', 'social_facebook']);

    expect(SiteSetting::count())->toBe(0);
});

it('shows the saved values on a public page', function () {
    config(['site.page_cache_ttl' => 0]);
    SiteSetting::create(['key' => 'gtm_id', 'value' => 'GTM-PUBLIC77']);

    $settings = app(SiteSettings::class);
    $settings->forget();
    $settings->apply();

    $this->get('/privacy')->assertOk()->assertSee('GTM-PUBLIC77');
});

it('clears the page cache from the dashboard', function () {
    panelAdmin();
    Cache::store('file')->put('page:panel-dashboard-test', ['body' => 'stale', 'headers' => []], 600);

    Livewire::test(Dashboard::class)->callAction('clear_page_cache')->assertNotified('Page cache cleared');

    expect(Cache::store('file')->get('page:panel-dashboard-test'))->toBeNull();
});
