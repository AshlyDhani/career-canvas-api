<?php

namespace App\Domains\Admin\Models;

use App\Domains\Admin\Enums\ReportReason;
use App\Domains\Admin\Enums\ReportStatus;
use App\Models\User;
use Database\Factories\Admin\JobReportFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stream D — a user's report of a suspicious job (Module 13, Trust & Safety).
 * The job (Stream A `job_listings` or Stream C `job_posts`) is referenced by
 * value via (job_type, job_id); no FK (§3).
 */
class JobReport extends Model
{
    use HasFactory;

    protected $fillable = [
        'reporter_user_id',
        'job_type',
        'job_id',
        'reason',
        'details',
        'status',
        'reviewed_by_user_id',
        'reviewed_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'reason' => ReportReason::class,
            'status' => ReportStatus::class,
            'reviewed_at' => 'datetime',
        ];
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_user_id');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }

    /**
     * @param  Builder<JobReport>  $query
     */
    public function scopePending(Builder $query): void
    {
        $query->where('status', ReportStatus::Pending->value);
    }

    protected static function newFactory(): JobReportFactory
    {
        return JobReportFactory::new();
    }
}
