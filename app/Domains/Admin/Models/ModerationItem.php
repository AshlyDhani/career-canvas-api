<?php

namespace App\Domains\Admin\Models;

use App\Domains\Admin\Enums\ModerationStatus;
use App\Domains\Admin\Enums\ModerationType;
use App\Models\User;
use Database\Factories\Admin\ModerationItemFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stream D — an item in the moderation queue (Module 12). Bound to the
 * `moderation_queue` table. The subject (an employer profile, job post, job
 * report, …) is referenced by value; resolving mutates that subject through its
 * owner's model, never this table's schema.
 */
class ModerationItem extends Model
{
    use HasFactory;

    protected $table = 'moderation_queue';

    protected $fillable = [
        'type',
        'subject_type',
        'subject_id',
        'status',
        'priority',
        'reason',
        'notes',
        'reported_by_user_id',
        'resolved_by_user_id',
        'resolved_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => ModerationType::class,
            'status' => ModerationStatus::class,
            'priority' => 'integer',
            'resolved_at' => 'datetime',
        ];
    }

    public function reportedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by_user_id');
    }

    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by_user_id');
    }

    /**
     * @param  Builder<ModerationItem>  $query
     */
    public function scopePending(Builder $query): void
    {
        $query->where('status', ModerationStatus::Pending->value);
    }

    protected static function newFactory(): ModerationItemFactory
    {
        return ModerationItemFactory::new();
    }
}
