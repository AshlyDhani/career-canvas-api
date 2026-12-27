<?php

namespace App\Domains\Aggregation\Support;

use App\Support\SafeHtml;
use Illuminate\Support\Facades\Log;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;

/**
 * Reads the words out of a PDF vacancy notice, so a posting published only as
 * a document still gets a searchable description (and a closing date we can
 * find). A scanned notice is a picture with no text in it: that returns null and
 * the page shows the document on its own.
 */
final class PdfText
{
    /** Below this many characters the "text" is stray marks from a scan. */
    private const MIN_USEFUL_CHARS = 120;

    private const MAX_CHARS = 30000;

    /** "POSITION : Workshop Superintendent", "GRADE : 7". */
    private const LABEL_ROW = '/^[A-Z][A-Za-z .\/&-]{2,28}\s:\s/';

    /** Tidied plain text of the document, or null when it holds none worth keeping. */
    public static function extract(string $bytes): ?string
    {
        try {
            $config = new Config;
            // Embedded pictures are no use to us and can be many megabytes.
            $config->setRetainImageContent(false);

            $text = (new Parser([], $config))->parseContent($bytes)->getText();
        } catch (\Throwable $e) {
            Log::info('Aggregation: PDF text could not be read', ['error' => $e->getMessage()]);

            return null;
        }

        $text = self::tidy($text);

        return mb_strlen($text) >= self::MIN_USEFUL_CHARS ? mb_substr($text, 0, self::MAX_CHARS) : null;
    }

    /**
     * Turn PDF line soup into paragraphs. A PDF breaks a sentence wherever the
     * page ran out of width, so lines are joined back together unless the next
     * one clearly starts something new: a bullet, a heading in capitals, a
     * "LABEL : value" row, or a line after one that ended a sentence short.
     */
    public static function tidy(string $text): string
    {
        $text = str_replace(["\r\n", "\r", "\t", "\u{00A0}"], ["\n", "\n", ' ', ' '], $text);
        // Bullet glyphs from symbol fonts come out as private-use characters.
        $text = preg_replace('/[\x{F000}-\x{F8FF}\x{2022}\x{25CF}\x{25AA}\x{2023}\x{27A2}\x{2756}]/u', "\u{2022}", $text) ?? $text;
        $text = preg_replace('/[^\S\n]+/u', ' ', $text) ?? $text;

        $paragraphs = [];
        $current = '';
        $previousLength = 0;

        foreach (explode("\n", $text) as $line) {
            $line = trim($line);

            if ($line === '') {
                if ($current !== '') {
                    $paragraphs[] = $current;
                    $current = '';
                }

                continue;
            }

            $startsNew = $current === ''
                || preg_match('/^(?:\x{2022}|[-*]\s|\(?\d{1,2}[.)]\s|\(?[a-z][.)]\s)/u', $line) === 1
                || self::isHeading($line)
                // A "LABEL : value" row stands alone: it neither joins the line
                // before it nor takes the one after.
                || preg_match(self::LABEL_ROW, $line) === 1
                || preg_match(self::LABEL_ROW, $current) === 1
                // The line before stopped well short of the margin at a full stop.
                || ($previousLength < 60 && preg_match('/[.:;!?]$/', $current) === 1)
                || self::isHeading($current);

            if ($startsNew && $current !== '') {
                $paragraphs[] = $current;
                $current = '';
            }

            $current = $current === '' ? $line : $current.' '.$line;
            $previousLength = mb_strlen($line);
        }

        if ($current !== '') {
            $paragraphs[] = $current;
        }

        return trim(implode("\n", $paragraphs));
    }

    /**
     * The tidied text (one paragraph per line) as the markup job bodies use:
     * capital-letter lines become headings, bullet runs become lists.
     */
    public static function toHtml(string $text): string
    {
        $escape = fn (string $line): string => htmlspecialchars($line, ENT_NOQUOTES | ENT_HTML5, 'UTF-8');
        $html = '';
        $items = [];

        $flush = function () use (&$html, &$items): void {
            if ($items !== []) {
                $html .= '<ul><li>'.implode('</li><li>', $items).'</li></ul>';
                $items = [];
            }
        };

        foreach (explode("\n", $text) as $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            if (preg_match('/^(?:\x{2022}|[-*]\s)\s*(.+)$/u', $line, $m) === 1) {
                $items[] = $escape($m[1]);

                continue;
            }

            $flush();
            $html .= self::isHeading($line) ? '<h3>'.$escape($line).'</h3>' : '<p>'.$escape($line).'</p>';
        }

        $flush();

        return SafeHtml::clean($html);
    }

    /**
     * A short line of two or more words in capitals ("KEY RESULT AREAS"). A
     * "GRADE : 7" row or a lone town in an address is not one.
     */
    private static function isHeading(string $line): bool
    {
        return mb_strlen($line) <= 70
            && preg_match('/[A-Z]{3}/', $line) === 1
            && mb_strtoupper($line) === $line
            && ! str_contains($line, ':')
            && str_word_count($line) >= 2
            && preg_match('/[.;,]$/', $line) !== 1;
    }
}
