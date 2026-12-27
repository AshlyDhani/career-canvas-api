<?php

use App\Domains\Jobs\Enums\ApplyMethod;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Apply routing for listings - what "Apply Now" should actually do.
 *
 * Before this, a listing carried only `apply_url`, so a job whose source gave
 * emailed application instructions (the norm for Zimbabwean listings) had a
 * dead Apply button, and a direct employer post could not be applied to
 * in-platform at all because nothing connected `job_listings` to `job_posts`.
 *
 *  - `job_post_id`             - set when this listing IS a direct employer post,
 *                                syndicated into the public feed. Unique: one
 *                                listing per post.
 *  - `apply_method`            - internal | instructions | external | none.
 *  - `application_instructions`- the "How to Apply" block, extracted at ingest.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_listings', function (Blueprint $table) {
            $table->foreignId('job_post_id')
                ->nullable()
                ->after('company_id')
                ->constrained('job_posts')
                ->nullOnDelete();

            $table->string('apply_method')
                ->default(ApplyMethod::External->value)
                ->after('apply_url');

            $table->text('application_instructions')->nullable()->after('apply_method');

            // One public listing per employer post - the syndication service
            // relies on this to upsert rather than duplicate.
            $table->unique('job_post_id');
            $table->index('apply_method');
        });
    }

    public function down(): void
    {
        Schema::table('job_listings', function (Blueprint $table) {
            $table->dropUnique(['job_post_id']);
            $table->dropIndex(['apply_method']);
            $table->dropConstrainedForeignId('job_post_id');
            $table->dropColumn(['apply_method', 'application_instructions']);
        });
    }
};
