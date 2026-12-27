<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Job-alert preferences. A subscriber now has ONE row per (channel, contact,
 * topic) carrying what they want to hear about: hubs, categories and cities
 * (each a list of slugs, null meaning "everything") and how often.
 *
 * Before this a contact could hold one row per hub. Those rows are merged into
 * one here, their hubs gathered into the new `hubs` list. The old `hub` column
 * stays in place, always null, until the code that still reads it is tidied.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscribers', function (Blueprint $table) {
            $table->json('hubs')->nullable();
            $table->json('categories')->nullable();
            $table->json('locations')->nullable();
            $table->string('frequency')->default('weekly');   // daily|weekly
        });

        $this->mergeLegacyRows();

        Schema::table('subscribers', function (Blueprint $table) {
            $table->dropUnique(['channel', 'contact', 'hub', 'topic']);
            $table->unique(['channel', 'contact', 'topic']);
        });
    }

    public function down(): void
    {
        Schema::table('subscribers', function (Blueprint $table) {
            $table->dropUnique(['channel', 'contact', 'topic']);
        });

        // Best effort: a single chosen hub goes back into the old column.
        foreach (DB::table('subscribers')->whereNotNull('hubs')->get(['id', 'hubs']) as $row) {
            $hubs = json_decode((string) $row->hubs, true);
            if (is_array($hubs) && count($hubs) === 1) {
                DB::table('subscribers')->where('id', $row->id)->update(['hub' => $hubs[0]]);
            }
        }

        Schema::table('subscribers', function (Blueprint $table) {
            $table->unique(['channel', 'contact', 'hub', 'topic']);
            $table->dropColumn(['hubs', 'categories', 'locations', 'frequency']);
        });
    }

    /** One row per (channel, contact, topic), keeping every hub the contact had asked for. */
    private function mergeLegacyRows(): void
    {
        $groups = DB::table('subscribers')->orderBy('id')->get()
            ->groupBy(fn ($row) => $row->channel.'|'.$row->contact.'|'.$row->topic);

        foreach ($groups as $rows) {
            // Rows that were switched off do not add hubs to the merged alert.
            $live = $rows->where('is_active', true);
            $source = $live->isNotEmpty() ? $live : $rows;

            // A row with no hub meant "all hubs", which wins over any list.
            $everything = $source->contains(fn ($row) => $row->hub === null);
            $hubs = $everything ? [] : $source->pluck('hub')->unique()->values()->all();

            $keep = $source->first();
            $lastSent = $rows->max('last_sent_at');

            DB::table('subscribers')->where('id', $keep->id)->update([
                'hub' => null,
                'hubs' => $hubs === [] ? null : json_encode($hubs),
                'last_sent_at' => $lastSent,
            ]);

            $others = $rows->pluck('id')->reject(fn ($id) => $id === $keep->id)->all();
            if ($others !== []) {
                DB::table('subscribers')->whereIn('id', $others)->delete();
            }
        }
    }
};
