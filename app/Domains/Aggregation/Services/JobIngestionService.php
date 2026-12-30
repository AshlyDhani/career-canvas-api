<?php

namespace App\Domains\Aggregation\Services;

use App\Domains\Aggregation\Models\Source;
use App\Domains\Aggregation\Support\CompanyNameExtractor;
use App\Domains\Aggregation\Support\NormalizedListing;
use App\Domains\Jobs\Enums\EmploymentType;
use App\Domains\Jobs\Enums\JobStatus;
use App\Domains\Jobs\Enums\WorkMode;
use App\Domains\Jobs\Models\Company;
use App\Domains\Jobs\Models\Hub;
use App\Domains\Jobs\Models\Job;
use App\Domains\Jobs\Models\Location;
use App\Domains\Jobs\Services\CategoryAssigner;
use App\Domains\Jobs\Support\CompanyName;
use App\Domains\Jobs\Support\PublicSector;
use App\Support\SafeHtml;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * The single integration seam between Stream A2 (Aggregation) and Stream A
 * (Jobs core). ALL writes into `job_listings` funnel through here.
 *
 * Stream A owns the `job_listings` table and the `Job` model; A2 must not alter
 * either (docs/BACKEND_PLAN.md §3, §5). A shipped no dedicated ingest service,
 * so this class treats A's PUBLIC model API as the contract: the model's
 * `$fillable`, its hub/company/category/location relations, and
 * `refreshSearchDocument()`. If Stream A later publishes a formal ingestion
 * service/contract, swap the body of upsert() to call it - nothing else in A2
 * touches `job_listings`.
 *
 * Dedup & write-confinement: the promoted slug carries an `-agg-<fp>` suffix
 * derived from the title+company+location fingerprint. That guarantees two
 * properties at once - identical listings seen across sources collapse onto one
 * row (dedup), and A2 can NEVER overwrite a Direct/employer-posted listing,
 * because those slugs never carry the suffix. A2 only ever creates or updates
 * rows it created.
 *
 * Sources do not spell alike, so the fingerprint alone lets one vacancy in
 * twice: one board names the employer, the next does not. Before a new row is
 * made the listing is therefore compared with the ones already there
 * (DuplicateListings). A copy makes no row: it only fills in what the first
 * one was missing, such as the employer's name.
 */
class JobIngestionService
{
    public function __construct(
        private readonly CategoryAssigner $categories,
        private readonly DuplicateListings $duplicates,
        private readonly KnownEmployers $employers,
    ) {}

    /**
     * Create or update a job_listing from a normalized item + its source.
     * `duplicate` says the item is another source's copy of a listing already
     * on the site: `job` is then that listing, and no row was made for the copy.
     *
     * @return array{job: Job, created: bool, duplicate: bool}
     */
    public function upsert(Source $source, NormalizedListing $listing): array
    {
        $hub = $this->resolveHub($source->hub_slug);
        // The address this listing has if it came in before names were tidied.
        $oldSlug = $this->slugFor($listing, $listing->fingerprint());
        // Sources send names escaped ("Baker&#039;s Inn"): they are stored as text.
        $listing = $listing->with([
            'title' => SafeHtml::line($listing->title),
            'company' => filled($listing->company) ? SafeHtml::line($listing->company) : null,
            'location' => filled($listing->location) ? SafeHtml::line($listing->location) : null,
        ]);
        // A job board is the SOURCE of a listing, never its employer. An employer's
        // own careers site (`config.employer_site`) is both, so its name stays.
        $employerSite = (bool) (((array) $source->config)['employer_site'] ?? false);
        $companyName = ! $employerSite && strcasecmp(trim((string) $listing->company), $source->name) === 0
            ? null
            : $listing->company;

        // No employer from the source: read it from the posting's own text when it
        // names one outright (never guessed for anonymous "our client" adverts).
        if (blank($companyName)) {
            $companyName = CompanyNameExtractor::extract($listing->title, $listing->description, $source->hub_slug, $source->name);
        }

        // Still none: an employer already on the site whose name heads the advert.
        $company = blank($companyName)
            ? $this->employers->heading($listing->description, $source->name)
            : $this->resolveCompany($companyName, $listing->logoUrl);

        // A government portal or council site (`config.public_sector`): its
        // employers are filed as public sector, which gives one without a logo
        // the coat of arms. An industry someone already set is left alone.
        if ($company !== null && blank($company->industry) && ! empty(((array) $source->config)['public_sector'])) {
            $company->forceFill(['industry' => PublicSector::INDUSTRY])->save();
        }
        // Never a category of the source's making: the posting is read and filed
        // under the fixed list (CategoryTaxonomy). The source's label is evidence.
        $category = $this->categories->classify($listing->title, $listing->category, $listing->description, $source->hub_slug);
        $location = $this->resolveLocation($listing->location);

        $fingerprint = $listing->fingerprint();
        $slug = $this->slugFor($listing, $fingerprint);

        $existing = Job::where('slug', $slug)->first() ?? ($oldSlug !== $slug ? Job::where('slug', $oldSlug)->first() : null);
        $slug = $existing?->slug ?? $slug;
        $created = $existing === null;

        if ($created) {
            $twin = $this->duplicates->twinOf($hub->id, $listing->title, $company?->name, $listing->location, $listing->description);

            if ($twin !== null) {
                $this->duplicates->fillGaps($twin, [
                    'company_id' => $company?->id,
                    'location_id' => $location?->id,
                    'location_label' => $listing->location,
                    'employment_type' => EmploymentType::fromLabel($listing->employmentType)?->value,
                    'salary_display' => $listing->salaryDisplay,
                    'flyer_url' => self::cleanImageUrl($listing->flyerUrl),
                ]);

                return ['job' => $twin, 'created' => false, 'duplicate' => true];
            }

            // An address that forwarded to a listing since deleted is this one's again.
            $this->duplicates->reclaim($slug);
        }

        // A feed with no dates must not make a job look brand new on every
        // re-scrape: keep the first-seen time once we have one.
        $publishedAt = $listing->publishedAt ?? $existing?->published_at ?? Carbon::now();

        $job = Job::updateOrCreate(
            ['slug' => $slug],
            [
                'hub_id' => $hub->id,
                // What another source's copy filled in stays when this one has no value for it.
                'company_id' => $company?->id ?? $existing?->company_id,
                // A category an admin set by hand survives the next scrape.
                'category_id' => $existing?->category_locked && $existing->category_id !== null ? $existing->category_id : $category->id,
                'source_category' => filled($listing->category) ? Str::limit(trim((string) $listing->category), 250, '') : null,
                'location_id' => $location?->id,
                'title' => $listing->title,
                'description' => $listing->description,
                'location_label' => $listing->location,
                'is_remote' => $source->hub_slug === 'remote',
                'employment_type' => EmploymentType::fromLabel($listing->employmentType)?->value ?? $existing?->getRawOriginal('employment_type'),
                'work_mode' => $source->hub_slug === 'remote' ? WorkMode::Remote->value : WorkMode::OnSite->value,
                'salary_display' => $listing->salaryDisplay ?? $existing?->salary_display,
                'salary_currency' => $source->default_currency,
                // Unknown pay is unknown, not "competitive".
                'salary_is_competitive' => false,
                // Source attribution (Module 10) - the columns Stream A reserved for A2.
                'source_name' => $source->name,
                'source_url' => $listing->url,
                'apply_url' => $listing->applyUrl ?? $listing->url,
                'flyer_url' => self::cleanImageUrl($listing->flyerUrl) ?? $existing?->flyer_url,
                // Closed is a manual take-down (admin panel); a re-scrape must not undo it.
                'status' => $existing?->status === JobStatus::Closed ? JobStatus::Closed->value : JobStatus::Published->value,
                'published_at' => $publishedAt,
                'deadline_at' => $listing->deadlineAt ?? (clone $publishedAt)->addDays(30),
            ],
        );

        // Route the Apply button. The source's "How to Apply" block is lifted
        // into `application_instructions` so a candidate sees the email address
        // and closing date instead of being bounced back to the source site.
        $job->syncApplyRouting();

        $job->eligibilityLabels()->delete();
        if ($listing->eligibility !== null && $listing->eligibility !== '') {
            $job->eligibilityLabels()->create([
                'label' => $listing->eligibility,
                'code' => Str::slug($listing->eligibility),
            ]);
        }

        // Rebuild the denormalized search haystack via A's own model method.
        $job->refreshSearchDocument();

        if ($created) {
            $this->duplicates->remember($job);
        }

        return ['job' => $job, 'created' => $created, 'duplicate' => false];
    }

    private function resolveHub(string $hubSlug): Hub
    {
        return Hub::firstOrCreate(
            ['slug' => $hubSlug],
            ['name' => Str::headline($hubSlug)],
        );
    }

    private function resolveCompany(?string $name, ?string $logoUrl = null): ?Company
    {
        $name = CompanyName::clean($name);

        if ($name === '') {
            return null;
        }

        // A name that was merged into another company (CompanyMerger) is filed
        // with the survivor instead of bringing the duplicate back.
        // So is one a source spells another way ("The ... (RCZ)", "... (Pvt) Ltd").
        $company = Company::findByName($name) ?? Company::firstOrCreate(
            ['slug' => Str::slug($name)],
            [
                'name' => $name,
                'logo' => Str::upper(Str::substr($name, 0, 2)),
            ],
        );

        if ($company->wasRecentlyCreated) {
            $this->employers->remember($company);
        }

        // Pick up the employer's real logo as soon as any source shows one,
        // unless the employer runs the page themselves: then theirs stays.
        $logoUrl = self::cleanImageUrl($logoUrl);
        if ($logoUrl !== null && $company->logo_url !== $logoUrl && ! $company->employers()->exists()) {
            $company->forceFill(['logo_url' => $logoUrl])->save();
        }

        return $company;
    }

    /**
     * Only http(s) URLs, or one of our own copies of a flyer or PDF notice
     * (`/storage/job-media/...`, see ListingMedia), are stored; anything else is
     * dropped.
     */
    private static function cleanImageUrl(?string $url): ?string
    {
        $url = trim((string) $url);

        if (ListingMedia::isOwn($url)) {
            return $url;
        }

        return $url !== '' && strlen($url) <= 1000 && preg_match('#^https?://#i', $url) === 1 ? $url : null;
    }

    private function resolveLocation(?string $label): ?Location
    {
        $city = trim(explode(',', (string) $label)[0]);

        if ($city === '' || strcasecmp($city, 'Remote') === 0 || in_array(strtolower($city), ['cruise ship', 'at sea'], true)) {
            return null;
        }

        return Location::firstOrCreate(
            ['slug' => Str::slug($city)],
            ['name' => $city, 'country' => 'Zimbabwe'],
        );
    }

    /**
     * Deterministic, dedup-stable, write-confined slug. The `-agg-` marker + a
     * short fingerprint hash keep aggregated slugs distinct from Stream A/C's
     * human slugs while collapsing identical cross-source listings onto one row.
     */
    private function slugFor(NormalizedListing $listing, string $fingerprint): string
    {
        $base = Str::slug($listing->title.'-'.(string) $listing->company);
        $base = trim($base, '-') ?: 'listing';

        return $base.'-agg-'.substr($fingerprint, 0, 10);
    }
}
