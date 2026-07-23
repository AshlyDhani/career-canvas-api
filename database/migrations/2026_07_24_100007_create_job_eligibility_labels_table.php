<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stream A — Jobs core (docs/BACKEND_PLAN.md §5).
 *
 * Who a listing is open to — e.g. "Open to Zimbabweans", "Work permit provided",
 * "EU work authorisation required". Child rows of a job (hasMany). Stream E maps
 * these to schema.org JobPosting.applicantLocationRequirements for JSON-LD, so
 * each row keeps an optional stable `code` alongside the human label.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_eligibility_labels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_listing_id')->constrained('job_listings')->cascadeOnDelete();
            $table->string('label');
            $table->string('code')->nullable();   // stable slug, e.g. "zw-citizen"
            $table->timestamps();

            $table->unique(['job_listing_id', 'label']);
            $table->index('code');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_eligibility_labels');
    }
};
