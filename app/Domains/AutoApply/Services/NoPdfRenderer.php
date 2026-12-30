<?php

namespace App\Domains\AutoApply\Services;

use App\Domains\AutoApply\Contracts\PdfRenderer;
use App\Domains\AutoApply\Support\RenderedPdf;
use RuntimeException;

/** Stands in where no way of printing PDFs has been set up: auto apply then does not run. */
class NoPdfRenderer implements PdfRenderer
{
    public function available(): bool
    {
        return false;
    }

    public function render(string $html, array $pictures = []): RenderedPdf
    {
        throw new RuntimeException('Nothing is set up on this server to print PDFs.');
    }
}
