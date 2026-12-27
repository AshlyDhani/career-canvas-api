<?php

namespace App\Domains\Social\Flyers\Templates;

use App\Domains\Social\Flyers\Canvas;
use App\Domains\Social\Flyers\FlyerContent;
use App\Domains\Social\Flyers\Font;
use App\Domains\Social\Flyers\Icons;

/**
 * Navy Bold: white headline on navy with a full-width lime footer. The quiet,
 * confident one, used for well-known employers.
 */
final class NavyBold extends Template
{
    /** The bird from the logo, drawn large and faint behind the text. */
    private const BIRD = [
        [[0, 40], [380, 110], [420, 170], [90, 170]],
        [[120, 260], [330, 200], [370, 200], [170, 330]],
        [[60, 600], [400, 190], [470, 60], [540, 40], [620, 70], [500, 100], [420, 330]],
    ];

    public function draw(Canvas $c, FlyerContent $d): void
    {
        $m = self::MARGIN;
        $width = $c->width - 2 * $m;

        $c->fill(self::NAVY);

        $tint = Canvas::mix(self::NAVY, self::LIME, 0.08);
        foreach (self::BIRD as $shape) {
            $c->polygon(array_map(fn (array $p): array => [610 + $p[0], 250 + $p[1]], $shape), $tint);
        }

        // Header.
        $this->wordmark($c, $m, 80, 58, 'light');
        $c->line($d->featured ? 'FEATURED JOB' : 'NOW HIRING', $c->width - $m, 80, 58, Font::TEXT_SEMI, 26, self::LIME, 0.04, 'right');

        // Lime footer band.
        $bandHeight = self::QR_SLOT + 76;
        $bandTop = $c->height - $bandHeight;
        $c->rect(0, $bandTop, $c->width, $bandHeight, self::LIME);
        $qrLeft = $this->qr($c, $d, $c->width - $m, $bandTop + $bandHeight / 2);
        $this->footerText(
            $c, $d, $m, $bandTop + ($bandHeight - $this->footerTextHeight($d)) / 2, $qrLeft - $m - 36,
            'Apply now at', self::NAVY, self::NAVY, '#2a3a52', 54, Font::TEXT_SEMI,
        );

        // The facts under the headline decide how much room it gets.
        $rows = array_values(array_filter([
            $d->location !== null ? ['pin', $d->location] : null,
            $d->type !== null ? ['briefcase', $d->type] : null,
            $d->salary !== null ? ['banknote', $d->salary] : null,
            $d->deadline !== null ? ['calendar', 'Closes '.$d->closes()] : null,
        ]));
        $rowsHeight = $rows === [] ? 0 : 56 + count($rows) * 44 + (count($rows) - 1) * 24;
        $companyRow = $d->company === null ? 0 : ($d->logo !== null ? 76 : 52);
        $above = 56 + 30 + ($companyRow === 0 ? 0 : $companyRow + 26);

        $top = 250;
        $limit = $bandTop - 60;
        $fit = $this->fitHeadline($c, $d->title, $width, $limit - $top - $above - $rowsHeight, [116, 54], 1.02, -0.02);

        // A short job leaves spare room: part of it goes above, so the block does not cling to the top.
        $y = $top + min(120, max(0, ($limit - $top - $above - $fit['height'] - $rowsHeight) * 0.4));

        // Category pill.
        $label = mb_strtoupper($d->category ?? 'Vacancy');
        $pillWidth = $c->textWidth($label, Font::TEXT_BOLD, 26, 0.02) + 48;
        $c->roundRect($m, $y, $pillWidth, 56, 28, self::LIME);
        $c->line($label, $m + 24, $y, 56, Font::TEXT_BOLD, 26, self::NAVY, 0.02);
        $y += 56 + 30;

        // "{Company} is hiring", with the logo when there is a real one.
        if ($d->company !== null) {
            $x = $m;
            $tile = $this->logoTile($c, $d, $m, $y, 76, 18, false);

            if ($tile > 0) {
                $x += $tile + 22;
            }

            $suffix = ' is hiring';
            $room = $m + $width - $x;
            $size = $c->fitSize($d->company.$suffix, Font::TEXT_MEDIUM, [40, 38, 36, 34, 32], $room);
            $name = $c->ellipsize($d->company, Font::TEXT_MEDIUM, $size, $room - $c->textWidth($suffix, Font::TEXT_MEDIUM, $size));
            $c->line($name.$suffix, $x, $y, $companyRow, Font::TEXT_MEDIUM, $size, '#b9c6dc');
            $y += $companyRow + 26;
        }

        $y = $this->drawHeadline($c, $fit, $m, $y, self::WHITE) + 56;

        foreach ($rows as [$icon, $text]) {
            Icons::draw($c, $icon, $m, $y + 2, 40, self::LIME);
            $c->line($c->ellipsize($text, Font::TEXT_MEDIUM, 36, $width - 64), $m + 64, $y, 44, Font::TEXT_MEDIUM, 36, self::WHITE);
            $y += 44 + 24;
        }
    }
}
