<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stream C — Employer. Per-job screening questions answered at application time.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('screening_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_post_id')->constrained()->cascadeOnDelete();

            $table->string('question');
            $table->string('type')->default('text');          // text|boolean|choice
            $table->json('options')->nullable();              // choices when type=choice
            $table->boolean('is_required')->default(false);
            $table->unsignedInteger('position')->default(0);

            $table->timestamps();

            $table->index(['job_post_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('screening_questions');
    }
};
