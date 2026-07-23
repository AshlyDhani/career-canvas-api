<?php

namespace App\Domains\Admin\Models;

use App\Models\User;
use Database\Factories\Admin\AnalyticsEventFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stream D — one product-analytics event (Module 13). `event_type` is a free-form
 * slug and `hub` stamps which hub it happened in, so every metric can be sliced
 * per hub. Append-only; the subject is referenced by value.
 */
class AnalyticsEvent extends Model
{
    use HasFactory;

    protected $fillable = [
        'event_type',
        'hub',
        'user_id',
        'subject_type',
        'subject_id',
        'metadata',
        'occurred_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @param  Builder<AnalyticsEvent>  $query
     */
    public function scopeInHub(Builder $query, ?string $hub): void
    {
        if ($hub !== null) {
            $query->where('hub', $hub);
        }
    }

    protected static function newFactory(): AnalyticsEventFactory
    {
        return AnalyticsEventFactory::new();
    }
}
