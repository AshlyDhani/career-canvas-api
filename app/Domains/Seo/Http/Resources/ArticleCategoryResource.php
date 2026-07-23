<?php

namespace App\Domains\Seo\Http\Resources;

use App\Domains\Seo\Models\ArticleCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ArticleCategory
 */
class ArticleCategoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'hub' => $this->hub,
            'article_count' => $this->when(isset($this->articles_count), fn () => (int) $this->articles_count),
        ];
    }
}
