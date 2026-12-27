<?php

namespace App\Filament\Pages;

use App\Domains\Admin\Services\AdminAudit;
use App\Domains\Admin\Services\GoogleAnalytics;
use App\Domains\Admin\Services\GoogleAnalyticsException;
use App\Domains\Admin\Services\SiteSettings;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Site-wide settings an admin can change without a deploy: tag manager,
 * Google Analytics, contact details and social links. Ads have their own
 * page (ManageAds).
 *
 * Each value overrides its config('site.*') default (which comes from .env). A
 * field left blank falls back to that default, shown as the grey placeholder.
 */
class ManageSiteSettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationGroup = 'Settings';

    protected static ?string $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationLabel = 'Site settings';

    protected static ?string $title = 'Site settings';

    protected static ?string $slug = 'site-settings';

    protected static string $view = 'filament.pages.site-settings';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(app(SiteSettings::class)->stored());
    }

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->schema([
                Forms\Components\Section::make('Analytics tags')
                    ->description('What counts the visits. Google Tag Manager loads on every public page, and Analytics, conversion tags and consent can be managed inside it. If Analytics is not set up inside Tag Manager, enter the measurement id instead. Use one or the other for Analytics, or every visit is counted twice.')
                    ->columns(2)
                    ->schema([
                        self::field('gtm_id', 'Tag Manager container id')
                            ->regex('/^GTM-[A-Z0-9]+$/i')
                            ->validationMessages(['regex' => 'A container id looks like GTM-ABC1234.'])
                            ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? strtoupper(trim($state)) : null),
                        self::field('ga_measurement_id', 'Google Analytics measurement id')
                            ->regex('/^G-[A-Z0-9]{4,20}$/i')
                            ->validationMessages(['regex' => 'A measurement id looks like G-AB12CD34EF.'])
                            ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? strtoupper(trim($state)) : null),
                    ]),

                Forms\Components\Section::make('Google Analytics insights')
                    ->description('Shows visitor numbers on the Insights page of this panel. Needs the property id and a key file from Google; the Insights page lists the steps.')
                    ->columns(2)
                    ->schema([
                        self::field('ga_property_id', 'Property ID')
                            ->regex('/^\d{5,15}$/')
                            ->validationMessages(['regex' => 'The Property ID is a number such as 123456789 (Google Analytics, Admin, Property details). It is not the G- measurement id.']),
                        Forms\Components\Placeholder::make('ga_key_status')
                            ->label('Connection')
                            ->content(fn (): string => ($email = app(GoogleAnalytics::class)->clientEmail()) !== null
                                ? 'Key on file for '.$email.'. That address needs the Viewer role on the Analytics property.'
                                : 'No key file yet.'),
                        Forms\Components\FileUpload::make('ga_key_file')
                            ->label('Service-account key file (.json)')
                            ->storeFiles(false)
                            ->maxSize(64)
                            ->acceptedFileTypes(['application/json', 'text/plain', 'text/json'])
                            ->helperText('Upload once. The key is stored encrypted and never shown again; uploading another replaces it.')
                            ->columnSpanFull(),
                    ]),

                Forms\Components\Section::make('Contact details')
                    ->description('Shown in the footer, on the contact and policy pages and in structured data.')
                    ->columns(2)
                    ->schema([
                        self::field('contact_email', 'Contact email')->email(),
                        self::field('contact_phone', 'Contact phone')->tel()->maxLength(30),
                        self::field('contact_location', 'Location')->maxLength(120),
                    ]),

                Forms\Components\Section::make('Scholarship site')
                    ->description('Our scholarship site, linked from the Career Resources menu and the footer of every page. Its banners in the ad positions are under Partner promotions.')
                    ->schema([
                        self::field('scholarships_url', 'Address')->url(),
                    ]),

                Forms\Components\Section::make('Social profiles')
                    ->description('Full links. A blank one is not shown.')
                    ->columns(2)
                    ->schema([
                        self::field('social_facebook', 'Facebook')->url(),
                        self::field('social_twitter', 'X (Twitter)')->url(),
                        self::field('social_linkedin', 'LinkedIn')->url(),
                        self::field('social_instagram', 'Instagram')->url(),
                    ]),
            ]);
    }

    private static function field(string $key, string $label): Forms\Components\TextInput
    {
        $default = SiteSettings::defaultFor($key);

        return Forms\Components\TextInput::make($key)
            ->label($label)
            ->maxLength(255)
            ->placeholder($default ?? 'Not set')
            ->helperText($default !== null ? 'Blank uses the server default: '.$default : 'Blank: none.');
    }

    /** @return array<int, Action> */
    protected function getFormActions(): array
    {
        return [
            Action::make('save')->label('Save settings')->submit('save'),
        ];
    }

    /** @return array<int, Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('test_analytics')
                ->label('Test Google Analytics')
                ->icon('heroicon-o-signal')
                ->color('gray')
                ->action(function (): void {
                    try {
                        $report = app(GoogleAnalytics::class)->report(7, fresh: true);
                    } catch (GoogleAnalyticsException $e) {
                        Notification::make()->title('Google Analytics is not connected')->body($e->getMessage())->danger()->persistent()->send();

                        return;
                    }

                    Notification::make()
                        ->title('Google Analytics is connected')
                        ->body(number_format($report['totals']['visitors']).' visitors and '.number_format($report['totals']['views']).' page views in the last 7 days. See the Insights page for the rest.')
                        ->success()
                        ->send();
                }),
            Action::make('remove_analytics_key')
                ->label('Remove Analytics key')
                ->icon('heroicon-o-trash')
                ->color('danger')
                ->visible(fn (): bool => app(GoogleAnalytics::class)->clientEmail() !== null)
                ->requiresConfirmation()
                ->modalHeading('Remove the Google Analytics key')
                ->modalDescription('The Insights page stops showing numbers until a key is uploaded again. Visits are still counted: this does not touch the tags on the site.')
                ->action(function (): void {
                    app(GoogleAnalytics::class)->forgetCredentials();
                    app(AdminAudit::class)->record(auth()->user(), 'remove_analytics_key');

                    Notification::make()->title('Key removed')->success()->send();
                }),
        ];
    }

    public function save(): void
    {
        $data = $this->form->getState();

        // The key file is not a setting like the others: it is checked, then
        // kept encrypted by the Analytics service, before anything is saved.
        $upload = Arr::pull($data, 'ga_key_file');
        $upload = is_array($upload) ? reset($upload) : $upload;
        $keyUploaded = false;

        if ($upload instanceof TemporaryUploadedFile) {
            try {
                app(GoogleAnalytics::class)->saveCredentials((string) $upload->get());
                $keyUploaded = true;
            } catch (GoogleAnalyticsException $e) {
                throw ValidationException::withMessages(['data.ga_key_file' => $e->getMessage()]);
            }
        }

        app(SiteSettings::class)->save($data);
        app(GoogleAnalytics::class)->flush();

        // Keys only: the values are not secrets, but the log stays small.
        app(AdminAudit::class)->record(auth()->user(), 'update_site_settings', metadata: [
            'set' => array_merge(
                array_keys(array_filter($data, fn ($value) => filled($value))),
                $keyUploaded ? ['ga_key_file'] : [],
            ),
        ]);

        $this->form->fill(app(SiteSettings::class)->stored());

        Notification::make()
            ->title('Settings saved')
            ->body('The public page cache was cleared, so the site shows the change now.')
            ->success()
            ->send();
    }
}
