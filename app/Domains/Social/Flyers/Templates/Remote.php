<?php

namespace App\Domains\Social\Flyers\Templates;

use App\Domains\Jobs\Enums\HubSlug;
use App\Domains\Social\Flyers\Canvas;
use App\Domains\Social\Flyers\FlyerContent;
use App\Domains\Social\Flyers\Font;
use App\Domains\Social\Flyers\Icons;

/**
 * Remote job of the day: deep blue with a globe, and the promise that matters
 * to the reader up front ("Open to applicants in Zimbabwe").
 */
final class Remote extends Template
{
    private const BLUE = '#0f2547';

    public function draw(Canvas $c, FlyerContent $d): void
    {
        $m = self::MARGIN;
        $width = $c->width - 2 * $m;

        $c->fill(self::BLUE);
        $this->globe($c);

        $this->wordmark($c, $m, 80, 56, 'light');

        // Footer: a hairline, then where to apply and the QR code.
        $qrCenter = $c->height - 68 - self::QR_SLOT / 2;
        $ruleY = $qrCenter - self::QR_SLOT / 2 - 40;
        $c->rect($m, $ruleY, $width, 2, Canvas::mix(self::BLUE, self::WHITE, 0.16));
        $qrLeft = $this->qr($c, $d, $c->width - $m, $qrCenter);
        $domain = $d->hub === HubSlug::Remote->value ? $d->siteLabel.'/remote' : $d->siteLabel;
        $this->footerText(
            $c, $d, $m, $qrCenter - $this->footerTextHeight($d) / 2, $qrLeft - $m - 36,
            'Full details and how to apply:', '#b9c6dc', self::LIME, '#8fa0bb', 54, Font::TEXT, $domain,
        );

        // Kicker and the hollow "WORK FROM ZIMBABWE".
        $y = 236;
        $y = $c->line('REMOTE JOB OF THE DAY', $m, $y, 38, Font::TEXT_BOLD, 30, self::LIME, 0.12);
        $y += 22;
        $y = $c->outlinedLine('WORK FROM ZIMBABWE', $m, $y, 76, Font::DISPLAY, 66, self::LIME, self::BLUE, 1.6, 0.03);
        $y += 40;

        // Pills are laid out first: they decide how much room the headline gets.
        $pills = $this->pillRows($c, $d, $width);
        $pillsHeight = count($pills) * 68 + max(0, count($pills) - 1) * 18;
        $companyGap = $d->logo !== null ? 30 : 22;
        $companyHeight = $d->company === null ? 0 : $companyGap + 56;

        $y = $this->headline($c, $d->title, $m, $y, $width, $ruleY - 48 - $pillsHeight - 52 - $companyHeight - $y, [112, 54], 1.02, -0.02, self::WHITE);

        if ($d->company !== null) {
            $y += $companyGap;
            $x = $m;

            $tile = $this->logoTile($c, $d, $m, $y - 4, 64, 16, false);

            if ($tile > 0) {
                $x += $tile + 20;
            }

            $text = 'at '.$d->company;
            $size = $c->fitSize($text, Font::TEXT_SEMI, [44, 42, 40, 38, 36, 34], $m + $width - $x);
            $c->line($c->ellipsize($text, Font::TEXT_SEMI, $size, $m + $width - $x), $x, $y, 56, Font::TEXT_SEMI, $size, '#dbe4f2');
            $y += 56;
        }

        $y += 52;

        foreach ($pills as $row) {
            $x = $m;

            foreach ($row as $pill) {
                $this->pill($c, $pill, $x, $y);
                $x += $pill['width'] + 18;
            }

            $y += 68 + 18;
        }
    }

    /**
     * @return list<list<array{text: string, solid: bool, width: float}>>
     */
    private function pillRows(Canvas $c, FlyerContent $d, float $width): array
    {
        $texts = array_values(array_filter([
            $d->type,
            $d->salary,
            $d->deadline !== null ? 'Closes '.$d->closes(true) : null,
        ]));

        $pills = [[
            'text' => 'Open to applicants in Zimbabwe',
            'solid' => true,
            'width' => $c->textWidth('Open to applicants in Zimbabwe', Font::TEXT_BOLD, 30) + 56 + 44,
        ]];

        foreach ($texts as $text) {
            $text = $c->ellipsize($text, Font::TEXT_SEMI, 30, $width - 60);
            $pills[] = ['text' => $text, 'solid' => false, 'width' => $c->textWidth($text, Font::TEXT_SEMI, 30) + 56];
        }

        $rows = [];
        $row = [];
        $used = 0.0;

        foreach ($pills as $pill) {
            if ($row !== [] && $used + 18 + $pill['width'] > $width) {
                $rows[] = $row;
                $row = [];
                $used = 0.0;
            }

            $used += ($row === [] ? 0 : 18) + $pill['width'];
            $row[] = $pill;
        }

        if ($row !== []) {
            $rows[] = $row;
        }

        return array_slice($rows, 0, 2);
    }

    /** @param array{text: string, solid: bool, width: float} $pill */
    private function pill(Canvas $c, array $pill, float $x, float $y): void
    {
        if ($pill['solid']) {
            $c->roundRect($x, $y, $pill['width'], 68, 34, self::LIME);
            Icons::draw($c, 'check', $x + 26, $y + 18, 32, self::NAVY, 3.0);
            $c->line($pill['text'], $x + 28 + 44, $y, 68, Font::TEXT_BOLD, 30, self::NAVY);

            return;
        }

        $c->borderedRect($x, $y, $pill['width'], 68, 34, 2, Canvas::mix(self::BLUE, self::WHITE, 0.4), self::BLUE);
        $c->line($pill['text'], $x + 28, $y, 68, Font::TEXT_SEMI, 30, self::WHITE);
    }

    /** A large, faint wireframe globe bleeding off the top right corner. */
    private function globe(Canvas $c): void
    {
        $hex = Canvas::mix(self::BLUE, self::LIME, 0.16);
        $cx = 960;
        $cy = 200;
        $r = 440;

        $c->stroke(Canvas::arc($cx, $cy, $r, $r, 0, 360, 180), 3, $hex);
        $c->stroke(Canvas::arc($cx, $cy, $r * 0.42, $r, 0, 360, 140), 3, $hex);
        $c->stroke(Canvas::arc($cx, $cy, $r * 0.8, $r, 0, 360, 160), 3, $hex);

        foreach ([-0.5, 0.0, 0.5] as $latitude) {
            $half = sqrt(1 - $latitude ** 2) * $r;
            $c->stroke([[$cx - $half, $cy + $latitude * $r], [$cx + $half, $cy + $latitude * $r]], 3, $hex);
        }
    }
}
