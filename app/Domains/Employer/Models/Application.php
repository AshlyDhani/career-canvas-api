<?php

namespace App\Domains\Employer\Models;

use App\Domains\Candidate\Models\CandidateProfile;
use App\Domains\Employer\Enums\ApplicationStatus;
use App\Models\User;
use Database\Factories\Employer\ApplicationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * An application to an employer's job post, sitting in that employer's
 * recruitment pipeline.
 *
 * It either came from a signed-in candidate on the site (`candidate_user_id`
 * set, `source` = site) or was added or imported by the employer (no account
 * behind it). Either way the applicant's name and contact are on the row
 * (`applicant_*`), so the pipeline reads the same for both.
 */
class Application extends Model
{
    use HasFactory;

    public const SOURCES = [
        'site' => 'Applied on the site',
        'manual' => 'Added by hand',
        'import' => 'Imported',
        'email' => 'Email',
        'referral' => 'Referral',
        'agency' => 'Agency',
        'walk_in' => 'Walk-in',
        'other' => 'Other',
    ];

    protected $fillable = [
        'job_post_id',
        'candidate_user_id',
        'status',
        'cover_letter',
        'answers',
        'applied_at',
        'applicant_name',
        'applicant_email',
        'applicant_phone',
        'source',
        'rating',
        'tags',
        'cv_path',
        'cv_original_name',
        'status_changed_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => ApplicationStatus::class,
            'answers' => 'array',
            'tags' => 'array',
            'rating' => 'integer',
            'applied_at' => 'datetime',
            'status_changed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // A site application carries the account's name and email, so the
        // employer's pipeline, search and exports read one set of columns.
        static::creating(function (Application $application): void {
            if ($application->candidate_user_id !== null && blank($application->applicant_name)) {
                $user = $application->candidate;
                $profile = CandidateProfile::query()->where('user_id', $application->candidate_user_id)->first();

                $application->applicant_name = $user?->name;
                $application->applicant_email = $application->applicant_email ?: $user?->email;
                $application->applicant_phone = $application->applicant_phone ?: $profile?->contact_phone;
            }

            $application->source = $application->source ?: ($application->candidate_user_id !== null ? 'site' : 'manual');
            $application->applied_at = $application->applied_at ?? now();
        });

        static::updating(function (Application $application): void {
            if ($application->isDirty('status')) {
                $application->status_changed_at = now();
            }
        });
    }

    public function jobPost(): BelongsTo
    {
        return $this->belongsTo(JobPost::class);
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(User::class, 'candidate_user_id');
    }

    /** The site profile of the applicant, when they applied with an account. */
    public function candidateProfile(): HasOne
    {
        return $this->hasOne(CandidateProfile::class, 'user_id', 'candidate_user_id');
    }

    /** @return HasMany<ApplicationNote> */
    public function notes(): HasMany
    {
        return $this->hasMany(ApplicationNote::class)->latest();
    }

    /** @return HasMany<ApplicationInterview> */
    public function interviews(): HasMany
    {
        return $this->hasMany(ApplicationInterview::class)->orderBy('scheduled_at');
    }

    /**
     * Applications to one employer's posts: the only rows that employer may
     * ever read or change.
     *
     * @param  Builder<Application>  $query
     */
    public function scopeForEmployer(Builder $query, int $employerProfileId): void
    {
        $query->whereHas('jobPost', fn (Builder $q) => $q->where('employer_profile_id', $employerProfileId));
    }

    public function isFromSite(): bool
    {
        return $this->candidate_user_id !== null;
    }

    public function displayName(): string
    {
        return $this->applicant_name ?: ($this->candidate?->name ?: 'Applicant '.$this->id);
    }

    protected static function newFactory(): ApplicationFactory
    {
        return ApplicationFactory::new();
    }
}
