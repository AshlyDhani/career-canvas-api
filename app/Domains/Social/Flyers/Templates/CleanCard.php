<?php

namespace App\Domains\Social\Flyers\Templates;

use App\Domains\Social\Flyers\Canvas;
use App\Domains\Social\Flyers\FlyerContent;
use App\Domains\Social\Flyers\Font;

/**
 * Clean Card: a white card on a pale background with the employer's logo and
 * a large salary badge. The light one of the set.
 */
final class CleanCard extends Template
{
    private const PAGE = '#e9f1ee';

    private const GREY = '#4a5a70';

    public function draw(Canvas $c, FlyerContent $d): void
    {
        $m = 72;
        $width = $c->width - 2 * $m;

        $c->gradient(0, 0, $c->width, $c->height, '#eef5f2', '#e2ece8');

        // Header.
        $this->wordmark($c, $m, 68, 52, 'dark');
        $c->line('Job of the day', $c->width - $m, 68, 52, Font::TEXT_SEMI, 26, '#0f6b5c', 0.0, 'right');

        // Navy footer bar.
        $barHeight = self::QR_SLOT + 44;
        $barTop = $c->height - 60 - $barHeight;
        $c->roundRect($m, $barTop, $width, $barHeight, 28, self::NAVY);
        $qrLeft = $this->qr($c, $d, $m + $width - 26, $barTop + $barHeight / 2);
        $this->footerText(
            $c, $d, $m + 44, $barTop + ($barHeight - $this->footerTextHeight($d, 50)) / 2, $qrLeft - $m - 44 - 32,
            'Apply at', '#b9c6dc', self::LIME, '#8fa0bb', 50,
        );

        // The card.
        $cardTop = 160;
        $cardBottom = $barTop - 36;
        $c->shadowBelow($m, $cardTop, $width, $cardBottom - $cardTop, 36, 30, self::NAVY, 0.22);
        $c->roundRect($m, $cardTop, $width, $cardBottom - $cardTop, 36, self::WHITE);

        $x = $m + 60;
        $inner = $width - 120;
        $y = $cardTop + 52;

        // Employer: logo (or initials) tile, name, sector.
        $sector = $d->category ?? $d->industry;

        if ($d->company !== null) {
            $tile = 108;
            $textX = $x;

            $tileWidth = $this->logoTile($c, $d, $x, $y, $tile, 22, true, '#e3ebe8');

            if ($tileWidth > 0) {
                $textX += $tileWidth + 28;
            }

            $room = $x + $inner - $textX;
            $size = $c->fitSize($d->company, Font::TEXT_SEMI, [38, 36, 34, 32, 30], $room);
            $blockTop = $y + ($tile - ($sector === null ? 48 : 48 + 36)) / 2;
            $c->line($c->ellipsize($d->company, Font::TEXT_SEMI, $size, $room), $textX, $blockTop, 48, Font::TEXT_SEMI, $size, self::NAVY);

            if ($sector !== null) {
                $c->line($c->ellipsize($sector, Font::TEXT, 26, $room), $textX, $blockTop + 48, 36, Font::TEXT, 26, self::GREY);
            }

            $y += $tile + 30;
        } elseif ($sector !== null) {
            $c->line(mb_strtoupper($sector), $x, $y, 34, Font::TEXT_BOLD, 24, '#0f6b5c', 0.06);
            $y += 34 + 24;
        }

        // Bottom of the card: fact tiles, with the badge above them.
        $badge = match (true) {
            $d->salary !== null => ['SALARY', $d->salary],
            $d->deadline !== null => ['APPLY BY', (string) $d->closes()],
            default => null,
        };

        $tiles = array_values(array_filter([
            $d->locationShort !== null ? ['Location', $d->locationShort] : null,
            $d->type !== null ? ['Job type', $d->type] : null,
            $d->deadline !== null && $d->salary !== null ? ['Closes', (string) $d->closes(true)] : null,
        ]));

        if (count($tiles) < 3 && $d->category !== null && $d->company !== null && $d->industry !== null && $d->industry !== $d->category) {
            $tiles[] = ['Sector', $d->industry];
        }

        $bottom = $cardBottom - 52;

        if ($tiles !== []) {
            $gap = 20;
            $tileWidth = ($inner - (count($tiles) - 1) * $gap) / count($tiles);
            $tileTop = $bottom - 116;

            foreach ($tiles as $i => [$label, $value]) {
                $tx = $x + $i * ($tileWidth + $gap);
                $c->roundRect($tx, $tileTop, $tileWidth, 116, 20, '#f1f5f4');
                $c->line($label, $tx + 26, $tileTop + 20, 30, Font::TEXT_MEDIUM, 22, self::GREY);
                $size = $c->fitSize($value, Font::TEXT_SEMI, [32, 30, 28, 26, 24], $tileWidth - 52);
                $c->line($c->ellipsize($value, Font::TEXT_SEMI, $size, $tileWidth - 52), $tx + 26, $tileTop + 54, 42, Font::TEXT_SEMI, $size, self::NAVY);
            }

            $bottom = $tileTop - 24;
        }

        if ($badge !== null) {
            $sizes = [60, 56, 52, 48, 44, 40, 36];
            $size = $c->fitSize($badge[1], Font::DISPLAY, $sizes, $inner - 64, -0.01);
            $value = $c->ellipsize($badge[1], Font::DISPLAY, $size, $inner - 64, -0.01);
            $badgeWidth = max(340, $c->textWidth($value, Font::DISPLAY, $size, -0.01) + 64);
            $badgeTop = $bottom - 136;
            $c->roundRect($x, $badgeTop, $badgeWidth, 136, 22, self::LIME);
            $c->line($badge[0], $x + 32, $badgeTop + 22, 28, Font::TEXT_BOLD, 22, self::NAVY, 0.08);
            $c->line($value, $x + 32, $badgeTop + 52, 66, Font::DISPLAY, $size, self::NAVY, -0.01);
            $bottom = $badgeTop - 28;
        }

        // The headline takes what is left, centred in it.
        $this->headline($c, $d->title, $x, $y, $inner, $bottom - $y, [124, 50], 1.02, -0.03, self::NAVY, 4, true);
    }
}
