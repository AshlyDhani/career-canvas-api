<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stream A2 — Aggregation (docs/BACKEND_PLAN.md §5, docs/AGGREGATION.md).
 *
 * The source registry: every site/feed we ingest from. Seeded from the
 * blueprint §6 list by Database\Seeders\SourceSeeder. A2 OWNS this table.
 * Attribution written onto job_listings comes from `name` / `website_url`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sources', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();               // vacancymail
            $table->string('name');                         // VacancyMail

            // Which hub promoted listings default to (zimbabwe | cruise-ship | remote).
            $table->string('hub_slug')->default('zimbabwe');

            // Adapter key → which Scraper handles it (rss | html | manual).
            $table->string('adapter')->default('rss');

            $table->string('feed_url')->nullable();         // the URL the scraper fetches
            $table->string('website_url')->nullable();      // homepage, used for attribution display
            $table->string('default_currency', 3)->nullable();

            $table->boolean('is_enabled')->default(true);

            // robots.txt / ToS compliance (documented per source — see docs/AGGREGATION.md §Compliance).
            $table->boolean('robots_allowed')->default(true);
            $table->text('robots_notes')->nullable();
            $table->text('tos_notes')->nullable();

            // Scheduling / last-checked tracking.
            $table->unsignedInteger('fetch_frequency_minutes')->default(360);
            $table->timestamp('last_run_at')->nullable();
            $table->timestamp('last_success_at')->nullable();

            // Adapter-specific knobs (selectors, item path, field map, …).
            $table->json('config')->nullable();

            $table->timestamps();

            $table->index(['is_enabled', 'last_run_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sources');
    }
};
