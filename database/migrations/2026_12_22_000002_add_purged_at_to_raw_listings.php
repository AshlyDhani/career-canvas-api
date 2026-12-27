<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tombstone for purged listings. When `jobs:purge-expired` deletes a listing
 * that closed more than 90 days ago, its raw_listings rows stay behind with
 * status `purged` and this timestamp, so a source that still shows the old
 * advert cannot bring it back as a new job (see SourceIngestor).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('raw_listings', function (Blueprint $table) {
            $table->timestamp('purged_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('raw_listings', function (Blueprint $table) {
            $table->dropColumn('purged_at');
        });
    }
};
