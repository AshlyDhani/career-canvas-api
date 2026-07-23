<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stream D — Monetization (Module 10). Banner / AdSense slot configuration.
 *
 * Admin-managed ad inventory. A `slot` is a named position the frontend renders
 * (e.g. home_top, jobs_sidebar, article_inline). Each row is either an AdSense
 * unit (client + slot ids) or a self-served banner/house ad (image + target).
 * `hub` lets inventory be segmented per hub; a null hub is global.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ad_placements', function (Blueprint $table) {
            $table->id();

            $table->string('slot');                            // home_top|jobs_sidebar|article_inline|…
            $table->string('type')->default('adsense');        // adsense|banner|house
            $table->string('hub')->nullable();                 // zimbabwe|cruise-ship|remote (null = global)

            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('position')->default(0);   // ordering within a slot

            // AdSense units.
            $table->string('adsense_client')->nullable();      // ca-pub-…
            $table->string('adsense_slot')->nullable();

            // Self-served banner / house ads.
            $table->string('image_path')->nullable();
            $table->string('target_url')->nullable();
            $table->string('alt_text')->nullable();

            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();

            $table->timestamps();

            $table->index(['slot', 'is_active']);
            $table->index(['hub', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_placements');
    }
};
