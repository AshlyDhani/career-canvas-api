<?php

namespace App\Domains\Aggregation\Models;

use App\Domains\Aggregation\Enums\RunStatus;
use Database\Factories\Aggregation\SourceRunFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One execution of a source scrape (docs/BACKEND_PLAN.md §5, Stream A2).
 * Owned by the Aggregation domain.
 *
 * @property int $id
 * @property int $source_id
 * @property RunStatus $status
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property int $listings_found
 * @property int $listings_created
 * @property int $listings_updated
 * @property int $listings_duplicated
 * @property string|null $error
 * @property-read Source $source
 */
class SourceRun extends Model
{
    /** @use HasFactory<SourceRunFactory> */
    use HasFactory;

    protected $fillable = [
        'source_id', 'status', 'started_at', 'finished_at',
        'listings_found', 'listings_created', 'listings_updated', 'listings_duplicated', 'error',
    ];

    protected function casts(): array
    {
        return [
            'status' => RunStatus::class,
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'listings_found' => 'integer',
            'listings_created' => 'integer',
            'listings_updated' => 'integer',
            'listings_duplicated' => 'integer',
        ];
    }

    protected static function newFactory(): Factory
    {
        return SourceRunFactory::new();
    }

    /** @return BelongsTo<Source, $this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }
}
