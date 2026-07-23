<?php

namespace App\Domains\Seo\Models;

use Database\Factories\ArticleFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Blog / guide content (Stream E). Emits Article JSON-LD and a sitemap entry.
 * Route-bound by slug; only published, non-future rows are publicly visible.
 */
class Article extends Model
{
    /** @use HasFactory<ArticleFactory> */
    use HasFactory;

    protected $fillable = [
        'article_category_id',
        'title',
        'slug',
        'excerpt',
        'body',
        'hub',
        'author_name',
        'cover_image_url',
        'meta_title',
        'meta_description',
        'og_image_url',
        'status',
        'noindex',
        'published_at',
    ];

    protected $casts = [
        'noindex' => 'boolean',
        'published_at' => 'datetime',
    ];

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * @return BelongsTo<ArticleCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ArticleCategory::class, 'article_category_id');
    }

    /**
     * Published and not scheduled for the future — the public visibility rule.
     *
     * @param  Builder<Article>  $query
     */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', 'published')
            ->where(function (Builder $q) {
                $q->whereNull('published_at')->orWhere('published_at', '<=', now());
            });
    }

    /**
     * Should search engines index this article? False for drafts, future-dated
     * posts, or rows explicitly flagged noindex (low-value / thin content).
     */
    public function isIndexable(): bool
    {
        if ($this->noindex || $this->status !== 'published') {
            return false;
        }

        return $this->published_at === null || $this->published_at->lessThanOrEqualTo(now());
    }

    protected static function newFactory(): ArticleFactory
    {
        return ArticleFactory::new();
    }
}
