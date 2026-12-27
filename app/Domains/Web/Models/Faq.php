<?php

namespace App\Domains\Web\Models;

use App\Domains\Admin\Services\PageCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One question and its answer on /faq.
 *
 * The answer is stored the way an editor types it (see
 * App\Domains\Web\Support\Faqs for the notation), never as markup.
 *
 * @property int $faq_group_id
 * @property string $question
 * @property string $answer
 * @property int $position
 * @property bool $is_published
 */
class Faq extends Model
{
    protected $fillable = ['faq_group_id', 'question', 'answer', 'position', 'is_published'];

    protected $casts = [
        'position' => 'integer',
        'is_published' => 'boolean',
    ];

    protected $attributes = ['position' => 0, 'is_published' => true];

    protected static function booted(): void
    {
        // "updated" is only fired when something really changed, so saving a
        // whole topic clears the cached pages for the rows that were edited only.
        static::created(fn () => app(PageCache::class)->flush());
        static::updated(fn () => app(PageCache::class)->flush());
        static::deleted(fn () => app(PageCache::class)->flush());
    }

    /** @return BelongsTo<FaqGroup, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(FaqGroup::class, 'faq_group_id');
    }
}
