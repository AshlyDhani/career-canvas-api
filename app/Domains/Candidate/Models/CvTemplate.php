<?php

namespace App\Domains\Candidate\Models;

use Database\Factories\CvTemplateFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An ATS-friendly CV template (Module 4). Seeded via migration; `key` maps to a
 * Blade view in resources/views/cv/.
 */
class CvTemplate extends Model
{
    /** @use HasFactory<CvTemplateFactory> */
    use HasFactory;

    protected $fillable = [
        'key',
        'name',
        'description',
        'is_premium',
        'is_active',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_premium' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return HasMany<Cv, $this>
     */
    public function cvs(): HasMany
    {
        return $this->hasMany(Cv::class);
    }

    protected static function newFactory(): Factory
    {
        return CvTemplateFactory::new();
    }
}
