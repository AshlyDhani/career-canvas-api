<?php

use App\Domains\Advertising\Support\StarterPackages;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Client advertising: the packages a business can book on /advertise, the
| bookings themselves, and their day-by-day figures. A booking that is paid
| and approved is shown by a row in `promotions` (see App\Domains\Advertising\
| Services\CampaignPlacement); these tables hold everything around it.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ad_packages', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name');
            $table->string('tagline')->nullable();
            $table->text('description')->nullable();               // where it shows, in plain words
            $table->string('kind', 16);                            // image|card (Promotion::KIND_*)
            $table->string('shape', 16);                           // leaderboard|sidebar|native: the positions it goes in
            $table->json('positions')->nullable();                 // keys of AdPositions::POSITIONS; empty = every position of the shape
            $table->json('features')->nullable();                  // bullet points on the price card
            $table->json('prices');                                // days => price in cents
            $table->unsignedSmallInteger('slots')->nullable();     // how many clients may run it at once; null = no limit
            $table->boolean('is_popular')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('position')->default(0);  // order on the page
            $table->timestamps();
        });

        Schema::create('ad_campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('public_token', 64)->unique();          // the only credential for the booking's status page
            $table->unsignedBigInteger('user_id')->index();        // the advertiser's account
            $table->unsignedBigInteger('ad_package_id')->nullable()->index();

            // The package as it was when booked: a later price or name change does not rewrite a sale.
            $table->string('package_code', 40);
            $table->string('package_name');
            $table->string('kind', 16);
            $table->string('shape', 16);
            $table->json('positions')->nullable();

            $table->string('company');
            $table->string('contact_name');
            $table->string('email');
            $table->string('phone', 32)->nullable();

            // The advert itself. Image paths are relative to the public folder, like a promotion's.
            $table->string('target_url', 1000);
            $table->string('headline')->nullable();
            $table->string('body', 500)->nullable();
            $table->string('cta', 60)->nullable();
            $table->string('alt_text')->nullable();
            $table->string('image_path')->nullable();
            $table->unsignedSmallInteger('image_width')->nullable();
            $table->unsignedSmallInteger('image_height')->nullable();
            $table->string('narrow_image_path')->nullable();
            $table->unsignedSmallInteger('narrow_width')->nullable();
            $table->unsignedSmallInteger('narrow_height')->nullable();
            $table->text('notes')->nullable();

            // The run. starts_at and ends_at are set when it goes live.
            $table->unsignedSmallInteger('days');
            $table->date('requested_start')->nullable();           // null = as soon as it is approved
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();

            // Payment.
            $table->unsignedInteger('amount');                     // cents
            $table->string('currency', 3)->default('USD');
            $table->string('payment_method', 16);                  // web|ecocash|onemoney|innbucks|transfer
            $table->string('payment_status', 16)->default('pending'); // pending|paid|failed
            $table->unsignedTinyInteger('payment_attempts')->default(0);
            $table->string('paynow_reference')->nullable();
            $table->string('paynow_poll_url', 1000)->nullable();
            $table->timestamp('paid_at')->nullable();

            // Artwork review.
            $table->string('review_status', 16)->default('pending'); // pending|approved|rejected
            $table->text('review_note')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamp('cancelled_at')->nullable();

            // The promotion showing it, and its figures as last read from there.
            $table->unsignedBigInteger('promotion_id')->nullable()->index();
            $table->unsignedBigInteger('views')->default(0);
            $table->unsignedBigInteger('clicks')->default(0);
            $table->timestamp('ended_notified_at')->nullable();

            $table->timestamps();

            $table->index(['payment_status', 'review_status']);
        });

        Schema::create('ad_campaign_days', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ad_campaign_id');
            $table->date('day');
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('clicks')->default(0);
            $table->timestamps();

            $table->unique(['ad_campaign_id', 'day']);
        });

        // The three starter packages. Tests start from an empty table.
        if (! app()->runningUnitTests()) {
            StarterPackages::install();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_campaign_days');
        Schema::dropIfExists('ad_campaigns');
        Schema::dropIfExists('ad_packages');
    }
};
