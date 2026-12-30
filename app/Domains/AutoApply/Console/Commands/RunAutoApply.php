<?php

namespace App\Domains\AutoApply\Console\Commands;

use App\Domains\AutoApply\Exceptions\WriterUnavailable;
use App\Domains\AutoApply\Models\AutoApplyProfile;
use App\Domains\AutoApply\Services\AutoApply;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Looks for new adverts for everyone who has auto apply switched on, writes
 * the applications and sends them or leaves them for approval.
 *
 * One run reads only a few adverts (config auto_apply.per_run), starting with
 * whoever has waited longest, because each takes minutes to write. The
 * scheduler starts a run every quarter of an hour.
 */
class RunAutoApply extends Command
{
    protected $signature = 'applications:auto-apply
        {--user= : only this person, by account email or id}
        {--limit= : adverts to read in this run}
        {--dry-run : list the adverts that would be read, and write nothing}';

    protected $description = 'Write and send job applications for people who use auto apply';

    public function handle(AutoApply $autoApply): int
    {
        $dry = (bool) $this->option('dry-run');

        if (! $dry && ! $autoApply->ready()) {
            foreach ($autoApply->problems() as $problem) {
                $this->warn($problem);
            }

            return self::SUCCESS;
        }

        $budget = max(1, (int) ($this->option('limit') ?: config('auto_apply.per_run')));
        $only = $this->option('user');

        $profiles = AutoApplyProfile::query()
            ->where('allowed', true)
            ->where('enabled', true)
            ->when($only, fn ($q) => $q->whereHas('user', fn ($u) => $u->where('email', $only)->orWhere('id', (int) $only)))
            ->with('user')
            ->orderByRaw('CASE WHEN last_checked_at IS NULL THEN 0 ELSE 1 END')
            ->orderBy('last_checked_at')
            ->get();

        $total = ['read' => 0, 'sent' => 0, 'waiting' => 0, 'not_relevant' => 0, 'failed' => 0];

        foreach ($profiles as $profile) {
            if ($budget < 1) {
                break;
            }

            if (! $dry && ! $profile->mayRun()) {
                continue;
            }

            $this->line($profile->user?->email ?? "user {$profile->user_id}");

            try {
                $counts = $autoApply->run($profile, $budget, $dry, fn (string $line) => $this->line($line));
            } catch (WriterUnavailable $e) {
                $this->error($e->getMessage());
                Log::warning('Auto apply stopped: '.$e->getMessage());

                break;
            }

            $budget -= $counts['read'];
            foreach ($counts as $key => $value) {
                $total[$key] += $value;
            }
        }

        if (! $dry) {
            $autoApply->prune();
        }

        $this->info("Read {$total['read']}: {$total['sent']} sent, {$total['waiting']} waiting for approval, {$total['not_relevant']} not a fit, {$total['failed']} failed.");

        return self::SUCCESS;
    }
}
