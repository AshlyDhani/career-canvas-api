<?php

namespace App\Domains\Candidate\Models;

use App\Domains\Candidate\Enums\JobSource;
use App\Models\User;
use Database\Factories\SavedJobFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A job a candidate bookmarked, scoped by hub (Module 5). The job is a
 * polymorphic `(job_source, job_id)` reference to `job_listings` (Stream A) or
 * `job_posts` (Stream C) with no FK — see [[JobSource]] and docs/BACKEND_PLAN.md §3.
 */
class SavedJob extends Model
{
    /** @use HasFactory<SavedJobFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'job_source',
        'job_id',
        'hub',
        'job_title',
        'company_name',
        'location',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'job_source' => JobSource::class,
            'job_id' => 'integer',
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
        return SavedJobFactory::new();
    }
}
