<?php

namespace App\Domains\Aggregation\Services;

use App\Domains\Aggregation\Support\CompanyNameExtractor;
use App\Domains\Jobs\Models\Company;
use App\Domains\Jobs\Models\CompanyAlias;
use App\Domains\Jobs\Models\Location;
use App\Domains\Jobs\Support\CategoryTaxonomy;
use App\Domains\Jobs\Support\CompanyName;
use App\Support\SafeHtml;

/**
 * The employer of an advert that no source named and that does not say "X is
 * hiring" either, but carries the employer's name as its heading:
 *
 *     Baker's Inn
 *     BUSINESS UNIT: Baker's Inn Sales & Distribution
 *     Applications are invited for the Dispatch Supervisor position ...
 *
 * A line alone is not proof of a name, so only a company already on the site
 * is recognised, and only on a line of its own among the first few (or after
 * a "Company:" label). A name mentioned in a sentence is never enough: an
 * advert that asks for "experience with Econet systems" is not Econet's.
 */
class KnownEmployers
{
    /** How many lines from the top of an advert can be its heading. */
    private const LINES = 12;

    /** @var array<string, int>|null name key => company id */
    private ?array $names = null;

    /** @var array<string, true>|null */
    private ?array $plain = null;

    /** Start from the companies the database holds now. */
    public function forget(): void
    {
        $this->names = null;
        $this->plain = null;
    }

    /** A company just listed: the next advert in this run that is headed with its name must find it. */
    public function remember(Company $company): void
    {
        if ($this->names !== null) {
            $this->add($company->name, $company->id);
        }
    }

    /** The listed company whose name heads the advert, or null. */
    public function heading(?string $descriptionHtml, ?string $sourceName = null): ?Company
    {
        $text = SafeHtml::toText((string) $descriptionHtml);

        if ($text === '') {
            return null;
        }

        $names = $this->names();
        $source = CompanyName::key($sourceName);
        $lines = array_values(array_filter(array_map('trim', explode("\n", $text)), fn (string $line) => $line !== ''));

        foreach (array_slice($lines, 0, self::LINES) as $line) {
            // "Company: Baker's Inn" is the name with a label in front of it.
            $line = preg_replace('/^(?:company|employer|organi[sz]ation|institution)(?:\s+name)?\s*[:\-–]\s*/iu', '', $line) ?? $line;

            if (mb_strlen($line) > 80) {
                continue;
            }

            $key = CompanyName::key($line);

            if ($key !== '' && $key !== $source && isset($names[$key]) && ($company = Company::find($names[$key])) !== null) {
                return $company;
            }
        }

        return null;
    }

    /**
     * Every company by its name key, the names merged into it included. A
     * name that is also a town, a job category or an everyday word ("Sales")
     * is left out: as a heading it says nothing about the employer.
     *
     * @return array<string, int>
     */
    private function names(): array
    {
        if ($this->names !== null) {
            return $this->names;
        }

        $this->names = [];

        Company::query()->orderBy('id')->get(['id', 'name'])->each(fn (Company $company) => $this->add($company->name, $company->id));
        CompanyAlias::query()->orderBy('id')->get(['company_id', 'name'])->each(fn (CompanyAlias $alias) => $this->add($alias->name, $alias->company_id));

        return $this->names;
    }

    private function add(?string $name, int $id): void
    {
        $key = CompanyName::key($name);

        if (mb_strlen($key) >= 4 && ! isset($this->plain()[$key]) && ! isset($this->names[$key]) && CompanyNameExtractor::plausible((string) $name)) {
            $this->names[$key] = $id;
        }
    }

    /**
     * The towns and job categories, as name keys.
     *
     * @return array<string, true>
     */
    private function plain(): array
    {
        if ($this->plain === null) {
            $this->plain = [];

            foreach ([...CategoryTaxonomy::names(), ...Location::query()->pluck('name')->all()] as $word) {
                $this->plain[CompanyName::key($word)] = true;
            }
        }

        return $this->plain;
    }
}
