<?php

use App\Domains\Admin\Support\StarterPromotions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Two things for the partner promotions:
 *
 * `not_positions` lists positions a promotion is kept out of, for an advert
 * whose shape sits badly in one place. Unicaf's posters are landscape and too
 * tall under the home page's hero, so the ones already installed are kept out
 * of that position.
 *
 * The Trip.com search boxes get Trip.com's own poster (its photo and logo),
 * shown in the widget's place while it loads and where a browser blocks it.
 * Only where no picture has been set for them yet.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promotions', function (Blueprint $table) {
            $table->json('not_positions')->nullable();
        });

        DB::table('promotions')->where('partner', 'Unicaf')->whereNull('not_positions')
            ->update(['not_positions' => json_encode(StarterPromotions::UNICAF_NOT_IN)]);

        foreach (StarterPromotions::TRIP_POSTERS as $code => [$wide, $narrow]) {
            DB::table('promotions')->where('code', $code)->where('kind', 'widget')->whereNull('image_path')
                ->update(['image_path' => $wide, 'narrow_image_path' => $narrow]);
        }
    }

    public function down(): void
    {
        foreach (StarterPromotions::TRIP_POSTERS as $code => [$wide]) {
            DB::table('promotions')->where('code', $code)->where('kind', 'widget')->where('image_path', $wide)
                ->update(['image_path' => null, 'narrow_image_path' => null]);
        }

        Schema::table('promotions', function (Blueprint $table) {
            $table->dropColumn('not_positions');
        });
    }
};
