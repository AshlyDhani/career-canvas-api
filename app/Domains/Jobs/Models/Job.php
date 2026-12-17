<?php

namespace App\Domains\Jobs\Models;

use App\Domains\Employer\Models\JobPost;
use App\Domains\Jobs\Enums\ApplyMethod;
use App\Domains\Jobs\Enums\JobStatus;
use App\Domains\Jobs\Support\ApplicationInstructions;
use Database\Factories\Jobs\JobFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A job listing — the central Stream A model (docs/BACKEND_PLAN.md §5).
 *
 * Bound to the `job_listings` table, NOT `jobs`: the framework's queue driver
 * already owns `jobs` (Foundation), and streams never collide on tables. The
 * public API is still /api/jobs.
 *
 * @property int $id
 * @property string $slug
 * @property string $title
 * @property JobStatus $status
 * @property Carbon|null $published_at
 * @property Carbon|null $deadline_at
 * @property-read Hub $hub
 * @property-read Company|null $company
 * @property-read Category|null $category
 * @property-read Location|null $location
 * @property-read Collection<int, JobTag> $tags
 * @property-read Collection<int, JobEligibilityLabel> $eligibilityLabels
 */
class Job extends Model
{
    /** @use HasFactory<JobFactory> */
    use HasFactory;

    protected $table = 'job_listings';

    protected static function newFactory(): Factory
    {
        return JobFactory::new();
    }

    protected $fillable = [
        'slug', 'hub_id', 'company_id', 'job_post_id', 'category_id', 'location_id',
        'title', 'description', 'location_label', 'is_remote',
        'employment_type', 'experience_level', 'work_mode',
        'salary_display', 'salary_min', 'salary_max', 'salary_currency',
        'salary_period', 'salary_is_competitive',
        'source_name', 'source_url', 'apply_url', 'flyer_url',
        'apply_method', 'application_instructions',
        'status', 'is_featured', 'published_at', 'deadline_at',
        'cruise_line', 'cruise_contract_duration', 'cruise_certifications', 'cruise_zw_eligible',
        'remote_eligibility_label', 'remote_time_zone', 'remote_salary_currency',
        'search_document',
    ];

    protected function casts(): array
    {
        return [
            'is_remote' => 'boolean',
            'is_featured' => 'boolean',
            'salary_is_competitive' => 'boolean',
            'salary_min' => 'integer',
            'salary_max' => 'integer',
            'cruise_certifications' => 'array',
            'cruise_zw_eligible' => 'boolean',
            'status' => JobStatus::class,
            'apply_method' => ApplyMethod::class,
            'published_at' => 'datetime',
            'deadline_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** @return BelongsTo<Hub, $this> */
    public function hub(): BelongsTo
    {
        return $this->belongsTo(Hub::class);
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return BelongsTo<Location, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /** @return HasMany<JobTag, $this> */
    public function tags(): HasMany
    {
        return $this->hasMany(JobTag::class, 'job_listing_id');
    }

    /** @return HasMany<JobEligibilityLabel, $this> */
    public function eligibilityLabels(): HasMany
    {
        return $this->hasMany(JobEligibilityLabel::class, 'job_listing_id');
    }

    /**
     * Only publicly visible listings: published status, not future-dated and
     * not past their deadline. The deadline check is defence in depth: the
     * hourly `aggregation:expire` sweep flips status, but if the scheduler is
     * not running nothing stale should surface on the site.
     *
     * @param  Builder<Job>  $query
     */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', JobStatus::Published->value)
            ->where(function (Builder $q) {
                $q->whereNull('published_at')->orWhere('published_at', '<=', now());
            })
            ->where(function (Builder $q) {
                $q->whereNull('deadline_at')->orWhere('deadline_at', '>=', now());
            });
    }

    /**
     * Build the denormalised search haystack from the listing + its relations.
     * Loads company/category/tags if they aren't already in memory.
     */
    public function buildSearchDocument(): string
    {
        // load() (not loadMissing) so a relation cached earlier in the same
        // instance's lifecycle — e.g. tags loaded as empty before they were
        // attached — is refreshed rather than reused stale.
        $this->load(['company', 'category', 'tags']);

        $parts = [
            $this->title,
            $this->company?->name,
            $this->category?->name,
            $this->location_label,
            $this->tags->pluck('label')->implode(' '),
            $this->cruise_line,
            $this->remote_eligibility_label,
            strip_tags((string) $this->description),
        ];

        return trim(implode(' ', array_filter(array_map('trim', $parts))));
    }

    /**
     * Recompute and persist `search_document` (which feeds the PG tsvector and
     * the SQLite LIKE fallback). Call after tags/relations are attached.
     * Uses saveQuietly so it never re-enters model events.
     */
    public function refreshSearchDocument(bool $save = true): static
    {
        $this->search_document = $this->buildSearchDocument();

        if ($save) {
            $this->saveQuietly();
        }

        return $this;
    }

    /**
     * The direct employer post this listing was syndicated from, if it is one.
     *
     * Stream A otherwise stays clear of Stream C, but apply routing is the one
     * place the two must meet: only a post carries the screening questions and
     * the applications inbox that make an in-platform application possible.
     *
     * @return BelongsTo<JobPost, $this>
     */
    public function jobPost(): BelongsTo
    {
        return $this->belongsTo(JobPost::class);
    }

    /**
     * Which route "Apply Now" should take, in precedence order: a direct post
     * owns its own applications, then explicit instructions from the source,
     * then a bare external link, then nothing.
     */
    public function resolveApplyMethod(): ApplyMethod
    {
        return match (true) {
            $this->job_post_id !== null => ApplyMethod::Internal,
            filled($this->application_instructions) => ApplyMethod::Instructions,
            filled($this->apply_url) => ApplyMethod::External,
            default => ApplyMethod::None,
        };
    }

    /**
     * Re-derive the apply routing before a write. Ingestion re-extracts the
     * instructions from the (authoritative) source description; syndication
     * passes false because the employer's own fields already supplied them.
     */
    public function syncApplyRouting(bool $extractFromDescription = true): static
    {
        if ($extractFromDescription) {
            $this->application_instructions = ApplicationInstructions::extract($this->description);
        }

        $this->apply_method = $this->resolveApplyMethod();

        return $this;
    }
}
