<?php

namespace App\Domains\Shared\Models;

use App\Domains\Seo\Support\SiteUrl;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A public (account-less) job-alert subscriber: an email address or a WhatsApp
 * number, what they want to hear about and how often.
 *
 * `hubs`, `categories` and `locations` are lists of slugs. Null (or an empty
 * list) means "no preference", so the subscriber gets everything on that axis.
 * The `token` is the only key to the row from outside: it sits in the links of
 * every message and opens the "manage my alerts" page.
 *
 * @property int $id
 * @property string $channel
 * @property string $contact
 * @property string $topic
 * @property string $token
 * @property list<string>|null $hubs
 * @property list<string>|null $categories
 * @property list<string>|null $locations
 * @property string $frequency
 * @property bool $is_active
 * @property string|null $source
 * @property Carbon|null $last_sent_at
 */
class Subscriber extends Model
{
    public const EMAIL = 'email';

    public const WHATSAPP = 'whatsapp';

    public const CHANNELS = [self::EMAIL, self::WHATSAPP];

    public const DAILY = 'daily';

    public const WEEKLY = 'weekly';

    public const FREQUENCIES = [self::DAILY, self::WEEKLY];

    /** The job-alert list. Other topics (the CV-builder waitlist) get no digest. */
    public const TOPIC_JOBS = 'jobs';

    public const TOPICS = [self::TOPIC_JOBS, 'cv_builder'];

    /** How a contact got onto the list. */
    public const SOURCE_SITE = 'site';

    public const SOURCE_ADMIN = 'admin';

    public const SOURCE_IMPORT = 'import';

    protected $fillable = [
        'channel', 'contact', 'hub', 'topic', 'token', 'hubs', 'categories', 'locations', 'frequency',
        'is_active', 'last_sent_at', 'unsubscribed_at', 'source',
    ];

    protected $attributes = [
        'frequency' => self::WEEKLY,
        'topic' => self::TOPIC_JOBS,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'hubs' => 'array',
            'categories' => 'array',
            'locations' => 'array',
            'is_active' => 'boolean',
            'last_sent_at' => 'datetime',
            'unsubscribed_at' => 'datetime',
        ];
    }

    /**
     * Everything sent to this subscriber, newest first (the send log).
     *
     * @return HasMany<SubscriberDelivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(SubscriberDelivery::class)->latest('created_at')->latest('id');
    }

    /** @param  Builder<Subscriber>  $query */
    public function scopeJobAlerts(Builder $query): void
    {
        $query->where('topic', self::TOPIC_JOBS)->where('is_active', true);
    }

    /**
     * Subscribers whose next message is due: daily ones once a day, weekly ones
     * once a week, and anyone who has never been sent anything. The margins
     * (four hours) keep a run that starts a little early from skipping a day.
     *
     * @param  Builder<Subscriber>  $query
     */
    public function scopeDue(Builder $query, ?CarbonInterface $now = null): void
    {
        $now ??= now();

        $query->where(function (Builder $q) use ($now) {
            $q->whereNull('last_sent_at')
                ->orWhere(fn (Builder $w) => $w->where('frequency', self::DAILY)->where('last_sent_at', '<=', $now->copy()->subHours(20)))
                ->orWhere(fn (Builder $w) => $w->where('frequency', '!=', self::DAILY)->where('last_sent_at', '<=', $now->copy()->subDays(7)->addHours(4)));
        });
    }

    /** The public page where the subscriber edits or stops their alerts. */
    public function manageUrl(): string
    {
        return SiteUrl::to('/alerts/'.$this->token);
    }

    /** One-click unsubscribe target for mail clients (RFC 8058): a POST, never a GET. */
    public function oneClickUnsubscribeUrl(): string
    {
        return rtrim((string) config('app.url'), '/').'/api/subscribers/'.$this->token.'/unsubscribe';
    }

    /** The contact with most of it hidden, for a page anyone holding the link can open. */
    public function maskedContact(): string
    {
        if ($this->channel === self::EMAIL) {
            [$name, $domain] = array_pad(explode('@', $this->contact, 2), 2, '');

            return Str::substr($name, 0, 2).str_repeat('*', max(Str::length($name) - 2, 3)).'@'.$domain;
        }

        return Str::substr($this->contact, 0, 4).str_repeat('*', max(Str::length($this->contact) - 7, 3)).Str::substr($this->contact, -3);
    }

    /**
     * A contact as it is stored: an email address in lower case, a WhatsApp
     * number in international format (+263771234567). Zimbabwean numbers typed
     * the local way (077...) get +263; others keep their country code.
     */
    public static function normalizeContact(string $channel, string $contact): string
    {
        $contact = trim($contact);

        if ($channel !== self::WHATSAPP) {
            return Str::lower($contact);
        }

        $digits = preg_replace('/\D+/', '', $contact) ?? '';

        return match (true) {
            str_starts_with($contact, '+') => '+'.$digits,
            str_starts_with($digits, '00') => '+'.substr($digits, 2),
            str_starts_with($digits, '0') => '+263'.substr($digits, 1),
            default => '+'.$digits,
        };
    }

    /** Whether a normalised contact is one a message can be sent to. */
    public static function validContact(string $channel, string $contact): bool
    {
        return $channel === self::WHATSAPP
            ? preg_match('/^\+\d{9,15}$/', $contact) === 1
            : Str::length($contact) <= 255 && filter_var($contact, FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * A clean list of slugs for one preference: unique, re-indexed, and null
     * when nothing is chosen.
     *
     * @param  array<int, mixed>|null  $values
     * @return list<string>|null
     */
    public static function slugList(?array $values): ?array
    {
        $clean = array_values(array_unique(array_filter(array_map(
            fn ($value) => is_string($value) ? trim($value) : '',
            $values ?? [],
        ), fn (string $value) => $value !== '')));

        return $clean === [] ? null : $clean;
    }
}
