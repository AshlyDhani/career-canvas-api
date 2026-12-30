<?php

use App\Domains\AutoApply\Contracts\ApplicationWriter;
use App\Domains\AutoApply\Contracts\PdfRenderer;
use App\Domains\AutoApply\Models\AutoApplyProfile;
use App\Domains\AutoApply\Support\Draft;
use App\Domains\AutoApply\Support\RenderedPdf;
use App\Domains\Jobs\Models\Category;
use App\Domains\Jobs\Models\Job;
use App\Models\User;

/*
| Stand-ins for the two outside parts of auto apply, so no test pays for a
| written application or needs a browser: a writer that returns what the test
| tells it to, and a printer that "prints" one page per PAGEBREAK it finds.
| Required by each test file here; guarded so several requires never redeclare.
*/
if (! class_exists('FakeWriter')) {
    class FakeWriter implements ApplicationWriter
    {
        /** @var array<int, array{job: Job, emails: array<int, string>, attachments: array<int, string>, note: ?string}> */
        public array $calls = [];

        /** @var array<int, Draft|Throwable> answers in turn; the last one repeats */
        public array $answers = [];

        public function available(): bool
        {
            return true;
        }

        public function write(AutoApplyProfile $profile, Job $job, array $emails, array $attachments = [], ?string $note = null): Draft
        {
            $this->calls[] = compact('job', 'emails', 'attachments', 'note');

            $answer = count($this->answers) > 1 ? array_shift($this->answers) : ($this->answers[0] ?? fakeDraft());

            return $answer instanceof Throwable ? throw $answer : $answer;
        }
    }

    class FakePrinter implements PdfRenderer
    {
        /** @var array<int, string> every document printed */
        public array $printed = [];

        public function available(): bool
        {
            return true;
        }

        public function render(string $html, array $pictures = []): RenderedPdf
        {
            $this->printed[] = $html;

            return new RenderedPdf('%PDF-1.4 '.md5($html), 1 + substr_count($html, 'PAGEBREAK'), substr_count($html, 'OVERFLOW'));
        }
    }

    function fakeDraft(array $with = []): Draft
    {
        return new Draft(...array_merge([
            'relevant' => true,
            'reason' => 'Your helpdesk and network experience match what the advert asks for.',
            'toEmail' => null,
            'subject' => 'Application for IT Officer',
            'body' => "Dear Sir or Madam\n\nPlease find attached my application for the post of IT Officer.\n\nTendai Moyo\n0771 000 000",
            'coverBody' => '<div class="page"><p>Dear Hiring Manager</p><p>I am applying for the post of IT Officer.</p></div>',
            'cvEdits' => [['find' => '<h2>IT Technician</h2>', 'replace' => '<h2>IT Officer</h2>']],
            'warnings' => [],
            'model' => 'fake-model',
            'inputTokens' => 1200,
            'outputTokens' => 800,
        ], $with));
    }

    /** Swap the writer and the printer for the stand-ins and switch the feature on. */
    function fakeAutoApply(): array
    {
        config(['auto_apply.enabled' => true, 'auto_apply.per_run' => 5]);

        app()->instance(ApplicationWriter::class, $writer = new FakeWriter);
        app()->instance(PdfRenderer::class, $printer = new FakePrinter);

        return [$writer, $printer];
    }

    /** A job seeker with auto apply set up: allowed, switched on, both templates in. */
    function autoApplicant(array $with = []): AutoApplyProfile
    {
        $taken = User::query()->where('email', 'tendai@example.com')->exists();
        $user = User::factory()->candidate()->create(['name' => 'Tendai Moyo', 'email' => $taken ? fake()->unique()->safeEmail() : 'tendai@example.com']);

        return AutoApplyProfile::create(array_merge([
            'user_id' => $user->id,
            'allowed' => true,
            'enabled' => true,
            'mode' => AutoApplyProfile::MODE_REVIEW,
            'cv_template' => '<html><head><style>.page{width:210mm}</style></head><body><div class="page"><h1>Tendai Moyo</h1><h2>IT Technician</h2><p>Five years of helpdesk and network support.</p></div></body></html>',
            'cover_template' => '<html><head><style>.page{width:210mm}</style></head><body><div class="page"><p>Dear Sir</p><p>My letter.</p></div></body></html>',
            'categories' => ['Technology'],
            'daily_limit' => 5,
            'sender_name' => 'Tendai Moyo',
            'reply_to' => $user->email,
            'jobs_since' => now()->subDay(),
        ], $with));
    }

    /** An open advert that takes applications by email, in the Technology field unless told otherwise. */
    function emailJob(array $with = [], string $category = 'Technology'): Job
    {
        return Job::factory()->create(array_merge([
            'title' => 'IT Officer',
            'category_id' => Category::firstOrCreate(['name' => $category], ['slug' => Str::slug($category)])->id,
            'description' => '<p>We need an IT Officer to run the helpdesk and the network.</p>',
            'application_instructions' => 'Email your CV and cover letter to hr@acme.co.zw before the closing date.',
            'apply_url' => null,
            'published_at' => now()->subHour(),
            'deadline_at' => now()->addWeeks(2),
        ], $with));
    }
}
