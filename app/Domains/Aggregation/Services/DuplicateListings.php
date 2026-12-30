<?php

namespace App\Domains\Aggregation\Services;

use App\Domains\Admin\Services\PageCache;
use App\Domains\Aggregation\Enums\RawListingStatus;
use App\Domains\Aggregation\Models\Source;
use App\Domains\Aggregation\Support\ListingText;
use App\Domains\Jobs\Enums\JobStatus;
use App\Domains\Jobs\Models\Job;
use App\Domains\Jobs\Support\CompanyName;
use App\Domains\Seo\Models\SeoRedirect;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One vacancy, one listing, however many job boards carry it.
 *
 * The slug's fingerprint (title + company + town, see JobIngestionService)
 * only joins copies that are spelled alike. Boards do not spell alike: one
 * names the employer, the next leaves it out or writes it another way. So
 * before a new listing is made, and in a regular sweep of what is already
 * there, a listing is compared with the others of the same title in its hub:
 *
 *  - Different towns: two vacancies.
 *  - Both name an employer: the same vacancy when the names are one employer
 *    (CompanyName::same), unless the adverts read nothing alike. Two different
 *    employers are two vacancies whatever the adverts say: an agency's
 *    template is the same for every client.
 *  - Either has no employer: the same vacancy only when the adverts
 *    themselves are the same text (most of the shorter is in the longer).
 *
 * The copy that stays is an employer's own post before a collected one, then
 * one collected from the employer's own careers site or portal, then the one that names
 * the employer, then the fuller advert, then the older. A dropped copy's
 * address forwards to the one kept.
 */
class DuplicateListings
{
    /** Share of the shorter advert found in the longer for two adverts to be one text. */
    public const SAME_WORDING = 0.6;

    /** Below this, two adverts from one employer under one title are different jobs. */
    public const OTHER_WORDING = 0.25;

    /** How far back a listing can be the first copy of a new one. */
    private const DAYS = 90;

    /** @var array<int, array<string, list<int>>> hub id => title key => listing ids */
    private array $titles = [];

    /** @var array<string, true>|null */
    private ?array $employerSites = null;

    public function __construct(private readonly PageCache $pages) {}

    /** Start from what the database holds now (a run of a source calls this first). */
    public function forget(): void
    {
        $this->titles = [];
        $this->employerSites = null;
    }

    /**
     * The listing already on the site that a newly collected one repeats, or null.
     */
    public function twinOf(int $hubId, ?string $title, ?string $company, ?string $location, ?string $description): ?Job
    {
        $ids = $this->titlesIn($hubId)[ListingText::titleKey($title)] ?? [];

        if ($ids === []) {
            return null;
        }

        $new = ['company' => $company, 'place' => ListingText::placeKey($location), 'runs' => ListingText::runs($description)];

        return $this->best(Job::query()->whereIn('id', $ids)->with('company:id,name')->get())
            ->first(fn (Job $job) => self::sameVacancy($new, self::facts($job)));
    }

    /** A listing just made: the next copy of it in this run must find it. */
    public function remember(Job $job): void
    {
        if (isset($this->titles[$job->hub_id])) {
            $this->titles[$job->hub_id][ListingText::titleKey($job->title)][] = $job->id;
        }
    }

    /**
     * What a copy knows that the listing does not: blanks are filled, nothing
     * is overwritten. An employer's own post is never touched.
     *
     * @param  array<string, mixed>  $known  column => value
     */
    public function fillGaps(Job $job, array $known): Job
    {
        if ($job->job_post_id !== null) {
            return $job;
        }

        $new = array_filter($known, fn ($value, string $column) => filled($value) && blank($job->getAttribute($column)), ARRAY_FILTER_USE_BOTH);

        if ($new !== []) {
            $job->forceFill($new)->save();
            $job->unsetRelation('company');
            $job->refreshSearchDocument();
        }

        return $job;
    }

    /**
     * Join the copies of one vacancy that are already on the site.
     *
     * @return list<array{title: string, kept: string, dropped: string}>
     */
    public function sweep(bool $dryRun = false): array
    {
        $merged = [];

        $live = Job::query()->where('status', JobStatus::Published->value)->get(['id', 'hub_id', 'title']);

        foreach ($live->groupBy('hub_id') as $inHub) {
            $sameTitle = $inHub->groupBy(fn (Job $job) => ListingText::titleKey($job->title))
                ->filter(fn (Collection $jobs, string $key) => $key !== '' && $jobs->count() > 1);

            foreach ($sameTitle as $jobs) {
                $kept = [];

                foreach ($this->best(Job::query()->whereIn('id', $jobs->pluck('id'))->with('company:id,name')->get()) as $job) {
                    $facts = self::facts($job);
                    // An employer's own post is never the copy that goes.
                    $twin = $job->job_post_id !== null ? null : collect($kept)->first(fn (array $keeper) => self::sameVacancy($keeper['facts'], $facts));

                    if ($twin === null) {
                        $kept[] = ['job' => $job, 'facts' => $facts];

                        continue;
                    }

                    $merged[] = ['title' => (string) $job->title, 'kept' => $twin['job']->slug, 'dropped' => $job->slug];

                    if (! $dryRun) {
                        $this->merge($twin['job'], $job);
                    }
                }
            }
        }

        if (! $dryRun && $merged !== []) {
            $this->forget();
            $this->pages->flush();
        }

        return $merged;
    }

    /**
     * Fold one copy into the other: what only the dropped copy knew is kept,
     * everything that pointed at it points at the one kept, its address
     * forwards there, and it is deleted.
     */
    public function merge(Job $keep, Job $drop): void
    {
        if ($keep->is($drop) || $drop->job_post_id !== null) {
            return;
        }

        DB::transaction(function () use ($keep, $drop) {
            $collected = $keep->job_post_id === null;

            $this->fillGaps($keep, [
                'company_id' => $drop->company_id,
                'location_id' => $drop->location_id,
                'location_label' => $drop->location_label,
                'employment_type' => $drop->getRawOriginal('employment_type'),
                'salary_display' => $drop->salary_display,
                'flyer_url' => $drop->flyer_url,
            ]);

            if ($collected && $drop->is_featured && ! $keep->is_featured) {
                $keep->forceFill(['is_featured' => true])->save();
            }

            // The sources' own records: their copy is now the one kept, so the
            // next visit to the source finds it there and makes nothing new.
            if (Schema::hasTable('raw_listings')) {
                DB::table('raw_listings')->where('job_listing_id', $drop->id)->update([
                    'job_listing_id' => $collected ? $keep->id : null,
                    'status' => RawListingStatus::Duplicate->value,
                    'updated_at' => now(),
                ]);
            }

            if (Schema::hasTable('saved_jobs')) {
                $already = DB::table('saved_jobs')->where('job_source', 'listing')->where('job_id', $keep->id)->pluck('user_id');
                DB::table('saved_jobs')->where('job_source', 'listing')->where('job_id', $drop->id)->whereIn('user_id', $already)->delete();
                DB::table('saved_jobs')->where('job_source', 'listing')->where('job_id', $drop->id)->update(['job_id' => $keep->id]);
            }

            if (Schema::hasTable('applications_tracker')) {
                DB::table('applications_tracker')->where('job_source', 'listing')->where('job_id', $drop->id)->update(['job_id' => $keep->id]);
            }

            if (Schema::hasTable('job_reports')) {
                DB::table('job_reports')->where('job_type', 'listing')->where('job_id', $drop->id)->update(['job_id' => $keep->id]);
            }

            if (Schema::hasTable('featured_placements')) {
                DB::table('featured_placements')->where('placeable_type', 'job_listing')->where('placeable_id', $drop->id)->update(['placeable_id' => $keep->id]);
            }

            // A post already made about the dropped copy counts for the one
            // kept, so the vacancy is not posted twice. The rest go with it.
            if (Schema::hasTable('social_posts')) {
                $posted = DB::table('social_posts')->where('job_id', $keep->id)->pluck('platform');
                DB::table('social_posts')->where('job_id', $drop->id)->whereNotIn('platform', $posted)->update(['job_id' => $keep->id]);
            }

            $this->forward($drop->slug, $keep->slug);

            $drop->delete();
        });
    }

    /** A listing made at an address that used to forward elsewhere: the address is its own again. */
    public function reclaim(string $slug): void
    {
        if (strlen('/jobs/'.$slug) <= 255 && Schema::hasTable('seo_redirects')) {
            SeoRedirect::query()->where('from_path', SeoRedirect::keyFor('/jobs/'.$slug))->get()->each->delete();
        }
    }

    /** Send the dropped copy's address, and anything already forwarding to it, to the one kept. */
    private function forward(string $from, string $to): void
    {
        if (! Schema::hasTable('seo_redirects')) {
            return;
        }

        SeoRedirect::query()->where('to_url', '/jobs/'.$from)->get()->each->update(['to_url' => '/jobs/'.$to]);
        // The kept copy's own address must never forward anywhere.
        $this->reclaim($to);

        if (strlen('/jobs/'.$from) <= 255) {
            SeoRedirect::updateOrCreate(
                ['from_path' => SeoRedirect::keyFor('/jobs/'.$from)],
                ['to_url' => '/jobs/'.$to, 'status_code' => 301, 'is_active' => true, 'note' => 'The same vacancy from another source, joined into one listing'],
            );
        }
    }

    /**
     * @param  array{company: ?string, place: string, runs: array<string, true>}  $one
     * @param  array{company: ?string, place: string, runs: array<string, true>}  $other
     */
    public static function sameVacancy(array $one, array $other): bool
    {
        if ($one['place'] !== '' && $other['place'] !== '' && $one['place'] !== $other['place']) {
            return false;
        }

        $shared = ListingText::shared($one['runs'], $other['runs']);

        if (filled($one['company']) && filled($other['company'])) {
            return CompanyName::same($one['company'], $other['company']) && ($shared === null || $shared >= self::OTHER_WORDING);
        }

        return $shared !== null && $shared >= self::SAME_WORDING;
    }

    /** @return array{company: ?string, place: string, runs: array<string, true>} */
    private static function facts(Job $job): array
    {
        return [
            'company' => $job->company?->name,
            'place' => ListingText::placeKey($job->location_label),
            'runs' => ListingText::runs($job->description),
        ];
    }

    /**
     * The copy to keep first: an employer's own post, then one collected from
     * the employer's own careers site, then one that names the employer, then
     * the fuller advert, then the older.
     *
     * @param  Collection<int, Job>  $jobs
     * @return Collection<int, Job>
     */
    private function best(Collection $jobs): Collection
    {
        $own = $this->employerSites();
        $rank = fn (Job $job) => [$job->job_post_id !== null, isset($own[(string) $job->source_name]), $job->company_id !== null, strlen((string) $job->description), -$job->id];

        return $jobs->sort(fn (Job $a, Job $b) => $rank($b) <=> $rank($a))->values();
    }

    /**
     * The sources that are the employer's own: a careers site
     * (`config.employer_site`) or a government portal (`config.public_sector`), by name.
     *
     * @return array<string, true>
     */
    private function employerSites(): array
    {
        return $this->employerSites ??= Source::query()->get(['name', 'config'])
            ->filter(fn (Source $source) => ! empty(((array) $source->config)['employer_site']) || ! empty(((array) $source->config)['public_sector']))
            ->mapWithKeys(fn (Source $source) => [(string) $source->name => true])->all();
    }

    /**
     * The titles of the hub's recent listings that are open, or were taken
     * down by hand (a copy from another source must not bring those back).
     *
     * @return array<string, list<int>>
     */
    private function titlesIn(int $hubId): array
    {
        if (isset($this->titles[$hubId])) {
            return $this->titles[$hubId];
        }

        $titles = [];
        $since = Carbon::now()->subDays(self::DAYS);

        Job::query()->where('hub_id', $hubId)
            ->whereIn('status', [JobStatus::Published->value, JobStatus::Closed->value])
            ->where(fn ($q) => $q->whereNull('published_at')->orWhere('published_at', '>=', $since))
            ->orderBy('id')
            ->get(['id', 'title'])
            ->each(function (Job $job) use (&$titles) {
                $titles[ListingText::titleKey($job->title)][] = $job->id;
            });

        return $this->titles[$hubId] = $titles;
    }
}
