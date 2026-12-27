<?php

namespace App\Domains\Web\Models;

use App\Domains\Admin\Services\PageCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A topic on /faq ("Finding a job", "Your CV") and the questions under it.
 * Read through App\Domains\Web\Support\Faqs; edited in the admin under FAQs.
 *
 * The slug is the topic's anchor on the page (/faq#finding-a-job).
 *
 * @property string $slug
 * @property string $title
 * @property string $icon
 * @property int $position
 * @property bool $is_active
 */
class FaqGroup extends Model
{
    public const DEFAULT_ICON = 'circle-help';

    protected $fillable = ['slug', 'title', 'icon', 'position', 'is_active'];

    protected $casts = [
        'position' => 'integer',
        'is_active' => 'boolean',
    ];

    protected $attributes = ['icon' => self::DEFAULT_ICON, 'is_active' => true];

    protected static function booted(): void
    {
        static::creating(function (FaqGroup $group): void {
            if (blank($group->slug)) {
                $group->slug = self::freeSlug((string) $group->title);
            }

            // A new topic goes to the end of the page.
            if ($group->position === null) {
                $group->position = (int) self::query()->max('position') + 1;
            }
        });

        // "updated" is only fired when something really changed, so saving a
        // whole topic clears the cached pages for the rows that were edited only.
        static::created(fn () => app(PageCache::class)->flush());
        static::updated(fn () => app(PageCache::class)->flush());
        static::deleted(fn () => app(PageCache::class)->flush());
    }

    /** @return HasMany<Faq, $this> */
    public function faqs(): HasMany
    {
        return $this->hasMany(Faq::class)->orderBy('position')->orderBy('id');
    }

    public function setSlugAttribute(?string $value): void
    {
        $this->attributes['slug'] = Str::slug((string) $value);
    }

    /** An anchor built from a title that no other topic uses. */
    public static function freeSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug(Str::limit($title, 70, '')) ?: 'topic';
        $slug = $base;
        $n = 2;

        while (self::query()->where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            $slug = $base.'-'.$n++;
        }

        return $slug;
    }
}
