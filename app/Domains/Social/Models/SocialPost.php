<?php

namespace App\Domains\Social\Models;

use App\Domains\Jobs\Models\Job;
use App\Domains\Social\Support\Flyer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One job going out (or gone out) on one social platform.
 *
 * @property int $id
 * @property int $job_id
 * @property string $platform
 * @property string $status
 * @property Carbon|null $scheduled_for
 * @property Carbon|null $posted_at
 * @property string|null $flyer_path
 * @property string|null $flyer_url
 * @property bool $flyer_original
 * @property string|null $template
 * @property string|null $caption
 * @property string|null $external_id
 * @property string|null $external_url
 * @property string|null $error
 * @property int $attempts
 * @property bool $pinned
 * @property-read Job|null $job
 */
class SocialPost extends Model
{
    public const FACEBOOK = 'facebook';

    public const LINKEDIN = 'linkedin';

    public const PLATFORMS = [self::FACEBOOK, self::LINKEDIN];

    public const QUEUED = 'queued';

    public const POSTED = 'posted';

    public const FAILED = 'failed';

    public const SKIPPED = 'skipped';

    public const STATUSES = [self::QUEUED, self::POSTED, self::FAILED, self::SKIPPED];

    /** Tries before a post that keeps failing is given up on. */
    public const MAX_ATTEMPTS = 3;

    protected $fillable = [
        'job_id', 'platform', 'status', 'scheduled_for', 'posted_at',
        'flyer_path', 'flyer_url', 'flyer_original', 'template', 'caption',
        'external_id', 'external_url', 'error', 'attempts', 'pinned',
    ];

    protected $attributes = [
        'status' => self::QUEUED,
        'flyer_original' => false,
        'attempts' => 0,
        'pinned' => false,
    ];

    protected function casts(): array
    {
        return [
            'scheduled_for' => 'datetime',
            'posted_at' => 'datetime',
            'flyer_original' => 'boolean',
            'attempts' => 'integer',
            'pinned' => 'boolean',
        ];
    }

    /** @return BelongsTo<Job, $this> */
    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class);
    }

    /**
     * Queued posts whose time has come.
     *
     * @param  Builder<SocialPost>  $query
     */
    public function scopeDue(Builder $query): void
    {
        $query->where('status', self::QUEUED)->where('scheduled_for', '<=', now());
    }

    /** Record the image that goes with this post. */
    public function useFlyer(Flyer $flyer): static
    {
        return $this->fill([
            'flyer_path' => $flyer->path,
            'flyer_url' => $flyer->url,
            'flyer_original' => $flyer->original,
            'template' => $flyer->template,
        ]);
    }

    public static function platformLabel(string $platform): string
    {
        return match ($platform) {
            self::FACEBOOK => 'Facebook',
            self::LINKEDIN => 'LinkedIn',
            default => ucfirst($platform),
        };
    }
}
