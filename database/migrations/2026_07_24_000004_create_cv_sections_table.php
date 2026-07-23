<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stream B — cv_sections (Module 4). One step in the CV builder. `content` is a
 * flexible JSON payload whose shape depends on `type` (see CvSectionType).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cv_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cv_id')->constrained('cvs')->cascadeOnDelete();
            $table->string('type');
            $table->string('heading')->nullable();
            $table->json('content')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['cv_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cv_sections');
    }
};
