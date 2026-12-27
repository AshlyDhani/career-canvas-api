<?php

use App\Domains\Jobs\Services\CategoryAssigner;
use App\Domains\Jobs\Support\CategoryTaxonomy;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Categories become a fixed list (CategoryTaxonomy). Until now every source
 * label created its own row, which left dozens of near-duplicates ("Accounting
 * & Finance", "Accountancy / Finance", "Finance & Accounting"...).
 *
 *  1. `job_listings.source_category` keeps the label the source gave a posting,
 *     so it stays available as evidence when listings are re-filed later.
 *  2. The fixed categories are written, every listing is re-filed under one of
 *     them, and all other category rows are deleted.
 *  3. Free-text categories on employer posts and saved job alerts are renamed
 *     to their taxonomy name where one is recognisable.
 *
 * Re-runnable at any time with `php artisan jobs:recategorize`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('job_listings', 'source_category')) {
            Schema::table('job_listings', function (Blueprint $table) {
                $table->string('source_category')->nullable();
            });
        }

        // Portable on PostgreSQL 9.6+ and SQLite alike (no UPDATE ... FROM).
        DB::statement(
            'update job_listings set source_category = (select name from categories where categories.id = job_listings.category_id) '
            .'where category_id is not null and source_category is null'
        );

        $assigner = app(CategoryAssigner::class);
        $assigner->syncTaxonomy();
        $assigner->recategorize();
        $assigner->pruneLegacy();

        $this->renameFreeTextCategories();
    }

    public function down(): void
    {
        // The merged categories cannot be split back apart; only the column goes.
        Schema::table('job_listings', function (Blueprint $table) {
            $table->dropColumn('source_category');
        });
    }

    private function renameFreeTextCategories(): void
    {
        if (Schema::hasTable('job_posts')) {
            foreach (DB::table('job_posts')->whereNotNull('category')->distinct()->pluck('category') as $label) {
                $name = CategoryTaxonomy::nameFor($label);
                if ($name !== null && $name !== $label) {
                    DB::table('job_posts')->where('category', $label)->update(['category' => $name]);
                }
            }
        }

        if (Schema::hasTable('job_alerts')) {
            foreach (DB::table('job_alerts')->whereNotNull('filters')->get(['id', 'filters']) as $alert) {
                $filters = json_decode((string) $alert->filters, true);
                if (! is_array($filters) || ! isset($filters['category'])) {
                    continue;
                }

                $rename = fn ($label) => is_string($label) ? (CategoryTaxonomy::nameFor($label) ?? $label) : $label;
                $renamed = is_array($filters['category'])
                    ? array_values(array_unique(array_map($rename, $filters['category'])))
                    : $rename($filters['category']);

                if ($renamed !== $filters['category']) {
                    $filters['category'] = $renamed;
                    DB::table('job_alerts')->where('id', $alert->id)->update(['filters' => json_encode($filters)]);
                }
            }
        }
    }
};
