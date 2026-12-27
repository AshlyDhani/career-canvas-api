<?php

namespace App\Domains\Social\Contracts;

use App\Domains\Jobs\Models\Job;
use App\Domains\Social\Support\Flyer;

interface MakesFlyers
{
    /** Template keys a flyer can be rendered with. */
    public const TEMPLATES = ['navy-bold', 'lime-split', 'clean-card', 'remote', 'cruise'];

    /**
     * The flyer for a job. A job that has its own flyer (`flyer_url`) always
     * gets that one back, untouched; `$template` only matters for the rest,
     * and null lets the maker choose (remote and cruise jobs have their own).
     */
    public function for(Job $job, ?string $template = null): Flyer;

    /** Does this job carry its own usable flyer image? */
    public function hasOriginal(Job $job): bool;
}
