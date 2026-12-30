<?php

namespace App\Domains\AutoApply\Support;

use Smalot\PdfParser\Parser;
use Throwable;

/** A printed document: the file, how many pages it came to, and whether any text was cut off. */
final class RenderedPdf
{
    /** @param  int|null  $clipped  boxes whose text did not fit; null when the renderer cannot tell */
    public function __construct(
        public readonly string $bytes,
        public readonly int $pages,
        public readonly ?int $clipped = null,
    ) {}

    public static function from(string $bytes, ?int $clipped = null): self
    {
        return new self($bytes, self::countPages($bytes), $clipped);
    }

    private static function countPages(string $bytes): int
    {
        $pages = preg_match_all('~/Type\s*/Page(?![a-zA-Z])~', $bytes);

        if ($pages > 0) {
            return (int) $pages;
        }

        // Page objects packed inside compressed streams: read the file properly.
        try {
            return count((new Parser)->parseContent($bytes)->getPages());
        } catch (Throwable) {
            return 0;
        }
    }
}
