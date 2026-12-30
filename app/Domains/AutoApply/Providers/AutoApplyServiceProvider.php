<?php

namespace App\Domains\AutoApply\Providers;

use App\Domains\AutoApply\Console\Commands\CheckAutoApply;
use App\Domains\AutoApply\Console\Commands\RunAutoApply;
use App\Domains\AutoApply\Contracts\ApplicationWriter;
use App\Domains\AutoApply\Contracts\PdfRenderer;
use App\Domains\AutoApply\Services\ChromePdfRenderer;
use App\Domains\AutoApply\Services\ClaudeApplicationWriter;
use App\Domains\AutoApply\Services\GotenbergPdfRenderer;
use App\Domains\AutoApply\Services\NoPdfRenderer;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Auto apply (docs/AUTO_APPLY.md): binds the writer and the PDF printer from
 * config, and registers the command, its schedule and the review page.
 */
class AutoApplyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ApplicationWriter::class, fn () => new ClaudeApplicationWriter(
            config('auto_apply.api_key'),
            (string) config('auto_apply.model'),
            (string) config('auto_apply.effort'),
        ));

        $this->app->singleton(PdfRenderer::class, function (): PdfRenderer {
            $pdf = (array) config('auto_apply.pdf');
            $driver = $pdf['driver'] ?: (filled($pdf['gotenberg_url'] ?? null) ? 'gotenberg' : (filled($pdf['chrome'] ?? null) ? 'chrome' : null));

            return match ($driver) {
                'chrome' => new ChromePdfRenderer((string) $pdf['chrome'], (int) $pdf['timeout']),
                'gotenberg' => new GotenbergPdfRenderer((string) $pdf['gotenberg_url'], (int) $pdf['timeout']),
                default => new NoPdfRenderer,
            };
        });
    }

    public function boot(): void
    {
        Route::middleware('web')->group(base_path('routes/auto-apply.php'));

        if ($this->app->runningInConsole()) {
            $this->commands([RunAutoApply::class, CheckAutoApply::class]);
        }

        $this->app->afterResolving(Schedule::class, function (Schedule $schedule): void {
            if (! config('auto_apply.enabled')) {
                return;
            }

            // In the background: writing one application takes minutes, and the
            // other scheduled work must not wait behind it.
            $schedule->command('applications:auto-apply')
                ->everyFifteenMinutes()
                ->withoutOverlapping(60)
                ->runInBackground();
        });
    }
}
