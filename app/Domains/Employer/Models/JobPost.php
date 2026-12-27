<?php

namespace App\Domains\Employer\Models;

use App\Domains\Employer\Enums\JobPostStatus;
use App\Domains\Employer\Observers\JobPostObserver;
use App\Domains\Jobs\Support\CategoryTaxonomy;
use Database\Factories\Employer\JobPostFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Stream C - a direct employer job post (distinct from Stream A's aggregated
 * `jobs`). Only Live posts are shown publicly (embed + public listings).
 */
#[ObservedBy(JobPostObserver::class)]
class JobPost extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'employer_profile_id',
        'title',
        'slug',
        'description',
        'location',
        'employment_type',
        'level',
        'mode',
        'category',
        'hub',
        'salary_min',
        'salary_max',
        'salary_currency',
        'salary_period',
        'apply_url',
        'country',
        'flyer_url',
        'status',
        'is_featured',
        'approved_at',
        'published_at',
        'expires_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => JobPostStatus::class,
            'is_featured' => 'boolean',
            'salary_min' => 'integer',
            'salary_max' => 'integer',
            'approved_at' => 'datetime',
            'published_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /**
     * Stored as the fixed category's name whenever the value is recognisable
     * (a slug, a name, or a label an older form offered).
     *
     * @return Attribute<string|null, string|null>
     */
    protected function category(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value) => CategoryTaxonomy::nameFor($value) ?? $value,
        );
    }

    public function employerProfile(): BelongsTo
    {
        return $this->belongsTo(EmployerProfile::class);
    }

    /** @return HasMany<ScreeningQuestion> */
    public function screeningQuestions(): HasMany
    {
        return $this->hasMany(ScreeningQuestion::class)->orderBy('position');
    }

    /** @return HasMany<Application> */
    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    public function isPubliclyVisible(): bool
    {
        return in_array($this->status, JobPostStatus::publiclyVisible(), true)
            && ! $this->isExpired();
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /**
     * Live, non-expired posts - the only ones served to the public.
     *
     * @param  Builder<JobPost>  $query
     */
    public function scopeLive(Builder $query): void
    {
        $query->where('status', JobPostStatus::Live->value)
            ->where(function (Builder $q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            });
    }

    protected static function newFactory(): JobPostFactory
    {
        return JobPostFactory::new();
    }
}
