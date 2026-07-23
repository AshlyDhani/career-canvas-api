<?php

namespace App\Domains\Candidate\Models;

use App\Domains\Candidate\Enums\AlertFrequency;
use App\Models\User;
use Database\Factories\JobAlertFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A per-hub email job alert / saved search (Module 5).
 */
class JobAlert extends Model
{
    /** @use HasFactory<JobAlertFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'hub',
        'keywords',
        'filters',
        'frequency',
        'is_active',
        'last_sent_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'frequency' => AlertFrequency::class,
            'is_active' => 'boolean',
            'last_sent_at' => 'datetime',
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
        return JobAlertFactory::new();
    }
}
