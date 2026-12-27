<?php

namespace App\Domains\Admin\Services;

use App\Domains\Admin\Models\SiteSetting;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Site settings an admin edits in the panel, laid over config('site.*').
 *
 * config/site.php (env driven) stays the default. A setting saved here replaces
 * its config value for every request; clearing it brings the default back. The
 * rows are read once and cached, so a normal request costs one cache lookup.
 */
class SiteSettings
{
    public const CACHE_KEY = 'site_settings.v1';

    /** Setting key => the config key it overrides. */
    public const MAP = [
        'gtm_id' => 'site.gtm_id',
        'ga_measurement_id' => 'site.ga.measurement_id',
        'ga_property_id' => 'site.ga.property_id',
        'ads_enabled' => 'site.ads.enabled',
        'partner_share' => 'site.ads.partner_share',
        'scholarships_url' => 'site.scholarships_url',
        'head_code' => 'site.head_code',
        'body_code' => 'site.body_code',
        'adsense_publisher_id' => 'site.adsense.publisher_id',
        'adsense_slot_leaderboard' => 'site.adsense.slots.leaderboard',
        'adsense_slot_sidebar' => 'site.adsense.slots.sidebar',
        'adsense_slot_native' => 'site.adsense.slots.native',
        'contact_email' => 'site.contact_email',
        'contact_phone' => 'site.contact_phone',
        'contact_location' => 'site.contact_location',
        'social_facebook' => 'site.socials.facebook',
        'social_twitter' => 'site.socials.twitter',
        'social_linkedin' => 'site.socials.linkedin',
        'social_instagram' => 'site.socials.instagram',

        // Search engines (the SEO settings page, ManageSeo).
        'seo_site_name' => 'seo.site.name',
        'seo_site_tagline' => 'seo.site.tagline',
        'seo_site_description' => 'seo.site.description',
        'seo_default_image' => 'seo.site.default_image',
        'seo_twitter_handle' => 'seo.site.twitter',
        'seo_org_name' => 'seo.organization.name',
        'seo_org_legal_name' => 'seo.organization.legal_name',
        'seo_org_logo' => 'seo.organization.logo',
        'seo_org_email' => 'seo.organization.email',
        'seo_verify_google' => 'seo.verification.google',
        'seo_verify_bing' => 'seo.verification.bing',
        'seo_verify_yandex' => 'seo.verification.yandex',
        'seo_verify_pinterest' => 'seo.verification.pinterest',
        'seo_verify_facebook' => 'seo.verification.facebook',
        'seo_robots_extra' => 'seo.robots.extra',
        'seo_robots_block_ai' => 'seo.robots.block_ai',
        'seo_indexnow_key' => 'seo.indexing.indexnow_key',
        'seo_google_indexing' => 'seo.indexing.google_use_site_key',
        'seo_search_console_property' => 'seo.search_console.property',
        'seo_tpl_home_title' => 'seo.templates.home.title',
        'seo_tpl_home_description' => 'seo.templates.home.description',
        'seo_tpl_jobs_title' => 'seo.templates.jobs.title',
        'seo_tpl_jobs_description' => 'seo.templates.jobs.description',
        'seo_tpl_hub_title' => 'seo.templates.hub.title',
        'seo_tpl_hub_description' => 'seo.templates.hub.description',
        'seo_tpl_category_title' => 'seo.templates.category.title',
        'seo_tpl_category_description' => 'seo.templates.category.description',
        'seo_tpl_location_title' => 'seo.templates.location.title',
        'seo_tpl_location_description' => 'seo.templates.location.description',
        'seo_tpl_company_title' => 'seo.templates.company.title',
        'seo_tpl_company_description' => 'seo.templates.company.description',
        'seo_tpl_job_title' => 'seo.templates.job.title',
        'seo_tpl_job_description' => 'seo.templates.job.description',
        'seo_tpl_blog_title' => 'seo.templates.blog.title',
        'seo_tpl_blog_description' => 'seo.templates.blog.description',
        'seo_tpl_article_title' => 'seo.templates.article.title',
        'seo_tpl_article_description' => 'seo.templates.article.description',
    ];

    public function __construct(private readonly PageCache $pages) {}

    /**
     * Saved, non-empty settings. Never throws: before the table exists (fresh
     * install, mid-migration) or with the database down this is simply empty.
     *
     * @return array<string, string>
     */
    public function all(): array
    {
        try {
            $cached = Cache::get(self::CACHE_KEY);

            if (is_array($cached)) {
                return $cached;
            }

            $settings = SiteSetting::query()
                ->whereIn('key', array_keys(self::MAP))
                ->pluck('value', 'key')
                ->map(fn ($value) => trim((string) $value))
                ->filter(fn (string $value) => $value !== '')
                ->all();

            Cache::forever(self::CACHE_KEY, $settings);

            return $settings;
        } catch (Throwable) {
            return [];
        }
    }

    /** Lay the saved settings over the loaded config. */
    public function apply(): void
    {
        $settings = $this->all();

        if ($settings === []) {
            return;
        }

        foreach ($settings as $key => $value) {
            config([self::MAP[$key] => $value]);
        }

        // The schema.org Organization block lists the same profiles.
        if (array_filter(array_keys($settings), fn (string $key) => str_starts_with($key, 'social_')) !== []) {
            config(['seo.organization.same_as' => array_values(array_filter((array) config('site.socials')))]);
        }
    }

    /**
     * What the settings form shows: the saved value, or blank when the default
     * is in use.
     *
     * @return array<string, ?string>
     */
    public function stored(): array
    {
        return array_merge(array_fill_keys(array_keys(self::MAP), null), $this->all());
    }

    /**
     * Save the form. A blank value removes the row (back to the default).
     *
     * @param  array<string, mixed>  $values
     */
    public function save(array $values): void
    {
        foreach (array_keys(self::MAP) as $key) {
            if (! array_key_exists($key, $values)) {
                continue;
            }

            $value = trim((string) ($values[$key] ?? ''));

            if ($value === '') {
                SiteSetting::where('key', $key)->delete();
            } else {
                SiteSetting::updateOrCreate(['key' => $key], ['value' => $value]);
            }
        }

        $this->forget();
        $this->pages->flush();
    }

    public function forget(): void
    {
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** The env/config default for a setting, shown as the field placeholder. */
    public static function defaultFor(string $key): ?string
    {
        $defaults = app()->bound('site.defaults') ? app('site.defaults') : [];

        return isset($defaults[$key]) && $defaults[$key] !== '' ? (string) $defaults[$key] : null;
    }
}
