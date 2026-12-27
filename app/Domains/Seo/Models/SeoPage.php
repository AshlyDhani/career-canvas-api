<?php

namespace App\Domains\Seo\Models;

use App\Domains\Seo\Services\PageOverrides;
use App\Domains\Seo\Support\Hubs;
use App\Domains\Seo\Support\SeoPath;
use Illuminate\Database\Eloquent\Model;

/**
 * What one page says to search engines, where an admin wants other words than
 * the built-in ones. Read through App\Domains\Seo\Services\PageOverrides.
 *
 * @property string $path
 * @property ?string $title
 * @property ?string $description
 * @property ?string $image_url
 * @property bool $noindex
 */
class SeoPage extends Model
{
    protected $fillable = ['path', 'title', 'description', 'image_url', 'noindex'];

    protected $casts = ['noindex' => 'boolean'];

    protected static function booted(): void
    {
        static::saved(fn () => app(PageOverrides::class)->changed());
        static::deleted(fn () => app(PageOverrides::class)->changed());
    }

    /** Stored in one spelling, so a lookup by address always finds it. */
    public function setPathAttribute(?string $value): void
    {
        $this->attributes['path'] = self::keyFor($value);
    }

    /**
     * The address a page is known by. /jobs is the same page as the local
     * hub (its canonical points there), so both spellings share one row.
     */
    public static function keyFor(?string $value): string
    {
        $path = SeoPath::normalize($value);

        return $path === '/jobs' ? '/'.Hubs::ZIMBABWE : $path;
    }

    /** Nothing set: the row says no more than the page already does. */
    public function isEmpty(): bool
    {
        return blank($this->title) && blank($this->description) && blank($this->image_url) && ! $this->noindex;
    }
}
