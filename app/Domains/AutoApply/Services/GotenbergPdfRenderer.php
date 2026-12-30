<?php

namespace App\Domains\AutoApply\Services;

use App\Domains\AutoApply\Contracts\PdfRenderer;
use App\Domains\AutoApply\Support\RenderedPdf;
use App\Domains\AutoApply\Support\TemplateHtml;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Prints through a Gotenberg service (Chromium behind an HTTP API), for a
 * server that cannot run a browser itself. It cannot say whether text was cut
 * off, only how many pages came out.
 */
class GotenbergPdfRenderer implements PdfRenderer
{
    public function __construct(
        private readonly ?string $url,
        private readonly int $timeout = 60,
    ) {}

    public function available(): bool
    {
        return filled($this->url);
    }

    public function render(string $html, array $pictures = []): RenderedPdf
    {
        if (! $this->available()) {
            throw new RuntimeException('No PDF service is set up.');
        }

        $response = Http::timeout($this->timeout)
            ->attach('files', TemplateHtml::printable($html, $pictures), 'index.html')
            ->post(rtrim((string) $this->url, '/').'/forms/chromium/convert/html', [
                'preferCssPageSize' => 'true',
                'printBackground' => 'true',
                'marginTop' => '0', 'marginBottom' => '0', 'marginLeft' => '0', 'marginRight' => '0',
            ]);

        if (! $response->successful() || ! str_starts_with($response->body(), '%PDF')) {
            throw new RuntimeException('The PDF service could not print the document (HTTP '.$response->status().').');
        }

        return RenderedPdf::from($response->body());
    }
}
