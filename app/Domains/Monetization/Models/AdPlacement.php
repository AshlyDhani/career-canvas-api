<?php

namespace App\Domains\Monetization\Models;

use App\Domains\Monetization\Enums\AdType;
use Database\Factories\Monetization\AdPlacementFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Stream D — an ad slot's configuration (Module 10). Admin-managed; the public
 * reads active rows to render AdSense units or self-served banners, optionally
 * segmented by hub.
 */
class AdPlacement extends Model
{
    use HasFactory;

    protected $fillable = [
        'slot',
        'type',
        'hub',
        'is_active',
        'position',
        'adsense_client',
        'adsense_slot',
        'image_path',
        'target_url',
        'alt_text',
        'starts_at',
        'ends_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => AdType::class,
            'is_active' => 'boolean',
            'position' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    /**
     * Active and within its (optional) run window — what the public should see.
     *
     * @param  Builder<AdPlacement>  $query
     */
    public function scopeLive(Builder $query): void
    {
        $query->where('is_active', true)
            ->where(function (Builder $q) {
                $q->whereNull('starts_at')->orWhere('starts_at', '<=', now());
            })
            ->where(function (Builder $q) {
                $q->whereNull('ends_at')->orWhere('ends_at', '>', now());
            });
    }

    protected static function newFactory(): AdPlacementFactory
    {
        return AdPlacementFactory::new();
    }
}
