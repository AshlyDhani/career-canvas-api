<?php

namespace App\Domains\Aggregation\Enums;

/** Lifecycle of a single source scrape execution (`source_runs.status`). */
enum RunStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Success = 'success';
    case Failed = 'failed';
}
