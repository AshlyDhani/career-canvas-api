<?php

namespace App\Domains\AutoApply\Services;

use App\Domains\AutoApply\Contracts\ApplicationWriter;
use App\Domains\AutoApply\Contracts\PdfRenderer;
use App\Domains\AutoApply\Enums\ApplicationState;
use App\Domains\AutoApply\Exceptions\WriterUnavailable;
use App\Domains\AutoApply\Mail\ApplicationReadyMail;
use App\Domains\AutoApply\Mail\JobApplicationMail;
use App\Domains\AutoApply\Models\AutoApplication;
use App\Domains\AutoApply\Models\AutoApplyProfile;
use App\Domains\AutoApply\Support\Draft;
use App\Domains\AutoApply\Support\RenderedPdf;
use App\Domains\AutoApply\Support\TemplateHtml;
use App\Domains\Candidate\Enums\ApplicationStatus;
use App\Domains\Candidate\Enums\JobSource;
use App\Domains\Candidate\Models\ApplicationTracker;
use App\Domains\Candidate\Models\Document;
use App\Domains\Jobs\Enums\JobStatus;
use App\Domains\Jobs\Models\Job;
use App\Models\User;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Auto apply, end to end: a person's own CV and cover letter (HTML files they
 * designed) are reworded for one advert, printed as PDFs and emailed to the
 * address the advert gives, with a copy to the person.
 *
 * Two rules shape everything here. Nothing reaches an employer unless both
 * PDFs printed the way the person's own files print (a letter that ran past
 * its page is held back). And in "review" mode nothing reaches an employer
 * until the person has pressed Send.
 */
class AutoApply
{
    private const PICTURE_TYPES = [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
        'gif' => 'image/gif', 'webp' => 'image/webp', 'svg' => 'image/svg+xml',
    ];

    public function __construct(
        private readonly ApplicationWriter $writer,
        private readonly PdfRenderer $renderer,
        private readonly JobMatcher $matcher,
    ) {}

    /**
     * What stops auto apply from running on this server, in words for an admin.
     *
     * @return array<int, string>
     */
    public function problems(): array
    {
        return array_values(array_filter([
            config('auto_apply.enabled') ? null : 'It is switched off: set AUTO_APPLY_ENABLED=true.',
            $this->writer->available() ? null : 'The writer has no key: set ANTHROPIC_API_KEY.',
            $this->renderer->available() ? null : 'Nothing is set up to print the PDFs: set AUTO_APPLY_CHROME to a Chrome or Chromium program, or AUTO_APPLY_GOTENBERG_URL.',
        ]));
    }

    public function ready(): bool
    {
        return $this->problems() === [];
    }

    public function canPrint(): bool
    {
        return $this->renderer->available();
    }

    // ---------------------------------------------------------------- set-up

    /**
     * Keep an uploaded CV or cover letter as the person's template.
     *
     * @param  'cv'|'cover'  $which
     *
     * @throws InvalidArgumentException when the file cannot be used
     */
    public function setTemplate(AutoApplyProfile $profile, string $which, string $html, ?string $fileName = null): void
    {
        if (! mb_check_encoding($html, 'UTF-8')) {
            $html = mb_convert_encoding($html, 'UTF-8', 'Windows-1252');
        }

        ['html' => $html, 'pictures' => $pictures] = TemplateHtml::detach($html);
        $html = TemplateHtml::clean($html);

        if (trim(strip_tags(TemplateHtml::body($html))) === '') {
            throw new InvalidArgumentException('That file has no text in it. Upload the HTML file of your '.($which === 'cv' ? 'CV' : 'cover letter').'.');
        }

        if (strlen($html) > (int) config('auto_apply.max_template_kb') * 1024) {
            throw new InvalidArgumentException('That file is too large. Keep the HTML under '.config('auto_apply.max_template_kb').' KB (pictures do not count).');
        }

        foreach ($pictures as $name => $data) {
            $this->addPicture($profile, $name, (string) base64_decode(Str::after($data, 'base64,'), true));
        }

        $profile->forceFill([
            "{$which}_template" => $html,
            "{$which}_template_name" => $fileName !== null ? Str::limit(basename($fileName), 200, '') : null,
            "{$which}_pages" => null,
            "{$which}_clipped" => null,
        ])->save();
    }

    /** Keep a picture a template shows (a photo, a QR code), under the file name the template uses for it. */
    public function addPicture(AutoApplyProfile $profile, string $name, string $bytes): void
    {
        $name = basename(str_replace('\\', '/', trim($name)));
        $type = self::PICTURE_TYPES[strtolower(pathinfo($name, PATHINFO_EXTENSION))] ?? null;

        if ($type === null || $bytes === '') {
            throw new InvalidArgumentException("\"{$name}\" is not a picture that can be used (JPG, PNG, GIF, WebP or SVG).");
        }

        $path = $profile->folder().'/pictures/'.sha1($name).'.'.strtolower(pathinfo($name, PATHINFO_EXTENSION));
        Storage::disk(AutoApplyProfile::DISK)->put($path, $bytes);

        $profile->assets = collect($profile->assets ?? [])
            ->reject(fn (array $asset) => $asset['name'] === $name)
            ->push(['name' => $name, 'path' => $path, 'mime' => $type])
            ->values()->all();

        // A picture changes how the pages print.
        $profile->forceFill(['cv_pages' => null, 'cv_clipped' => null, 'cover_pages' => null, 'cover_clipped' => null])->save();
    }

    public function removePicture(AutoApplyProfile $profile, string $name): void
    {
        $assets = collect($profile->assets ?? []);

        foreach ($assets->where('name', $name) as $asset) {
            Storage::disk(AutoApplyProfile::DISK)->delete($asset['path']);
        }

        $profile->assets = $assets->reject(fn (array $asset) => $asset['name'] === $name)->values()->all();
        $profile->forceFill(['cv_pages' => null, 'cv_clipped' => null, 'cover_pages' => null, 'cover_clipped' => null])->save();
    }

    /**
     * The person's pictures, ready to be set into a document.
     *
     * @return array<string, string> file name => data URI
     */
    public function pictures(AutoApplyProfile $profile): array
    {
        $disk = Storage::disk(AutoApplyProfile::DISK);
        $pictures = [];

        foreach ($profile->assets ?? [] as $asset) {
            if ($disk->exists($asset['path'])) {
                $pictures[$asset['name']] = 'data:'.$asset['mime'].';base64,'.base64_encode((string) $disk->get($asset['path']));
            }
        }

        return $pictures;
    }

    /**
     * Pictures the templates name that have not been uploaded.
     *
     * @return array<int, string>
     */
    public function missingPictures(AutoApplyProfile $profile): array
    {
        $named = array_merge(
            TemplateHtml::pictureNames((string) $profile->cv_template),
            TemplateHtml::pictureNames((string) $profile->cover_template),
        );
        $have = array_column($profile->assets ?? [], 'name');

        return array_values(array_unique(array_filter($named, fn (string $name) => ! in_array($name, $have, true)
            && array_key_exists(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::PICTURE_TYPES))));
    }

    /**
     * Print a template exactly as the person made it, and note how it prints
     * here (its pages, and any text already cut off). A tailored document is
     * later held against these numbers, not against a perfect page.
     *
     * @param  'cv'|'cover'  $which
     */
    public function printTemplate(AutoApplyProfile $profile, string $which): RenderedPdf
    {
        $pdf = $this->renderer->render((string) $profile->{"{$which}_template"}, $this->pictures($profile));

        $profile->forceFill(["{$which}_pages" => $pdf->pages, "{$which}_clipped" => $pdf->clipped ?? 0])->save();

        return $pdf;
    }

    /**
     * The certificates and other documents that go with every application, in
     * the order the person ticked them.
     *
     * @return Collection<int, Document>
     */
    public function documents(AutoApplyProfile $profile): Collection
    {
        $ids = array_values(array_map('intval', $profile->document_ids ?? []));

        if ($ids === []) {
            return new Collection;
        }

        return Document::query()
            ->where('user_id', $profile->user_id)
            ->whereIn('id', $ids)
            ->get()
            ->filter(fn (Document $document) => Storage::disk($document->disk)->exists($document->path))
            ->sortBy(fn (Document $document) => array_search($document->id, $ids, true))
            ->values();
    }

    /** Megabytes left for the person's documents once the cover letter and CV are in. */
    public function documentAllowance(): float
    {
        return max(1, (int) config('auto_apply.max_attachment_mb') - 2);
    }

    // ------------------------------------------------------------- the run

    /**
     * Look for new adverts for one person, write the applications, and send
     * them or leave them for the person, as they chose.
     *
     * @param  int  $budget  the most adverts to read now
     * @param  Closure(string): void|null  $say
     * @return array{read: int, sent: int, waiting: int, not_relevant: int, failed: int}
     *
     * @throws WriterUnavailable
     */
    public function run(AutoApplyProfile $profile, int $budget, bool $dryRun = false, ?Closure $say = null): array
    {
        $counts = ['read' => 0, 'sent' => 0, 'waiting' => 0, 'not_relevant' => 0, 'failed' => 0];
        $say ??= fn (string $line) => null;

        if (! $profile->mayRun()) {
            return $counts;
        }

        if (! $dryRun) {
            $this->closeStale($profile);
        }

        // Applications the person asked to have written again come first.
        $queued = AutoApplication::query()
            ->where('user_id', $profile->user_id)
            ->where('status', ApplicationState::Queued->value)
            ->with('job.company')
            ->oldest('updated_at')
            ->limit(max(0, $budget))
            ->get();

        foreach ($queued as $application) {
            $job = $application->job;
            $emails = $job ? JobMatcher::emails($job) : [];

            if ($emails === []) {
                $say("  closed, not written again: {$application->job_title}");
                $dryRun || $application->update(['status' => ApplicationState::Skipped, 'error' => 'The advert closed before this could be written again.']);

                continue;
            }

            $say("  writing again: {$application->job_title}");

            if ($dryRun) {
                continue;
            }

            $budget--;
            $counts['read']++;
            // Asked for by the person, so it waits for them whatever the mode.
            $this->tally($counts, $this->deliver($profile, $this->prepare($profile, $job, $emails, $application->note, $application), false));
        }

        $matches = $this->matcher->for($profile, min($budget, $this->leftToday($profile)));

        foreach ($matches as ['job' => $job, 'emails' => $emails]) {
            $say("  {$job->title}".($job->company ? " ({$job->company->name})" : '').' -> '.implode(', ', $emails));

            if ($dryRun) {
                continue;
            }

            $counts['read']++;
            $this->tally($counts, $this->deliver($profile, $this->prepare($profile, $job, $emails), $profile->sendsAtOnce()));
        }

        if (! $dryRun) {
            $profile->forceFill(['last_checked_at' => now()])->save();
        }

        return $counts;
    }

    /**
     * Write one application and print it. Whatever happens is recorded on the
     * application, except a writer that cannot be reached at all: then nothing
     * is recorded, so the advert is read again on a later run.
     *
     * @param  array<int, string>  $emails  the addresses the advert gives
     *
     * @throws WriterUnavailable
     */
    public function prepare(AutoApplyProfile $profile, Job $job, array $emails, ?string $note = null, ?AutoApplication $application = null): AutoApplication
    {
        $application ??= new AutoApplication(['user_id' => $profile->user_id, 'job_listing_id' => $job->id]);

        $application->fill(self::snapshot($job) + [
            'to_email' => $emails[0] ?? null,
            'warnings' => null,
            'error' => null,
        ]);

        try {
            if (! $profile->hasTemplates()) {
                throw new RuntimeException('Your CV and cover letter have not both been uploaded.');
            }

            $pictures = $this->pictures($profile);
            $this->measure($profile);

            $attached = $this->documents($profile)->pluck('original_name')->all();
            $draft = $this->writer->write($profile, $job, $emails, $attached, $note);
            $this->count($application, $draft);

            if (! $draft->relevant) {
                $application->fill(['status' => ApplicationState::NotRelevant, 'reason' => $draft->reason])->save();

                return $application;
            }

            [$coverHtml, $cover, $fault] = $this->cover($profile, $draft, $pictures);

            if ($fault !== null) {
                // One more go, told what was wrong with the first.
                $again = $this->writer->write($profile, $job, $emails, $attached, trim($note."\n\n"
                    ."Your first cover letter for this advert did not fit the page: {$fault}. Write the application again with a cover letter about a fifth shorter."));
                $this->count($application, $again);

                if ($again->relevant && trim(strip_tags($again->coverBody)) !== '') {
                    $draft = $again;
                    [$coverHtml, $cover, $fault] = $this->cover($profile, $draft, $pictures);
                }
            }

            [$cvHtml, $cv, $cvNote] = $this->cv($profile, $draft, $pictures);

            if (trim($draft->body) === '') {
                throw new RuntimeException('The writer returned no covering email.');
            }

            $warnings = $draft->warnings;
            if ($fault !== null) {
                $warnings[] = "The cover letter does not fit your page: {$fault}. Have it written again before sending.";
            }

            // Anything the person has to see or do holds the application back, even in automatic mode.
            $application->hold = $warnings !== [];

            if ($cvNote !== null) {
                $warnings[] = $cvNote;
            }

            $chosen = strtolower(trim((string) $draft->toEmail));

            $application->fill([
                'status' => ApplicationState::Review,
                'to_email' => in_array($chosen, $emails, true) ? $chosen : $emails[0],
                'subject' => $draft->subject !== '' ? $draft->subject : "Application for {$job->title} - ".$profile->senderName(),
                'body' => $draft->body,
                'reason' => $draft->reason,
                'warnings' => $warnings ?: null,
                'cover_html' => $coverHtml,
                'cv_html' => $cvHtml,
            ])->save();

            $disk = Storage::disk(AutoApplyProfile::DISK);
            $disk->put($application->folder().'/cover-letter.pdf', $cover->bytes);
            $disk->put($application->folder().'/cv.pdf', $cv->bytes);

            $application->update([
                'cover_path' => $application->folder().'/cover-letter.pdf',
                'cv_path' => $application->folder().'/cv.pdf',
            ]);
        } catch (WriterUnavailable $e) {
            throw $e;
        } catch (Throwable $e) {
            Log::warning('Auto apply: an application could not be prepared', ['user' => $profile->user_id, 'job' => $job->id, 'error' => $e->getMessage()]);

            $application->fill([
                'status' => ApplicationState::Failed,
                'error' => Str::limit($e->getMessage(), 500),
            ])->save();
        }

        return $application;
    }

    /**
     * Email the application to the employer, with a copy to the person.
     *
     * @throws RuntimeException with words for the person when it was not sent
     */
    public function send(AutoApplication $application): void
    {
        $profile = AutoApplyProfile::query()->where('user_id', $application->user_id)->first();

        if (! config('auto_apply.enabled') || $profile === null || ! $profile->allowed) {
            throw new RuntimeException('Auto apply is not switched on for this account.');
        }

        if (! $application->isWaiting()) {
            throw new RuntimeException($application->status === ApplicationState::Sent
                ? 'This application has already been sent.'
                : 'This application is not waiting to be sent.');
        }

        $job = $application->job;

        if ($job === null || $job->status !== JobStatus::Published || $job->isClosed()) {
            $application->update(['status' => ApplicationState::Skipped, 'error' => 'The advert closed before this was sent.']);

            throw new RuntimeException('This advert has closed, so the application was not sent.');
        }

        if (filter_var($application->to_email, FILTER_VALIDATE_EMAIL) === false || blank($application->subject) || blank($application->body)) {
            throw new RuntimeException('The address, the subject or the message is missing. Edit the email first.');
        }

        if (! $application->hasDocuments()) {
            throw new RuntimeException('The PDFs for this application are no longer stored. Have it written again.');
        }

        $documents = $this->documents($profile);

        if ($documents->sum('size') > $this->documentAllowance() * 1024 * 1024) {
            throw new RuntimeException('Your certificates and documents are too large together to email (over '.$this->documentAllowance().' MB). Untick some on the Auto apply page.');
        }

        try {
            Mail::to($application->to_email)->send(new JobApplicationMail($application, $profile, $documents));
        } catch (Throwable $e) {
            Log::error('Auto apply: an application could not be emailed', ['application' => $application->id, 'error' => $e->getMessage()]);
            $application->update(['error' => 'The email could not be sent: '.Str::limit($e->getMessage(), 300)]);

            throw new RuntimeException('The email could not be sent just now. Nothing went to the employer.', 0, $e);
        }

        $application->update(['status' => ApplicationState::Sent, 'sent_at' => now(), 'error' => null]);

        ApplicationTracker::query()->updateOrCreate(
            ['user_id' => $application->user_id, 'job_source' => JobSource::Listing->value, 'job_id' => $job->id],
            [
                'hub' => $job->hub?->slug,
                'status' => ApplicationStatus::Applied->value,
                'job_title' => $application->job_title,
                'company_name' => $application->company_name,
                'location' => $job->location_label,
                'job_url' => $application->job_url,
                'notes' => 'Sent by auto apply to '.$application->to_email.' on '.now()->format('j M Y').'.',
                'applied_at' => now(),
            ],
        );
    }

    /** The person chose not to send it. */
    public function skip(AutoApplication $application): void
    {
        if ($application->status === ApplicationState::Sent) {
            return;
        }

        $this->forgetDocuments($application);
        $application->update(['status' => ApplicationState::Skipped]);
    }

    /** Have it written again on the next run, with what the person asked for. */
    public function queue(AutoApplication $application, ?string $note = null): void
    {
        if ($application->status === ApplicationState::Sent) {
            throw new RuntimeException('This application has already been sent.');
        }

        $application->update(['status' => ApplicationState::Queued, 'note' => filled($note) ? Str::limit(trim((string) $note), 1000, '') : null, 'error' => null]);
    }

    /**
     * The person asks for one advert to be answered, whether or not a run
     * would have chosen it. It is written on the next run and waits for them.
     */
    public function request(AutoApplyProfile $profile, Job $job, ?string $note = null): AutoApplication
    {
        if (! $profile->mayRun()) {
            throw new RuntimeException('Auto apply is not switched on for your account yet.');
        }

        if (JobMatcher::emails($job) === []) {
            throw new RuntimeException('This advert does not take applications by email. Apply the way the advert says, then mark it as applied.');
        }

        $application = AutoApplication::query()->firstOrNew(['user_id' => $profile->user_id, 'job_listing_id' => $job->id]);

        if ($application->status === ApplicationState::Sent) {
            throw new RuntimeException('This application has already been sent.');
        }

        if (! $application->exists) {
            $application->fill(self::snapshot($job));
        }

        $application->fill(['status' => ApplicationState::Queued, 'note' => filled($note) ? Str::limit(trim((string) $note), 1000, '') : null, 'error' => null])->save();

        return $application;
    }

    /**
     * The person does not want this advert. Nothing is written for it, and
     * an application already waiting for it is not sent.
     */
    public function decline(User $user, Job $job): void
    {
        $application = AutoApplication::query()->firstOrNew(['user_id' => $user->id, 'job_listing_id' => $job->id]);

        if ($application->exists) {
            $this->skip($application);

            return;
        }

        $application->fill(self::snapshot($job) + ['status' => ApplicationState::Skipped])->save();
    }

    /** Undo a "not interested" on an advert nothing was ever written for. */
    public function reconsider(User $user, Job $job): void
    {
        AutoApplication::query()
            ->where('user_id', $user->id)
            ->where('job_listing_id', $job->id)
            ->where('status', ApplicationState::Skipped->value)
            ->whereNull('model')
            ->delete();
    }

    /**
     * The person applied for this advert themselves (on the employer's site,
     * by their own email, in person). It goes into their job tracker, and
     * auto apply leaves the advert alone from here on.
     */
    public function appliedByHand(User $user, Job $job, ?CarbonInterface $on = null): void
    {
        $waiting = AutoApplication::query()->where('user_id', $user->id)->where('job_listing_id', $job->id)->first();

        if ($waiting !== null) {
            $this->skip($waiting);
        }

        ApplicationTracker::query()->updateOrCreate(
            ['user_id' => $user->id, 'job_source' => JobSource::Listing->value, 'job_id' => $job->id],
            [
                'hub' => $job->hub?->slug,
                'status' => ApplicationStatus::Applied->value,
                'job_title' => Str::limit($job->title, 250, ''),
                'company_name' => $job->company?->name,
                'location' => $job->location_label,
                'job_url' => route('jobs.show', $job->slug),
                'applied_at' => $on ?? now(),
            ],
        );
    }

    /**
     * Remove the stored PDFs of applications past the keeping time. The record
     * of what was sent, and to whom, stays.
     */
    public function prune(): int
    {
        $old = AutoApplication::query()
            ->whereNotNull('cv_path')
            ->where('created_at', '<', now()->subDays(max(7, (int) config('auto_apply.keep_days'))))
            ->where('status', '!=', ApplicationState::Review->value)
            ->limit(200)
            ->get();

        $old->each(fn (AutoApplication $application) => $this->forgetDocuments($application));

        return $old->count();
    }

    // ------------------------------------------------------------ internals

    /**
     * Send it, or tell the person it is waiting for them.
     *
     * @return 'sent'|'waiting'|'not_relevant'|'failed'
     */
    private function deliver(AutoApplyProfile $profile, AutoApplication $application, bool $atOnce): string
    {
        if ($application->status === ApplicationState::NotRelevant) {
            return 'not_relevant';
        }

        if ($application->status !== ApplicationState::Review) {
            return 'failed';
        }

        if ($atOnce && ! $application->hold) {
            try {
                $this->send($application);

                return 'sent';
            } catch (RuntimeException) {
                // Left waiting: the reason is on the application for the person to read.
            }
        }

        try {
            if (filled($profile->replyAddress())) {
                Mail::to($profile->replyAddress())->send(new ApplicationReadyMail($application, $profile));
            }
        } catch (Throwable $e) {
            Log::warning('Auto apply: the person could not be told an application is waiting', ['application' => $application->id, 'error' => $e->getMessage()]);
        }

        return 'waiting';
    }

    /**
     * What is kept of an advert, so the record still reads once the advert is gone.
     *
     * @return array{job_title: string, company_name: ?string, job_url: string}
     */
    private static function snapshot(Job $job): array
    {
        return [
            'job_title' => Str::limit($job->title, 250, ''),
            'company_name' => $job->company?->name,
            'job_url' => route('jobs.show', $job->slug),
        ];
    }

    /** @param  array<string, int>  $counts */
    private function tally(array &$counts, string $outcome): void
    {
        $counts[$outcome]++;
    }

    /** Adverts that may still be read for this person today. */
    private function leftToday(AutoApplyProfile $profile): int
    {
        $today = AutoApplication::query()
            ->where('user_id', $profile->user_id)
            ->where('created_at', '>=', now()->startOfDay())
            // An advert the person set aside before anything was written cost nothing.
            ->where(fn ($q) => $q->whereNotNull('model')->orWhere('status', '!=', ApplicationState::Skipped->value));

        $written = (clone $today)->whereIn('status', [ApplicationState::Review->value, ApplicationState::Sent->value, ApplicationState::Skipped->value, ApplicationState::Queued->value])->count();
        $read = $today->count();

        // Adverts judged "not a fit" cost a reading too: three readings for each application allowed.
        return max(0, min($profile->dailyLimit() - $written, $profile->dailyLimit() * 3 - $read));
    }

    /** Applications still waiting whose advert has closed or gone. */
    private function closeStale(AutoApplyProfile $profile): void
    {
        AutoApplication::query()
            ->where('user_id', $profile->user_id)
            ->where('status', ApplicationState::Review->value)
            ->with('job')
            ->get()
            ->filter(fn (AutoApplication $application) => $application->job === null || $application->job->status !== JobStatus::Published || $application->job->isClosed())
            ->each(function (AutoApplication $application): void {
                $this->forgetDocuments($application);
                $application->update(['status' => ApplicationState::Skipped, 'error' => 'The advert closed before this was sent.']);
            });
    }

    /** Make sure we know how the person's own files print before a tailored one is judged. */
    private function measure(AutoApplyProfile $profile): void
    {
        foreach (['cv', 'cover'] as $which) {
            if ($profile->{"{$which}_pages"} === null) {
                $this->printTemplate($profile, $which);
            }
        }
    }

    /**
     * @param  array<string, string>  $pictures
     * @return array{0: string, 1: RenderedPdf, 2: string|null} the letter, its PDF, and what is wrong with it
     */
    private function cover(AutoApplyProfile $profile, Draft $draft, array $pictures): array
    {
        if (trim(strip_tags($draft->coverBody)) === '') {
            throw new RuntimeException('The writer returned an empty cover letter.');
        }

        $html = TemplateHtml::withBody((string) $profile->cover_template, $draft->coverBody);
        $pdf = $this->renderer->render($html, $pictures);

        return [$html, $pdf, self::fault($pdf, $profile->cover_pages, $profile->cover_clipped)];
    }

    /**
     * The CV with the writer's changes, or the person's own CV untouched when
     * the changes spoil the page: their CV is a good CV either way.
     *
     * @param  array<string, string>  $pictures
     * @return array{0: string, 1: RenderedPdf, 2: string|null} the CV, its PDF, and a note for the person
     */
    private function cv(AutoApplyProfile $profile, Draft $draft, array $pictures): array
    {
        $own = (string) $profile->cv_template;
        $edited = TemplateHtml::applyEdits($own, $draft->cvEdits);

        if ($edited['applied'] === 0) {
            return [$own, $this->renderer->render($own, $pictures), null];
        }

        $pdf = $this->renderer->render($edited['html'], $pictures);

        if (self::fault($pdf, $profile->cv_pages, $profile->cv_clipped) === null) {
            return [$edited['html'], $pdf, null];
        }

        return [$own, $this->renderer->render($own, $pictures), 'The changes written for your CV did not fit your page design, so your CV is attached as you made it.'];
    }

    /** What is wrong with a printed document, held against how the person's own file prints. */
    private static function fault(RenderedPdf $pdf, ?int $pages, ?int $clipped): ?string
    {
        if ($pages !== null && $pdf->pages > $pages) {
            return "it ran to {$pdf->pages} pages where yours has {$pages}";
        }

        if ($pdf->clipped !== null && $pdf->clipped > (int) $clipped) {
            return 'some of its text runs past the end of the page and is cut off';
        }

        return null;
    }

    private function count(AutoApplication $application, Draft $draft): void
    {
        $application->model = $draft->model;
        $application->input_tokens = (int) $application->input_tokens + $draft->inputTokens;
        $application->output_tokens = (int) $application->output_tokens + $draft->outputTokens;
    }

    private function forgetDocuments(AutoApplication $application): void
    {
        if ($application->exists && (filled($application->cv_path) || filled($application->cover_path))) {
            Storage::disk(AutoApplyProfile::DISK)->deleteDirectory($application->folder());
            $application->update(['cv_path' => null, 'cover_path' => null]);
        }
    }
}
