<?php

namespace App\Domains\Admin\Services;

use App\Domains\Admin\Models\SiteSetting;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use Throwable;

/**
 * The ad positions on the public website, and what an admin has set for each.
 *
 * Every `<x-ad-slot position="...">` in the pages is one entry in POSITIONS.
 * In the admin (Settings, Ads) each position can be switched off, or given the
 * code of its own ad unit from Google AdSense. A position left alone shows the
 * default unit for its shape (Site-wide units, same page).
 *
 * A position can also show a partner promotion (the site's own and affiliate
 * banners, see Promotions). Each position says which it takes: both, AdSense
 * only, or partners only.
 *
 * Pasted code is never printed back into a page. It is read for the handful of
 * values that define the unit (see parse()), and the page writes its own tag
 * from those, so the ad still loads lazily like every other one.
 */
class AdPositions
{
    public const SETTING_KEY = 'ad_positions';

    public const CACHE_KEY = 'ad_positions.v1';

    public const SHOW_BOTH = 'both';

    public const SHOW_ADSENSE = 'adsense';

    public const SHOW_PARTNERS = 'partners';

    /** What a position takes => what it is called on the settings page. */
    public const SHOW = [
        self::SHOW_BOTH => 'AdSense and partners',
        self::SHOW_ADSENSE => 'AdSense only (empty when Google has no ad)',
        self::SHOW_PARTNERS => 'Partners only',
    ];

    /** Shape => what it is called on the settings page. */
    public const SHAPES = [
        'leaderboard' => 'Wide banner',
        'sidebar' => 'Sidebar box',
        'native' => 'In-feed',
    ];

    /** Position key => [page it is on, where on the page, shape]. Grouped by page, top to bottom. */
    public const POSITIONS = [
        'home_top' => ['Home page', 'Under the hero, above the latest jobs', 'leaderboard'],
        'home_feed' => ['Home page', 'Inside the latest jobs, after the first rows', 'leaderboard'],
        'home_middle' => ['Home page', 'Under the latest jobs, above the browse tabs', 'leaderboard'],
        'home_bottom' => ['Home page', 'Above the footer', 'leaderboard'],

        'jobs_top' => ['Jobs listing', 'Under the hero', 'leaderboard'],
        'jobs_sidebar' => ['Jobs listing', 'In the filter sidebar', 'sidebar'],
        'jobs_feed' => ['Jobs listing', 'Between job cards, after every two rows', 'native'],
        'jobs_bottom' => ['Jobs listing', 'Above the footer', 'leaderboard'],

        'job_top' => ['Job page', 'Under the header', 'leaderboard'],
        'job_description' => ['Job page', 'In the middle of a long description', 'native'],
        'job_apply' => ['Job page', 'Just above how to apply', 'native'],
        'job_sidebar' => ['Job page', 'In the sidebar', 'sidebar'],
        'job_bottom' => ['Job page', 'Above the footer', 'leaderboard'],

        'companies_feed' => ['Companies list', 'Between company cards, after every three rows', 'native'],
        'companies_bottom' => ['Companies list', 'Above the footer', 'leaderboard'],
        'company_feed' => ['Company page', 'Between job cards, after every two rows', 'native'],
        'company_bottom' => ['Company page', 'Above the footer', 'leaderboard'],

        'categories_top' => ['Categories page', 'Under the hero', 'leaderboard'],
        'categories_feed' => ['Categories page', 'Between category cards, after every two rows', 'native'],
        'categories_bottom' => ['Categories page', 'Above the footer', 'leaderboard'],
        'faq_middle' => ['FAQs page', 'Between the groups of questions', 'leaderboard'],
        'faq_bottom' => ['FAQs page', 'Above the footer', 'leaderboard'],
        'blog_bottom' => ['Blog', 'Under the list of articles', 'leaderboard'],
        'article_top' => ['Blog article', 'Under the title, above the text', 'leaderboard'],
        'article_body' => ['Blog article', 'Inside the text, above a heading', 'native'],
        'article_sidebar' => ['Blog article', 'In the sidebar', 'sidebar'],
        'article_bottom' => ['Blog article', 'Under the article', 'leaderboard'],

        'cv_builder_top' => ['CV builder', 'Under the hero, above the builder', 'leaderboard'],
        'cv_builder_middle' => ['CV builder', 'Under the builder', 'leaderboard'],
        'cv_builder_guide' => ['CV builder', 'Between the benefits and the steps', 'native'],
        'cv_builder_bottom' => ['CV builder', 'Above the footer', 'leaderboard'],
        'cv_register_top' => ['Register my CV', 'Under the hero, above the form', 'leaderboard'],
        'cv_register_sidebar' => ['Register my CV', 'Beside the form, under the steps', 'sidebar'],
        'cv_register_bottom' => ['Register my CV', 'Above the footer', 'leaderboard'],
    ];

    /** The values of an AdSense unit this site keeps, and what each may look like. */
    private const ATTRIBUTES = [
        'client' => '/^ca-pub-\d{10,20}$/',
        'slot' => '/^\d{6,20}$/',
        'format' => '/^[a-z]+(\s*,\s*[a-z]+)*$/',
        'layout' => '/^[a-z][a-z-]{1,30}$/',
        'layout_key' => '/^[-+a-z0-9]{4,80}$/i',
        'responsive' => '/^(true|false)$/',
        'width' => '/^\d{2,4}$/',
        'height' => '/^\d{2,4}$/',
    ];

    /** @var array<string, array{on: bool, show: string, unit: array<string, string>|null}>|null read once per request */
    private ?array $all = null;

    public function __construct(private readonly PageCache $pages) {}

    /**
     * What is saved, for every position: `on`, what it takes (`show`) and, when
     * it has its own unit, `unit`. Never throws: with no table or no row every
     * position is simply on, takes both, and has the default unit.
     *
     * @return array<string, array{on: bool, show: string, unit: array<string, string>|null}>
     */
    public function all(): array
    {
        if ($this->all !== null) {
            return $this->all;
        }

        $saved = [];

        try {
            $cached = Cache::get(self::CACHE_KEY);

            if (is_array($cached)) {
                $saved = $cached;
            } else {
                $saved = (array) json_decode((string) SiteSetting::where('key', self::SETTING_KEY)->value('value'), true);
                Cache::forever(self::CACHE_KEY, $saved);
            }
        } catch (Throwable) {
            // Fresh install or database down: defaults.
        }

        $all = [];
        foreach (array_keys(self::POSITIONS) as $key) {
            $unit = is_array($saved[$key]['unit'] ?? null) ? self::clean($saved[$key]['unit']) : null;

            $show = $saved[$key]['show'] ?? self::SHOW_BOTH;

            $all[$key] = [
                'on' => (bool) ($saved[$key]['on'] ?? true),
                'show' => is_string($show) && isset(self::SHOW[$show]) ? $show : self::SHOW_BOTH,
                'unit' => $unit !== null && isset($unit['slot']) ? $unit : null,
            ];
        }

        return $this->all = $all;
    }

    /**
     * The AdSense unit a page should print for one position.
     *
     * Null means "no AdSense ad here": ads are off site-wide, the position is
     * off or kept for partners, or there is no publisher id or unit to show.
     * Otherwise the unit's values, always with `client` and `slot`.
     *
     * @return array<string, string>|null
     */
    public function unit(?string $position, string $shape): ?array
    {
        if (! self::enabled()) {
            return null;
        }

        $publisher = (string) config('site.adsense.publisher_id');
        $saved = $position !== null ? ($this->all()[$position] ?? null) : null;

        if ($saved !== null && (! $saved['on'] || $saved['show'] === self::SHOW_PARTNERS)) {
            return null;
        }

        if ($saved !== null && $saved['unit'] !== null) {
            $unit = $saved['unit'];
            $unit['client'] ??= $publisher !== '' ? 'ca-'.$publisher : '';

            return $unit['client'] !== '' ? $unit : null;
        }

        // No code of its own: the default unit for the shape, or failing that
        // any default unit (they are responsive, so one id serves every shape).
        $slot = config("site.adsense.slots.{$shape}") ?: collect((array) config('site.adsense.slots'))->filter()->first();

        if ($publisher === '' || blank($slot)) {
            return null;
        }

        return [
            'client' => 'ca-'.$publisher,
            'slot' => (string) $slot,
            'format' => ['sidebar' => 'rectangle', 'native' => 'fluid'][$shape] ?? 'horizontal',
            'responsive' => 'true',
        ];
    }

    /** Whether a position is switched on at all (for the local "no unit set" placeholder). */
    public function isOn(?string $position): bool
    {
        return self::enabled() && ($position === null || ($this->all()[$position]['on'] ?? true));
    }

    /** What a position takes: both, AdSense only or partners only. */
    public function show(?string $position): string
    {
        return $position !== null ? ($this->all()[$position]['show'] ?? self::SHOW_BOTH) : self::SHOW_BOTH;
    }

    /** The site-wide switch (Settings, Ads). */
    public static function enabled(): bool
    {
        return filter_var(config('site.ads.enabled', true), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true;
    }

    /**
     * Save every position from the settings form.
     *
     * @param  array<string, array{on?: mixed, show?: mixed, code?: mixed}>  $positions  key => switch, what it takes and pasted code
     *
     * @throws InvalidArgumentException naming the position whose code cannot be read
     */
    public function save(array $positions): void
    {
        $store = [];

        foreach (self::POSITIONS as $key => [$page, $where]) {
            $code = trim((string) ($positions[$key]['code'] ?? ''));
            $on = (bool) ($positions[$key]['on'] ?? true);
            $show = $positions[$key]['show'] ?? self::SHOW_BOTH;
            $show = is_string($show) && isset(self::SHOW[$show]) ? $show : self::SHOW_BOTH;

            try {
                $unit = $code !== '' ? self::parse($code) : null;
            } catch (InvalidArgumentException $e) {
                throw new InvalidArgumentException($key.'|'.$e->getMessage());
            }

            // Only what differs from "on, takes both, default unit" is kept.
            if (! $on || $unit !== null || $show !== self::SHOW_BOTH) {
                $store[$key] = ['on' => $on, 'unit' => $unit] + ($show !== self::SHOW_BOTH ? ['show' => $show] : []);
            }
        }

        if ($store === []) {
            SiteSetting::where('key', self::SETTING_KEY)->delete();
        } else {
            SiteSetting::updateOrCreate(['key' => self::SETTING_KEY], ['value' => json_encode($store)]);
        }

        $this->forget();
        $this->pages->flush();
    }

    public function forget(): void
    {
        $this->all = null;

        try {
            Cache::forget(self::CACHE_KEY);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Read an ad unit out of what Google gives you: the whole code box from
     * AdSense ("<script ...><ins class="adsbygoogle" ...></ins><script>..."),
     * just its <ins> tag, or only the unit's number.
     *
     * @return array<string, string> the unit's values, always with `slot`
     *
     * @throws InvalidArgumentException when no ad unit can be found in it
     */
    public static function parse(string $code): array
    {
        $code = trim($code);

        if (preg_match('/^\d{6,20}$/', $code) === 1) {
            return ['slot' => $code];
        }

        if (preg_match('/<ins\b[^>]*>/i', $code, $tag) !== 1) {
            throw new InvalidArgumentException(str_contains($code, 'adsbygoogle.js') || str_contains($code, '<script')
                ? 'This is the general AdSense or Auto ads code, not an ad unit. Paste it under "Other code from Google" instead. An ad unit\'s code contains <ins class="adsbygoogle" ...>.'
                : 'No ad unit found. Paste the code AdSense shows for the ad unit (it contains <ins class="adsbygoogle" ...>), or just the unit\'s number.');
        }

        $read = function (string $name) use ($tag): ?string {
            return preg_match('/\b'.preg_quote($name, '/').'\s*=\s*(["\'])(.*?)\1/is', $tag[0], $m) === 1 ? trim(html_entity_decode($m[2])) : null;
        };

        $unit = [
            'client' => $read('data-ad-client'),
            'slot' => $read('data-ad-slot'),
            'format' => $read('data-ad-format'),
            'layout' => $read('data-ad-layout'),
            'layout_key' => $read('data-ad-layout-key'),
            'responsive' => $read('data-full-width-responsive'),
        ];

        // A fixed-size unit carries its size in the style attribute.
        $style = (string) $read('style');
        if (preg_match('/\bwidth\s*:\s*(\d{2,4})px/i', $style, $w) === 1 && preg_match('/\bheight\s*:\s*(\d{2,4})px/i', $style, $h) === 1) {
            $unit['width'] = $w[1];
            $unit['height'] = $h[1];
        }

        $unit = self::clean($unit);

        if (! isset($unit['slot'])) {
            throw new InvalidArgumentException('That code has no ad unit number (data-ad-slot). Copy the whole code box from AdSense: Ads, By ad unit, then the "<>" Get code button.');
        }

        return $unit;
    }

    /**
     * The unit written back out as the tag it was read from, for the settings
     * form (and so a save, reload, save changes nothing).
     *
     * @param  array<string, string>  $unit
     */
    public static function snippet(array $unit): string
    {
        $unit = self::clean($unit);
        $fixed = isset($unit['width'], $unit['height']);

        $attributes = array_filter([
            'class' => 'adsbygoogle',
            'style' => $fixed ? "display:inline-block;width:{$unit['width']}px;height:{$unit['height']}px" : 'display:block',
            'data-ad-client' => $unit['client'] ?? null,
            'data-ad-slot' => $unit['slot'] ?? null,
            'data-ad-format' => $unit['format'] ?? null,
            'data-ad-layout' => $unit['layout'] ?? null,
            'data-ad-layout-key' => $unit['layout_key'] ?? null,
            'data-full-width-responsive' => $unit['responsive'] ?? null,
        ], fn (?string $value): bool => $value !== null);

        return '<ins '.implode(' ', array_map(fn (string $name, string $value): string => $name.'="'.e($value).'"', array_keys($attributes), $attributes)).'></ins>';
    }

    /**
     * Keep only the known values, and only when each looks as it should, so
     * nothing but a well-formed unit can reach a page.
     *
     * @param  array<string, mixed>  $unit
     * @return array<string, string>
     */
    private static function clean(array $unit): array
    {
        $clean = [];

        foreach (self::ATTRIBUTES as $name => $pattern) {
            $value = is_scalar($unit[$name] ?? null) ? trim((string) $unit[$name]) : '';

            if ($value !== '' && preg_match($pattern, $value) === 1) {
                $clean[$name] = $value;
            }
        }

        return $clean;
    }
}
