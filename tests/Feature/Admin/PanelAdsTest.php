<?php

use App\Domains\Admin\Models\AdminAction;
use App\Domains\Admin\Models\SiteSetting;
use App\Domains\Admin\Services\AdPositions;
use App\Domains\Admin\Services\SiteSettings;
use App\Filament\Pages\ManageAds;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

require_once __DIR__.'/PanelHelpers.php';

/*
| Advertising in the admin panel (/admin/advertising): the site-wide switch,
| each ad position on or off or with its own unit pasted from Google, and the
| free-form code boxes. And what the public pages print as a result.
*/

const DISPLAY_UNIT_CODE = <<<'HTML'
<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-1111111111111111"
     crossorigin="anonymous"></script>
<!-- Home top -->
<ins class="adsbygoogle"
     style="display:block"
     data-ad-client="ca-pub-1111111111111111"
     data-ad-slot="7000000001"
     data-ad-format="auto"
     data-full-width-responsive="true"></ins>
<script>
     (adsbygoogle = window.adsbygoogle || []).push({});
</script>
HTML;

beforeEach(function () {
    // Known defaults, whatever the local .env says, and no page cache in the way.
    config([
        'site.page_cache_ttl' => 0,
        'site.ads.enabled' => true,
        'site.head_code' => null,
        'site.body_code' => null,
        'site.adsense.publisher_id' => 'pub-1111111111111111',
        'site.adsense.slots' => ['leaderboard' => '1000000001', 'sidebar' => '1000000002', 'native' => null],
    ]);
});

/** Apply what was just saved, as the next request's boot would. */
function applyAdSettings(): void
{
    app(SiteSettings::class)->forget();
    app(SiteSettings::class)->apply();
    app(AdPositions::class)->forget();
}

it('reads an ad unit out of what Google gives you', function () {
    expect(AdPositions::parse(DISPLAY_UNIT_CODE))->toBe([
        'client' => 'ca-pub-1111111111111111',
        'slot' => '7000000001',
        'format' => 'auto',
        'responsive' => 'true',
    ]);

    // In-feed and in-article units carry a layout; fixed-size ones a size.
    expect(AdPositions::parse('<ins class="adsbygoogle" style="display:block" data-ad-format="fluid" data-ad-layout-key="-fb+5w+4e-db+86" data-ad-client="ca-pub-1111111111111111" data-ad-slot="7000000002"></ins>'))
        ->toMatchArray(['slot' => '7000000002', 'format' => 'fluid', 'layout_key' => '-fb+5w+4e-db+86'])
        ->and(AdPositions::parse("<ins class='adsbygoogle' style='display:block; text-align:center;' data-ad-layout='in-article' data-ad-format='fluid' data-ad-client='ca-pub-1111111111111111' data-ad-slot='7000000003'></ins>"))
        ->toMatchArray(['slot' => '7000000003', 'layout' => 'in-article'])
        ->and(AdPositions::parse('<ins class="adsbygoogle" style="display:inline-block;width:728px;height:90px" data-ad-client="ca-pub-1111111111111111" data-ad-slot="7000000004"></ins>'))
        ->toMatchArray(['slot' => '7000000004', 'width' => '728', 'height' => '90'])
        ->and(AdPositions::parse(' 7000000005 '))->toBe(['slot' => '7000000005']);

    // Written back out and read again, a unit is unchanged.
    $unit = AdPositions::parse(DISPLAY_UNIT_CODE);
    expect(AdPositions::parse(AdPositions::snippet($unit)))->toBe($unit);
});

it('keeps nothing from pasted code but the values of the unit', function () {
    $unit = AdPositions::parse('<ins class="adsbygoogle" onclick="alert(1)" data-ad-slot="7000000001" data-ad-format="auto&quot;><script>alert(1)</script>" data-ad-client="evil" data-ad-layout-key=\'"><img src=x>\'></ins><script>alert(2)</script>');

    expect($unit)->toBe(['slot' => '7000000001'])
        ->and(AdPositions::snippet($unit))->toBe('<ins class="adsbygoogle" style="display:block" data-ad-slot="7000000001"></ins>');
});

it('says what is wrong with code that is not an ad unit', function (string $code, string $expected) {
    expect(fn () => AdPositions::parse($code))->toThrow(InvalidArgumentException::class, $expected);
})->with([
    'the Auto ads code' => ['<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-1" crossorigin="anonymous"></script>', 'Other code from Google'],
    'some text' => ['hello there', 'No ad unit found'],
    'a unit with no number' => ['<ins class="adsbygoogle" data-ad-client="ca-pub-1111111111111111"></ins>', 'no ad unit number'],
]);

it('shows the default unit in every position until told otherwise', function () {
    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('adsbygoogle.js?client=ca-pub-1111111111111111')
        ->toContain('<meta name="google-adsense-account" content="ca-pub-1111111111111111">')
        ->toContain('data-ad-slot="1000000001"')
        // Three of the four home page positions; the fourth sits inside the
        // job list, which is empty here.
        ->and(substr_count($html, 'class="ad-unit'))->toBe(3)
        ->and(app(AdPositions::class)->unit('home_feed', 'leaderboard'))->toMatchArray(['slot' => '1000000001', 'format' => 'horizontal'])
        ->and(app(AdPositions::class)->unit('jobs_sidebar', 'sidebar'))->toMatchArray(['slot' => '1000000002', 'format' => 'rectangle'])
        // A shape with no unit of its own borrows another.
        ->and(app(AdPositions::class)->unit('jobs_feed', 'native'))->toMatchArray(['slot' => '1000000001', 'format' => 'fluid']);
});

it('saves the Advertising page and the site follows it', function () {
    $admin = panelAdmin();
    Cache::store('file')->put('page:panel-ads-test', ['body' => 'stale', 'headers' => []], 600);

    Livewire::test(ManageAds::class)
        ->assertFormSet(['ads_enabled' => true, 'positions.home_top.on' => true, 'positions.home_top.code' => null])
        ->fillForm([
            'adsense_publisher_id' => 'ca-pub-2222222222222222',
            'adsense_slot_native' => '1000000003',
            'positions.home_top.code' => DISPLAY_UNIT_CODE,
            'positions.home_feed.on' => false,
            'positions.home_bottom.code' => '7000000009',
            'head_code' => '<meta name="google-site-verification" content="abc123">',
            'body_code' => '<script>window.consentLoaded = true;</script>',
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified('Advertising saved')
        // The form shows the unit as it was understood, not the whole paste.
        ->assertFormSet([
            'positions.home_top.code' => '<ins class="adsbygoogle" style="display:block" data-ad-client="ca-pub-1111111111111111" data-ad-slot="7000000001" data-ad-format="auto" data-full-width-responsive="true"></ins>',
            'positions.home_bottom.code' => '<ins class="adsbygoogle" style="display:block" data-ad-slot="7000000009"></ins>',
            'positions.home_feed.on' => false,
        ]);

    // Only what differs from "on, default unit" is stored; pasted scripts never are.
    $stored = json_decode(SiteSetting::where('key', AdPositions::SETTING_KEY)->sole()->value, true);
    expect(array_keys($stored))->toEqualCanonicalizing(['home_top', 'home_feed', 'home_bottom'])
        ->and($stored['home_feed'])->toBe(['on' => false, 'unit' => null])
        ->and(json_encode($stored))->not->toContain('script')
        ->and(SiteSetting::where('key', 'ads_enabled')->value('value'))->toBe('1')
        ->and(Cache::store('file')->get('page:panel-ads-test'))->toBeNull()
        ->and(AdminAction::where('action', 'update_ad_settings')->where('admin_user_id', $admin->id)->sole()->metadata)->toMatchArray([
            'ads_enabled' => true,
            'positions_off' => ['home_feed'],
            'positions_with_own_unit' => ['home_top', 'home_bottom'],
            'head_code' => true,
        ]);

    applyAdSettings();
    $html = $this->get('/')->assertOk()->getContent();

    expect(app(AdPositions::class)->unit('home_feed', 'leaderboard'))->toBeNull()   // switched off
        ->and(app(AdPositions::class)->isOn('home_feed'))->toBeFalse()
        ->and(substr_count($html, 'class="ad-unit'))->toBe(3)
        ->and($html)->toContain('adsbygoogle.js?client=ca-pub-2222222222222222')
        ->toContain('data-ad-client="ca-pub-1111111111111111" data-ad-slot="7000000001"')   // its own unit, with the account from its code
        ->toContain('data-ad-format="auto"')
        ->toContain('data-ad-client="ca-pub-2222222222222222" data-ad-slot="7000000009"')   // a bare number uses the site's account
        ->toContain('data-ad-slot="1000000001"')                             // home_middle still on the default
        ->toContain('<meta name="google-site-verification" content="abc123">')
        ->toContain('<script>window.consentLoaded = true;</script>')
        ->and(strpos($html, 'google-site-verification'))->toBeLessThan(strpos($html, '</head>'))
        ->and(strpos($html, 'consentLoaded'))->toBeGreaterThan(strpos($html, '</footer>'));
});

it('removes every ad and the ad script when ads are switched off', function () {
    panelAdmin();

    Livewire::test(ManageAds::class)->fillForm(['ads_enabled' => false])->call('save')->assertHasNoFormErrors();

    expect(SiteSetting::where('key', 'ads_enabled')->value('value'))->toBe('0');

    applyAdSettings();

    foreach (['/', '/jobs', '/companies'] as $path) {
        $this->get($path)->assertOk()->assertDontSee('class="ad-unit', false)->assertDontSee('adsbygoogle.js', false);
    }

    // And back on again from the same switch.
    Livewire::test(ManageAds::class)->assertFormSet(['ads_enabled' => false])->fillForm(['ads_enabled' => true])->call('save');
    applyAdSettings();
    $this->get('/')->assertOk()->assertSee('class="ad-unit', false);
});

it('refuses code that is not an ad unit and saves nothing', function () {
    panelAdmin();

    Livewire::test(ManageAds::class)
        ->fillForm([
            'positions.jobs_top.code' => '<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-1"></script>',
            'adsense_publisher_id' => 'publisher',
            'adsense_slot_sidebar' => 'abc',
        ])
        ->call('save')
        ->assertHasFormErrors(['positions.jobs_top.code', 'adsense_publisher_id', 'adsense_slot_sidebar']);

    expect(SiteSetting::count())->toBe(0);
});

it('clears a position back to the default when its code is emptied', function () {
    panelAdmin();
    app(AdPositions::class)->save(['jobs_top' => ['on' => true, 'code' => '7000000001'], 'jobs_feed' => ['on' => false]]);

    Livewire::test(ManageAds::class)
        ->assertFormSet(['positions.jobs_feed.on' => false])
        ->fillForm(['positions.jobs_top.code' => '', 'positions.jobs_feed.on' => true])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(SiteSetting::where('key', AdPositions::SETTING_KEY)->exists())->toBeFalse()
        ->and(app(AdPositions::class)->unit('jobs_top', 'leaderboard')['slot'])->toBe('1000000001');
});

it('has a setting for every ad position in the pages, and a page position for every setting', function () {
    $used = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views/pages'))) as $file) {
        if ($file->isFile() && str_ends_with($file->getFilename(), '.blade.php')) {
            preg_match_all('/<x-ad-slot\b[^>]*>/', file_get_contents($file->getPathname()), $tags);
            foreach ($tags[0] as $tag) {
                expect(preg_match('/variant="(\w+)"[^>]*position="(\w+)"/', $tag, $m))->toBe(1, "An ad slot has no position: {$tag}");
                // The shape on the settings page is the shape the page draws.
                expect(AdPositions::POSITIONS[$m[2]][2] ?? null)->toBe($m[1], "Position {$m[2]}");
                $used[] = $m[2];
            }
        }
    }

    expect($used)->toEqualCanonicalizing(array_keys(AdPositions::POSITIONS));
});

it('keeps Advertising for admins', function () {
    $this->get('/admin/advertising')->assertRedirect('/admin/login');

    $this->actingAs(User::factory()->employer()->create());
    $this->get('/admin/advertising')->assertForbidden();

    panelAdmin();
    $this->get('/admin/advertising')->assertOk()->assertSee('Ad positions')->assertSee('Other code from Google');
});

it('shows ads on the CV builder, the CV registration page and the categories page', function (string $uri, int $units) {
    $html = $this->get($uri)->assertOk()->getContent();

    expect(substr_count($html, 'class="ad-unit'))->toBe($units);
})->with([
    'CV builder: under the hero, under the builder, by the steps, above the footer' => ['/cv/builder', 4],
    'register my CV: under the hero, beside the form, above the footer' => ['/talent/register', 3],
]);

it('puts an ad under the categories hero and after every two rows of category cards', function () {
    // The fixed categories are seeded: 25 cards, three to a row.
    $count = App\Domains\Jobs\Models\Category::count();
    expect($count)->toBeGreaterThan(8);

    $html = $this->get('/categories')->assertOk()->getContent();

    // One after each six cards, except where less than a row would follow it.
    $feed = count(array_filter(range(6, $count - 1, 6), fn (int $i) => $count - $i >= 3));

    expect(substr_count($html, 'data-test="categories-feed-ad"'))->toBe($feed)
        // Plus the one under the hero and the one above the footer.
        ->and(substr_count($html, 'class="ad-unit'))->toBe($feed + 2)
        ->and(strpos($html, 'class="ad-unit'))->toBeLessThan(strpos($html, 'data-test="categories-feed-ad"'));
});

it('shows ads around and inside a blog article', function () {
    $section = fn (string $title) => "<h2>{$title}</h2>".str_repeat('<p>'.str_repeat('Words that fill a paragraph of advice. ', 8).'</p>', 3);

    $article = App\Domains\Seo\Models\Article::factory()->create([
        'slug' => 'long-read',
        'body' => $section('Start here').$section('Then this').$section('Finish well'),
        'status' => 'published',
        'published_at' => now()->subDay(),
    ]);

    $html = $this->get('/blog/'.$article->slug)->assertOk()->getContent();

    // Under the title, in the text, in the sidebar, under the article.
    expect(substr_count($html, 'class="ad-unit'))->toBe(4)
        ->and(substr_count($html, 'data-test="article-body-ad"'))->toBe(1)
        // The ad in the text sits above a heading, never under one.
        ->and($html)->toMatch('/data-test="article-body-ad".*?<div class="prose-article"><h2 id="(then-this|finish-well)">/s');
});
