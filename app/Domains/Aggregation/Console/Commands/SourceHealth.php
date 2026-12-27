<?php

namespace App\Domains\Aggregation\Console\Commands;

use App\Domains\Aggregation\Models\Source;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Daily check that every enabled source is still delivering jobs. A source is
 * flagged when it has not succeeded recently (site down, blocked, layout
 * changed) or when it succeeds but has no live jobs left. Problems are logged
 * as warnings and the command exits non-zero, so a monitor can alert on it.
 */
class SourceHealth extends Command
{
    protected $signature = 'aggregation:health';

    protected $description = 'Report enabled sources that are failing or have gone empty';

    public function handle(): int
    {
        $live = DB::table('job_listings')
            ->where('status', 'published')
            ->where(fn ($q) => $q->whereNull('deadline_at')->orWhere('deadline_at', '>=', now()))
            ->select('source_name', DB::raw('count(*) as c'))
            ->groupBy('source_name')
            ->pluck('c', 'source_name');

        $rows = [];
        $problems = 0;

        foreach (Source::where('is_enabled', true)->orderBy('name')->get() as $source) {
            // Allow three missed cycles, and never less than a day.
            $maxAge = max($source->fetch_frequency_minutes * 3, 1440);
            $success = $source->last_success_at ? Carbon::parse($source->last_success_at) : null;
            $count = (int) ($live[$source->name] ?? 0);

            $issue = match (true) {
                $success === null => 'never succeeded',
                $success->lt(now()->subMinutes($maxAge)) => 'no success since '.$success->diffForHumans(),
                // A council or bank that posts a few times a year (`may_be_empty`).
                $count === 0 && empty(((array) $source->config)['may_be_empty']) => 'no live jobs',
                default => null,
            };

            if ($issue !== null) {
                $problems++;
                Log::warning("Aggregation source [{$source->slug}] needs attention: {$issue}");
            }

            $rows[] = [$source->slug, $count, $success?->diffForHumans() ?? 'never', $issue ?? 'ok'];
        }

        $this->table(['Source', 'Live jobs', 'Last success', 'Status'], $rows);
        $problems > 0 ? $this->warn("{$problems} source(s) need attention.") : $this->info('All sources healthy.');

        return $problems > 0 ? self::FAILURE : self::SUCCESS;
    }
}
