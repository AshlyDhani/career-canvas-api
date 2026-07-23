<?php

namespace App\Domains\Jobs\Models;

use Database\Factories\Jobs\CategoryFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A job category (Technology, Finance, …). Owned by Stream A.
 *
 * @property int $id
 * @property string $slug
 * @property string $name
 */
class Category extends Model
{
    /** @use HasFactory<CategoryFactory> */
    use HasFactory;

    protected $fillable = ['slug', 'name', 'blurb', 'description', 'position'];

    protected $casts = [
        'position' => 'integer',
    ];

    protected static function newFactory(): Factory
    {
        return CategoryFactory::new();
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
