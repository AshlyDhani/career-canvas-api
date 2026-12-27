<?php

namespace App\Filament\Resources\JobResource\Pages;

use App\Domains\Jobs\Models\Job;

/**
 * What ingestion does after writing a listing, done after a save in the panel
 * too: pick the Apply button from the fields and rebuild the search text.
 */
trait FinalisesListing
{
    protected function finaliseListing(Job $job): void
    {
        $job->syncApplyRouting(extractFromDescription: false);
        $job->save();
        $job->unsetRelation('category')->unsetRelation('company')->unsetRelation('location')->unsetRelation('hub');
        $job->refreshSearchDocument();
    }
}
