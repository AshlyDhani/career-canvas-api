<?php

namespace App\Domains\Advertising\Services;

use App\Domains\Admin\Models\SiteSetting;
use App\Domains\Admin\Services\GoogleAnalytics;
use App\Domains\Admin\Services\PageCache;
use App\Domains\Jobs\Models\Company;
use App\Domains\Jobs\Models\Job;
use App\Domains\Shared\Models\Subscriber;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * The audience figures on /advertise, and the few things about advertising an
 * admin types in (Sales, Advertise page).
 *
 * Nothing here is made up. Visitors and page views come from what the admin
 * entered, or from Google Analytics when it is connected; with neither, those
 * two figures are simply left off the page. The rest is counted from the
 * site's own tables.
 */
class MediaKit
{
    public const SETTING_KEY = 'advertising_media_kit';

    public const CACHE_KEY = 'advertising.media_kit.v1';

    /** What an admin can set. */
    public const FIELDS = ['monthly_visitors', 'monthly_pageviews', 'mobile_share', 'audience_note', 'payment_details'];

    /** A count below this is left off the page: a small number sells nothing. */
    private const FLOOR = 50;

    public function __construct(private readonly PageCache $pages) {}

    /**
     * What an admin saved. Never throws: before the table exists there is nothing.
     *
     * @return array<string, mixed>
     */
    public function stored(): array
    {
        try {
            $saved = (array) json_decode((string) SiteSetting::where('key', self::SETTING_KEY)->value('value'), true);
        } catch (Throwable) {
            $saved = [];
        }

        return array_intersect_key($saved, array_flip(self::FIELDS));
    }

    /** @param  array<string, mixed>  $data */
    public function save(array $data): void
    {
        $data = array_filter(array_intersect_key($data, array_flip(self::FIELDS)), fn ($value) => filled($value));

        if ($data === []) {
            SiteSetting::where('key', self::SETTING_KEY)->delete();
        } else {
            SiteSetting::updateOrCreate(['key' => self::SETTING_KEY], ['value' => json_encode($data)]);
        }

        Cache::forget(self::CACHE_KEY);
        $this->pages->flush();
    }

    /** Bank details for clients who pay by transfer, or null when none are set. */
    public function paymentDetails(): ?string
    {
        $details = trim((string) ($this->stored()['payment_details'] ?? ''));

        return $details !== '' ? $details : null;
    }

    /** A sentence or two about the audience, written by the admin. */
    public function audienceNote(): ?string
    {
        $note = trim((string) ($this->stored()['audience_note'] ?? ''));

        return $note !== '' ? $note : null;
    }

    /**
     * The figures to show, most persuasive first. Each is
     * [value, label, where it comes from, icon].
     *
     * @return list<array{value: string, label: string, source: string, icon: string}>
     */
    public function figures(): array
    {
        try {
            return Cache::remember(self::CACHE_KEY, 3600, fn (): array => $this->build());
        } catch (Throwable) {
            return [];
        }
    }

    /** @return list<array{value: string, label: string, source: string, icon: string}> */
    private function build(): array
    {
        $stored = $this->stored();
        $traffic = $this->traffic();
        $figures = [];

        $add = function (int|float|null $value, string $label, string $source, string $icon, int $floor = self::FLOOR) use (&$figures): void {
            if ($value !== null && $value >= $floor) {
                $figures[] = ['value' => self::compact((int) $value), 'label' => $label, 'source' => $source, 'icon' => $icon];
            }
        };

        $typed = fn (string $key): ?int => is_numeric($stored[$key] ?? null) ? (int) $stored[$key] : null;

        $add($typed('monthly_visitors') ?? $traffic['visitors'], 'Visitors a month', $typed('monthly_visitors') !== null ? 'Site analytics' : 'Google Analytics, last 28 days', 'users');
        $add($typed('monthly_pageviews') ?? $traffic['views'], 'Page views a month', $typed('monthly_pageviews') !== null ? 'Site analytics' : 'Google Analytics, last 28 days', 'eye');

        $share = $typed('mobile_share');
        if ($share !== null && $share > 0 && $share <= 100) {
            $figures[] = ['value' => $share.'%', 'label' => 'Read on a phone', 'source' => 'Site analytics', 'icon' => 'smartphone'];
        }

        $add($this->count(fn () => Job::query()->published()->count()), 'Live jobs today', 'Counted now', 'briefcase', 1);
        $add($this->count(fn () => Job::query()->where('created_at', '>=', now()->subDays(30))->count()), 'New jobs in 30 days', 'Counted now', 'trending-up');
        $add($this->count(fn () => Company::query()->whereHas('jobs', fn ($q) => $q->published())->count()), 'Employers hiring now', 'Counted now', 'building-2', 5);
        $add($this->count(fn () => Subscriber::query()->jobAlerts()->count()), 'Job alert subscribers', 'Counted now', 'bell');

        return $figures;
    }

    /**
     * Visitors and page views over the last 28 days, when Google Analytics is
     * connected (Site settings).
     *
     * @return array{visitors: ?int, views: ?int}
     */
    private function traffic(): array
    {
        try {
            $analytics = app(GoogleAnalytics::class);

            if ($analytics->configured()) {
                $totals = $analytics->report(28)['totals'];

                return ['visitors' => (int) ($totals['visitors'] ?? 0), 'views' => (int) ($totals['views'] ?? 0)];
            }
        } catch (Throwable) {
            // Not connected, or Google is not answering: leave the figures off.
        }

        return ['visitors' => null, 'views' => null];
    }

    private function count(callable $query): ?int
    {
        try {
            return (int) $query();
        } catch (Throwable) {
            return null;
        }
    }

    /** 1,240 stays as it is; 12,400 becomes 12.4K; 1,250,000 becomes 1.3M. */
    public static function compact(int $value): string
    {
        return match (true) {
            $value >= 1_000_000 => rtrim(rtrim(number_format($value / 1_000_000, 1), '0'), '.').'M',
            $value >= 10_000 => rtrim(rtrim(number_format($value / 1_000, 1), '0'), '.').'K',
            default => number_format($value),
        };
    }
}
