<?php

namespace Database\Seeders;

use App\Domains\Jobs\Enums\EmploymentType;
use App\Domains\Jobs\Enums\HubSlug;
use App\Domains\Jobs\Enums\JobStatus;
use App\Domains\Jobs\Enums\WorkMode;
use App\Domains\Jobs\Models\Category;
use App\Domains\Jobs\Models\Company;
use App\Domains\Jobs\Models\Hub;
use App\Domains\Jobs\Models\Job;
use App\Domains\Jobs\Models\Location;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Stream A demo data. NOT wired into the shared DatabaseSeeder (that file is
 * owned by Session 0 / Foundation — see docs/BACKEND_PLAN.md §3). Run directly:
 *
 *   php artisan db:seed --class="Database\Seeders\JobSeeder"
 *
 * It is idempotent (everything is keyed by slug), so it is safe to re-run. The
 * Zimbabwe listings mirror `featuredZimJobs` in the frontend
 * (src/lib/site-data.ts) so jobs.tsx / index.tsx can drop their mock arrays,
 * plus a few cruise-ship and remote-hub samples to exercise those hubs.
 */
class JobSeeder extends Seeder
{
    public function run(): void
    {
        $hubs = $this->seedHubs();
        $this->seedCategories();
        $this->seedLocations();

        foreach ($this->zimbabweJobs() as $data) {
            $this->createJob($hubs[HubSlug::Zimbabwe->value], $data);
        }

        foreach ($this->cruiseJobs() as $data) {
            $this->createJob($hubs[HubSlug::CruiseShip->value], $data);
        }

        foreach ($this->remoteJobs() as $data) {
            $this->createJob($hubs[HubSlug::Remote->value], $data);
        }
    }

    /** @return array<string, Hub> keyed by hub slug */
    private function seedHubs(): array
    {
        $rows = [
            ['slug' => HubSlug::Zimbabwe->value, 'name' => 'Zimbabwe', 'tagline' => 'Jobs across Zimbabwe', 'position' => 0],
            ['slug' => HubSlug::CruiseShip->value, 'name' => 'Cruise Ship', 'tagline' => 'Work at sea', 'position' => 1],
            ['slug' => HubSlug::Remote->value, 'name' => 'Remote', 'tagline' => 'Work from anywhere', 'position' => 2],
        ];

        $hubs = [];
        foreach ($rows as $row) {
            $hubs[$row['slug']] = Hub::updateOrCreate(['slug' => $row['slug']], $row);
        }

        return $hubs;
    }

    private function seedCategories(): void
    {
        $names = [
            'Technology', 'Finance', 'Healthcare', 'Sales & Marketing', 'Engineering',
            'Education', 'Operations', 'Legal', 'Mining', 'Agriculture',
            'Transport & Logistics', 'Retail & Hospitality', 'NGO & Development',
            'Skilled Trades', 'Tourism & Travel',
        ];

        foreach ($names as $i => $name) {
            Category::updateOrCreate(
                ['slug' => Str::slug($name)],
                ['name' => $name, 'position' => $i],
            );
        }
    }

    private function seedLocations(): void
    {
        $rows = [
            ['Harare', 'Harare Metropolitan'],
            ['Bulawayo', 'Bulawayo Metropolitan'],
            ['Chitungwiza', 'Harare Metropolitan'],
            ['Mutare', 'Manicaland'],
            ['Gweru', 'Midlands'],
            ['Kwekwe', 'Midlands'],
            ['Masvingo', 'Masvingo Province'],
            ['Victoria Falls', 'Matabeleland North'],
            ['Kariba', 'Mashonaland West'],
            ['Marondera', 'Mashonaland East'],
            ['Bindura', 'Mashonaland Central'],
        ];

        foreach ($rows as $i => [$name, $province]) {
            Location::updateOrCreate(
                ['slug' => Str::slug($name)],
                ['name' => $name, 'province' => $province, 'country' => 'Zimbabwe', 'position' => $i],
            );
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function createJob(Hub $hub, array $data): void
    {
        $slug = Str::slug($data['title'].'-'.$data['company']);

        $company = $this->companyFor($data);
        $category = isset($data['category'])
            ? Category::firstOrCreate(['slug' => Str::slug($data['category'])], ['name' => $data['category']])
            : null;
        $location = $this->locationFor($data);

        $publishedAt = $this->postedToDate($data['posted'] ?? '1w ago');

        $job = Job::updateOrCreate(
            ['slug' => $slug],
            [
                'hub_id' => $hub->id,
                'company_id' => $company?->id,
                'category_id' => $category?->id,
                'location_id' => $location?->id,
                'title' => $data['title'],
                'description' => $data['description'] ?? $this->syntheticDescription($data),
                'location_label' => $data['location'],
                'is_remote' => (bool) ($data['remote'] ?? false),
                'employment_type' => $data['type'] ?? EmploymentType::FullTime->value,
                'experience_level' => $data['level'] ?? null,
                'work_mode' => ($data['remote'] ?? false) ? WorkMode::Remote->value : WorkMode::OnSite->value,
                'salary_display' => $data['salary'] ?? null,
                'salary_min' => $data['salary_min'] ?? null,
                'salary_max' => $data['salary_max'] ?? null,
                'salary_currency' => $data['salary_currency'] ?? ('USD'),
                'salary_period' => $data['salary_period'] ?? 'month',
                'salary_is_competitive' => (bool) ($data['competitive'] ?? false),
                'source_name' => $data['source_name'] ?? 'Direct',
                'apply_url' => $data['apply_url'] ?? null,
                'status' => JobStatus::Published->value,
                'is_featured' => (bool) ($data['featured'] ?? false),
                'published_at' => $publishedAt,
                'deadline_at' => (clone $publishedAt)->addDays(30),
                'cruise_line' => $data['cruise_line'] ?? null,
                'cruise_contract_duration' => $data['cruise_contract_duration'] ?? null,
                'cruise_certifications' => $data['cruise_certifications'] ?? null,
                'cruise_zw_eligible' => $data['cruise_zw_eligible'] ?? null,
                'remote_eligibility_label' => $data['remote_eligibility_label'] ?? null,
                'remote_time_zone' => $data['remote_time_zone'] ?? null,
                'remote_salary_currency' => $data['remote_salary_currency'] ?? null,
            ],
        );

        // Tags (child rows), replacing any prior set so re-runs stay clean.
        $job->tags()->delete();
        foreach ($data['tags'] ?? [] as $tag) {
            $job->tags()->create(['label' => $tag, 'slug' => Str::slug($tag)]);
        }

        // Eligibility labels.
        $job->eligibilityLabels()->delete();
        foreach ($data['eligibility'] ?? [] as $label) {
            $job->eligibilityLabels()->create(['label' => $label, 'code' => Str::slug($label)]);
        }

        $job->refreshSearchDocument();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function companyFor(array $data): Company
    {
        return Company::updateOrCreate(
            ['slug' => Str::slug($data['company'])],
            [
                'name' => $data['company'],
                'logo' => $data['logo'] ?? Str::upper(Str::substr($data['company'], 0, 2)),
                'logo_bg' => $data['logoBg'] ?? '#0a1930',
                'logo_fg' => $data['logoFg'] ?? '#ffffff',
                'logo_bordered' => (bool) ($data['logoBordered'] ?? false),
                'is_featured' => (bool) ($data['featured'] ?? false),
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function locationFor(array $data): ?Location
    {
        if (($data['remote'] ?? false) || ! isset($data['location'])) {
            return null;
        }

        $city = trim(explode(',', (string) $data['location'])[0]);

        if ($city === '' || strcasecmp($city, 'Remote') === 0 || strcasecmp($city, 'At sea') === 0) {
            return null;
        }

        return Location::firstOrCreate(
            ['slug' => Str::slug($city)],
            ['name' => $city, 'country' => 'Zimbabwe'],
        );
    }

    /** Approximate a publish timestamp from a "2d ago" style label. */
    private function postedToDate(string $posted): Carbon
    {
        if (preg_match('/(\d+)\s*([hdw])/i', $posted, $m)) {
            $n = (int) $m[1];

            return match (strtolower($m[2])) {
                'h' => Carbon::now()->subHours($n),
                'd' => Carbon::now()->subDays($n),
                'w' => Carbon::now()->subWeeks($n),
                default => Carbon::now()->subDays(3),
            };
        }

        return Carbon::now()->subDays(3);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function syntheticDescription(array $data): string
    {
        $tags = implode(', ', $data['tags'] ?? []);

        return "{$data['company']} is hiring a {$data['title']} in {$data['location']}. "
            ."This is a {$data['type']} role. Key areas: {$tags}. Apply free on Jobs Zimbabwe.";
    }

    /**
     * The Zimbabwe hub listings, mirroring `featuredZimJobs` in the frontend.
     *
     * @return array<int, array<string, mixed>>
     */
    private function zimbabweJobs(): array
    {
        return [
            ['title' => 'Senior Software Engineer', 'company' => 'DPO Group', 'logo' => 'DPO', 'logoBg' => '#0a1930', 'logoFg' => '#ffffff', 'location' => 'Harare, Zimbabwe', 'remote' => false, 'type' => 'Full-time', 'salary' => 'USD 2,000 – 3,200 / month', 'tags' => ['Engineering', 'Full-time'], 'posted' => '2d ago', 'category' => 'Technology', 'featured' => true],
            ['title' => 'Financial Analyst', 'company' => 'Old Mutual Zimbabwe', 'logo' => 'OM', 'logoBg' => '#007a3d', 'logoFg' => '#ffffff', 'location' => 'Harare, Zimbabwe', 'remote' => false, 'type' => 'Full-time', 'salary' => 'Competitive', 'competitive' => true, 'tags' => ['Finance', 'Full-time'], 'posted' => '3d ago', 'category' => 'Finance', 'featured' => true],
            ['title' => 'Network Operations Specialist', 'company' => 'NetOne Cellular', 'logo' => 'N1', 'logoBg' => '#ffffff', 'logoFg' => '#e2001a', 'logoBordered' => true, 'location' => 'Bulawayo, Zimbabwe', 'remote' => false, 'type' => 'Full-time', 'salary' => 'USD 1,200 – 1,800 / month', 'tags' => ['Telecoms', 'Operations'], 'posted' => '5d ago', 'category' => 'Technology'],
            ['title' => 'Digital Marketing Officer', 'company' => 'TechSolutions Zimbabwe', 'logo' => 'ts', 'logoBg' => '#ffffff', 'logoFg' => '#1746a2', 'logoBordered' => true, 'location' => 'Remote', 'remote' => true, 'type' => 'Full-time', 'salary' => 'USD 800 – 1,200 / month', 'tags' => ['Marketing', 'Remote'], 'posted' => '1w ago', 'category' => 'Sales & Marketing', 'featured' => true],
            ['title' => 'Registered Nurse', 'company' => 'Baines Clinic', 'logo' => 'BC', 'logoBg' => '#0d4f4a', 'logoFg' => '#ffffff', 'location' => 'Harare, Zimbabwe', 'remote' => false, 'type' => 'Full-time', 'salary' => 'USD 900 – 1,400 / month', 'tags' => ['Healthcare', 'Full-time'], 'posted' => '4d ago', 'category' => 'Healthcare', 'featured' => true],
            ['title' => 'Branch Manager', 'company' => 'CBZ Holdings', 'logo' => 'CBZ', 'logoBg' => '#c8102e', 'logoFg' => '#ffffff', 'location' => 'Gweru, Zimbabwe', 'remote' => false, 'type' => 'Full-time', 'salary' => 'USD 1,500 – 2,400 / month', 'tags' => ['Finance', 'Management'], 'posted' => '6d ago', 'category' => 'Finance'],
            ['title' => 'Data Engineer', 'company' => 'Econet Wireless', 'logo' => 'EC', 'logoBg' => '#0b5cab', 'logoFg' => '#ffffff', 'location' => 'Harare, Zimbabwe', 'remote' => false, 'type' => 'Full-time', 'salary' => 'USD 1,800 – 2,800 / month', 'tags' => ['Data', 'Full-time'], 'posted' => '1d ago', 'category' => 'Technology'],
            ['title' => 'IT Support Technician', 'company' => 'Liquid Intelligent Technologies', 'logo' => 'LQ', 'logoBg' => '#e30613', 'logoFg' => '#ffffff', 'location' => 'Bulawayo, Zimbabwe', 'remote' => false, 'type' => 'Full-time', 'salary' => 'USD 700 – 1,100 / month', 'tags' => ['Support', 'IT'], 'posted' => '3d ago', 'category' => 'Technology'],
            ['title' => 'Credit Risk Officer', 'company' => 'Steward Bank', 'logo' => 'SB', 'logoBg' => '#00a4a6', 'logoFg' => '#ffffff', 'location' => 'Harare, Zimbabwe', 'remote' => false, 'type' => 'Full-time', 'salary' => 'USD 1,300 – 1,900 / month', 'tags' => ['Risk', 'Banking'], 'posted' => '2d ago', 'category' => 'Finance'],
            ['title' => 'Management Accountant', 'company' => 'Delta Corporation', 'logo' => 'DC', 'logoBg' => '#d4a017', 'logoFg' => '#1a1a1a', 'location' => 'Harare, Zimbabwe', 'remote' => false, 'type' => 'Full-time', 'salary' => 'USD 1,600 – 2,300 / month', 'tags' => ['Accounting', 'Full-time'], 'posted' => '4d ago', 'category' => 'Finance'],
            ['title' => 'Medical Laboratory Scientist', 'company' => 'Lancet Clinical Labs', 'logo' => 'LC', 'logoBg' => '#7c3aed', 'logoFg' => '#ffffff', 'location' => 'Harare, Zimbabwe', 'remote' => false, 'type' => 'Full-time', 'salary' => 'USD 1,100 – 1,600 / month', 'tags' => ['Laboratory', 'Full-time'], 'posted' => '2d ago', 'category' => 'Healthcare'],
            ['title' => 'Pharmacist', 'company' => 'Greenwood Pharmacy', 'logo' => 'GP', 'logoBg' => '#059669', 'logoFg' => '#ffffff', 'location' => 'Bulawayo, Zimbabwe', 'remote' => false, 'type' => 'Full-time', 'salary' => 'USD 1,200 – 1,800 / month', 'tags' => ['Pharmacy', 'Full-time'], 'posted' => '3d ago', 'category' => 'Healthcare'],
            ['title' => 'Sales Representative', 'company' => 'Schweppes Zimbabwe', 'logo' => 'SZ', 'logoBg' => '#e11d48', 'logoFg' => '#ffffff', 'location' => 'Harare, Zimbabwe', 'remote' => false, 'type' => 'Full-time', 'salary' => 'USD 600 – 1,000 + commission', 'tags' => ['Sales', 'FMCG'], 'posted' => '1d ago', 'category' => 'Sales & Marketing'],
            ['title' => 'Civil Engineer', 'company' => 'Bitumen World', 'logo' => 'BW', 'logoBg' => '#334155', 'logoFg' => '#ffffff', 'location' => 'Harare, Zimbabwe', 'remote' => false, 'type' => 'Full-time', 'salary' => 'USD 1,600 – 2,400 / month', 'tags' => ['Civil', 'Construction'], 'posted' => '2d ago', 'category' => 'Engineering'],
            ['title' => 'Secondary School Teacher', 'company' => 'Speciss College', 'logo' => 'SP', 'logoBg' => '#1d4ed8', 'logoFg' => '#ffffff', 'location' => 'Harare, Zimbabwe', 'remote' => false, 'type' => 'Full-time', 'salary' => 'USD 600 – 950 / month', 'tags' => ['Teaching', 'Full-time'], 'posted' => '3d ago', 'category' => 'Education'],
            ['title' => 'Mining Engineer', 'company' => 'Zimplats', 'logo' => 'ZP', 'logoBg' => '#475569', 'logoFg' => '#ffffff', 'location' => 'Kwekwe, Zimbabwe', 'remote' => false, 'type' => 'Full-time', 'salary' => 'USD 2,000 – 3,000 / month', 'tags' => ['Mining', 'Engineering'], 'posted' => '1d ago', 'category' => 'Mining'],
            ['title' => 'Agronomist', 'company' => 'Windmill Zimbabwe', 'logo' => 'WM', 'logoBg' => '#4d7c0f', 'logoFg' => '#ffffff', 'location' => 'Marondera, Zimbabwe', 'remote' => false, 'type' => 'Full-time', 'salary' => 'USD 900 – 1,400 / month', 'tags' => ['Agronomy', 'Crops'], 'posted' => '2d ago', 'category' => 'Agriculture'],
            ['title' => 'Fleet Manager', 'company' => 'Unifreight Africa', 'logo' => 'UF', 'logoBg' => '#b45309', 'logoFg' => '#ffffff', 'location' => 'Harare, Zimbabwe', 'remote' => false, 'type' => 'Full-time', 'salary' => 'USD 1,200 – 1,800 / month', 'tags' => ['Fleet', 'Logistics'], 'posted' => '3d ago', 'category' => 'Transport & Logistics'],
            ['title' => 'Programme Officer', 'company' => 'UNICEF Zimbabwe', 'logo' => 'UN', 'logoBg' => '#0ea5e9', 'logoFg' => '#ffffff', 'location' => 'Harare, Zimbabwe', 'remote' => false, 'type' => 'Contract', 'salary' => 'USD 1,800 – 2,600 / month', 'tags' => ['Programmes', 'Development'], 'posted' => '1d ago', 'category' => 'NGO & Development', 'eligibility' => ['Open to Zimbabweans']],
            ['title' => 'Electrician', 'company' => 'ZETDC', 'logo' => 'ZE', 'logoBg' => '#a16207', 'logoFg' => '#ffffff', 'location' => 'Gweru, Zimbabwe', 'remote' => false, 'type' => 'Full-time', 'salary' => 'USD 600 – 950 / month', 'tags' => ['Electrical', 'Maintenance'], 'posted' => '2d ago', 'category' => 'Skilled Trades'],
            ['title' => 'Tour Consultant', 'company' => 'Wild Horizons', 'logo' => 'WH', 'logoBg' => '#0d9488', 'logoFg' => '#ffffff', 'location' => 'Victoria Falls, Zimbabwe', 'remote' => false, 'type' => 'Full-time', 'salary' => 'USD 700 – 1,200 + commission', 'tags' => ['Tourism', 'Travel'], 'posted' => '3d ago', 'category' => 'Tourism & Travel'],
            ['title' => 'Remote Frontend Developer', 'company' => 'Cassava Smartech', 'logo' => 'CS', 'logoBg' => '#16a34a', 'logoFg' => '#ffffff', 'location' => 'Remote', 'remote' => true, 'type' => 'Full-time', 'salary' => 'USD 1,600 – 2,400 / month', 'tags' => ['React', 'Remote'], 'posted' => '1d ago', 'category' => 'Technology'],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function cruiseJobs(): array
    {
        return [
            [
                'title' => 'Guest Services Associate', 'company' => 'Royal Caribbean', 'logo' => 'RC',
                'logoBg' => '#003c8f', 'logoFg' => '#ffffff', 'location' => 'At sea', 'remote' => false,
                'type' => 'Contract', 'salary' => 'USD 1,600 – 2,200 / month', 'tags' => ['Hospitality', 'Guest Services'],
                'posted' => '2d ago', 'category' => 'Tourism & Travel', 'featured' => true,
                'cruise_line' => 'Royal Caribbean', 'cruise_contract_duration' => '6 months',
                'cruise_certifications' => ['STCW Basic Safety Training', 'Valid Seaman’s Book'],
                'cruise_zw_eligible' => true, 'eligibility' => ['Open to Zimbabweans', 'Valid passport required'],
            ],
            [
                'title' => 'Galley Chef de Partie', 'company' => 'Carnival Cruise Line', 'logo' => 'CC',
                'logoBg' => '#005baa', 'logoFg' => '#ffffff', 'location' => 'At sea', 'remote' => false,
                'type' => 'Contract', 'salary' => 'USD 1,900 – 2,600 / month', 'tags' => ['Culinary', 'Kitchen'],
                'posted' => '5d ago', 'category' => 'Retail & Hospitality',
                'cruise_line' => 'Carnival Cruise Line', 'cruise_contract_duration' => '8 months',
                'cruise_certifications' => ['STCW Basic Safety Training', 'Food Hygiene Level 2'],
                'cruise_zw_eligible' => true,
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function remoteJobs(): array
    {
        return [
            [
                'title' => 'Remote Backend Engineer', 'company' => 'Andela', 'logo' => 'AN',
                'logoBg' => '#0f172a', 'logoFg' => '#ffffff', 'location' => 'Remote', 'remote' => true,
                'type' => 'Full-time', 'salary' => 'USD 3,000 – 4,500 / month', 'tags' => ['Node.js', 'PostgreSQL', 'Remote'],
                'posted' => '1d ago', 'category' => 'Technology', 'featured' => true,
                'remote_eligibility_label' => 'Africa only', 'remote_time_zone' => 'CAT (UTC+2)', 'remote_salary_currency' => 'USD',
                'eligibility' => ['Africa-based applicants'],
            ],
            [
                'title' => 'Remote Customer Success Manager', 'company' => 'Turing', 'logo' => 'TU',
                'logoBg' => '#4338ca', 'logoFg' => '#ffffff', 'location' => 'Remote', 'remote' => true,
                'type' => 'Full-time', 'salary' => 'USD 2,200 – 3,000 / month', 'tags' => ['SaaS', 'CS', 'Remote'],
                'posted' => '4d ago', 'category' => 'Operations',
                'remote_eligibility_label' => 'Open worldwide', 'remote_time_zone' => 'Flexible', 'remote_salary_currency' => 'USD',
            ],
        ];
    }
}
