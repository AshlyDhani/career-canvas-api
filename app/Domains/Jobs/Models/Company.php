<?php

namespace App\Domains\Jobs\Models;

use Database\Factories\Jobs\CompanyFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A company jobs are attributed to (aggregation/attribution record).
 * Owned by Stream A. Distinct from Stream C's `employer_profiles`.
 *
 * @property int $id
 * @property string $slug
 * @property string $name
 */
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory;

    protected $fillable = [
        'slug', 'name', 'logo', 'logo_url', 'logo_bg', 'logo_fg', 'logo_bordered',
        'industry', 'size', 'location', 'website', 'description', 'is_featured',
    ];

    protected $casts = [
        'logo_bordered' => 'boolean',
        'is_featured' => 'boolean',
    ];

    protected static function newFactory(): Factory
    {
        return CompanyFactory::new();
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
