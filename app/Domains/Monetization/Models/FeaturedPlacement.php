<?php

namespace App\Domains\Monetization\Models;

use App\Domains\Monetization\Enums\PlacementStatus;
use App\Domains\Monetization\Enums\PlacementType;
use App\Models\User;
use Database\Factories\Monetization\FeaturedPlacementFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stream D — a paid featured/sponsored promotion over a job (Module 10). The job
 * is referenced by value via (placeable_type, placeable_id); this table never
 * FKs into Stream A `job_listings` or Stream C `job_posts` (§3).
 */
class FeaturedPlacement extends Model
{
    use HasFactory;

    protected $fillable = [
        'placement_type',
        'placeable_type',
        'placeable_id',
        'user_id',
        'payment_id',
        'hub',
        'priority',
        'status',
        'starts_at',
        'ends_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'placement_type' => PlacementType::class,
            'status' => PlacementStatus::class,
            'priority' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** Currently live: active status, window open (or open-ended). */
    public function isLive(): bool
    {
        return $this->status === PlacementStatus::Active
            && ($this->starts_at === null || ! $this->starts_at->isFuture())
            && ($this->ends_at === null || $this->ends_at->isFuture());
    }

    /**
     * Live placements only — the ones the public/boosted listings should honour.
     *
     * @param  Builder<FeaturedPlacement>  $query
     */
    public function scopeLive(Builder $query): void
    {
        $query->where('status', PlacementStatus::Active->value)
            ->where(function (Builder $q) {
                $q->whereNull('starts_at')->orWhere('starts_at', '<=', now());
            })
            ->where(function (Builder $q) {
                $q->whereNull('ends_at')->orWhere('ends_at', '>', now());
            });
    }

    protected static function newFactory(): FeaturedPlacementFactory
    {
        return FeaturedPlacementFactory::new();
    }
}
