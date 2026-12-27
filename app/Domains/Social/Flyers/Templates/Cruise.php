<?php

namespace App\Domains\Social\Flyers\Templates;

use App\Domains\Social\Flyers\Canvas;
use App\Domains\Social\Flyers\FlyerContent;
use App\Domains\Social\Flyers\Font;
use App\Domains\Social\Flyers\Icons;

/**
 * Cruise ship job of the day: sea blue with waves along the footer and the
 * reminder every cruise applicant needs (check the nationality rules).
 */
final class Cruise extends Template
{
    private const SEA = '#06304a';

    private const SWELL = '#0b4766';

    public function draw(Canvas $c, FlyerContent $d): void
    {
        $m = self::MARGIN;
        $width = $c->width - 2 * $m;

        $footerTop = $c->height - 64 - self::QR_SLOT - 12;
        $wavesTop = $footerTop - 140;

        $c->fill(self::SEA);

        // Header and kicker.
        $this->wordmark($c, $m, 80, 56, 'light');

        $y = 204;
        Icons::draw($c, 'ship', $m, $y, 46, self::LIME);
        $c->line('CRUISE SHIP JOB OF THE DAY', $m + 46 + 18, $y, 46, Font::TEXT_BOLD, 30, self::LIME, 0.12);
        $y += 46 + 34;

        // What sits under the headline decides how much room it gets.
        $facts = $this->facts($d, 'WHERE', 'CONTRACT');
        $companyGap = $d->logo !== null ? 30 : 20;
        $companyHeight = $d->company === null ? 0 : $companyGap + 58;
        $below = $companyHeight + ($facts === [] ? 0 : 48 + 76) + 40 + 72;

        $y = $this->headline($c, $d->title, $m, $y, $width, $wavesTop + 16 - $below - $y, [118, 54], 1.02, -0.02, self::WHITE);

        if ($d->company !== null) {
            $y += $companyGap;
            $x = $m;
            $tile = $this->logoTile($c, $d, $m, $y - 4, 66, 16, false);

            if ($tile > 0) {
                $x += $tile + 20;
            }

            $size = $c->fitSize($d->company, Font::TEXT_SEMI, [46, 44, 42, 40, 38, 36, 34], $m + $width - $x);
            $c->line($c->ellipsize($d->company, Font::TEXT_SEMI, $size, $m + $width - $x), $x, $y, 58, Font::TEXT_SEMI, $size, '#d6e7f0');
            $y += 58;
        }

        if ($facts !== []) {
            $y = $this->columns($c, $facts, $m, $y + 48, $width, self::LIME, self::WHITE);
        }

        // The nationality note.
        $y += 40;
        $note = 'Check nationality requirements before applying.';
        $noteWidth = $c->textWidth($note, Font::TEXT_MEDIUM, 26) + 52;
        $c->borderedRect($m, $y, $noteWidth, 72, 16, 2, Canvas::mix(self::SEA, self::LIME, 0.6), self::SEA);
        $c->line($note, $m + 26, $y, 72, Font::TEXT_MEDIUM, 26, '#e8f3d0');

        // A faint ship riding the swell, when the text leaves it clear water.
        $shipSize = 236;
        $shipTop = $wavesTop + 30 - $shipSize * 18.8 / 24;

        if ($y - 40 <= $shipTop + 14) {
            Icons::draw($c, 'vessel', $c->width - $m - $shipSize + 4, $shipTop, $shipSize, self::SWELL, 1.2);
        }

        // Waves, then the navy footer under them.
        $this->wave($c, $wavesTop, 70, self::SWELL);
        $this->wave($c, $wavesTop, 120, self::NAVY);
        $c->rect(0, $footerTop, $c->width, $c->height - $footerTop, self::NAVY);

        $qrCenter = $c->height - 64 - self::QR_SLOT / 2;
        $qrLeft = $this->qr($c, $d, $c->width - $m, $qrCenter);
        $this->footerText(
            $c, $d, $m, $qrCenter + self::QR_SLOT / 2 - $this->footerTextHeight($d) - 6, $qrLeft - $m - 36,
            'Full details and how to apply:', '#b9c6dc', self::LIME, '#8fa0bb',
        );
    }

    /**
     * One swell across the page, filled down to the footer. The curve is the
     * one from the design, drawn on a 1080x200 grid squashed to 140 high.
     */
    private function wave(Canvas $c, float $top, float $level, string $hex): void
    {
        $squash = 140 / 200;
        $points = array_merge(
            Canvas::bezier([0, $level], [180, $level - 50], [360, $level + 50], [540, $level], 40),
            Canvas::bezier([540, $level], [720, $level - 50], [900, $level - 50], [1080, $level], 40),
        );

        $shape = array_map(fn (array $p): array => [$p[0] * $c->width / 1080, $top + $p[1] * $squash], $points);
        $shape[] = [$c->width, $top + 142];
        $shape[] = [0, $top + 142];

        $c->polygon($shape, $hex);
    }
}
