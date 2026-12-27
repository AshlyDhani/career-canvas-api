<?php

namespace App\Filament\Pages;

use App\Domains\Admin\Services\AdminAudit;
use App\Domains\Admin\Services\GoogleAnalytics;
use App\Domains\Advertising\Services\MediaKit;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/**
 * The few things about advertising an admin types in: the audience figures
 * shown on /advertise, and the bank details sent to clients who pay by
 * transfer. Packages and prices have their own screen (Advert packages).
 *
 * A figure left empty is not shown at all, unless Google Analytics is
 * connected, in which case visitors and page views come from there. Nothing
 * on the page is ever estimated.
 */
class ManageMediaKit extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationGroup = 'Sales';

    protected static ?string $navigationIcon = 'heroicon-o-presentation-chart-line';

    protected static ?string $navigationLabel = 'Advertise page';

    protected static ?string $title = 'Advertise page';

    protected static ?string $slug = 'advertise-page';

    protected static ?int $navigationSort = 5;

    // The same plain "form and a save button" page the site settings use.
    protected static string $view = 'filament.pages.site-settings';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(app(MediaKit::class)->stored());
    }

    public function form(Form $form): Form
    {
        $connected = app(GoogleAnalytics::class)->configured();

        return $form
            ->statePath('data')
            ->schema([
                Forms\Components\Section::make('Audience figures')
                    ->description($connected
                        ? 'Google Analytics is connected, so visitors and page views are read from it (the last 28 days). Type a number only to show a different one. Live jobs, employers and subscribers are always counted from the site.'
                        : 'Google Analytics is not connected yet, so type your monthly visitors and page views here, from whichever analytics you use. A figure left empty is simply not shown. Live jobs, employers and subscribers are always counted from the site.')
                    ->columns(3)
                    ->schema([
                        Forms\Components\TextInput::make('monthly_visitors')->label('Visitors a month')->integer()->minValue(0)->maxValue(1_000_000_000),
                        Forms\Components\TextInput::make('monthly_pageviews')->label('Page views a month')->integer()->minValue(0)->maxValue(1_000_000_000),
                        Forms\Components\TextInput::make('mobile_share')->label('Read on a phone')->integer()->minValue(1)->maxValue(100)->suffix('%'),
                        Forms\Components\Textarea::make('audience_note')
                            ->label('Who the audience is')
                            ->rows(3)
                            ->maxLength(600)
                            ->helperText('One or two sentences shown under the figures, for example where most readers are and what they come for. Leave empty to show none.')
                            ->columnSpanFull(),
                    ]),

                Forms\Components\Section::make('Bank transfer')
                    ->description('Clients who choose bank transfer when they book are shown this, and it is in the email they get. Leave it empty and they are told an invoice will follow, which you then send yourself.')
                    ->schema([
                        Forms\Components\Textarea::make('payment_details')
                            ->label('Payment details')
                            ->rows(5)
                            ->maxLength(1000)
                            ->placeholder("Account name\nBank and branch\nAccount number\nCurrency"),
                    ]),
            ]);
    }

    public function save(): void
    {
        $state = $this->form->getState();

        app(MediaKit::class)->save($state);
        app(AdminAudit::class)->record(auth()->user(), 'advertise_page.updated');

        Notification::make()->title('Saved')->body('The Advertise page now shows these.')->success()->send();
    }

    /** @return array<int, Action> */
    protected function getFormActions(): array
    {
        return [
            Action::make('save')->label('Save')->submit('save'),
        ];
    }

    /** @return array<int, Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('page')
                ->label('See the Advertise page')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url('/advertise', shouldOpenInNewTab: true),
        ];
    }
}
