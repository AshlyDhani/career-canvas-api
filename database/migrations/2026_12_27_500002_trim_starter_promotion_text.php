<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The starter promotions (our own cards and the Trip.com search boxes) are
 * now a headline and a button, with no line of text under it. This takes the
 * text off the ones already installed, and only where it is still the text
 * they were installed with: anything an admin wrote is left alone.
 */
return new class extends Migration
{
    private const INSTALLED = [
        'unistudy-scholarships' => 'Degree programmes in China, India, Cyprus and the UK, with scholarships of up to 100%. Guidance from application to arrival.',
        'unistudy-graduates' => 'See scholarship programmes abroad for students from the SADC region: medicine, engineering, business and more.',
        'semitaprint-branding' => 'Large format printing, business signage, vehicle branding, corporate wear and gifts, with design support for your artwork. Serving Harare and the rest of Zimbabwe.',
        'semitaprint-teams' => 'Corporate wear, pull-up banners, gazebos, branded gifts and stationery, printed with your logo.',
        'trip-flights' => 'Compare fares across hundreds of airlines and book in minutes with Trip.com.',
        'trip-hotels' => 'Compare hotels, lodges and apartments worldwide and book with Trip.com.',
        'trip-flights-tall' => 'Compare fares and book in minutes with Trip.com.',
    ];

    public function up(): void
    {
        foreach (self::INSTALLED as $code => $text) {
            DB::table('promotions')->where('code', $code)->where('body', $text)->update(['body' => null]);
        }
    }

    public function down(): void
    {
        foreach (self::INSTALLED as $code => $text) {
            DB::table('promotions')->where('code', $code)->whereNull('body')->update(['body' => $text]);
        }
    }
};
