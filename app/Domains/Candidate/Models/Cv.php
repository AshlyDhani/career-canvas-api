<?php

namespace App\Domains\Candidate\Models;

use App\Domains\Candidate\Enums\CvVisibility;
use App\Models\User;
use Database\Factories\CvFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A built CV (Module 4): a title + template + visibility + ordered sections.
 */
class Cv extends Model
{
    /** @use HasFactory<CvFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'cv_template_id',
        'title',
        'visibility',
        'is_primary',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'visibility' => CvVisibility::class,
            'is_primary' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<CvTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(CvTemplate::class, 'cv_template_id');
    }

    /**
     * @return HasMany<CvSection, $this>
     */
    public function sections(): HasMany
    {
        return $this->hasMany(CvSection::class)->orderBy('sort_order');
    }

    /**
     * Only CVs a non-owner is ever allowed to see (visible or anonymous).
     *
     * @param  Builder<Cv>  $query
     */
    public function scopePubliclyListable(Builder $query): void
    {
        $query->whereIn('visibility', [
            CvVisibility::Visible->value,
            CvVisibility::Anonymous->value,
        ]);
    }

    protected static function newFactory(): Factory
    {
        return CvFactory::new();
    }
}
