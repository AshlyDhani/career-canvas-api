<?php

namespace App\Domains\Jobs\Services;

use App\Domains\Admin\Services\PageCache;
use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Jobs\Models\Company;
use App\Domains\Jobs\Models\CompanyAlias;
use App\Domains\Jobs\Models\Job;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Folds one company into another: "Econet" and "Econet Wireless Zimbabwe"
 * listed twice, or the page an employer got before they showed that a listed
 * company is theirs.
 *
 * The duplicate's jobs and employer accounts move to the survivor, the
 * survivor picks up any detail it was missing, and the duplicate's address is
 * kept as an alias: its old page forwards (BrowseController) and a new advert
 * under the old name is filed with the survivor (JobIngestionService) instead
 * of bringing the duplicate back.
 */
class CompanyMerger
{
    /** Details the survivor takes from the duplicate when it has none of its own. */
    private const FILL = ['logo_url', 'logo_bg', 'logo_fg', 'industry', 'size', 'location', 'website', 'description'];

    public function __construct(private readonly PageCache $pages) {}

    /** @return int jobs moved */
    public function merge(Company $from, Company $into): int
    {
        if ($from->is($into)) {
            throw new InvalidArgumentException('A company cannot be merged into itself.');
        }

        $moved = DB::transaction(function () use ($from, $into): int {
            $jobIds = Job::where('company_id', $from->id)->pluck('id');
            Job::whereIn('id', $jobIds)->update(['company_id' => $into->id]);

            EmployerProfile::where('company_id', $from->id)->update(['company_id' => $into->id]);
            // Someone waiting to be linked to the duplicate is now waiting on the survivor.
            EmployerProfile::where('claimed_company_id', $from->id)->update(['claimed_company_id' => $into->id]);

            foreach (self::FILL as $field) {
                if (blank($into->{$field}) && filled($from->{$field})) {
                    $into->{$field} = $from->{$field};
                }
            }
            $into->is_featured = $into->is_featured || $from->is_featured;
            $into->save();

            CompanyAlias::where('company_id', $from->id)->update(['company_id' => $into->id]);

            $slug = $from->slug;
            $name = $from->name;
            $from->delete();

            CompanyAlias::updateOrCreate(['slug' => $slug], ['company_id' => $into->id, 'name' => $name]);

            // The search text of a job carries its company's name.
            if ($name !== $into->name) {
                Job::whereIn('id', $jobIds)->chunkById(200, fn ($jobs) => $jobs->each->refreshSearchDocument());
            }

            return $jobIds->count();
        });

        $this->pages->flush();

        return $moved;
    }
}
