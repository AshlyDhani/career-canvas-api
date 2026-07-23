<?php

namespace App\Domains\Jobs\Models;

use Database\Factories\Jobs\HubFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One of the three fixed hubs (zimbabwe, cruise-ship, remote).
 * Owned by Stream A (docs/BACKEND_PLAN.md §5).
 *
 * @property int $id
 * @property string $slug
 * @property string $name
 */
class Hub extends Model
{
    /** @use HasFactory<HubFactory> */
    use HasFactory;

    protected $fillable = ['slug', 'name', 'tagline', 'description', 'position'];

    protected $casts = [
        'position' => 'integer',
    ];

    protected static function newFactory(): Factory
    {
        return HubFactory::new();
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** @return HasMany<Job, $this> */
    public function jobs(): HasMany
    {
        return $this->hasMany(Job::class);
    }
}
