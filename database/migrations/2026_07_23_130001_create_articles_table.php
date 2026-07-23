<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stream E owns this table (docs/BACKEND_PLAN.md §5). Blog / guide content that
 * builds the SEO surface and satisfies the AdSense content requirement. Each
 * row emits an Article JSON-LD block and a <url> entry in the article sitemap.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('articles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_category_id')
                ->nullable()
                ->constrained('article_categories')
                ->nullOnDelete();

            $table->string('title');
            $table->string('slug')->unique();
            $table->string('excerpt', 500)->nullable();
            $table->longText('body');

            // Which hub this content serves (zimbabwe|cruise-ship|remote); null = global.
            $table->string('hub')->nullable()->index();

            $table->string('author_name')->default('Editorial Team');
            $table->string('cover_image_url')->nullable();

            // Per-page SEO overrides (fall back to title/excerpt when null).
            $table->string('meta_title')->nullable();
            $table->string('meta_description', 320)->nullable();
            $table->string('og_image_url')->nullable();

            // Publication state + indexability.
            $table->string('status')->default('published'); // draft | published
            $table->boolean('noindex')->default(false);
            $table->timestamp('published_at')->nullable();

            $table->timestamps();

            $table->index(['status', 'published_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('articles');
    }
};
