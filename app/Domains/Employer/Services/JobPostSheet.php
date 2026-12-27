<?php

namespace App\Domains\Employer\Services;

use App\Domains\Employer\Enums\JobPostStatus;
use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Employer\Models\JobPost;
use App\Domains\Jobs\Support\CategoryTaxonomy;
use App\Support\SafeHtml;
use App\Support\Spreadsheet;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * An employer's job posts in and out of a spreadsheet.
 *
 * Imported jobs are always saved as drafts: the employer checks each one and
 * submits it for review like any job typed into the form. A row whose title
 * the employer already has is skipped, so a sheet can be uploaded again safely.
 */
class JobPostSheet
{
    public const HEADINGS = [
        'Title', 'Status', 'Category', 'Hub', 'Town or city', 'Country', 'Employment type', 'Level', 'Work mode',
        'Salary min', 'Salary max', 'Currency', 'Salary per', 'Apply link', 'Applicants', 'Published', 'Expires', 'Description',
    ];

    public const TEMPLATE = [
        ['Title', 'Description', 'Category', 'Hub', 'Town or city', 'Country', 'Employment type', 'Level', 'Work mode', 'Salary min', 'Salary max', 'Currency', 'Salary per', 'Apply link'],
        ['Accounts Clerk', "We are looking for an accounts clerk to join our finance team.\n\nRequirements:\n- Diploma in accounting\n- 2 years of experience", 'Accounting & Finance', 'Zimbabwe', 'Harare', 'Zimbabwe', 'Full-time', 'Entry', 'On-site', 600, 800, 'USD', 'Month', ''],
    ];

    private const TYPES = ['full_time' => 'Full-time', 'part_time' => 'Part-time', 'contract' => 'Contract', 'internship' => 'Internship', 'temporary' => 'Temporary'];

    private const LEVELS = ['entry' => 'Entry', 'mid' => 'Mid', 'senior' => 'Senior', 'lead' => 'Lead', 'executive' => 'Executive'];

    private const MODES = ['onsite' => 'On-site', 'hybrid' => 'Hybrid', 'remote' => 'Remote'];

    private const HUBS = ['zimbabwe' => 'Zimbabwe', 'cruise-ship' => 'Cruise ship', 'remote' => 'Remote'];

    private const PERIODS = ['year' => 'Year', 'month' => 'Month', 'week' => 'Week', 'day' => 'Day', 'hour' => 'Hour'];

    /**
     * @param  Builder<JobPost>  $query  already limited to the employer
     * @return \Generator<int, array<int, mixed>>
     */
    public function rows(Builder $query): \Generator
    {
        foreach ($query->withCount('applications')->lazy(200) as $post) {
            yield [
                $post->title,
                ucfirst($post->status->value),
                $post->category,
                self::HUBS[$post->hub] ?? $post->hub,
                $post->location,
                $post->country,
                self::TYPES[$post->employment_type] ?? $post->employment_type,
                self::LEVELS[$post->level] ?? $post->level,
                self::MODES[$post->mode] ?? $post->mode,
                $post->salary_min,
                $post->salary_max,
                $post->salary_currency,
                self::PERIODS[$post->salary_period] ?? $post->salary_period,
                $post->apply_url,
                $post->applications_count,
                $post->published_at?->format('Y-m-d'),
                $post->expires_at?->format('Y-m-d'),
                SafeHtml::toText((string) $post->description),
            ];
        }
    }

    /**
     * @param  list<array<string, string>>  $rows  as read by Spreadsheet::read
     * @return array{created: int, skipped: list<string>}
     */
    public function import(EmployerProfile $profile, array $rows): array
    {
        $have = JobPost::query()
            ->where('employer_profile_id', $profile->id)
            ->pluck('title')
            ->map(fn (string $title) => $this->squash($title))
            ->flip();

        $created = 0;
        $skipped = [];

        foreach ($rows as $index => $row) {
            $line = $index + 2; // the heading row is line 1

            $title = Spreadsheet::pick($row, ['title', 'job title', 'job', 'position', 'vacancy', 'role']);
            $description = Spreadsheet::pick($row, ['description', 'job description', 'details', 'duties', 'body']);

            if ($title === '') {
                $skipped[] = "Row {$line}: no job title.";

                continue;
            }

            if ($description === '') {
                $skipped[] = "Row {$line} ({$title}): no description.";

                continue;
            }

            if ($have->has($this->squash($title))) {
                $skipped[] = "Row {$line}: you already have a job called \"{$title}\".";

                continue;
            }

            $min = $this->money(Spreadsheet::pick($row, ['salary min', 'minimum salary', 'min salary', 'salary from', 'salary']));
            $max = $this->money(Spreadsheet::pick($row, ['salary max', 'maximum salary', 'max salary', 'salary to']));
            if ($min !== null && $max !== null && $max < $min) {
                [$min, $max] = [$max, $min];
            }

            $currency = strtoupper(Spreadsheet::pick($row, ['currency', 'salary currency']));
            $applyUrl = Spreadsheet::pick($row, ['apply link', 'apply url', 'application link', 'link']);

            JobPost::create([
                'employer_profile_id' => $profile->id,
                'title' => Str::limit($title, 250, ''),
                'slug' => $this->slug($title),
                'description' => SafeHtml::clean($this->html(Str::limit($description, 19000, ''))),
                'category' => CategoryTaxonomy::nameFor(Spreadsheet::pick($row, ['category', 'job category', 'sector', 'department'])),
                'hub' => $this->match(Spreadsheet::pick($row, ['hub']), self::HUBS) ?? 'zimbabwe',
                'location' => Spreadsheet::pick($row, ['town or city', 'location', 'town', 'city']) ?: null,
                'country' => Spreadsheet::pick($row, ['country']) ?: null,
                'employment_type' => $this->match(Spreadsheet::pick($row, ['employment type', 'type', 'job type', 'contract type']), self::TYPES),
                'level' => $this->match(Spreadsheet::pick($row, ['level', 'seniority', 'experience level']), self::LEVELS),
                'mode' => $this->match(Spreadsheet::pick($row, ['work mode', 'mode', 'workplace']), self::MODES),
                'salary_min' => $min,
                'salary_max' => $max,
                'salary_currency' => preg_match('/^[A-Z]{3}$/', $currency) ? $currency : (($min ?? $max) !== null ? 'USD' : null),
                'salary_period' => $this->match(Spreadsheet::pick($row, ['salary per', 'per', 'salary period', 'period']), self::PERIODS),
                'apply_url' => filter_var($applyUrl, FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $applyUrl) ? Str::limit($applyUrl, 250, '') : null,
                'status' => JobPostStatus::Draft->value,   // an import never publishes
                'is_featured' => false,
            ]);

            $have->put($this->squash($title), true);
            $created++;
        }

        return ['created' => $created, 'skipped' => $skipped];
    }

    /** Sheet text to the simple HTML job bodies are stored as. */
    private function html(string $text): string
    {
        if (preg_match('/<(p|br|ul|ol|li|h\d)\b/i', $text)) {
            return $text;
        }

        $blocks = preg_split('/\R{2,}/', trim($text)) ?: [];

        return collect($blocks)->map(function (string $block): string {
            $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', $block) ?: [])));
            $bullets = array_filter($lines, fn (string $line) => preg_match('/^([-*•·]|\d+[.)])\s+/u', $line) === 1);

            // A block of "- item" lines is a list; one heading line may sit on top.
            if (count($bullets) >= 2 && count($bullets) >= count($lines) - 1) {
                $out = '';
                $items = '';
                foreach ($lines as $line) {
                    if (preg_match('/^([-*•·]|\d+[.)])\s+(.*)$/u', $line, $m)) {
                        $items .= '<li>'.e($m[2]).'</li>';
                    } else {
                        $out .= '<p>'.e($line).'</p>';
                    }
                }

                return $out.'<ul>'.$items.'</ul>';
            }

            return '<p>'.implode('<br>', array_map('e', $lines)).'</p>';
        })->implode('');
    }

    /**
     * @param  array<string, string>  $options  stored value => label
     */
    private function match(string $text, array $options): ?string
    {
        $key = $this->squash($text);

        if ($key === '') {
            return null;
        }

        foreach ($options as $value => $label) {
            if ($key === $this->squash($value) || $key === $this->squash($label)) {
                return $value;
            }
        }

        return null;
    }

    /** "1,200.00", "USD 800" and "800" are all whole currency units. */
    private function money(string $text): ?int
    {
        $number = preg_replace('/[^0-9.]/', '', str_replace(',', '', $text)) ?? '';

        return $number === '' || ! is_numeric($number) ? null : (int) round((float) $number);
    }

    private function slug(string $title): string
    {
        $base = Str::slug(Str::limit($title, 120, '')) ?: 'job';

        do {
            $slug = $base.'-'.Str::lower(Str::random(6));
        } while (JobPost::withTrashed()->where('slug', $slug)->exists());

        return $slug;
    }

    private function squash(string $text): string
    {
        return strtolower((string) preg_replace('/[^a-z0-9]+/i', '', $text));
    }
}
