<?php

namespace App\Domains\Seo\Http\Resources;

use App\Domains\Seo\Models\Article;
use App\Domains\Seo\Services\MetaService;
use App\Domains\Seo\Services\StructuredData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Article
 *
 * The list view omits `body`; request the detail route for the full article,
 * which also carries `meta` + `json_ld` for the frontend <head>.
 */
class ArticleResource extends JsonResource
{
    private bool $withBody = false;

    /**
     * Detail variant: include the full body and SEO payload (meta + JSON-LD).
     */
    public function withBody(bool $withBody = true): static
    {
        $this->withBody = $withBody;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'excerpt' => $this->excerpt,
            'hub' => $this->hub,
            'author_name' => $this->author_name,
            'cover_image_url' => $this->cover_image_url,
            'noindex' => ! $this->isIndexable(),
            'category' => $this->whenLoaded('category', fn () => new ArticleCategoryResource($this->category)),
            'published_at' => $this->published_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];

        if ($this->withBody) {
            $data['body'] = $this->body;
            $data['meta'] = app(MetaService::class)->article($this->resource);
            $data['json_ld'] = [
                app(StructuredData::class)->article($this->resource),
            ];
        }

        return $data;
    }
}
