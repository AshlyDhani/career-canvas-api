<?php

namespace App\Domains\Social\Flyers\Templates;

use App\Domains\Social\Flyers\Canvas;
use App\Domains\Social\Flyers\FlyerContent;
use App\Domains\Social\Flyers\Font;
use App\Domains\Social\Flyers\Qr;
use GdImage;
use RuntimeException;

/**
 * What the five flyer designs share: the brand colours, the wordmark, the QR
 * box, the "apply at" block and the company logo tile. Every template draws on
 * a 1080x1350 grid.
 */
abstract class Template
{
    protected const NAVY = '#0a1930';

    protected const LIME = '#c6f24e';

    protected const WHITE = '#ffffff';

    /** Left and right page margin shared by the full-bleed designs. */
    protected const MARGIN = 88;

    /** The QR code is never drawn smaller than this (plus its white border). */
    private const QR_MIN = 180;

    private const QR_PADDING = 14;

    /** Room the footers keep for the QR box, whatever its exact size. */
    protected const QR_SLOT = 226;

    /** @var array<string, GdImage> */
    private static array $wordmarks = [];

    abstract public function draw(Canvas $c, FlyerContent $d): void;

    /**
     * The site wordmark. `light` has white lettering for dark backgrounds,
     * `dark` has navy lettering for light ones, and `navy` is the whole mark
     * in one colour for a lime background.
     */
    protected function wordmark(Canvas $c, float $x, float $y, float $height, string $variant): float
    {
        $file = $variant === 'light' ? 'logo-light.png' : 'logo-dark.png';

        if (! isset(self::$wordmarks[$file])) {
            $image = @imagecreatefrompng(public_path($file));

            if ($image === false) {
                throw new RuntimeException("The wordmark [public/$file] is missing or unreadable.");
            }

            self::$wordmarks[$file] = $image;
        }

        $image = self::$wordmarks[$file];
        $width = $height * imagesx($image) / imagesy($image);

        if ($variant === 'navy') {
            $c->silhouette($image, $x, $y, $width, $height, self::NAVY);
        } else {
            $c->image($image, $x, $y, $width, $height);
        }

        return $width;
    }

    /** Side of the white box the QR code sits in for this job's link. */
    protected function qrSize(Canvas $c, FlyerContent $d): float
    {
        return count(Qr::matrix($d->jobUrl)) * $this->qrModule($c, $d) + 2 * self::QR_PADDING;
    }

    /**
     * The QR code to the job page on a white rounded box. `$right` is the
     * box's right edge and `$centerY` its vertical centre. Returns the left
     * edge of the box.
     */
    protected function qr(Canvas $c, FlyerContent $d, float $right, float $centerY): float
    {
        $matrix = Qr::matrix($d->jobUrl);
        $module = $this->qrModule($c, $d);
        $size = count($matrix) * $module + 2 * self::QR_PADDING;
        $x = $c->snap($right - $size);
        $y = $c->snap($centerY - $size / 2);

        $c->roundRect($x, $y, $size, $size, 16, self::WHITE);

        foreach ($matrix as $row => $cells) {
            $run = 0;
            $count = count($cells);

            for ($col = 0; $col <= $count; $col++) {
                if ($col < $count && $cells[$col]) {
                    $run++;

                    continue;
                }

                if ($run > 0) {
                    $c->rect(
                        $x + self::QR_PADDING + ($col - $run) * $module,
                        $y + self::QR_PADDING + $row * $module,
                        $run * $module,
                        $module,
                        self::NAVY,
                    );
                    $run = 0;
                }
            }
        }

        return $x;
    }

    /** Height of the block footerText() draws. */
    protected function footerTextHeight(FlyerContent $d, float $domainSize = 54): float
    {
        return 38 + $domainSize * 1.16 + ($d->credit() === null ? 0 : 36);
    }

    /**
     * "Apply at / zimbabwejobs.co.zw / Listed via ..." starting at `$top`.
     */
    protected function footerText(Canvas $c, FlyerContent $d, float $x, float $top, float $maxWidth, string $lead, string $leadHex, string $domainHex, string $creditHex, float $domainSize = 54, string $leadFont = Font::TEXT, ?string $domain = null): void
    {
        $domain ??= $d->siteLabel;

        $y = $c->line($lead, $x, $top, 38, $leadFont, 30, $leadHex);

        $sizes = [];
        for ($size = $domainSize; $size >= 30; $size -= 2) {
            $sizes[] = $size;
        }

        $size = $c->fitSize($domain, Font::DISPLAY, $sizes, $maxWidth, -0.01);
        $y = $c->line($c->ellipsize($domain, Font::DISPLAY, $size, $maxWidth, -0.01), $x, $y, $domainSize * 1.16, Font::DISPLAY, $size, $domainHex, -0.01);

        if ($d->credit() !== null) {
            $c->line($c->ellipsize($d->credit(), Font::TEXT_MEDIUM, 22, $maxWidth), $x, $y + 8, 28, Font::TEXT_MEDIUM, 22, $creditHex);
        }
    }

    /**
     * Size the headline for a box: as large as fits, shrinking before it wraps
     * past the line limit, and ending in an ellipsis only as a last resort.
     *
     * @param  array{0: int, 1: int}  $range  largest and smallest size
     * @return array{size: float, lines: list<string>, lineHeight: float, height: float, tracking: float}
     */
    protected function fitHeadline(Canvas $c, string $text, float $maxWidth, float $maxHeight, array $range, float $lineHeight, float $tracking, int $maxLines = 4): array
    {
        $sizes = [];
        for ($size = $range[0]; $size >= $range[1]; $size -= 2) {
            $sizes[] = $size;
        }

        $fit = $c->fit($text, Font::DISPLAY, $sizes, $maxWidth, $maxHeight, $lineHeight, $tracking, $maxLines);

        return $fit + ['height' => count($fit['lines']) * $fit['lineHeight'], 'tracking' => $tracking];
    }

    /**
     * Draw a headline sized by fitHeadline(). Returns the bottom of the block.
     *
     * @param  array{size: float, lines: list<string>, lineHeight: float, height: float, tracking: float}  $fit
     */
    protected function drawHeadline(Canvas $c, array $fit, float $x, float $top, string $hex): float
    {
        $y = $top;

        foreach ($fit['lines'] as $line) {
            $y = $c->line($line, $x, $y, $fit['lineHeight'], Font::DISPLAY, $fit['size'], $hex, $fit['tracking']);
        }

        return $y;
    }

    /**
     * Size and draw a headline in one go, optionally centred in its box.
     *
     * @param  array{0: int, 1: int}  $range  largest and smallest size
     */
    protected function headline(Canvas $c, string $text, float $x, float $top, float $maxWidth, float $maxHeight, array $range, float $lineHeight, float $tracking, string $hex, int $maxLines = 4, bool $centerInBox = false): float
    {
        $fit = $this->fitHeadline($c, $text, $maxWidth, $maxHeight, $range, $lineHeight, $tracking, $maxLines);

        return $this->drawHeadline($c, $fit, $x, $centerInBox ? $top + max(0.0, ($maxHeight - $fit['height']) / 2) : $top, $hex);
    }

    /**
     * The company's logo on a white tile, or (with `$always`) the initials
     * tile the site shows when a company has no logo. A wide logo gets a wider
     * tile so it stays readable. Returns the width of the tile, 0 when nothing
     * was drawn.
     */
    protected function logoTile(Canvas $c, FlyerContent $d, float $x, float $y, float $size, float $radius, bool $always, ?string $ringHex = null): float
    {
        if ($d->logo !== null) {
            $aspect = imagesx($d->logo) / max(1, imagesy($d->logo));
            $inner = $size * 0.76;

            if ($aspect <= 1.3) {
                $tileWidth = $size;
                $ratio = min($inner / imagesx($d->logo), $inner / imagesy($d->logo));
                $w = imagesx($d->logo) * $ratio;
                $h = imagesy($d->logo) * $ratio;
            } else {
                $padding = $size * 0.16;
                $h = $inner * 0.82;
                $w = $h * $aspect;
                $maxWidth = $size * 2.7 - 2 * $padding;

                if ($w > $maxWidth) {
                    $w = $maxWidth;
                    $h = $w / $aspect;
                }

                $tileWidth = $w + 2 * $padding;
            }

            if ($ringHex !== null) {
                $c->roundRect($x - 2, $y - 2, $tileWidth + 4, $size + 4, $radius + 2, $ringHex);
            }

            $c->roundRect($x, $y, $tileWidth, $size, $radius, self::WHITE);
            $c->image($d->logo, $x + ($tileWidth - $w) / 2, $y + ($size - $h) / 2, $w, $h);

            return $tileWidth;
        }

        if (! $always || $d->initials === '') {
            return 0.0;
        }

        $c->roundRect($x, $y, $size, $size, $radius, $d->logoBackground);
        $fontSize = $size * (mb_strlen($d->initials) > 2 ? 0.32 : 0.4);
        $c->line($d->initials, $x + $size / 2, $y, $size, Font::DISPLAY, $fontSize, $d->logoForeground, 0.0, 'center');

        return $size;
    }

    /**
     * A row of up to three "LABEL / value" columns. They sit on an even
     * three-column grid when every value fits its column; a long value (a
     * salary range) makes the row pack by content width instead, and only
     * when that is still too wide is the longest value shortened.
     *
     * @param  list<array{0: string, 1: string}>  $items
     */
    protected function columns(Canvas $c, array $items, float $x, float $y, float $width, string $labelHex, string $valueHex): float
    {
        $items = array_slice($items, 0, 3);
        $count = count($items);

        if ($count === 0) {
            return $y;
        }

        $minGap = 44;
        $size = 34.0;
        $widths = [];

        foreach ([34.0, 32.0, 30.0, 28.0, 26.0] as $size) {
            $widths = array_map(
                fn (array $item): float => max($c->textWidth($item[0], Font::TEXT_SEMI, 22, 0.06), $c->textWidth($item[1], Font::TEXT_SEMI, $size)),
                $items,
            );

            if (array_sum($widths) + ($count - 1) * $minGap <= $width) {
                break;
            }
        }

        $over = array_sum($widths) + ($count - 1) * $minGap - $width;

        if ($over > 0) {
            $widest = (int) array_search(max($widths), $widths, true);
            $widths[$widest] -= $over;
        }

        $grid = ($width - 2 * 28) / 3;
        $onGrid = max($widths) <= $grid;
        $gap = $count > 1 ? min(72.0, ($width - array_sum($widths)) / ($count - 1)) : 0.0;
        $cx = $x;

        foreach ($items as $i => [$label, $value]) {
            if ($onGrid) {
                $cx = $x + $i * ($grid + 28);
            }

            $c->line($label, $cx, $y, 28, Font::TEXT_SEMI, 22, $labelHex, 0.06);
            $c->line($c->ellipsize($value, Font::TEXT_SEMI, $size, $widths[$i] + 1), $cx, $y + 34, 42, Font::TEXT_SEMI, $size, $valueHex);

            $cx += $widths[$i] + $gap;
        }

        return $y + 76;
    }

    /**
     * The facts for the three-column row: where, what kind of job, and the
     * closing date, with the salary taking the middle seat when it is known.
     *
     * @return list<array{0: string, 1: string}>
     */
    protected function facts(FlyerContent $d, string $where, string $kind): array
    {
        $items = [];

        if ($d->locationShort !== null) {
            $items[] = [$where, $d->locationShort];
        }

        if ($d->salary !== null) {
            $items[] = ['SALARY', $d->salary];
        } elseif ($d->type !== null) {
            $items[] = [$kind, $d->type];
        }

        if ($d->deadline !== null) {
            $items[] = ['CLOSES', (string) $d->closes(true)];
        }

        if (count($items) < 3 && $d->salary !== null && $d->type !== null) {
            $items[] = [$kind, $d->type];
        }

        return $items;
    }

    private function qrModule(Canvas $c, FlyerContent $d): float
    {
        return $c->snapUp(self::QR_MIN / count(Qr::matrix($d->jobUrl)));
    }
}
