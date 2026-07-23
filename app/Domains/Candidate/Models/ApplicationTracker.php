<?php

namespace App\Domains\Candidate\Models;

use App\Domains\Candidate\Enums\ApplicationStatus;
use App\Domains\Candidate\Enums\JobSource;
use App\Models\User;
use Database\Factories\ApplicationTrackerFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An entry in the candidate's personal application tracker (Module 5):
 * Saved → Applied → Interview → Offer → Rejected.
 */
class ApplicationTracker extends Model
{
    /** @use HasFactory<ApplicationTrackerFactory> */
    use HasFactory;

    protected $table = 'applications_tracker';

    protected $fillable = [
        'user_id',
        'job_source',
        'job_id',
        'hub',
        'status',
        'job_title',
        'company_name',
        'location',
        'job_url',
        'notes',
        'applied_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ApplicationStatus::class,
            'job_source' => JobSource::class,
            'job_id' => 'integer',
            'applied_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected static function newFactory(): Factory
    {
        return ApplicationTrackerFactory::new();
    }
}
