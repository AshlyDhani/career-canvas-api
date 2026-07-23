<?php

namespace App\Domains\Aggregation\Models;

use Database\Factories\Aggregation\SourceFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A registered aggregation source (docs/BACKEND_PLAN.md §5, Stream A2).
 * Owned by the Aggregation domain. Seeded from blueprint §6 by SourceSeeder.
 *
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string $hub_slug
 * @property string $adapter
 * @property string|null $feed_url
 * @property string|null $website_url
 * @property bool $is_enabled
 * @property int $fetch_frequency_minutes
 * @property Carbon|null $last_run_at
 * @property Carbon|null $last_success_at
 * @property array<string, mixed>|null $config
 */
class Source extends Model
{
    /** @use HasFactory<SourceFactory> */
    use HasFactory;

    protected $fillable = [
        'slug', 'name', 'hub_slug', 'adapter', 'feed_url', 'website_url',
        'default_currency', 'is_enabled', 'robots_allowed', 'robots_notes',
        'tos_notes', 'fetch_frequency_minutes', 'last_run_at', 'last_success_at', 'config',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'robots_allowed' => 'boolean',
            'fetch_frequency_minutes' => 'integer',
            'last_run_at' => 'datetime',
            'last_success_at' => 'datetime',
            'config' => 'array',
        ];
    }

    protected static function newFactory(): Factory
    {
        return SourceFactory::new();
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** @return HasMany<SourceRun, $this> */
    public function runs(): HasMany
    {
        return $this->hasMany(SourceRun::class);
    }

    /** @return HasMany<RawListing, $this> */
    public function rawListings(): HasMany
    {
        return $this->hasMany(RawListing::class);
    }

    /**
     * Is this source due for a scrape? Enabled, crawl-permitted, and either never
     * run or last run longer ago than its configured frequency.
     */
    public function isDue(): bool
    {
        if (! $this->is_enabled || ! $this->robots_allowed) {
            return false;
        }

        if ($this->last_run_at === null) {
            return true;
        }

        return $this->last_run_at->addMinutes($this->fetch_frequency_minutes)->isPast();
    }

    /**
     * Sources that are crawlable at all (enabled + robots-permitted). The
     * per-source frequency check is applied in PHP via isDue() so the query
     * stays portable across PostgreSQL (prod/CI) and SQLite (local tests) —
     * no database-specific interval arithmetic.
     *
     * @param  Builder<Source>  $query
     */
    public function scopeCrawlable(Builder $query): void
    {
        $query->where('is_enabled', true)->where('robots_allowed', true);
    }
}
