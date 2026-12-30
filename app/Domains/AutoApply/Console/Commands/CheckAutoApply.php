<?php

namespace App\Domains\AutoApply\Console\Commands;

use App\Domains\AutoApply\Contracts\ApplicationWriter;
use App\Domains\AutoApply\Contracts\PdfRenderer;
use App\Domains\AutoApply\Services\ChromePdfRenderer;
use App\Domains\AutoApply\Services\ClaudeApplicationWriter;
use Illuminate\Console\Command;
use Throwable;

/**
 * Says, part by part, whether this server can run auto apply: the switch, the
 * writer's key, and (the part that differs from host to host) whether a PDF
 * can actually be printed here. Changes nothing and sends nothing.
 */
class CheckAutoApply extends Command
{
    protected $signature = 'applications:auto-apply-check';

    protected $description = 'Check that this server can write, print and send auto applications';

    /** Where a Chrome or Chromium program usually is. */
    private const BROWSERS = [
        '/usr/bin/chromium', '/usr/bin/chromium-browser', '/usr/bin/google-chrome', '/usr/bin/google-chrome-stable',
        '/usr/bin/chrome-headless-shell', '/snap/bin/chromium', '/opt/google/chrome/chrome',
        'C:/Program Files/Google/Chrome/Application/chrome.exe', 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
    ];

    public function handle(ApplicationWriter $writer, PdfRenderer $renderer): int
    {
        $ok = true;

        // 1. The switch.
        $this->report(config('auto_apply.enabled'), 'Switched on', 'Switched off: add AUTO_APPLY_ENABLED=true to .env when everything below is ready.');
        $ok = $ok && config('auto_apply.enabled');

        // 2. The writer.
        if (! $writer->available()) {
            $this->report(false, '', 'The writer has no key: add ANTHROPIC_API_KEY=... to .env.');
            $ok = false;
        } elseif ($writer instanceof ClaudeApplicationWriter) {
            try {
                $this->report(true, 'The writer answers: '.$writer->check().' ('.config('auto_apply.model').')');
            } catch (Throwable $e) {
                $this->report(false, '', 'The writer does not accept the key or the model: '.$e->getMessage());
                $ok = false;
            }
        }

        // 3. The printer.
        $ok = $this->printer($renderer) && $ok;

        // 4. The mailbox.
        $from = config('auto_apply.from_address') ?: config('mail.from.address');
        $this->line("  Applications leave from: {$from} (under the job seeker's name, replies go to them).");

        $this->newLine();
        $ok ? $this->info('Ready.') : $this->warn('Not ready yet: see the lines marked NO.');

        return self::SUCCESS;
    }

    private function printer(PdfRenderer $renderer): bool
    {
        if (! function_exists('proc_open') && filled(config('auto_apply.pdf.chrome'))) {
            $this->report(false, '', 'PHP may not start programs here (proc_open is disabled), so Chrome cannot be used.');

            return false;
        }

        if (! $renderer->available()) {
            $found = array_values(array_filter(self::BROWSERS, 'is_file'));

            $this->report(false, '', 'Nothing is set up to print PDFs.');
            $this->line($found !== []
                ? '       A browser was found. Add this line to .env and run the check again: AUTO_APPLY_CHROME='.(str_contains($found[0], ' ') ? '"'.$found[0].'"' : $found[0])
                : '       No Chrome or Chromium was found in the usual places. Install one and set AUTO_APPLY_CHROME to its path, or set AUTO_APPLY_GOTENBERG_URL to a Gotenberg service.');

            return false;
        }

        try {
            $started = microtime(true);
            $pdf = $renderer->render('<html><head><style>@page{size:A4;margin:0}.p{width:210mm;height:297mm;overflow:hidden;font-family:Arial,sans-serif}</style></head><body><div class="p"><h1>Test page</h1><p>Printed by the auto apply check.</p></div></body></html>');

            $good = $pdf->pages === 1 && str_starts_with($pdf->bytes, '%PDF');
            $this->report($good, 'A test page printed in '.round(microtime(true) - $started, 1).' s ('.($renderer instanceof ChromePdfRenderer ? 'Chrome' : 'Gotenberg').', '.strlen($pdf->bytes).' bytes)', "The printer answered, but not with a one-page PDF ({$pdf->pages} pages).");

            return $good;
        } catch (Throwable $e) {
            $this->report(false, '', 'The test page could not be printed: '.$e->getMessage());

            return false;
        }
    }

    private function report(mixed $good, string $yes, string $no = ''): void
    {
        $good ? $this->line("  <info>OK</info>   {$yes}") : $this->line("  <comment>NO</comment>   {$no}");
    }
}
