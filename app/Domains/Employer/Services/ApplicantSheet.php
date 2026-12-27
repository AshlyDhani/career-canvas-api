<?php

namespace App\Domains\Employer\Services;

use App\Domains\Employer\Enums\ApplicationStatus;
use App\Domains\Employer\Models\Application;
use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Employer\Models\JobPost;
use App\Support\Spreadsheet;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Throwable;

/**
 * Applicants in and out of a spreadsheet.
 *
 * Export writes what an employer sees in their pipeline. Import takes a sheet
 * of people who applied some other way (email, walk-in, an older system) and
 * files each under one of the employer's jobs. Importing the same sheet twice
 * updates the rows it made the first time instead of doubling them.
 */
class ApplicantSheet
{
    public const HEADINGS = [
        'Name', 'Email', 'Phone', 'Job', 'Status', 'Rating', 'Tags', 'Source',
        'Applied on', 'Cover letter', 'Notes', 'Next interview',
    ];

    /** The columns an import reads, with an example row. */
    public const TEMPLATE = [
        ['Name', 'Email', 'Phone', 'Job', 'Status', 'Rating', 'Tags', 'Source', 'Applied on', 'Notes'],
        ['Tariro Moyo', 'tariro@example.com', '+263 77 123 4567', 'Accounts Clerk', 'Shortlisted', 4, 'ACCA, 3 years experience', 'Email', '2026-12-01', 'Strong on Sage Pastel.'],
    ];

    /**
     * @param  Builder<Application>  $query  already limited to the employer
     * @return \Generator<int, array<int, mixed>>
     */
    public function rows(Builder $query): \Generator
    {
        $query = $query->with(['jobPost', 'notes', 'interviews']);

        foreach ($query->lazy(200) as $application) {
            $next = $application->interviews->first(fn ($interview) => $interview->scheduled_at->isFuture() && $interview->outcome === 'scheduled');

            yield [
                $application->displayName(),
                $application->applicant_email,
                $application->applicant_phone,
                $application->jobPost?->title,
                $application->status->label(),
                $application->rating,
                implode(', ', (array) $application->tags),
                Application::SOURCES[$application->source] ?? $application->source,
                $application->applied_at?->format('Y-m-d'),
                $application->cover_letter,
                $application->notes->sortBy('created_at')->pluck('body')->implode("\n"),
                $next?->scheduled_at?->format('Y-m-d H:i'),
            ];
        }
    }

    /**
     * @param  list<array<string, string>>  $rows  as read by Spreadsheet::read
     * @return array{created: int, updated: int, skipped: list<string>}
     */
    public function import(EmployerProfile $profile, array $rows, int $authorUserId, ?JobPost $defaultJob = null): array
    {
        $jobs = JobPost::query()
            ->where('employer_profile_id', $profile->id)
            ->get(['id', 'title'])
            ->keyBy(fn (JobPost $post) => $this->squash($post->title));

        $created = 0;
        $updated = 0;
        $skipped = [];

        foreach ($rows as $index => $row) {
            $line = $index + 2; // the heading row is line 1

            $name = Spreadsheet::pick($row, ['name', 'full name', 'applicant', 'applicant name', 'candidate', 'candidate name']);
            if ($name === '') {
                $name = trim(Spreadsheet::pick($row, ['first name', 'firstname']).' '.Spreadsheet::pick($row, ['last name', 'lastname', 'surname']));
            }
            $email = strtolower(Spreadsheet::pick($row, ['email', 'email address', 'e mail']));
            $phone = Spreadsheet::pick($row, ['phone', 'phone number', 'mobile', 'cell', 'cellphone', 'contact number', 'whatsapp']);

            if ($name === '' && $email === '') {
                $skipped[] = "Row {$line}: no name or email.";

                continue;
            }

            if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $skipped[] = "Row {$line}: \"{$email}\" is not an email address.";

                continue;
            }

            $jobTitle = Spreadsheet::pick($row, ['job', 'job title', 'position', 'vacancy', 'role', 'post']);
            // A title that matches nothing is skipped, never filed under the
            // default job: a typo must not put someone in the wrong pipeline.
            $job = $jobTitle !== '' ? ($jobs[$this->squash($jobTitle)] ?? null) : $defaultJob;

            if ($job === null) {
                $skipped[] = $jobTitle !== ''
                    ? "Row {$line}: no job of yours is called \"{$jobTitle}\"."
                    : "Row {$line}: no job given. Pick a job for rows without one.";

                continue;
            }

            $statusText = Spreadsheet::pick($row, ['status', 'stage']);
            $status = ApplicationStatus::fromLabel($statusText);
            $rating = (int) Spreadsheet::pick($row, ['rating', 'score', 'stars']);
            $tags = array_values(array_filter(array_map('trim', preg_split('/[,;|]/', Spreadsheet::pick($row, ['tags', 'skills', 'labels'])) ?: [])));
            $note = Spreadsheet::pick($row, ['notes', 'note', 'comments', 'comment', 'remarks']);
            $source = $this->source(Spreadsheet::pick($row, ['source', 'channel']));

            $existing = $this->existing($job->id, $email, $name, $phone);

            $values = array_filter([
                'applicant_name' => Str::limit($name !== '' ? $name : Str::before($email, '@'), 250, ''),
                'applicant_email' => $email ?: null,
                'applicant_phone' => $phone !== '' ? Str::limit($phone, 40, '') : null,
                'rating' => $rating >= 1 && $rating <= 5 ? $rating : null,
                'tags' => $tags !== [] ? array_slice($tags, 0, 20) : null,
                'cover_letter' => Spreadsheet::pick($row, ['cover letter', 'cover_letter', 'motivation']) ?: null,
            ], fn ($value) => $value !== null);

            if ($existing !== null) {
                // The employer's sheet wins for the working columns, but an
                // unreadable or blank status never resets a real one.
                if ($status !== null) {
                    $values['status'] = $status->value;
                }
                $existing->update($values);
                $application = $existing;
                $updated++;
            } else {
                $application = Application::create($values + [
                    'job_post_id' => $job->id,
                    'candidate_user_id' => null,
                    'status' => ($status ?? ApplicationStatus::New)->value,
                    'source' => $source,
                    'applied_at' => $this->date(Spreadsheet::pick($row, ['applied on', 'applied', 'date applied', 'application date', 'date'])) ?? now(),
                ]);
                $created++;
            }

            if ($note !== '' && ! $application->notes()->where('body', $note)->exists()) {
                $application->notes()->create(['author_user_id' => $authorUserId, 'body' => Str::limit($note, 5000, '')]);
            }
        }

        return ['created' => $created, 'updated' => $updated, 'skipped' => $skipped];
    }

    /** The row an earlier import (or the applicant themselves) already made. */
    private function existing(int $jobPostId, string $email, string $name, string $phone): ?Application
    {
        $query = Application::query()->where('job_post_id', $jobPostId);

        if ($email !== '') {
            return $query->whereRaw('lower(applicant_email) = ?', [$email])->first();
        }

        return $query
            ->whereNull('applicant_email')
            ->whereRaw('lower(applicant_name) = ?', [strtolower($name)])
            ->when($phone !== '', fn (Builder $q) => $q->where('applicant_phone', $phone))
            ->first();
    }

    private function source(string $text): string
    {
        $key = $this->squash($text);

        foreach (Application::SOURCES as $value => $label) {
            if ($key !== '' && ($key === $this->squash($value) || $key === $this->squash($label))) {
                return $value === 'site' ? 'import' : $value;
            }
        }

        return 'import';
    }

    private function date(string $text): ?Carbon
    {
        if ($text === '') {
            return null;
        }

        try {
            // Excel hands a typed date over as a serial day number.
            if (is_numeric($text) && (float) $text > 20000 && (float) $text < 80000) {
                return Carbon::create(1899, 12, 30)->addDays((int) $text);
            }

            $date = Carbon::parse($text);

            return $date->isFuture() ? null : $date;
        } catch (Throwable) {
            return null;
        }
    }

    private function squash(string $text): string
    {
        return strtolower((string) preg_replace('/[^a-z0-9]+/i', '', $text));
    }
}
