<?php

namespace App\Domains\Jobs\Services;

use App\Domains\Admin\Services\PageCache;
use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Jobs\Models\Company;
use App\Domains\Jobs\Models\Job;
use App\Domains\Jobs\Support\CompanyName;
use Illuminate\Support\Collection;

/**
 * One employer, one company page, however its adverts spell it.
 *
 * A new advert is filed with the company its name belongs to
 * (Company::findByName). This is for companies that are already listed twice:
 * "Baker's Inn" beside "Baker&#039;s Inn" from a feed that escaped the
 * apostrophe, "Bakers Inn", "BAKER'S INN (PVT) LTD". Those are one name
 * (CompanyName::key), so they are folded into one page (CompanyMerger): the
 * jobs move, and the other addresses forward to the one kept.
 *
 * Only companies listed from their adverts are joined. One that an employer
 * runs, or has asked for, is never merged on the strength of its name: that
 * stays an admin's decision (Admin, Companies, Merge). Names that are merely
 * alike ("Econet" and "Econet Wireless Zimbabwe") are not joined here either.
 */
class DuplicateCompanies
{
    public function __construct(
        private readonly CompanyMerger $merger,
        private readonly PageCache $pages,
    ) {}

    /**
     * Store every company's name as plain text: "Irvine&#039;s" is "Irvine's".
     *
     * @return list<array{from: string, to: string}>
     */
    public function tidyNames(bool $dryRun = false): array
    {
        $renamed = [];

        Company::query()->orderBy('id')->get(['id', 'name'])->each(function (Company $company) use (&$renamed, $dryRun) {
            $name = CompanyName::clean($company->name);

            if ($name === '' || $name === $company->name) {
                return;
            }

            $renamed[] = ['from' => (string) $company->name, 'to' => $name];

            if (! $dryRun) {
                $company->forceFill(['name' => $name])->save();
                // The search text of a job carries its company's name.
                Job::where('company_id', $company->id)->chunkById(200, fn ($jobs) => $jobs->each->refreshSearchDocument());
            }
        });

        if (! $dryRun && $renamed !== []) {
            $this->pages->flush();
        }

        return $renamed;
    }

    /**
     * Join the companies that carry one name. `skipped` marks one an employer
     * runs: it is listed and left for an admin.
     *
     * @return list<array{kept: string, dropped: string, jobs: int, skipped: bool}>
     */
    public function sweep(bool $dryRun = false): array
    {
        $merged = [];

        $run = array_flip([
            ...EmployerProfile::query()->whereNotNull('company_id')->pluck('company_id')->all(),
            ...EmployerProfile::query()->whereNotNull('claimed_company_id')->pluck('claimed_company_id')->all(),
        ]);

        $sameName = Company::query()->withCount('jobs')->orderBy('id')->get()
            ->groupBy(fn (Company $company) => CompanyName::key($company->name))
            ->filter(fn (Collection $companies, string $key) => $key !== '' && $companies->count() > 1);

        foreach ($sameName as $companies) {
            $listed = $this->best($companies->reject(fn (Company $company) => isset($run[$company->id])));
            $keep = $listed->first();

            foreach ($companies->filter(fn (Company $company) => isset($run[$company->id])) as $theirs) {
                $merged[] = ['kept' => (string) $theirs->name, 'dropped' => (string) ($keep?->name ?? $theirs->name), 'jobs' => 0, 'skipped' => true];
            }

            foreach ($listed->slice(1) as $drop) {
                $merged[] = ['kept' => (string) $keep->name, 'dropped' => (string) $drop->name, 'jobs' => (int) $drop->jobs_count, 'skipped' => false];

                if (! $dryRun) {
                    $this->merger->merge($drop, $keep);
                }
            }
        }

        return $merged;
    }

    /**
     * The page to keep first: a name written as a name and not in capitals,
     * then one with the employer's logo, then the one with more jobs, then the older.
     *
     * @param  Collection<int, Company>  $companies
     * @return Collection<int, Company>
     */
    private function best(Collection $companies): Collection
    {
        $rank = fn (Company $company) => [
            mb_strlen((string) $company->name) <= 5 || $company->name !== mb_strtoupper((string) $company->name),
            filled($company->logo_url),
            (int) $company->jobs_count,
            -$company->id,
        ];

        return $companies->sort(fn (Company $a, Company $b) => $rank($b) <=> $rank($a))->values();
    }
}
