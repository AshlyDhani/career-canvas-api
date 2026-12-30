<?php

namespace App\Domains\AutoApply\Models;

use App\Domains\AutoApply\Enums\ApplicationState;
use App\Domains\Jobs\Models\Job;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * One application written for a job seeker: the email, the cover letter and
 * the CV as they were tailored to one advert, and what became of it.
 *
 * @property int $user_id
 * @property int|null $job_listing_id
 * @property ApplicationState $status
 * @property array<int, string>|null $warnings
 */
class AutoApplication extends Model
{
    protected $fillable = [
        'user_id', 'job_listing_id', 'job_title', 'company_name', 'job_url',
        'status', 'to_email', 'subject', 'body', 'cover_html', 'cv_html', 'cover_path', 'cv_path',
        'reason', 'warnings', 'error', 'note', 'model', 'input_tokens', 'output_tokens', 'sent_at',
    ];

    protected $hidden = ['cover_html', 'cv_html', 'cover_path', 'cv_path'];

    /** Set while it is being prepared: something in it needs the person's eye before it may be sent. */
    public bool $hold = false;

    protected function casts(): array
    {
        return [
            'status' => ApplicationState::class,
            'warnings' => 'array',
            'sent_at' => 'datetime',
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Job, $this> */
    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class, 'job_listing_id');
    }

    public function isWaiting(): bool
    {
        return $this->status === ApplicationState::Review;
    }

    /** Both PDFs are stored and still on disk. */
    public function hasDocuments(): bool
    {
        $disk = Storage::disk(AutoApplyProfile::DISK);

        return filled($this->cv_path) && filled($this->cover_path) && $disk->exists($this->cv_path) && $disk->exists($this->cover_path);
    }

    public function folder(): string
    {
        return "candidate/{$this->user_id}/auto-apply/applications/{$this->id}";
    }
}
