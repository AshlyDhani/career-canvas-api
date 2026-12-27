<?php

namespace App\Domains\Aggregation\Support;

use App\Domains\Aggregation\Enums\RunStatus;
use App\Domains\Aggregation\Models\Source;
use App\Domains\Aggregation\Models\SourceRun;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * How every job source is doing, for the admin: is it working, how many of its
 * jobs are on the site, and if it is failing, why, in plain words.
 *
 * The "has it gone quiet" limits are the ones `aggregation:health` uses (three
 * missed cycles, never less than a day), so the admin and the daily log agree.
 *
 * A collector that has stopped altogether (no scheduled task on the server) is
 * one problem, not one per source: it is reported by collector(), and the
 * sources keep the verdict of their last run instead of all turning "failing".
 *
 * Built once per request from a handful of grouped queries, whatever the
 * number of sources.
 */
class SourceReport
{
    public const OK = 'ok';

    public const FAILING = 'failing';

    public const EMPTY = 'empty';

    public const WAITING = 'waiting';

    public const OFF = 'off';

    /** State => [label, Filament colour, icon]. */
    public const STATES = [
        self::OK => ['Working', 'success', 'heroicon-m-check-circle'],
        self::FAILING => ['Failing', 'danger', 'heroicon-m-x-circle'],
        self::EMPTY => ['No live jobs', 'warning', 'heroicon-m-exclamation-triangle'],
        self::WAITING => ['Not run yet', 'gray', 'heroicon-m-clock'],
        self::OFF => ['Off', 'gray', 'heroicon-m-pause-circle'],
    ];

    private const BADGE_KEY = 'admin.sources.failing';

    /** Minutes a source may stay due before the collector counts as stopped (it runs every 15). */
    private const PATIENCE = 120;

    /** @var array<int, array<string, mixed>>|null */
    private ?array $all = null;

    /** @var array{last: Carbon|null, stalled: bool}|null */
    private ?array $collector = null;

    private int $liveJobs = 0;

    /**
     * Every source's entry, keyed by source id:
     * state, reason, live (jobs on the site now), total (jobs ever published
     * from it and still stored), new_week (jobs added in 7 days), failures
     * (failed runs since the last good one), last_run (the last finished run).
     *
     * @return array<int, array{state: string, reason: string, live: int, total: int, new_week: int, failures: int, last_run: SourceRun|null}>
     */
    public function all(): array
    {
        if ($this->all !== null) {
            return $this->all;
        }

        $byName = fn (bool $liveOnly) => DB::table('job_listings')
            ->whereNotNull('source_name')
            ->when($liveOnly, fn ($q) => $q
                ->where('status', 'published')
                ->where(fn ($d) => $d->whereNull('deadline_at')->orWhere('deadline_at', '>=', now())))
            ->select('source_name', DB::raw('count(*) as c'))
            ->groupBy('source_name')
            ->pluck('c', 'source_name');

        $live = $byName(true);
        $total = $byName(false);

        $newWeek = SourceRun::query()
            ->where('started_at', '>=', now()->subDays(7))
            ->select('source_id', DB::raw('sum(listings_created) as c'))
            ->groupBy('source_id')
            ->pluck('c', 'source_id');

        $finished = [RunStatus::Success->value, RunStatus::Failed->value];
        $lastRuns = SourceRun::query()
            ->whereIn('id', fn ($q) => $q->selectRaw('max(id)')->from('source_runs')->whereIn('status', $finished)->groupBy('source_id'))
            ->get()
            ->keyBy('source_id');

        // Failed runs since the source last worked: "5 runs in a row".
        $failures = DB::table('source_runs')
            ->join('sources', 'sources.id', '=', 'source_runs.source_id')
            ->where('source_runs.status', RunStatus::Failed->value)
            ->where(fn ($q) => $q->whereNull('sources.last_success_at')->orWhereColumn('source_runs.started_at', '>', 'sources.last_success_at'))
            ->select('source_runs.source_id', DB::raw('count(*) as c'))
            ->groupBy('source_runs.source_id')
            ->pluck('c', 'source_id');

        $all = [];
        $sources = Source::query()->get();

        // Two sources can share a name (an old entry kept switched off): their
        // jobs are the same jobs, counted once.
        $this->liveJobs = (int) $sources->pluck('name')->unique()->sum(fn (string $name): int => (int) ($live[$name] ?? 0));

        foreach ($sources as $source) {
            $entry = [
                'live' => (int) ($live[$source->name] ?? 0),
                'total' => (int) ($total[$source->name] ?? 0),
                'new_week' => (int) ($newWeek[$source->id] ?? 0),
                'failures' => (int) ($failures[$source->id] ?? 0),
                'last_run' => $lastRuns[$source->id] ?? null,
            ];

            [$state, $reason] = $this->judge($source, $entry);

            $all[$source->id] = ['state' => $state, 'reason' => $reason] + $entry;
        }

        return $this->all = $all;
    }

    /** @return array{state: string, reason: string, live: int, total: int, new_week: int, failures: int, last_run: SourceRun|null} */
    public function for(Source $source): array
    {
        return $this->all()[$source->id] ?? [
            'state' => self::WAITING, 'reason' => 'Not collected yet.', 'live' => 0, 'total' => 0, 'new_week' => 0, 'failures' => 0, 'last_run' => null,
        ];
    }

    /** Jobs on the site now that came from a source. */
    public function liveJobs(): int
    {
        $this->all();

        return $this->liveJobs;
    }

    /**
     * Is the collector itself running? The server's scheduled task starts it
     * every 15 minutes and it takes every source that is due, so a source left
     * due for hours means the task is not set up or has stopped. (Runs started
     * by hand do not hide that: they only reach the sources they name.)
     *
     * overdue: sources left waiting; since: when the first of them fell due;
     * last: when any source was last collected.
     *
     * @return array{stalled: bool, overdue: int, since: Carbon|null, last: Carbon|null}
     */
    public function collector(): array
    {
        if ($this->collector !== null) {
            return $this->collector;
        }

        $last = SourceRun::query()->max('started_at');
        $limit = now()->subMinutes(self::PATIENCE);

        $overdue = Source::query()->crawlable()->where('adapter', '!=', 'manual')->get()
            // When each one fell due: its frequency after the last run, or, never
            // run or sent back by "Check now", the moment it was last saved.
            ->map(fn (Source $source): Carbon => $source->last_run_at?->copy()->addMinutes($source->fetch_frequency_minutes)
                ?? $source->updated_at
                ?? $source->created_at
                ?? now()->subYear())
            ->filter(fn (Carbon $due): bool => $due->lt($limit));

        return $this->collector = [
            'stalled' => $overdue->isNotEmpty(),
            'overdue' => $overdue->count(),
            'since' => $overdue->min(),
            'last' => $last === null ? null : Carbon::parse($last),
        ];
    }

    /** What to tell the admin while the collector is stopped, or null while it runs. */
    public function collectorNotice(): ?string
    {
        $collector = $this->collector();

        if (! $collector['stalled']) {
            return null;
        }

        $waiting = $collector['overdue'].' '.Str::plural('source', $collector['overdue']).' '.($collector['overdue'] === 1 ? 'has' : 'have')
            .' been waiting to be collected, the longest for '.$collector['since']->diffForHumans(null, true).'.';

        return ($collector['last'] === null ? 'The collector has never run: ' : 'The collector is not running: ').$waiting
            .' No new jobs come in until it runs. It is started by the scheduled task (cron) on the server, which must run every minute: ask your host to check it.';
    }

    /** @return list<int> ids of the sources in one state */
    public function ids(string $state): array
    {
        return array_keys(array_filter($this->all(), fn (array $entry): bool => $entry['state'] === $state));
    }

    /** @return array<string, int> state => number of sources */
    public function counts(): array
    {
        return array_merge(array_fill_keys(array_keys(self::STATES), 0), array_count_values(array_column($this->all(), 'state')));
    }

    /**
     * How many sources are failing, for the badge on the admin menu. Shown on
     * every admin page, so it is kept for a few minutes instead of recounted.
     */
    public function failingCount(): int
    {
        return (int) $this->badge()['failing'];
    }

    /**
     * What the admin menu shows next to "Sources", kept for a few minutes
     * because the menu is on every admin page.
     *
     * @return array{failing: int, stalled: bool}
     */
    public function badge(): array
    {
        return Cache::remember(self::BADGE_KEY, 300, fn (): array => [
            'failing' => $this->counts()[self::FAILING],
            'stalled' => $this->collector()['stalled'],
        ]);
    }

    /** Forget what was read, after something changed in this request. */
    public function refresh(): void
    {
        $this->all = null;
        $this->collector = null;
        Cache::forget(self::BADGE_KEY);
    }

    /**
     * A collector error in plain words, with what to do about it. The raw
     * message (often a page of HTML) stays in the run log.
     */
    public static function explain(?string $error): string
    {
        $error = trim((string) $error);

        if ($error === '') {
            return 'The last run failed without saying why.';
        }

        $status = preg_match('/status code (\d{3})/i', $error, $m) === 1 ? (int) $m[1] : null;

        return match (true) {
            $status === 429 => 'The site is turning us away for asking too often (code 429). Raise "Check every" for this source, or wait: it usually clears by itself.',
            $status === 403 || $status === 401 => "The site is blocking the collector (code {$status}). It may have added bot protection. Check the link opens in a browser.",
            $status === 404 || $status === 410 => "The link no longer exists on the site (code {$status}). Find the new jobs page and update the link.",
            $status !== null && $status >= 500 => "The site itself is having problems (code {$status}). Usually temporary.",
            $status !== null => "The site answered with an error (code {$status}).",
            str_contains($error, 'Could not resolve host') => 'The website address cannot be found. The site may be down or may have moved: check the link.',
            (bool) preg_match('/cURL error 28|timed out|timeout/i', $error) => 'The site took too long to answer. Usually temporary.',
            (bool) preg_match('/cURL error (7|35|52|56|60)|SSL|certificate|Connection refused|reset by peer/i', $error) => 'The collector could not connect to the site (connection or security certificate problem).',
            default => Str::limit(trim((string) preg_replace('/\s+/', ' ', strip_tags(Str::before($error, "\n")))), 180),
        };
    }

    /**
     * @param  array{live: int, total: int, new_week: int, failures: int, last_run: SourceRun|null}  $entry
     * @return array{0: string, 1: string} state and reason
     */
    private function judge(Source $source, array $entry): array
    {
        if (! $source->is_enabled) {
            return [self::OFF, 'Switched off: this source is skipped.'];
        }

        if (! $source->robots_allowed) {
            return [self::OFF, 'Not collected: marked as not allowed by the site\'s robots.txt.'];
        }

        if ($source->adapter === 'manual') {
            return [self::OFF, 'Jobs from this source are added by hand, so there is nothing to collect.'];
        }

        $run = $entry['last_run'];

        if ($run === null) {
            return [self::WAITING, $this->collector()['stalled']
                ? 'Not collected yet, and the collector is not running.'
                : 'Not collected yet. The collector runs every 15 minutes.'];
        }

        if ($run->status === RunStatus::Failed) {
            $streak = $entry['failures'] > 1 ? ' Failed '.$entry['failures'].' runs in a row.' : '';

            return [self::FAILING, self::explain($run->error).$streak];
        }

        $success = $source->last_success_at;
        // Three missed cycles, and never less than a day.
        $maxAge = max($source->fetch_frequency_minutes * 3, 1440);

        if ($success === null) {
            return [self::FAILING, 'Has never completed a run.'];
        }

        $late = '';

        if ($success->lt(now()->subMinutes($maxAge))) {
            // Others are being collected and this one is not: its own problem.
            if (! $this->collector()['stalled']) {
                return [self::FAILING, 'No successful run since '.$success->diffForHumans().', although the collector is running. Its last run may have been cut short: use "Check now".'];
            }

            // Nothing is being collected: said once for all, on the page.
            $late = 'Not checked since '.$success->diffForHumans().'. ';
        }

        $mayBeEmpty = ! empty(((array) $source->config)['may_be_empty']);

        if ($entry['live'] === 0 && ! $mayBeEmpty) {
            return [self::EMPTY, $late.($run->listings_found > 0
                ? 'Runs without errors and found '.$run->listings_found.' at the last run, but none of its jobs are live on the site (expired, duplicates of other sources, or filtered out).'
                : 'Runs without errors but finds no jobs. The site\'s layout may have changed, so the reader needs updating.')];
        }

        if ($run->listings_found === 0 && $mayBeEmpty) {
            return [self::OK, $late.'Nothing advertised at the last run. That is normal for this source.'];
        }

        return [self::OK, $late.number_format($run->listings_found).' found at the last run, '.number_format($run->listings_created).' of them new.'];
    }
}
