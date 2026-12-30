<?php

namespace App\Domains\AutoApply\Services;

use App\Domains\AutoApply\Contracts\PdfRenderer;
use App\Domains\AutoApply\Support\RenderedPdf;
use App\Domains\AutoApply\Support\TemplateHtml;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Prints with a Chrome or Chromium program on this machine, run without a
 * window: the same engine a person uses when they print their CV to PDF, so
 * the design comes out as they made it.
 *
 * The browser is started without access to the network, in a folder of its
 * own that is deleted afterwards. The document is read twice: once to see
 * whether any text is cut off, once to print.
 */
class ChromePdfRenderer implements PdfRenderer
{
    public function __construct(
        private readonly ?string $binary,
        private readonly int $timeout = 60,
    ) {}

    public function available(): bool
    {
        return filled($this->binary) && function_exists('proc_open') && is_file((string) $this->binary);
    }

    public function render(string $html, array $pictures = []): RenderedPdf
    {
        if (! $this->available()) {
            throw new RuntimeException('No browser is set up on the server to make PDFs.');
        }

        $dir = storage_path('app/tmp/auto-apply-'.Str::random(16));
        File::ensureDirectoryExists($dir.'/profile');

        try {
            $page = $dir.DIRECTORY_SEPARATOR.'page.html';
            $pdf = $dir.DIRECTORY_SEPARATOR.'page.pdf';
            file_put_contents($page, TemplateHtml::printable($html, $pictures, Str::random(24)));
            $address = 'file:///'.ltrim(str_replace('\\', '/', $page), '/');

            $dom = $this->chrome($dir, ['--dump-dom', $address]);
            $clipped = preg_match('~<html[^>]*\bdata-clipped="(\d+)"~i', $dom, $m) === 1 ? (int) $m[1] : null;

            $this->chrome($dir, ['--no-pdf-header-footer', '--print-to-pdf='.$pdf, $address]);

            if (! is_file($pdf) || filesize($pdf) < 500) {
                throw new RuntimeException('The browser did not produce a PDF.');
            }

            return RenderedPdf::from((string) file_get_contents($pdf), $clipped);
        } finally {
            File::deleteDirectory($dir);
        }
    }

    /** @param  list<string>  $arguments */
    private function chrome(string $dir, array $arguments): string
    {
        $process = new Process([
            (string) $this->binary,
            '--headless=new',
            '--disable-gpu',
            '--disable-extensions',
            '--disable-background-networking',
            '--no-first-run',
            '--hide-scrollbars',
            // Shared hosts have no sandbox to give; the document is locked down by its own policy.
            '--no-sandbox',
            // No name resolves: the browser cannot reach the network at all.
            '--host-resolver-rules=MAP * ~NOTFOUND',
            '--user-data-dir='.$dir.DIRECTORY_SEPARATOR.'profile',
            ...$arguments,
        ]);
        $process->setTimeout($this->timeout);
        $process->run();

        if (! $process->isSuccessful()) {
            throw new RuntimeException('The browser could not print the document: '.Str::limit(trim($process->getErrorOutput()), 300));
        }

        return $process->getOutput();
    }
}
