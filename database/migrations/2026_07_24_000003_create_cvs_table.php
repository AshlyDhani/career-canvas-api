<?php

use App\Domains\Candidate\Enums\CvVisibility;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stream B — cvs (Module 4). A built (not uploaded) CV: a title, a template, a
 * visibility setting, and an ordered set of cv_sections.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cvs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cv_template_id')->constrained('cv_templates')->restrictOnDelete();
            $table->string('title');
            $table->string('visibility')->default(CvVisibility::Hidden->value);
            $table->boolean('is_primary')->default(false);
            $table->timestamps();

            $table->index(['user_id', 'visibility']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cvs');
    }
};
