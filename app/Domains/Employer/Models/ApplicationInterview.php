<?php

namespace App\Domains\Employer\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One interview booked for an application. Notes and outcome are the employer's own. */
class ApplicationInterview extends Model
{
    public const MODES = [
        'in_person' => 'In person',
        'phone' => 'Phone call',
        'video' => 'Video call',
    ];

    public const OUTCOMES = [
        'scheduled' => 'Scheduled',
        'passed' => 'Passed',
        'failed' => 'Not successful',
        'no_show' => 'Did not attend',
        'cancelled' => 'Cancelled',
    ];

    protected $fillable = [
        'application_id',
        'scheduled_at',
        'duration_minutes',
        'mode',
        'location',
        'notes',
        'outcome',
        'created_by_user_id',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'duration_minutes' => 'integer',
        ];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** @param  Builder<ApplicationInterview>  $query */
    public function scopeForEmployer(Builder $query, int $employerProfileId): void
    {
        $query->whereHas('application', fn (Builder $q) => $q->forEmployer($employerProfileId));
    }

    public function modeLabel(): string
    {
        return self::MODES[$this->mode] ?? ucfirst((string) $this->mode);
    }

    /** "Where" in the words that fit the mode. */
    public function locationLabel(): string
    {
        return match ($this->mode) {
            'phone' => 'Phone number',
            'video' => 'Meeting link',
            default => 'Address',
        };
    }
}
