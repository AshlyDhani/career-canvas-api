<?php

namespace App\Domains\AutoApply\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A job seeker's auto apply set-up: their own CV and cover letter as HTML
 * templates, the pictures those use, the documents to attach, and which jobs
 * to apply to.
 *
 * @property int $user_id
 * @property bool $allowed
 * @property bool $enabled
 * @property string $mode
 * @property string|null $cv_template
 * @property string|null $cover_template
 * @property array<int, array{name: string, path: string, mime: string}>|null $assets
 * @property array<int, int>|null $document_ids
 */
class AutoApplyProfile extends Model
{
    public const MODE_REVIEW = 'review';

    public const MODE_AUTO = 'auto';

    public const DISK = 'local';

    protected $fillable = [
        'user_id', 'allowed', 'enabled', 'mode',
        'cv_template', 'cv_template_name', 'cv_pages', 'cv_clipped',
        'cover_template', 'cover_template_name', 'cover_pages', 'cover_clipped',
        'assets', 'document_ids',
        'hubs', 'categories', 'keywords', 'excluded_keywords', 'daily_limit', 'about',
        'sender_name', 'reply_to', 'jobs_since', 'last_checked_at',
    ];

    /** The templates hold a person's whole CV: never part of a list or an API answer. */
    protected $hidden = ['cv_template', 'cover_template', 'assets'];

    protected function casts(): array
    {
        return [
            'allowed' => 'boolean',
            'enabled' => 'boolean',
            'assets' => 'array',
            'document_ids' => 'array',
            'hubs' => 'array',
            'categories' => 'array',
            'keywords' => 'array',
            'excluded_keywords' => 'array',
            'daily_limit' => 'integer',
            'jobs_since' => 'datetime',
            'last_checked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<AutoApplication, $this> */
    public function applications(): HasMany
    {
        return $this->hasMany(AutoApplication::class, 'user_id', 'user_id');
    }

    /** The person's set-up, made on first use. Who may use it follows config until an admin says otherwise. */
    public static function for(User $user): self
    {
        return self::firstOrCreate(['user_id' => $user->id], [
            'allowed' => (bool) config('auto_apply.open'),
            'sender_name' => $user->name,
            'reply_to' => $user->email,
        ]);
    }

    public function mayRun(): bool
    {
        return (bool) config('auto_apply.enabled') && $this->allowed && $this->enabled && $this->hasTemplates() && $this->hasFilter();
    }

    /** Something narrows the jobs down: without it every advert on the site would be read. */
    public function hasFilter(): bool
    {
        return filled($this->categories) || filled($this->keywords);
    }

    /** How many applications a day, never above the site's ceiling. */
    public function dailyLimit(): int
    {
        return max(1, min((int) $this->daily_limit, (int) config('auto_apply.max_daily_limit')));
    }

    public function hasTemplates(): bool
    {
        return filled($this->cv_template) && filled($this->cover_template);
    }

    public function sendsAtOnce(): bool
    {
        return $this->mode === self::MODE_AUTO;
    }

    /** The name applications are sent under. */
    public function senderName(): string
    {
        return trim((string) ($this->sender_name ?: $this->user?->name)) ?: 'Applicant';
    }

    /** Where an employer's reply goes, and where the person's own copy is sent. */
    public function replyAddress(): ?string
    {
        return $this->reply_to ?: $this->user?->email;
    }

    public function folder(): string
    {
        return "candidate/{$this->user_id}/auto-apply";
    }
}
