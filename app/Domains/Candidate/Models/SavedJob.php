<?php

namespace App\Domains\Candidate\Models;

use App\Models\User;
use Database\Factories\SavedJobFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A job a candidate bookmarked, scoped by hub (Module 5). `job_id` intentionally
 * has no FK — Stream A owns `jobs` (docs/BACKEND_PLAN.md §3).
 */
class SavedJob extends Model
{
    /** @use HasFactory<SavedJobFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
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
