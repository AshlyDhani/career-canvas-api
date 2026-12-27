<?php

use App\Domains\Admin\Support\StarterPromotions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A card that takes turns through its three looks says a different headline
 * each time. `more_headlines` holds the ones after the main headline, and our
 * own cards that are already installed get theirs, where none is set yet.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promotions', function (Blueprint $table) {
            $table->json('more_headlines')->nullable();
        });

        foreach (StarterPromotions::MORE_HEADLINES as $code => $headlines) {
            DB::table('promotions')->where('code', $code)->whereNull('more_headlines')
                ->update(['more_headlines' => json_encode($headlines)]);
        }
    }

    public function down(): void
    {
        Schema::table('promotions', function (Blueprint $table) {
            $table->dropColumn('more_headlines');
        });
    }
};
