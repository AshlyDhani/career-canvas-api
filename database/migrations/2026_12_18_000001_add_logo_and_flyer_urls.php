<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('logo_url', 1000)->nullable()->after('logo');
        });

        Schema::table('job_listings', function (Blueprint $table) {
            $table->string('flyer_url', 1000)->nullable()->after('apply_url');
        });
    }

    public function down(): void
    {
        Schema::table('companies', fn (Blueprint $t) => $t->dropColumn('logo_url'));
        Schema::table('job_listings', fn (Blueprint $t) => $t->dropColumn('flyer_url'));
    }
};
