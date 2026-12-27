<?php

namespace App\Domains\Social\Flyers\Templates;

use App\Domains\Social\Flyers\Canvas;
use App\Domains\Social\Flyers\FlyerContent;
use App\Domains\Social\Flyers\Font;

/**
 * Lime Split: a loud "NOW HIRING" on lime over a navy strip of facts. Made
 * for trades and operations roles, where the shout does the work.
 */
final class LimeSplit extends Template
{
    public function draw(Canvas $c, FlyerContent $d): void
    {
        $m = self::MARGIN;
        $width = $c->width - 2 * $m;
        $facts = $this->facts($d, 'LOCATION', 'JOB TYPE');

        // The navy strip needs at least this much; the lime block gets the rest.
        $navyHeight = 56 + ($facts === [] ? 0 : 76 + 30) + self::QR_SLOT + 60;
        $lowestSplit = $c->height - $navyHeight;

        $c->fill(self::NAVY);
        $c->rect(0, 0, $c->width, $lowestSplit, self::LIME);

        // Header: wordmark in one colour, category in an outlined pill.
        $this->wordmark($c, $m, 72, 54, 'navy');

        if ($d->category !== null) {
            $label = mb_strtoupper($d->category);
            $pillWidth = $c->textWidth($label, Font::TEXT_BOLD, 24, 0.02) + 46;
            $c->borderedRect($c->width - $m - $pillWidth, 74, $pillWidth, 50, 25, 3, self::NAVY, self::LIME);
            $c->line($label, $c->width - $m - $pillWidth + 23, 74, 50, Font::TEXT_BOLD, 24, self::NAVY, 0.02);
        }

        // NOW / HIRING.
        $y = 196;
        $y = $c->line('NOW', $m - 6, $y, 136, Font::DISPLAY, 156, self::NAVY, -0.04);
        $y = $c->line('HIRING', $m - 6, $y, 136, Font::DISPLAY, 156, self::NAVY, -0.04);
        $y += 30;
        $c->rect($m, $y, 160, 6, self::NAVY);
        $y += 6 + 30;

        // Job title, then the employer.
        $companyHeight = $d->company === null ? 0 : 22 + 60;
        $y = $this->headline($c, $d->title, $m, $y, $width, $lowestSplit - 60 - $companyHeight - $y, [108, 44], 1.04, -0.015, self::NAVY);

        if ($d->company !== null) {
            $x = $m;
            $y += 22;
            $tile = $this->logoTile($c, $d, $m, $y, 60, 14, false);

            if ($tile > 0) {
                $x += $tile + 18;
            }

            $size = $c->fitSize($d->company, Font::TEXT_SEMI, [40, 38, 36, 34, 32], $m + $width - $x);
            $c->line($c->ellipsize($d->company, Font::TEXT_SEMI, $size, $m + $width - $x), $x, $y, 60, Font::TEXT_SEMI, $size, self::NAVY);
            $y += 60;
        }

        // A short title leaves the lime block shorter, never with a hole in it.
        $split = min($lowestSplit, max($y + 64, 770));
        $c->rect(0, $split, $c->width, $lowestSplit - $split + 1, self::NAVY);

        // Navy strip: facts, then where to apply and the QR code.
        if ($facts !== []) {
            $this->columns($c, $facts, $m, $split + 60, $width, self::LIME, self::WHITE);
        }

        $qrCenter = $c->height - 60 - self::QR_SLOT / 2;
        $qrLeft = $this->qr($c, $d, $c->width - $m, $qrCenter);
        $this->footerText(
            $c, $d, $m, $qrCenter + self::QR_SLOT / 2 - $this->footerTextHeight($d, 52) - 6, $qrLeft - $m - 36,
            'Full details and how to apply:', '#b9c6dc', self::LIME, '#8fa0bb', 52,
        );
    }
}
