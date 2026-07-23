<?php

namespace App\Domains\Employer\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stream C — a screening question attached to a job post.
 */
class ScreeningQuestion extends Model
{
    protected $fillable = [
        'job_post_id',
        'question',
        'type',
        'options',
        'is_required',
        'position',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'options' => 'array',
            'is_required' => 'boolean',
            'position' => 'integer',
        ];
    }

    public function jobPost(): BelongsTo
    {
        return $this->belongsTo(JobPost::class);
    }
}
