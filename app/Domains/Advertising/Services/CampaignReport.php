<?php

namespace App\Domains\Advertising\Services;

use App\Domains\Advertising\Models\AdCampaign;
use App\Domains\Seo\Support\SiteUrl;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as PdfInstance;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * A booking's performance report as a PDF: the headline figures, a chart for
 * impressions and one for clicks, and every day of the run as a table.
 *
 * dompdf, like the CVs: pure PHP, so it runs on shared hosting. The charts
 * are plain table cells (see the view), which it draws exactly.
 */
class CampaignReport
{
    /** A PDF image wider than this adds weight and nothing the eye can see. */
    private const LOGO_WIDTH = 520;

    /** Runs of up to this many counted days get a date under every bar of a chart. */
    private const LABEL_EVERY_DAY = 10;

    public function __construct(private readonly CampaignStats $stats) {}

    public function render(AdCampaign $campaign): PdfInstance
    {
        return Pdf::setPaper('a4')->loadView('advertising.report', $this->data($campaign));
    }

    /** "advert-report-ad-12-acme-2026-12-27.pdf" */
    public function filename(AdCampaign $campaign): string
    {
        $company = trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', (string) $campaign->company), '-');

        return strtolower('advert-report-'.$campaign->reference().($company !== '' ? '-'.$company : '').'-'.CampaignStats::today()).'.pdf';
    }

    /**
     * Everything the report shows, with the figures brought up to date first.
     *
     * @return array<string, mixed>
     */
    public function data(AdCampaign $campaign): array
    {
        $campaign = $this->stats->sync($campaign);
        $zone = CampaignStats::zone();
        $run = $this->stats->runDays($campaign);
        $series = $run ? $this->stats->series([$campaign->getKey()], $run[0], $run[1]) : [];

        $daysRun = count($series);
        $best = collect($series)->sortByDesc('views')->first();

        return [
            'campaign' => $campaign,
            'series' => $series,
            'zone' => $zone,
            'daysRun' => $daysRun,
            'dayOfRun' => $campaign->dayOfRun(),
            'averageViews' => $daysRun > 0 ? (int) round($campaign->views / $daysRun) : 0,
            'bestDay' => $best !== null && $best['views'] > 0 ? $best : null,
            'charts' => [
                ['title' => 'Impressions by day', 'colour' => '#257de0', 'columns' => $this->columns($series, 'views')],
                ['title' => 'Clicks by day', 'colour' => '#f47230', 'columns' => $this->columns($series, 'clicks')],
            ],
            'logo' => $this->logo(),
            'artwork' => $this->artwork($campaign),
            'site' => (string) config('seo.site.name', config('app.name')),
            'siteUrl' => SiteUrl::home(),
            'generatedAt' => now($zone),
        ];
    }

    /**
     * One measure as chart columns: each day's height as a share of the
     * tallest day. A short run has a label under every day; a longer one only
     * under the first, the middle and the last, where there is room.
     *
     * @param  list<array{day: string, views: int, clicks: int}>  $series
     * @return array{max: int, peak: ?int, items: list<array{value: int, height: float, label: ?string}>}
     */
    private function columns(array $series, string $measure): array
    {
        $values = array_column($series, $measure);
        $max = $values === [] ? 0 : max($values);
        $last = count($series) - 1;
        $labelled = $last < self::LABEL_EVERY_DAY ? range(0, max(0, $last)) : array_unique([0, intdiv($last, 2), $last]);
        $items = [];

        foreach ($series as $index => $day) {
            $items[] = [
                'value' => $day[$measure],
                'height' => $max > 0 ? round($day[$measure] / $max * 100, 1) : 0.0,
                'label' => in_array($index, $labelled, true) ? Carbon::parse($day['day'])->format('j M') : null,
            ];
        }

        return ['max' => $max, 'peak' => $max > 0 ? array_search($max, $values, true) : null, 'items' => $items];
    }

    /** The site's logo as a data address, scaled down once and kept; null when it cannot be made. */
    private function logo(): ?string
    {
        try {
            $source = public_path('logo-dark.png');
            $cached = storage_path('app/advertising/report-logo.png');

            if (! is_file($source)) {
                return null;
            }

            if (! is_file($cached) || filemtime($cached) < filemtime($source)) {
                $this->shrink($source, $cached);
            }

            return 'data:image/png;base64,'.base64_encode((string) file_get_contents(is_file($cached) ? $cached : $source));
        } catch (Throwable) {
            return null;
        }
    }

    private function shrink(string $source, string $target): void
    {
        if (! function_exists('imagecreatefrompng')) {
            return;
        }

        [$width, $height] = getimagesize($source) ?: [0, 0];

        if ($width <= self::LOGO_WIDTH || $height < 1) {
            return;
        }

        $newHeight = (int) round($height * self::LOGO_WIDTH / $width);
        $from = imagecreatefrompng($source);
        $to = imagecreatetruecolor(self::LOGO_WIDTH, $newHeight);

        // The PDF page is white, so the logo is flattened onto white: dompdf
        // draws a picture with no see-through parts much faster.
        imagefill($to, 0, 0, imagecolorallocate($to, 255, 255, 255));
        imagecopyresampled($to, $from, 0, 0, 0, 0, self::LOGO_WIDTH, $newHeight, $width, $height);

        if (! is_dir(dirname($target))) {
            mkdir(dirname($target), 0775, true);
        }

        imagepng($to, $target);
        imagedestroy($from);
        imagedestroy($to);
    }

    /**
     * The advert's own picture for the report, as a data address. Only the
     * formats dompdf draws everywhere, and only a file of a sensible size.
     *
     * @return array{src: string, width: int, height: int}|null
     */
    private function artwork(AdCampaign $campaign): ?array
    {
        try {
            $path = (string) $campaign->image_path;

            if ($path === '' || preg_match('#^https?://#i', $path) === 1) {
                return null;
            }

            $file = public_path($path);

            if (! is_file($file)) {
                // Uploads live on the public disk; public/storage is only a link to it.
                $file = storage_path('app/public/'.preg_replace('#^storage/#', '', $path));
            }

            if (! is_file($file) || filesize($file) > 1_500_000) {
                return null;
            }

            $info = getimagesize($file);
            $mime = $info['mime'] ?? '';

            if (! in_array($mime, ['image/png', 'image/jpeg', 'image/gif'], true)) {
                return null;
            }

            // Shown no wider than 360 points and no taller than 150.
            $scale = min(360 / $info[0], 150 / $info[1], 1);

            return [
                'src' => 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($file)),
                'width' => (int) round($info[0] * $scale),
                'height' => (int) round($info[1] * $scale),
            ];
        } catch (Throwable) {
            return null;
        }
    }
}
