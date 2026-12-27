<?php

namespace App\Domains\Advertising\Models;

use App\Domains\Admin\Models\Promotion;
use App\Domains\Monetization\Services\PaynowCharge;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One advert a business booked on /advertise: what it shows, how long it runs,
 * what it cost and how it did.
 *
 * Two things have to happen before it is on the site, in either order: it is
 * paid for, and its artwork is approved. Then CampaignPlacement creates the
 * promotion that shows it, and its run starts. Where it stands is `state`.
 */
class AdCampaign extends Model
{
    public const PAY_PENDING = 'pending';

    public const PAY_PAID = 'paid';

    public const PAY_FAILED = 'failed';

    public const REVIEW_PENDING = 'pending';

    public const REVIEW_APPROVED = 'approved';

    public const REVIEW_REJECTED = 'rejected';

    public const AWAITING_PAYMENT = 'awaiting_payment';

    public const IN_REVIEW = 'in_review';

    public const CHANGES_NEEDED = 'changes_needed';

    public const SCHEDULED = 'scheduled';

    public const LIVE = 'live';

    public const ENDED = 'ended';

    public const CANCELLED = 'cancelled';

    /** State => what the advertiser and the admin read. */
    public const STATES = [
        self::AWAITING_PAYMENT => 'Awaiting payment',
        self::IN_REVIEW => 'In review',
        self::CHANGES_NEEDED => 'Changes needed',
        self::SCHEDULED => 'Scheduled',
        self::LIVE => 'Live',
        self::ENDED => 'Ended',
        self::CANCELLED => 'Cancelled',
    ];

    /** State => Filament badge colour. */
    public const STATE_COLORS = [
        self::AWAITING_PAYMENT => 'warning',
        self::IN_REVIEW => 'info',
        self::CHANGES_NEEDED => 'danger',
        self::SCHEDULED => 'info',
        self::LIVE => 'success',
        self::ENDED => 'gray',
        self::CANCELLED => 'gray',
    ];

    public const METHOD_TRANSFER = 'transfer';

    /** Payment method => label. Every one but the last goes through Paynow. */
    public const METHODS = [
        'ecocash' => 'EcoCash',
        'onemoney' => 'OneMoney',
        'innbucks' => 'InnBucks',
        'web' => 'Card or other (Paynow page)',
        self::METHOD_TRANSFER => 'Bank transfer (we send an invoice)',
    ];

    /** The methods that prompt a phone, so need its number. */
    public const MOBILE_METHODS = ['ecocash', 'onemoney', 'innbucks'];

    protected $fillable = [
        'public_token', 'user_id', 'ad_package_id', 'package_code', 'package_name', 'kind', 'shape', 'positions',
        'company', 'contact_name', 'email', 'phone',
        'target_url', 'headline', 'body', 'cta', 'alt_text',
        'image_path', 'image_width', 'image_height', 'narrow_image_path', 'narrow_width', 'narrow_height', 'notes',
        'days', 'requested_start', 'amount', 'currency', 'payment_method',
    ];

    protected $attributes = [
        'payment_status' => self::PAY_PENDING,
        'review_status' => self::REVIEW_PENDING,
        'payment_attempts' => 0,
        'views' => 0,
        'clicks' => 0,
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'positions' => 'array',
            'days' => 'integer',
            'amount' => 'integer',
            'payment_attempts' => 'integer',
            'image_width' => 'integer',
            'image_height' => 'integer',
            'narrow_width' => 'integer',
            'narrow_height' => 'integer',
            'views' => 'integer',
            'clicks' => 'integer',
            'requested_start' => 'date',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'paid_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'ended_notified_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(AdPackage::class, 'ad_package_id');
    }

    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class);
    }

    /** Its figures, one row per day it was seen or clicked. */
    public function figures(): HasMany
    {
        return $this->hasMany(AdCampaignDay::class);
    }

    /**
     * Bookings that hold one of a package's places: paid for, not cancelled,
     * and not finished yet.
     *
     * @param  Builder<AdCampaign>  $query
     */
    public function scopeHoldingAPlace(Builder $query): void
    {
        $query->where('payment_status', self::PAY_PAID)
            ->whereNull('cancelled_at')
            ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    /**
     * Bookings in one state, for the filters in the panels.
     *
     * @param  Builder<AdCampaign>  $query
     */
    public function scopeInState(Builder $query, string $state): void
    {
        $paid = fn (Builder $q) => $q->whereNull('cancelled_at')->where('payment_status', self::PAY_PAID);
        $approved = fn (Builder $q) => $paid($q)->where('review_status', self::REVIEW_APPROVED);

        match ($state) {
            self::CANCELLED => $query->whereNotNull('cancelled_at'),
            self::AWAITING_PAYMENT => $query->whereNull('cancelled_at')->where('payment_status', '!=', self::PAY_PAID),
            self::CHANGES_NEEDED => $paid($query)->where('review_status', self::REVIEW_REJECTED),
            self::IN_REVIEW => $paid($query)->where('review_status', self::REVIEW_PENDING),
            self::SCHEDULED => $approved($query)->where('starts_at', '>', now()),
            self::LIVE => $approved($query)->where('starts_at', '<=', now())->where('ends_at', '>', now()),
            self::ENDED => $approved($query)->where('ends_at', '<=', now()),
            default => $query->whereRaw('1 = 0'),
        };
    }

    /** "AD-12": what the client quotes, and what Paynow is given. */
    public function reference(): string
    {
        return 'AD-'.$this->getKey();
    }

    public function isPaid(): bool
    {
        return $this->payment_status === self::PAY_PAID;
    }

    public function isApproved(): bool
    {
        return $this->review_status === self::REVIEW_APPROVED;
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    /** Where the booking stands, as one of the STATES keys. */
    public function state(?CarbonInterface $at = null): string
    {
        $at ??= now();

        return match (true) {
            $this->isCancelled() => self::CANCELLED,
            ! $this->isPaid() => self::AWAITING_PAYMENT,
            $this->review_status === self::REVIEW_REJECTED => self::CHANGES_NEEDED,
            ! $this->isApproved() || $this->starts_at === null || $this->ends_at === null => self::IN_REVIEW,
            $this->starts_at->gt($at) => self::SCHEDULED,
            $this->ends_at->lte($at) => self::ENDED,
            default => self::LIVE,
        };
    }

    /** `$campaign->state`, for table and infolist columns. */
    public function getStateAttribute(): string
    {
        return $this->state();
    }

    public function stateLabel(): string
    {
        return self::STATES[$this->state()];
    }

    /** Clicks per hundred impressions, or null before it has been seen. */
    public function ctr(): ?float
    {
        return $this->views > 0 ? round($this->clicks / $this->views * 100, 2) : null;
    }

    /** Whole days of the run still to go; null before it has dates. */
    public function daysLeft(): ?int
    {
        if ($this->ends_at === null) {
            return null;
        }

        return max(0, (int) ceil(now()->diffInSeconds($this->ends_at, false) / 86400));
    }

    /**
     * Which day of its run it is on: the first 24 hours are day 1. A run that
     * is over is on its last day; one that has not started is on none (0).
     */
    public function dayOfRun(): int
    {
        if ($this->starts_at === null || $this->starts_at->isFuture()) {
            return 0;
        }

        $until = $this->ends_at !== null && $this->ends_at->isPast() ? $this->ends_at : now();

        return min((int) $this->days, intdiv((int) $this->starts_at->diffInSeconds($until, true), 86400) + 1);
    }

    /** The artwork can be changed until it is approved. */
    public function canReplaceArtwork(): bool
    {
        return ! $this->isCancelled() && ! $this->isApproved();
    }

    public function imageUrl(): ?string
    {
        return Promotion::publicUrl($this->image_path);
    }

    public function narrowImageUrl(): ?string
    {
        return Promotion::publicUrl($this->narrow_image_path);
    }

    /** The page the client follows the booking on. */
    public function statusPath(): string
    {
        return '/advertise/booking/'.$this->public_token;
    }

    public function money(): string
    {
        return ($this->currency === 'USD' ? '$' : $this->currency.' ').number_format($this->amount / 100, $this->amount % 100 === 0 ? 0 : 2);
    }

    public function toCharge(): PaynowCharge
    {
        return new PaynowCharge(
            // A second try gets its own reference: Paynow keeps the first one's outcome.
            reference: $this->reference().($this->payment_attempts > 1 ? '-'.$this->payment_attempts : ''),
            amount: $this->amount,
            currency: $this->currency,
            email: $this->email,
            info: 'Advert: '.$this->package_name.', '.$this->days.' days',
            resultUrl: route('advertising.bookings.callback', $this->public_token),
            returnUrl: rtrim((string) config('seo.frontend_url'), '/').$this->statusPath(),
            pollUrl: $this->paynow_poll_url,
        );
    }
}
