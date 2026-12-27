<?php

namespace App\Domains\Shared\Services;

use App\Domains\Admin\Models\SiteSetting;
use App\Domains\Admin\Services\PageCache;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * How the job-alert newsletter behaves: whether it sends by itself, at what
 * hour, how many jobs a message lists, and the few lines an admin can add to
 * it (People, Newsletter in the panel).
 *
 * config/newsletter.php holds the defaults. Whatever an admin saves is kept as one
 * row of site_settings and wins over them; a field left empty falls back to
 * the default. Read once and cached, so a send of a thousand messages costs
 * one lookup.
 */
class AlertSettings
{
    public const SETTING_KEY = 'job_alerts';

    public const CACHE_KEY = 'job_alerts.settings.v1';

    /** What an admin can set. */
    public const FIELDS = ['enabled', 'send_hour', 'max_jobs', 'max_per_run', 'intro', 'promote_cv', 'whatsapp_channel_url', 'popup', 'popup_days'];

    /** The switches among them: saved even when off, so that off wins over a default of on. */
    private const SWITCHES = ['enabled', 'promote_cv', 'popup'];

    /** Where a WhatsApp Channel invite link lives. */
    public const CHANNEL_URL_PATTERN = '#^https://(www\.)?whatsapp\.com/channel/[A-Za-z0-9_-]+/?$#';

    /**
     * What an admin saved. Never throws: before the table exists (fresh
     * install, mid-migration) there is simply nothing.
     *
     * @return array<string, mixed>
     */
    public function stored(): array
    {
        try {
            $cached = Cache::get(self::CACHE_KEY);

            if (is_array($cached)) {
                return $cached;
            }

            $saved = (array) json_decode((string) SiteSetting::where('key', self::SETTING_KEY)->value('value'), true);
            $saved = array_intersect_key($saved, array_flip(self::FIELDS));

            Cache::forever(self::CACHE_KEY, $saved);

            return $saved;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * The settings in force: the defaults with the saved values laid over them.
     *
     * @return array{enabled: bool, send_hour: int, max_jobs: int, max_per_run: int, intro: ?string, promote_cv: bool, whatsapp_channel_url: ?string, popup: bool, popup_days: int}
     */
    public function all(): array
    {
        $stored = $this->stored();
        $value = fn (string $key) => array_key_exists($key, $stored) ? $stored[$key] : config('newsletter.'.$key);
        $text = fn (string $key): ?string => ($clean = trim((string) $value($key))) !== '' ? $clean : null;

        return [
            'enabled' => filter_var($value('enabled'), FILTER_VALIDATE_BOOL),
            'send_hour' => min(max((int) $value('send_hour'), 0), 23),
            'max_jobs' => min(max((int) $value('max_jobs'), 1), 30),
            'max_per_run' => min(max((int) $value('max_per_run'), 1), 5000),
            'intro' => $text('intro'),
            'promote_cv' => filter_var($value('promote_cv'), FILTER_VALIDATE_BOOL),
            'whatsapp_channel_url' => $text('whatsapp_channel_url'),
            'popup' => filter_var($value('popup'), FILTER_VALIDATE_BOOL),
            'popup_days' => min(max((int) $value('popup_days'), 1), 365),
        ];
    }

    /** @param  array<string, mixed>  $data */
    public function save(array $data): void
    {
        $data = array_intersect_key($data, array_flip(self::FIELDS));

        // A switch is always kept (off must win over a default of on). A text
        // or number left empty is dropped, which brings the default back.
        foreach ($data as $key => $value) {
            if (in_array($key, self::SWITCHES, true)) {
                $data[$key] = (bool) $value;
            } elseif (! filled($value)) {
                unset($data[$key]);
            }
        }

        if ($data === []) {
            SiteSetting::where('key', self::SETTING_KEY)->delete();
        } else {
            SiteSetting::updateOrCreate(['key' => self::SETTING_KEY], ['value' => json_encode($data)]);
        }

        $this->forget();

        // The WhatsApp Channel link and the popup are printed on the public pages.
        app(PageCache::class)->flush();
    }

    public function forget(): void
    {
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function enabled(): bool
    {
        return $this->all()['enabled'];
    }

    public function sendHour(): int
    {
        return $this->all()['send_hour'];
    }

    /** The last hour of the day a scheduled run still sends in. Never before the first. */
    public function lastHour(): int
    {
        return max($this->sendHour(), min(max((int) config('newsletter.last_hour', 20), 0), 23));
    }

    public function maxJobs(): int
    {
        return $this->all()['max_jobs'];
    }

    public function maxPerRun(): int
    {
        return $this->all()['max_per_run'];
    }

    public function lookbackDays(): int
    {
        return max(1, (int) config('newsletter.lookback_days', 7));
    }

    public function intro(): ?string
    {
        return $this->all()['intro'];
    }

    public function promoteCv(): bool
    {
        return $this->all()['promote_cv'];
    }

    /** Whether the public pages invite visitors to job alerts in a popup. */
    public function popup(): bool
    {
        return $this->all()['popup'];
    }

    /** Days the popup stays away from a browser it has been shown in. */
    public function popupDays(): int
    {
        return $this->all()['popup_days'];
    }

    /** The WhatsApp Channel invite link, or null when none (or not a channel link) is set. */
    public function whatsappChannelUrl(): ?string
    {
        $url = $this->all()['whatsapp_channel_url'];

        return $url !== null && preg_match(self::CHANNEL_URL_PATTERN, $url) ? $url : null;
    }

    public function timezone(): string
    {
        return (string) config('newsletter.timezone', 'Africa/Harare');
    }

    /** Whether a scheduled run may send right now: inside the day's sending hours. */
    public function inSendingHours(?CarbonInterface $now = null): bool
    {
        $hour = ($now ?? now())->copy()->setTimezone($this->timezone())->hour;

        return $hour >= $this->sendHour() && $hour <= $this->lastHour();
    }

    /** "07:00 to 20:59, Harare time", for the panel. */
    public function sendingHoursLabel(): string
    {
        return sprintf('%02d:00 to %02d:59 (%s)', $this->sendHour(), $this->lastHour(), str_replace('_', ' ', $this->timezone()));
    }
}
