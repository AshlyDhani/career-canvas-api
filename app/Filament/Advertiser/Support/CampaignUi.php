<?php

namespace App\Filament\Advertiser\Support;

use App\Domains\Admin\Models\Promotion;
use App\Domains\Advertising\Models\AdCampaign;
use App\Domains\Advertising\Services\CampaignCheckout;
use App\Domains\Advertising\Services\CampaignMailer;
use App\Domains\Advertising\Services\CampaignReport;
use App\Domains\Advertising\Services\CampaignStats;
use App\Domains\Advertising\Support\CreativeSpec;
use Filament\Forms;
use Filament\Infolists;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * How a booking is shown and handled, shared by the advertiser dashboard and
 * the admin's bookings screen so both read the same.
 */
final class CampaignUi
{
    public static function stateColumn(): TextColumn
    {
        return TextColumn::make('state')
            ->label('Status')
            ->badge()
            ->formatStateUsing(fn (string $state): string => AdCampaign::STATES[$state] ?? $state)
            ->color(fn (string $state): string => AdCampaign::STATE_COLORS[$state] ?? 'gray');
    }

    public static function runColumn(): TextColumn
    {
        return TextColumn::make('run')
            ->label('Run')
            ->getStateUsing(fn (AdCampaign $record): string => self::run($record))
            ->description(fn (AdCampaign $record): string => $record->days.' days');
    }

    public static function rateColumn(): TextColumn
    {
        return TextColumn::make('click_rate')
            ->label('Click rate')
            ->alignEnd()
            ->getStateUsing(fn (AdCampaign $record): string => ($rate = $record->ctr()) === null ? 'n/a' : number_format($rate, 2).'%');
    }

    /** "3 Dec to 2 Jan 2027", or what it is waiting for. */
    public static function run(AdCampaign $campaign): string
    {
        if ($campaign->starts_at === null || $campaign->ends_at === null) {
            return $campaign->requested_start !== null && $campaign->requested_start->isFuture()
                ? 'From '.$campaign->requested_start->format('j M Y')
                : 'Starts when it is live';
        }

        $zone = CampaignStats::zone();
        $from = $campaign->starts_at->copy()->timezone($zone);
        $to = $campaign->ends_at->copy()->timezone($zone);

        return $from->format($from->year === $to->year ? 'j M' : 'j M Y').' to '.$to->format('j M Y');
    }

    /** The PDF report, as a download. */
    public static function download(AdCampaign $campaign): StreamedResponse
    {
        $report = app(CampaignReport::class);

        return response()->streamDownload(
            function () use ($report, $campaign): void {
                echo $report->render($campaign)->output();
            },
            $report->filename($campaign),
            ['Content-Type' => 'application/pdf'],
        );
    }

    /** The advert as the client supplied it, for an infolist. */
    public static function advertSection(): Infolists\Components\Section
    {
        return Infolists\Components\Section::make('The advert')
            ->columns(2)
            ->schema([
                Infolists\Components\ImageEntry::make('artwork')
                    ->label(fn (AdCampaign $record): string => $record->kind === Promotion::KIND_CARD ? 'Logo' : ($record->narrow_image_path ? 'Desktop banner' : 'Banner'))
                    ->getStateUsing(fn (AdCampaign $record): ?string => $record->imageUrl() ? url($record->imageUrl()) : null)
                    ->height(fn (AdCampaign $record): int => $record->shape === 'leaderboard' ? 60 : 160)
                    ->extraImgAttributes(['class' => 'rounded-lg ring-1 ring-gray-950/10 dark:ring-white/20', 'style' => 'width:auto;max-width:100%;object-fit:contain'])
                    ->visible(fn (AdCampaign $record): bool => filled($record->image_path))
                    ->columnSpan(fn (AdCampaign $record): int => $record->shape === 'leaderboard' ? 2 : 1),
                Infolists\Components\ImageEntry::make('narrow_artwork')
                    ->label('Mobile banner')
                    ->getStateUsing(fn (AdCampaign $record): ?string => $record->narrowImageUrl() ? url($record->narrowImageUrl()) : null)
                    ->height(160)
                    ->extraImgAttributes(['class' => 'rounded-lg ring-1 ring-gray-950/10 dark:ring-white/20', 'style' => 'width:auto;max-width:100%;object-fit:contain'])
                    ->visible(fn (AdCampaign $record): bool => filled($record->narrow_image_path)),
                Infolists\Components\TextEntry::make('headline')->visible(fn (AdCampaign $record): bool => filled($record->headline))->weight('bold'),
                Infolists\Components\TextEntry::make('body')->label('Text')->visible(fn (AdCampaign $record): bool => filled($record->body)),
                Infolists\Components\TextEntry::make('cta')->label('Button')->visible(fn (AdCampaign $record): bool => filled($record->cta)),
                Infolists\Components\TextEntry::make('target_url')
                    ->label('Opens')
                    ->url(fn (AdCampaign $record): string => $record->target_url, shouldOpenInNewTab: true)
                    ->color('primary')
                    ->limit(70),
            ]);
    }

    /**
     * The form for replacing a booking's artwork: the same uploads and
     * wording the package asked for when it was booked.
     *
     * @return list<Forms\Components\Component>
     */
    public static function artworkForm(AdCampaign $campaign): array
    {
        $spec = CreativeSpec::for($campaign->kind, $campaign->shape);
        $fields = [];

        foreach ($spec['images'] as $field => $rule) {
            $fields[] = Forms\Components\FileUpload::make($field)
                ->label($rule['label'].' ('.$rule['hint'].')')
                ->helperText('JPG, PNG, WebP or GIF, up to '.self::megabytes().'. Leave empty to keep the one you have.')
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'image/gif'])
                ->maxSize((int) config('advertising.max_upload_kb', 1024))
                ->storeFiles(false);
        }

        if ($spec['text']) {
            $fields[] = Forms\Components\TextInput::make('headline')->required()->maxLength(CreativeSpec::HEADLINE_MAX)->default($campaign->headline);
            $fields[] = Forms\Components\Textarea::make('body')->label('Text')->rows(2)->maxLength(CreativeSpec::BODY_MAX)->default($campaign->body);
            $fields[] = Forms\Components\TextInput::make('cta')->label('Button')->maxLength(CreativeSpec::CTA_MAX)->default($campaign->cta);
        }

        $fields[] = Forms\Components\TextInput::make('target_url')
            ->label('The page your advert opens')
            ->required()
            ->url()
            ->maxLength(1000)
            ->default($campaign->target_url);

        return $fields;
    }

    /**
     * Save what the artwork form sent and put the booking back in the review
     * queue. Says what is wrong, and changes nothing, when an image is the
     * wrong size.
     *
     * @param  array<string, mixed>  $data
     */
    public static function saveArtwork(AdCampaign $campaign, array $data): bool
    {
        if (! $campaign->canReplaceArtwork()) {
            Notification::make()->title('This advert is already approved')->body('Email us the new artwork and we will swap it in.')->warning()->send();

            return false;
        }

        $checkout = app(CampaignCheckout::class);

        try {
            $artwork = $checkout->artwork($campaign->kind, $campaign->shape, [
                'image' => self::upload($data['image'] ?? null),
                'narrow_image' => self::upload($data['narrow_image'] ?? null),
            ], allRequired: false);
        } catch (ValidationException $e) {
            Notification::make()->title('That artwork does not fit')->body(collect($e->errors())->flatten()->first())->danger()->persistent()->send();

            return false;
        }

        $checkout->attach($campaign, $artwork);

        $campaign->fill(array_intersect_key($data, array_flip(['headline', 'body', 'cta', 'target_url'])));
        $campaign->forceFill(['review_status' => AdCampaign::REVIEW_PENDING, 'review_note' => null])->save();

        app(CampaignMailer::class)->resubmitted($campaign);

        Notification::make()->title('Artwork sent for review')->body('We check it within one working day and email you when it is live.')->success()->send();

        return true;
    }

    private static function upload(mixed $state): ?UploadedFile
    {
        $state = is_array($state) ? (array_values($state)[0] ?? null) : $state;

        return $state instanceof UploadedFile ? $state : null;
    }

    private static function megabytes(): string
    {
        $kb = (int) config('advertising.max_upload_kb', 1024);

        return $kb >= 1024 ? rtrim(rtrim(number_format($kb / 1024, 1), '0'), '.').' MB' : $kb.' KB';
    }
}
