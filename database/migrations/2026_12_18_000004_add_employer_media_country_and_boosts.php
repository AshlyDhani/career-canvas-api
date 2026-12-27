<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Employer dashboard upgrade: company logo + country, job country + flyer, and
 * paid job boosts settled through Paynow.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employer_profiles', function (Blueprint $table) {
            $table->string('logo_url', 1000)->nullable()->after('logo_path');
            $table->string('country', 100)->nullable()->after('location');
        });

        Schema::table('job_posts', function (Blueprint $table) {
            $table->string('country', 100)->nullable()->after('location');
            $table->string('flyer_url', 1000)->nullable()->after('apply_url');
        });

        Schema::create('job_boosts', function (Blueprint $table) {
            $table->id();
            $table->string('public_token', 64)->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('job_post_id');        // by value; job_posts is Stream C's
            $table->string('tier');                           // featured|sponsored
            $table->unsignedInteger('amount');                // minor units
            $table->string('currency', 3)->default('USD');
            $table->string('payment_method');                 // web|ecocash|onemoney|innbucks
            $table->string('status')->default('pending');     // pending|paid|failed
            $table->string('paynow_reference')->nullable();
            $table->text('paynow_poll_url')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['job_post_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_boosts');
        Schema::table('job_posts', fn (Blueprint $t) => $t->dropColumn(['country', 'flyer_url']));
        Schema::table('employer_profiles', fn (Blueprint $t) => $t->dropColumn(['logo_url', 'country']));
    }
};
