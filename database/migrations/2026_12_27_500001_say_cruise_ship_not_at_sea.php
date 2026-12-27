<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cruise jobs say "Cruise ship" as their place, not "At sea". New listings
 * get the new label from the scrapers; this renames what is already stored:
 * the label on live and raw listings, the label each cruise source is set to
 * give, the cruise hub's tagline, and two sentences of the cruise guide (the
 * seeder leaves a guide that is already written alone).
 */
return new class extends Migration
{
    private const OLD = 'At sea';

    private const NEW = 'Cruise ship';

    private const GUIDE = [
        'Thousands of crew from southern Africa are at sea at any time.' => 'Thousands of crew from southern Africa are working on cruise ships at any time.',
        'People who do well at sea are those' => 'People who do well on a cruise ship are those',
    ];

    public function up(): void
    {
        $this->rename(self::OLD, self::NEW, 'Work at sea', 'Work on a cruise ship');
        $this->reword(self::GUIDE);
    }

    public function down(): void
    {
        $this->rename(self::NEW, self::OLD, 'Work on a cruise ship', 'Work at sea');
        $this->reword(array_flip(self::GUIDE));
    }

    /** @param  array<string, string>  $sentences */
    private function reword(array $sentences): void
    {
        if (! Schema::hasTable('articles')) {
            return;
        }

        foreach (DB::table('articles')->where('slug', 'cruise-ship-jobs-zimbabweans-guide')->get(['id', 'body']) as $guide) {
            $body = strtr((string) $guide->body, $sentences);

            if ($body !== (string) $guide->body) {
                DB::table('articles')->where('id', $guide->id)->update(['body' => $body]);
            }
        }
    }

    private function rename(string $from, string $to, string $taglineFrom, string $taglineTo): void
    {
        DB::table('job_listings')->where('location_label', $from)->update(['location_label' => $to]);
        DB::table('raw_listings')->where('location', $from)->update(['location' => $to]);
        DB::table('hubs')->where('slug', 'cruise-ship')->where('tagline', $taglineFrom)->update(['tagline' => $taglineTo]);

        // A source's settings are one JSON value: read, change the one key, write back.
        foreach (DB::table('sources')->whereNotNull('config')->get(['id', 'config']) as $source) {
            $config = json_decode((string) $source->config, true);

            if (is_array($config) && ($config['location'] ?? null) === $from) {
                $config['location'] = $to;
                DB::table('sources')->where('id', $source->id)->update(['config' => json_encode($config)]);
            }
        }
    }
};
