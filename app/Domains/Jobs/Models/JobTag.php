<?php

namespace App\Domains\Jobs\Models;

use Database\Factories\Jobs\JobTagFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A tag/skill on a listing (child of Job). Owned by Stream A.
 *
 * @property int $id
 * @property string $label
 */
class JobTag extends Model
{
    /** @use HasFactory<JobTagFactory> */
    use HasFactory;

    protected $fillable = ['job_listing_id', 'label', 'slug'];

    protected static function newFactory(): Factory
    {
        return JobTagFactory::new();
    }

    /** @return BelongsTo<Job, $this> */
    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class, 'job_listing_id');
    }
}
