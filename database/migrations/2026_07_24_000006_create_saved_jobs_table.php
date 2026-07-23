<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stream B — saved_jobs (Module 5, "saved/recently-viewed by hub").
 *
 * `job_id` is a plain unsigned bigint with NO foreign key: the `jobs` table is
 * owned by Stream A and is not present in this stream's schema (docs/BACKEND_PLAN.md
 * §3). A denormalised snapshot lets the "saved" list render even before Stream A
 * merges, and survives a job being expired/removed upstream.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('job_id');
            $table->string('hub');

            // Lightweight snapshot (Stream A owns the canonical job record).
            $table->string('job_title')->nullable();
            $table->string('company_name')->nullable();
            $table->string('location')->nullable();

            $table->timestamps();

            $table->unique(['user_id', 'job_id']);
            $table->index(['user_id', 'hub']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_jobs');
    }
};
