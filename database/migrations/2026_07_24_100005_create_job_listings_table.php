<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Stream A - Jobs core (docs/BACKEND_PLAN.md §5). The central listing table.
 *
 * TABLE NAME - `job_listings`, not `jobs`: Laravel's Foundation (Session 0)
 * already owns a `jobs` table for the database queue driver
 * (0001_01_01_000002_create_jobs_table.php, QUEUE_CONNECTION=database). Stream A
 * must not collide with or alter another stream's table, so the business
 * listing table is `job_listings` and the Eloquent model is `Job` bound to it.
 * The public API is unaffected - routes are still /api/jobs.
 *
 * Full-text search: on PostgreSQL (dev/CI/prod) a STORED generated `search_vector`
 * tsvector + GIN index powers §5's hub-scoped and global search. On SQLite (the
 * default local test DB) that DDL is skipped and the search service falls back to
 * LIKE over `search_document`. Both drivers keep `search_document` populated.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_listings', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();

            // Relations. hub is required; the rest are nullable so aggregated
            // listings with incomplete data still land.
            $table->foreignId('hub_id')->constrained('hubs')->cascadeOnDelete();
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('locations')->nullOnDelete();

            $table->string('title');
            $table->longText('description')->nullable();

            // Display + filter facets (mirror the frontend FeaturedJob fields).
            $table->string('location_label')->nullable();               // "Harare, Zimbabwe" | "Remote"
            $table->boolean('is_remote')->default(false);
            $table->string('employment_type')->nullable();              // Full-time | Contract | Part-time | Internship
            $table->string('experience_level')->nullable();            // Entry | Mid | Senior | Lead / Staff
            $table->string('work_mode')->nullable();                    // Remote | Hybrid | On-site

            // Salary - structured minor units (docs/API.md §2) + a pre-formatted
            // display string, since aggregated sources often only give a string.
            $table->string('salary_display')->nullable();               // "USD 2,000 – 3,200 / month" | "Competitive"
            $table->unsignedBigInteger('salary_min')->nullable();       // minor units
            $table->unsignedBigInteger('salary_max')->nullable();       // minor units
            $table->char('salary_currency', 3)->nullable();             // ISO-4217
            $table->string('salary_period')->nullable();                // month | year | hour
            $table->boolean('salary_is_competitive')->default(false);

            // Source attribution (Module 10). Stream A defines the columns;
            // Stream A2 (aggregation) writes them via a service A exposes.
            $table->string('source_name')->nullable();
            $table->string('source_url')->nullable();
            $table->string('apply_url')->nullable();

            // Lifecycle.
            $table->string('status')->default('published');             // draft | published | expired | closed
            $table->boolean('is_featured')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->timestamp('deadline_at')->nullable();               // "closing soon" sort

            // Hub-specific - cruise-ship.
            $table->string('cruise_line')->nullable();
            $table->string('cruise_contract_duration')->nullable();
            $table->json('cruise_certifications')->nullable();
            $table->boolean('cruise_zw_eligible')->nullable();

            // Hub-specific - remote.
            $table->string('remote_eligibility_label')->nullable();     // e.g. "Open worldwide", "Africa only"
            $table->string('remote_time_zone')->nullable();
            $table->char('remote_salary_currency', 3)->nullable();

            // Denormalised search haystack (title + company + category + tags +
            // location + description), maintained by the Job model. Fuels the PG
            // tsvector and the SQLite LIKE fallback alike.
            $table->text('search_document')->nullable();

            $table->timestamps();

            $table->index(['hub_id', 'status']);
            $table->index(['category_id', 'status']);
            $table->index(['location_id', 'status']);
            $table->index('published_at');
            $table->index('deadline_at');
            $table->index('is_featured');
        });

        // PostgreSQL-only: tsvector column + GIN index.
        if (DB::connection()->getDriverName() === 'pgsql') {
            $version = (int) DB::selectOne('show server_version_num')->server_version_num;

            if ($version >= 120000) {
                // PG 12+: STORED generated column.
                DB::statement(<<<'SQL'
                    ALTER TABLE job_listings
                    ADD COLUMN search_vector tsvector
                    GENERATED ALWAYS AS (to_tsvector('english', coalesce(search_document, ''))) STORED
                SQL);
            } else {
                // PG < 12 (e.g. 9.6 on shared hosting): no generated columns, so a
                // built-in trigger keeps the same column in sync with search_document.
                DB::statement('ALTER TABLE job_listings ADD COLUMN search_vector tsvector');
                DB::statement(<<<'SQL'
                    CREATE TRIGGER job_listings_search_vector_update
                    BEFORE INSERT OR UPDATE OF search_document ON job_listings
                    FOR EACH ROW EXECUTE PROCEDURE
                    tsvector_update_trigger(search_vector, 'pg_catalog.english', search_document)
                SQL);
            }

            DB::statement('CREATE INDEX job_listings_search_vector_gin ON job_listings USING GIN (search_vector)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('job_listings');
    }
};
