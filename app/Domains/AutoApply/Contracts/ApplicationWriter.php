<?php

namespace App\Domains\AutoApply\Contracts;

use App\Domains\AutoApply\Exceptions\WriterUnavailable;
use App\Domains\AutoApply\Models\AutoApplyProfile;
use App\Domains\AutoApply\Support\Draft;
use App\Domains\Jobs\Models\Job;

/** Reads one advert and tailors a person's cover letter, CV and covering email to it. */
interface ApplicationWriter
{
    public function available(): bool;

    /**
     * @param  array<int, string>  $emails  the addresses the advert gives
     * @param  array<int, string>  $attachments  names of the documents that go with the application
     * @param  string|null  $note  what the person asked for when they had it written again
     *
     * @throws WriterUnavailable when the writer cannot be used just now
     * @throws \RuntimeException when nothing usable came back for this advert
     */
    public function write(AutoApplyProfile $profile, Job $job, array $emails, array $attachments = [], ?string $note = null): Draft;
}
