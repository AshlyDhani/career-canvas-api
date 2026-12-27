<?php

namespace App\Domains\Aggregation\Models;

use App\Domains\Aggregation\Enums\RawListingStatus;
use Database\Factories\Aggregation\RawListingFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A staged raw item as fetched from a source, before promotion into Stream A's
 * `job_listings` (docs/BACKEND_PLAN.md §5, Stream A2). Owned by the Aggregation
 * domain. `job_listing_id` is a loose (no-FK) back-link to the promoted listing.
 *
 * @property int $id
 * @property int $source_id
 * @property int|null $source_run_id
 * @property string|null $external_id
 * @property string $fingerprint
 * @property string|null $content_hash
 * @property string|null $title
 * @property string|null $company
 * @property string|null $location
 * @property string|null $url
 * @property string|null $apply_url
 * @property array<string, mixed>|null $payload
 * @property RawListingStatus $status
 * @property int|null $job_listing_id
 * @property Carbon|null $fetched_at
 * @property Carbon|null $promoted_at
 * @property Carbon|null $purged_at
 * @property-read Source $source
 */
class RawListing extends Model
{
    /** @use HasFactory<RawListingFactory> */
    use HasFactory;

    protected $fillable = [
        'source_id', 'source_run_id', 'external_id', 'fingerprint', 'content_hash',
        'title', 'company', 'location', 'url', 'apply_url', 'payload',
        'status', 'job_listing_id', 'fetched_at', 'promoted_at', 'purged_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'status' => RawListingStatus::class,
            'fetched_at' => 'datetime',
            'promoted_at' => 'datetime',
            'purged_at' => 'datetime',
        ];
    }

    protected static function newFactory(): Factory
    {
        return RawListingFactory::new();
    }

    /** @return BelongsTo<Source, $this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }
}
