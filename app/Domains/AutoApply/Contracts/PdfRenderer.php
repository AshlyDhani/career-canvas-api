<?php

namespace App\Domains\AutoApply\Contracts;

use App\Domains\AutoApply\Support\RenderedPdf;

/** Turns one HTML document into a PDF the way a browser prints it. */
interface PdfRenderer
{
    /** Whether it can work here and now (a program to run, a service to call). */
    public function available(): bool;

    /**
     * @param  array<string, string>  $pictures  file name => data URI
     *
     * @throws \RuntimeException when the document cannot be printed
     */
    public function render(string $html, array $pictures = []): RenderedPdf;
}
