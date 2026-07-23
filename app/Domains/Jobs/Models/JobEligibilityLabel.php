<?php

namespace App\Domains\Jobs\Models;

use Database\Factories\Jobs\JobEligibilityLabelFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An eligibility label on a listing (child of Job) — who the role is open to.
 * Owned by Stream A. Stream E maps `code` to schema.org
 * JobPosting.applicantLocationRequirements.
 *
 * @property int $id
 * @property string $label
 * @property string|null $code
 */
class JobEligibilityLabel extends Model
{
    /** @use HasFactory<JobEligibilityLabelFactory> */
    use HasFactory;

    protected $fillable = ['job_listing_id', 'label', 'code'];

    protected static function newFactory(): Factory
    {
        return JobEligibilityLabelFactory::new();
    }

    /** @return BelongsTo<Job, $this> */
    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class, 'job_listing_id');
    }
}
