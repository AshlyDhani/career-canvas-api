<?php

namespace App\Filament\Pages;

use App\Domains\Admin\Services\AdminAudit;
use App\Domains\Shared\Models\Subscriber;
use App\Domains\Shared\Models\SubscriberDelivery;
use App\Domains\Shared\Services\AlertSettings;
use App\Domains\Shared\Services\JobAlertSender;
use App\Domains\Shared\Services\NewsletterRun;
use App\Domains\Shared\Services\WhatsAppSender;
use App\Filament\Resources\SubscriberDeliveryResource;
use App\Filament\Resources\SubscriberResource;
use App\Filament\Support\EmailPreview;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * The job-alert newsletter: whether it sends by itself and when, what goes in
 * it, the WhatsApp Channel link, and the buttons to look at it, test it and
 * send it by hand. The list itself is under Subscribers, and what went out is
 * in the Send log.
 */
class ManageNewsletter extends Page implements HasForms
{
    use InteractsWithForms;

    /** Most messages one click of "Send due alerts now" attempts, so the page does not time out. */
    private const SEND_NOW_CAP = 50;

    protected static ?string $navigationGroup = 'People';

    protected static ?string $navigationIcon = 'heroicon-o-newspaper';

    protected static ?string $navigationLabel = 'Newsletter';

    protected static ?string $title = 'Newsletter';

    protected static ?string $slug = 'newsletter';

    protected static ?int $navigationSort = 3;

    protected static string $view = 'filament.pages.newsletter';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(app(AlertSettings::class)->all());
    }

    public function getSubheading(): ?string
    {
        return 'Every subscriber is sent the new jobs that match their own choices of job type, category and city.';
    }

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->schema([
                Forms\Components\Section::make('Automatic sending')
                    ->description('The site checks every hour who is due: daily subscribers once a day, weekly subscribers once a week. Someone with no new matching job is skipped until there is one.')
                    ->columns(2)
                    ->schema([
                        Forms\Components\Toggle::make('enabled')
                            ->label('Send the newsletter automatically')
                            ->helperText('Off pauses the hourly sends. People can still subscribe, and you can still send by hand from this page.')
                            ->inline(false)
                            ->columnSpanFull(),
                        Forms\Components\Select::make('send_hour')
                            ->label('Start sending at')
                            ->options(collect(range(0, 23))->mapWithKeys(fn (int $hour) => [$hour => sprintf('%02d:00', $hour)])->all())
                            ->selectablePlaceholder(false)
                            ->required()
                            ->helperText('Harare time. Sending carries on each hour until '.sprintf('%02d:59', app(AlertSettings::class)->lastHour()).' for anyone still due.'),
                        Forms\Components\TextInput::make('max_per_run')
                            ->label('Most emails per hour')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(5000)
                            ->required()
                            ->helperText('Hosting companies limit how many emails an account may send in an hour. Keep this under your host\'s limit; the rest of the list goes out in the following hours.'),
                    ]),

                Forms\Components\Section::make('What goes in it')
                    ->columns(2)
                    ->schema([
                        Forms\Components\TextInput::make('max_jobs')
                            ->label('Most jobs in one email')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(30)
                            ->required()
                            ->helperText('The newest are listed; a button opens the rest on the site.'),
                        Forms\Components\Toggle::make('promote_cv')
                            ->label('Show the CV builder and CV writing boxes')
                            ->helperText('Two boxes under the jobs that link to the free CV builder and the paid CV writing packages.')
                            ->inline(false),
                        Forms\Components\Textarea::make('intro')
                            ->label('A note from the team')
                            ->rows(3)
                            ->maxLength(600)
                            ->placeholder('Leave empty for none.')
                            ->helperText('Optional. Printed above the jobs in every newsletter until you clear it: an announcement, a public holiday notice, a thank you.')
                            ->columnSpanFull(),
                    ]),

                Forms\Components\Section::make('Popup on the site')
                    ->description('A box that invites visitors to job alerts while they read jobs, companies and articles. It appears after a visitor has been on a page for a little while or has scrolled down it, never straight on arrival, and it can always be closed.')
                    ->columns(2)
                    ->schema([
                        Forms\Components\Toggle::make('popup')
                            ->label('Show the job alerts popup')
                            ->helperText('Off removes the popup from every page. The box in the footer stays.')
                            ->inline(false),
                        Forms\Components\TextInput::make('popup_days')
                            ->label('Days before it is shown again')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(365)
                            ->required()
                            ->helperText('A cookie in the visitor\'s browser remembers the popup was shown, so it does not come back on every page. Someone who subscribes is not asked again for a year.'),
                    ]),

                Forms\Components\Section::make('WhatsApp')
                    ->description('Numbers people leave on the site are saved on the WhatsApp list. Sending to them needs a WhatsApp Business account connected on the server, which is not done yet.')
                    ->schema([
                        Forms\Components\TextInput::make('whatsapp_channel_url')
                            ->label('WhatsApp Channel link')
                            ->placeholder('https://whatsapp.com/channel/...')
                            ->maxLength(255)
                            ->regex(AlertSettings::CHANNEL_URL_PATTERN)
                            ->validationMessages(['regex' => 'A channel link looks like https://whatsapp.com/channel/0029Va... Copy it from the channel in WhatsApp: Channel info, Copy link.'])
                            ->helperText('When set, a "Follow the channel" button is shown to people right after they subscribe and in every email. WhatsApp does not let a website follow a channel for someone: they tap the button and then Follow.'),
                    ]),
            ]);
    }

    /**
     * The figures at the top of the page.
     *
     * @return array<int, array{label: string, value: string, note: string, tone: string, url?: ?string}>
     */
    public function getStatus(): array
    {
        $settings = app(AlertSettings::class);
        $due = app(NewsletterRun::class)->due();
        $whatsappLive = app(WhatsAppSender::class)->configured();
        $mailer = (string) config('mail.default');
        $delivers = ! in_array($mailer, ['log', 'array', ''], true);

        $day = SubscriberDelivery::query()->where('kind', SubscriberDelivery::DIGEST)->where('created_at', '>=', now()->subDay());
        $sent = (clone $day)->where('status', SubscriberDelivery::SENT)->count();
        $failed = (clone $day)->where('status', SubscriberDelivery::FAILED)->count();
        $last = SubscriberDelivery::query()->where('kind', SubscriberDelivery::DIGEST)->where('status', SubscriberDelivery::SENT)->max('created_at');
        $waiting = Subscriber::query()->jobAlerts()->where('channel', Subscriber::WHATSAPP)->count();

        return [
            [
                'label' => 'Schedule',
                'value' => $settings->enabled() ? 'On' : 'Paused',
                'note' => $settings->enabled() ? 'Hourly, '.$settings->sendingHoursLabel() : 'Nothing is sent until it is switched back on',
                'tone' => $settings->enabled() ? 'success' : 'warning',
            ],
            [
                'label' => 'Email delivery',
                'value' => $delivers ? 'Connected' : 'Not set up',
                'note' => $delivers
                    ? 'Sent from '.config('mail.from.address')
                    : 'This server writes emails to a log file instead of sending them. Set the MAIL_ settings in the server\'s .env file.',
                'tone' => $delivers ? 'success' : 'danger',
            ],
            [
                'label' => 'Due now',
                'value' => number_format($due['email']),
                'note' => 'Email subscribers whose next alert is due'.($whatsappLive && $due['whatsapp'] > 0 ? ', plus '.number_format($due['whatsapp']).' on WhatsApp' : ''),
                'tone' => 'gray',
                'url' => SubscriberResource::getUrl('index', ['activeTab' => 'email']),
            ],
            [
                'label' => 'Sent in 24 hours',
                'value' => number_format($sent),
                'note' => ($failed > 0 ? number_format($failed).' failed. ' : '').($last ? 'Last one '.Carbon::parse($last)->diffForHumans() : 'Nothing sent yet'),
                'tone' => $failed > 0 ? 'danger' : 'gray',
                'url' => SubscriberDeliveryResource::getUrl('index'),
            ],
            [
                'label' => 'WhatsApp',
                'value' => $whatsappLive ? 'Connected' : number_format($waiting).' waiting',
                'note' => $whatsappLive ? number_format($waiting).' numbers on the list' : 'Numbers are saved. Sending starts once WhatsApp Business is connected',
                'tone' => $whatsappLive ? 'success' : 'gray',
                'url' => SubscriberResource::getUrl('index', ['activeTab' => 'whatsapp']),
            ],
        ];
    }

    /** @return array<int, Action> */
    protected function getFormActions(): array
    {
        return [
            Action::make('save')->label('Save settings')->submit('save'),
        ];
    }

    /** @return array<int, Action|ActionGroup> */
    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([
                Action::make('preview_newsletter')
                    ->label('The newsletter')
                    ->icon('heroicon-o-newspaper')
                    ->modalHeading('The newsletter')
                    ->modalContent(fn () => EmailPreview::content(
                        app(JobAlertSender::class)->preview(app(JobAlertSender::class)->sample()),
                        'A preview with the newest jobs, as a subscriber with no preferences would get it. Nothing is sent. Save the settings first to see a change here.',
                    ))
                    ->modalWidth('3xl')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close'),
                Action::make('preview_welcome')
                    ->label('The welcome email')
                    ->icon('heroicon-o-hand-raised')
                    ->modalHeading('The welcome email')
                    ->modalContent(fn () => EmailPreview::content(
                        app(JobAlertSender::class)->welcomePreview(app(JobAlertSender::class)->sample()),
                        'Sent to someone right after they subscribe by email. Nothing is sent from here.',
                    ))
                    ->modalWidth('3xl')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close'),
            ])->label('Preview')->icon('heroicon-o-eye')->color('gray')->button(),

            Action::make('send_test')
                ->label('Send me a test')
                ->icon('heroicon-o-beaker')
                ->color('gray')
                ->modalHeading('Send a test newsletter')
                ->modalDescription('One copy of the newsletter, with the newest jobs, to the address below. It is marked as a test, and nobody is added to the list.')
                ->modalSubmitActionLabel('Send test')
                ->form([
                    Forms\Components\TextInput::make('email')
                        ->label('Send it to')
                        ->email()
                        ->required()
                        ->default(fn (): ?string => auth()->user()?->email),
                ])
                ->action(function (array $data): void {
                    try {
                        app(JobAlertSender::class)->sendTest((string) $data['email']);
                    } catch (Throwable $e) {
                        Notification::make()->title('The test was not sent')->body($e->getMessage())->danger()->persistent()->send();

                        return;
                    }

                    $delivers = ! in_array((string) config('mail.default'), ['log', 'array', ''], true);

                    Notification::make()
                        ->title($delivers ? 'Test sent to '.$data['email'] : 'Test written to the log file')
                        ->body($delivers ? 'Check the inbox, and the spam folder the first time.' : 'Email delivery is not connected on this server, so nothing reached an inbox.')
                        ->{$delivers ? 'success' : 'warning'}()
                        ->send();
                }),

            Action::make('send_due')
                ->label('Send due alerts now')
                ->icon('heroicon-o-paper-airplane')
                ->requiresConfirmation()
                ->modalHeading('Send the newsletter now?')
                ->modalDescription(function (): string {
                    $due = app(NewsletterRun::class)->due();

                    return $due['email'] === 0
                        ? 'Nobody is due right now: every subscriber has had their alert for this period.'
                        : number_format($due['email']).' email subscriber(s) are due. Each gets the new jobs that match their choices; anyone with no new match is skipped. Up to '.self::SEND_NOW_CAP.' are sent per click, the rest go out with the hourly sends.';
                })
                ->modalSubmitActionLabel('Send now')
                ->action(function (): void {
                    // Fifty emails over SMTP can outlast the usual web time limit.
                    // The old limit goes back afterwards: left raised, it would
                    // still be counting down on whatever this process does next.
                    $limit = (int) ini_get('max_execution_time');
                    @set_time_limit(180);

                    try {
                        $counts = app(NewsletterRun::class)->send(self::SEND_NOW_CAP);
                    } finally {
                        @set_time_limit($limit);
                    }

                    app(AdminAudit::class)->record(auth()->user(), 'send_newsletter_now', metadata: $counts);

                    $body = number_format($counts['sent']).' sent. '.number_format($counts['no_match']).' had nothing new.'
                        .($counts['failed'] > 0 ? ' '.number_format($counts['failed']).' failed: see the send log.' : '')
                        .($counts['capped'] ? ' More are due: click again, or leave them to the hourly sends.' : '');

                    Notification::make()
                        ->title($counts['sent'] > 0 ? 'Newsletter sent' : 'Nothing was sent')
                        ->body($body)
                        ->{$counts['failed'] > 0 ? 'warning' : 'success'}()
                        ->persistent()
                        ->send();
                }),
        ];
    }

    public function save(): void
    {
        $data = $this->form->getState();

        app(AlertSettings::class)->save($data);

        // What changed in outline: the note's text itself stays out of the log.
        app(AdminAudit::class)->record(auth()->user(), 'update_newsletter_settings', metadata: [
            'enabled' => (bool) ($data['enabled'] ?? false),
            'send_hour' => (int) ($data['send_hour'] ?? 0),
            'max_per_run' => (int) ($data['max_per_run'] ?? 0),
            'max_jobs' => (int) ($data['max_jobs'] ?? 0),
            'intro' => filled($data['intro'] ?? null),
            'whatsapp_channel' => filled($data['whatsapp_channel_url'] ?? null),
            'popup' => (bool) ($data['popup'] ?? false),
            'popup_days' => (int) ($data['popup_days'] ?? 0),
        ]);

        $this->form->fill(app(AlertSettings::class)->all());

        Notification::make()->title('Newsletter settings saved')->success()->send();
    }
}
