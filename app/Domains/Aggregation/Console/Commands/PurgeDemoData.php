<?php

namespace App\Domains\Aggregation\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Remove development/demo content so the public site only ever shows real data.
 *
 * "Demo" is defined narrowly and explicitly, never by guesswork:
 *   - listings that were NOT scraped (no raw_listings link) and NOT posted by an
 *     employer (no job_post_id): these are the old seeded fixtures;
 *   - the @semitaprint.co.zw demo candidate/employer accounts (never the admin)
 *     with their profiles, posts and applications;
 *   - companies left with no listings and no employer profile.
 *
 * Dry run by default; pass --force to delete.
 */
class PurgeDemoData extends Command
{
    protected $signature = 'data:purge-demo {--force : Actually delete (default is a dry run)}';

    protected $description = 'Delete seeded demo listings, demo accounts and orphaned companies';

    public function handle(): int
    {
        $scrapedIds = DB::table('raw_listings')->whereNotNull('job_listing_id')->select('job_listing_id');

        $demoListings = DB::table('job_listings')
            ->whereNull('job_post_id')
            ->whereNotIn('id', $scrapedIds);

        $demoUsers = DB::table('users')
            ->where('email', 'like', '%@semitaprint.co.zw')
            ->whereIn('role', ['candidate', 'employer']);

        $this->line('Demo listings:  '.(clone $demoListings)->count());
        $this->line('Demo accounts:  '.(clone $demoUsers)->count());

        if (! $this->option('force')) {
            $this->warn('Dry run. Re-run with --force to delete.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($demoListings, $demoUsers) {
            $userIds = (clone $demoUsers)->pluck('id');
            $profileIds = DB::table('employer_profiles')->whereIn('user_id', $userIds)->pluck('id');

            $postIds = DB::table('job_posts')->whereIn('employer_profile_id', $profileIds)->pluck('id');
            // Listings promoted from a demo employer's posts go with them.
            DB::table('job_listings')->whereIn('job_post_id', $postIds)->delete();

            DB::table('job_listings')->whereIn('id', (clone $demoListings)->select('id'))->delete();

            // Child rows first where the schema does not cascade.
            foreach (['job_post_applications', 'job_post_screening_questions'] as $table) {
                if (DB::getSchemaBuilder()->hasTable($table)) {
                    $col = DB::getSchemaBuilder()->hasColumn($table, 'job_post_id') ? 'job_post_id' : null;
                    if ($col) {
                        DB::table($table)->whereIn($col, $postIds)->delete();
                    }
                }
            }
            DB::table('job_posts')->whereIn('id', $postIds)->delete();
            DB::table('employer_profiles')->whereIn('id', $profileIds)->delete();
            DB::table('users')->whereIn('id', $userIds)->delete();

            DB::table('companies')
                ->whereNotIn('id', DB::table('job_listings')->whereNotNull('company_id')->select('company_id'))
                ->delete();
        });

        $this->info('Demo data removed.');

        return self::SUCCESS;
    }
}
