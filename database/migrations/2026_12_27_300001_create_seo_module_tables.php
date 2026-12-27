<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| The admin SEO module (docs/SEO.md, "SEO in the admin"):
|
|  seo_pages      what a page says to search engines when an admin wants other
|                 words than the built-in ones (title, description, sharing
|                 image, hidden from search). One row per page address.
|  seo_redirects  old address => new address, so a moved or removed page keeps
|                 its visitors and its ranking.
|  seo_not_found  addresses visitors asked for that do not exist, counted, so
|                 an admin can see which ones are worth a redirect.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seo_pages', function (Blueprint $table) {
            $table->id();
            $table->string('path', 255)->unique();
            $table->string('title', 255)->nullable();
            $table->text('description')->nullable();
            $table->string('image_url', 500)->nullable();
            $table->boolean('noindex')->default(false);
            $table->timestamps();
        });

        Schema::create('seo_redirects', function (Blueprint $table) {
            $table->id();
            $table->string('from_path', 255)->unique();
            $table->string('to_url', 1000)->nullable();
            $table->unsignedSmallInteger('status_code')->default(301);
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('hits')->default(0);
            $table->timestamp('last_hit_at')->nullable();
            $table->string('note', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('seo_not_found', function (Blueprint $table) {
            $table->id();
            $table->string('path', 255)->unique();
            $table->unsignedBigInteger('hits')->default(1);
            $table->string('referrer', 500)->nullable();
            $table->timestamp('last_seen_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_not_found');
        Schema::dropIfExists('seo_redirects');
        Schema::dropIfExists('seo_pages');
    }
};
