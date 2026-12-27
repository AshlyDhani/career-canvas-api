<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| An admin can file a listing under a category by hand. This flag keeps that
| choice when the classifier runs again (jobs:recategorize, re-ingestion and
| employer post syndication all skip a locked listing's category).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_listings', function (Blueprint $table) {
            $table->boolean('category_locked')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('job_listings', function (Blueprint $table) {
            $table->dropColumn('category_locked');
        });
    }
};
