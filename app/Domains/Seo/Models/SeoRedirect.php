<?php

namespace App\Domains\Seo\Models;

use App\Domains\Seo\Services\Redirects;
use App\Domains\Seo\Support\SeoPath;
use Illuminate\Database\Eloquent\Model;

/**
 * An old address that forwards to a new one (or answers "gone").
 * Read through App\Domains\Seo\Services\Redirects.
 *
 * A from_path ending in "/*" covers every address under it.
 *
 * @property string $from_path
 * @property ?string $to_url
 * @property int $status_code
 * @property bool $is_active
 * @property int $hits
 */
class SeoRedirect extends Model
{
    /** Status code => what it means, in the admin's words. */
    public const CODES = [
        301 => 'Moved for good (301)',
        302 => 'Moved for now (302)',
        410 => 'Removed, no replacement (410)',
    ];

    protected $fillable = ['from_path', 'to_url', 'status_code', 'is_active', 'note'];

    protected $casts = [
        'status_code' => 'integer',
        'is_active' => 'boolean',
        'hits' => 'integer',
        'last_hit_at' => 'datetime',
    ];

    protected $attributes = ['status_code' => 301, 'is_active' => true];

    protected static function booted(): void
    {
        // A removed page has nowhere to send anyone.
        static::saving(function (SeoRedirect $redirect): void {
            if ($redirect->isGone()) {
                $redirect->to_url = null;
            }
        });
        static::saved(fn () => app(Redirects::class)->forget());
        static::deleted(fn () => app(Redirects::class)->forget());
    }

    public function setFromPathAttribute(?string $value): void
    {
        $this->attributes['from_path'] = self::keyFor($value);
    }

    /** A site address is stored as a path; a link to another site is kept whole. */
    public function setToUrlAttribute(?string $value): void
    {
        $value = trim((string) $value);

        $this->attributes['to_url'] = match (true) {
            $value === '' => null,
            preg_match('#^https?://#i', $value) === 1 => $value,
            default => '/'.ltrim($value, '/'),
        };
    }

    /** One spelling for the old address, keeping a trailing "/*". */
    public static function keyFor(?string $value): string
    {
        $value = trim((string) $value);
        $wild = str_ends_with($value, '*');
        $path = SeoPath::normalize(rtrim($value, '*'));

        return $wild ? rtrim($path, '/').'/*' : $path;
    }

    public function isGone(): bool
    {
        return $this->status_code === 410;
    }
}
