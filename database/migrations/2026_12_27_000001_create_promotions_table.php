<?php

use App\Domains\Admin\Support\StarterPromotions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Partner promotions: the site's own, affiliate and client banners, cards and
| widgets that share the ad positions with AdSense (see App\Domains\Admin\
| Services\Promotions). Managed in the admin under Settings, Partner promotions.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promotions', function (Blueprint $table) {
            $table->id();

            // Set only on the starter set the site ships with, so installing it twice adds nothing.
            $table->string('code', 64)->nullable()->unique();
            $table->string('name');
            $table->string('partner', 80)->nullable();             // who it is for: a partner or a client
            $table->string('topic', 60)->nullable();               // what it is about: a page mixes topics
            $table->string('kind', 16)->default('card');           // image|card|widget
            $table->boolean('is_affiliate')->default(true);        // paid or affiliate link: marked sponsored, clicks counted
            $table->boolean('is_active')->default(true);
            $table->boolean('is_booked')->default(false);          // a client's paid placement: takes its positions outright
            $table->unsignedSmallInteger('weight')->default(1);    // share of views against the others that fit

            // What it shows. Paths are relative to the public folder.
            $table->string('image_path')->nullable();
            $table->string('narrow_image_path')->nullable();       // image kind: shown where the position is too narrow for the wide one
            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();
            $table->unsignedSmallInteger('narrow_width')->nullable();
            $table->unsignedSmallInteger('narrow_height')->nullable();
            $table->string('alt_text')->nullable();
            $table->string('icon', 40)->nullable();                // card kind with no image
            $table->string('theme', 20)->nullable();               // background of a card drawn as a poster (Promotion::THEMES)
            $table->string('headline')->nullable();
            $table->string('body', 500)->nullable();
            $table->string('cta', 60)->nullable();
            $table->string('target_url', 1000)->nullable();
            $table->string('embed_url', 1000)->nullable();         // widget kind: the page shown in an iframe
            $table->string('narrow_embed_url', 1000)->nullable();

            // Where it shows. An empty list means "no limit", except shapes:
            // left empty, a banner or widget is placed by its size.
            $table->json('shapes')->nullable();                    // leaderboard|sidebar|native
            $table->json('positions')->nullable();                 // keys of AdPositions::POSITIONS
            $table->json('hubs')->nullable();
            $table->json('categories')->nullable();

            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedBigInteger('views')->default(0);       // times it scrolled into view
            $table->unsignedBigInteger('clicks')->default(0);

            $table->timestamps();

            $table->index('is_active');
        });

        // The starter set: the scholarship site, Unicaf, InterServer and the
        // Trip.com search boxes. Tests start from an empty table.
        if (! app()->runningUnitTests()) {
            StarterPromotions::install();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('promotions');
    }
};
