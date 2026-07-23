<?php

namespace App\Domains\Employer\Models;

use App\Domains\Employer\Enums\ApplicationStatus;
use App\Models\User;
use Database\Factories\Employer\ApplicationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Stream C — a candidate's application to a direct job post. Sits in the
 * employer's inbox; the candidate (applicant) FKs to `users`.
 */
class Application extends Model
{
    use HasFactory;

    protected $fillable = [
        'job_post_id',
        'candidate_user_id',
        'status',
        'cover_letter',
        'answers',
        'applied_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => ApplicationStatus::class,
            'answers' => 'array',
            'applied_at' => 'datetime',
        ];
    }

    public function jobPost(): BelongsTo
    {
        return $this->belongsTo(JobPost::class);
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(User::class, 'candidate_user_id');
    }

    /** @return HasMany<ApplicationNote> */
    public function notes(): HasMany
    {
        return $this->hasMany(ApplicationNote::class)->latest();
    }

    protected static function newFactory(): ApplicationFactory
    {
        return ApplicationFactory::new();
    }
}
