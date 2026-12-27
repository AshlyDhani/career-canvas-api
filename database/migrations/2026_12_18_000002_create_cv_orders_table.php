<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paid CV-writing orders, settled through Paynow. Guest checkout: the buyer is
 * identified by name/email, not a user account, and looks the order up by the
 * unguessable `public_token` (used in the Paynow return URL).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cv_orders', function (Blueprint $table) {
            $table->id();
            $table->string('public_token', 64)->unique();
            $table->string('name');
            $table->string('email');
            $table->string('phone', 32)->nullable();
            $table->string('package');                    // starter|professional|executive
            $table->unsignedInteger('amount');            // minor units
            $table->string('currency', 3)->default('USD');
            $table->string('payment_method');             // web|ecocash|onemoney|innbucks
            $table->string('status')->default('pending'); // pending|paid|failed
            $table->string('paynow_reference')->nullable();
            $table->text('paynow_poll_url')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index('email');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cv_orders');
    }
};
