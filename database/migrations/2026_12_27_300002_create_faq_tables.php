<?php

use App\Domains\Web\Support\FaqDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The questions on /faq move from code into the database, so they can be
 * edited in the admin. The tables start with the questions the page already
 * showed, so nothing changes for visitors until someone edits them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('faq_groups', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 80)->unique();
            $table->string('title', 120);
            $table->string('icon', 40)->default('circle-help');
            $table->unsignedInteger('position')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('faqs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('faq_group_id')->constrained('faq_groups')->cascadeOnDelete();
            $table->string('question', 255);
            $table->text('answer');
            $table->unsignedInteger('position')->default(0);
            $table->boolean('is_published')->default(true);
            $table->timestamps();

            $table->index(['faq_group_id', 'position']);
        });

        FaqDefaults::install();
    }

    public function down(): void
    {
        Schema::dropIfExists('faqs');
        Schema::dropIfExists('faq_groups');
    }
};
