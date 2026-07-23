<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stream C — Employer. Direct employer job posts (distinct from Stream A's
 * aggregated `jobs`). Lifecycle: draft → pending → live → closed/expired,
 * with admin approval and featured upgrade (BACKEND_PLAN §5).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employer_profile_id')->constrained()->cascadeOnDelete();

            $table->string('title');
            $table->string('slug')->unique();
            $table->text('description');

            $table->string('location')->nullable();
            $table->string('employment_type')->nullable();    // full_time|part_time|contract|internship|temporary
            $table->string('level')->nullable();              // entry|mid|senior|lead|executive
            $table->string('mode')->nullable();               // onsite|remote|hybrid
            $table->string('category')->nullable();
            $table->string('hub')->nullable();                // zimbabwe|cruise-ship|remote (string, not FK to A)

            // Money as integer minor units + ISO-4217 currency (docs/API.md §2).
            $table->unsignedInteger('salary_min')->nullable();
            $table->unsignedInteger('salary_max')->nullable();
            $table->string('salary_currency', 3)->nullable();
            $table->string('salary_period')->nullable();      // year|month|week|day|hour

            $table->string('apply_url')->nullable();          // optional external apply link

            $table->string('status')->default('draft');       // draft|pending|live|closed|expired
            $table->boolean('is_featured')->default(false);

            $table->timestamp('approved_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('expires_at')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'published_at']);
            $table->index('hub');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_posts');
    }
};
