<?php

namespace App\Domains\Jobs\Models;

use Database\Factories\Jobs\LocationFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A place used for location filtering (city + province). Owned by Stream A.
 *
 * @property int $id
 * @property string $slug
 * @property string $name
 */
class Location extends Model
{
    /** @use HasFactory<LocationFactory> */
    use HasFactory;

    protected $fillable = ['slug', 'name', 'province', 'country', 'position'];

    protected $casts = [
        'position' => 'integer',
    ];

    protected static function newFactory(): Factory
    {
        return LocationFactory::new();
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
