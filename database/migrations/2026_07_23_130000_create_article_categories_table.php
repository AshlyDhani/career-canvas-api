<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stream E owns this table (docs/BACKEND_PLAN.md §5). Topical groupings for
 * blog content — "CV & Careers", "Cruise Ship Jobs", "Remote Work", etc.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('article_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('description')->nullable();
            // Optional hub affinity (zimbabwe|cruise-ship|remote); null = cross-hub.
            $table->string('hub')->nullable()->index();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('article_categories');
    }
};
