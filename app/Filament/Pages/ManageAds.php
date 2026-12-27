<?php

namespace App\Filament\Pages;

use App\Domains\Admin\Services\AdminAudit;
use App\Domains\Admin\Services\AdPositions;
use App\Domains\Admin\Services\SiteSettings;
use Closure;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use InvalidArgumentException;

/**
 * Advertising on the public website, without a deploy: the site-wide switch,
 * the AdSense account and default ad units, every ad position (on or off, and
 * optionally its own ad unit pasted from Google), how the positions are shared
 * with partner promotions (PromotionResource), and any other code Google asks
 * to have on the pages.
 *
 * The address is /admin/advertising on purpose: ad blockers hide pages whose
 * address contains "/ads".
 */
class ManageAds extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationGroup = 'Settings';

    protected static ?string $navigationIcon = 'heroicon-o-rectangle-group';

    protected static ?string $navigationLabel = 'Advertising';

    protected static ?string $title = 'Advertising';

    protected static ?string $slug = 'advertising';

    protected static ?int $navigationSort = 2;

    protected static string $view = 'filament.pages.site-settings';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill($this->stored());
    }

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->schema([
                Forms\Components\Section::make('Ads on the website')
                    ->description('The publisher id is your AdSense account. It loads Google\'s ad script on every public page, answers /ads.txt and adds the tag Google looks for when you connect the site in AdSense.')
                    ->columns(2)
                    ->schema([
                        Forms\Components\Toggle::make('ads_enabled')
                            ->label('Show ads')
                            ->helperText('Off removes every ad and Google\'s ad script from the site at once.')
                            ->inline(false),
                        self::field('adsense_publisher_id', 'Publisher id')
                            ->regex('/^(ca-)?pub-\d{10,20}$/')
                            ->validationMessages(['regex' => 'A publisher id looks like pub-1234567890123456.'])
                            ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? preg_replace('/^ca-/', '', trim($state)) : null),
                    ]),

                Forms\Components\Section::make('Default ad units')
                    ->description('Used by every position below that has no code of its own. One unit is enough: a shape with no unit borrows another. With none at all, only positions with their own code show an ad (AdSense Auto ads still work if you switched them on in AdSense).')
                    ->columns(3)
                    ->schema([
                        self::slot('adsense_slot_leaderboard', 'Wide banner unit', 'Banners between sections.'),
                        self::slot('adsense_slot_sidebar', 'Sidebar unit', 'Boxes beside job lists and job pages.'),
                        self::slot('adsense_slot_native', 'In-feed unit', 'Shown between cards.'),
                    ]),

                Forms\Components\Section::make('Partner promotions')
                    ->description('Your own sites, affiliate offers and banners booked by clients (Settings, Partner promotions) are shown in the same positions as AdSense. This is how the two share a position that takes both. A position with no AdSense unit always goes to a partner, one with no fitting promotion always goes to AdSense, and a client\'s booked placement has its positions whatever the share.')
                    ->columns(2)
                    ->schema([
                        self::field('partner_share', 'Share of views for partners (percent)')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(100)
                            ->suffix('%')
                            ->helperText('50 means a shared position shows a partner on about half of the pages and AdSense on the rest. A shared position is never empty: where AdSense has it, one of your promotions is shown in its place until the Google ad has loaded, and stays if Google has no ad to show. 0 gives every shared position to AdSense first. '.(SiteSettings::defaultFor('partner_share') !== null ? 'Blank uses the server default: '.SiteSettings::defaultFor('partner_share').'.' : '')),
                    ]),

                Forms\Components\Section::make('Ad positions')
                    ->description('Every place an ad can appear. Switch a position off to remove it, and choose whether it takes AdSense, partner promotions or both. To give one its own ad unit, create the unit in AdSense (Ads, By ad unit), press Get code, and paste the whole code here. Left empty, the position uses the default unit for its shape.')
                    ->schema(self::positionGroups()),

                Forms\Components\Section::make('Other code from Google')
                    ->description('For snippets Google asks you to add to the site: site verification tags, the Auto ads code, consent messages. Whatever is pasted here is printed exactly as it is on every public page, so only paste code from a source you trust.')
                    ->schema([
                        Forms\Components\Textarea::make('head_code')
                            ->label('In the page head')
                            ->helperText('Printed just before </head>. This is where Google asks for most of its code.')
                            ->rows(4)
                            ->maxLength(10000)
                            ->extraInputAttributes(['spellcheck' => 'false', 'style' => 'font-family: monospace; font-size: 0.8rem;']),
                        Forms\Components\Textarea::make('body_code')
                            ->label('At the end of the page')
                            ->helperText('Printed just before </body>.')
                            ->rows(3)
                            ->maxLength(10000)
                            ->extraInputAttributes(['spellcheck' => 'false', 'style' => 'font-family: monospace; font-size: 0.8rem;']),
                    ]),
            ]);
    }

    /**
     * One collapsible block per page of the site, a row per position.
     *
     * @return array<int, Forms\Components\Component>
     */
    private static function positionGroups(): array
    {
        $groups = [];

        foreach (AdPositions::POSITIONS as $key => [$page, $where, $shape]) {
            $groups[$page][] = Forms\Components\Grid::make(4)->schema([
                Forms\Components\Toggle::make("positions.{$key}.on")
                    ->label($where)
                    ->helperText(AdPositions::SHAPES[$shape])
                    ->inline(false),
                Forms\Components\Select::make("positions.{$key}.show")
                    ->label('Shows')
                    ->options(AdPositions::SHOW)
                    ->default(AdPositions::SHOW_BOTH)
                    ->selectablePlaceholder(false),
                Forms\Components\Textarea::make("positions.{$key}.code")
                    ->label('Its own ad unit code')
                    ->hiddenLabel()
                    ->placeholder('Uses the default '.strtolower(AdPositions::SHAPES[$shape]).' unit. Paste an ad unit\'s code from AdSense, or just its number, to give this position its own.')
                    ->rows(2)
                    ->maxLength(4000)
                    ->columnSpan(2)
                    ->extraInputAttributes(['spellcheck' => 'false', 'style' => 'font-family: monospace; font-size: 0.8rem;'])
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        try {
                            AdPositions::parse((string) $value);
                        } catch (InvalidArgumentException $e) {
                            $fail($e->getMessage());
                        }
                    }),
            ]);
        }

        return array_map(
            fn (string $page, array $rows) => Forms\Components\Fieldset::make($page)->columns(1)->schema($rows),
            array_keys($groups),
            $groups,
        );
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

    private static function slot(string $key, string $label, string $where): Forms\Components\TextInput
    {
        $default = SiteSettings::defaultFor($key);

        return self::field($key, $label)
            ->regex('/^\d{6,20}$/')
            ->validationMessages(['regex' => 'An ad unit id is digits only, for example 8381498299.'])
            ->helperText($where.' '.($default !== null ? 'Blank uses the server default: '.$default : 'Blank: none.'));
    }

    /**
     * What the form opens with.
     *
     * @return array<string, mixed>
     */
    private function stored(): array
    {
        $settings = app(SiteSettings::class)->stored();
        $positions = [];

        foreach (app(AdPositions::class)->all() as $key => $position) {
            $positions[$key] = [
                'on' => $position['on'],
                'show' => $position['show'],
                'code' => $position['unit'] !== null ? AdPositions::snippet($position['unit']) : null,
            ];
        }

        return [
            'ads_enabled' => ($settings['ads_enabled'] ?? null) !== null
                ? filter_var($settings['ads_enabled'], FILTER_VALIDATE_BOOL)
                : filter_var(SiteSettings::defaultFor('ads_enabled') ?? true, FILTER_VALIDATE_BOOL),
            'partner_share' => $settings['partner_share'] ?? null,
            'adsense_publisher_id' => $settings['adsense_publisher_id'] ?? null,
            'adsense_slot_leaderboard' => $settings['adsense_slot_leaderboard'] ?? null,
            'adsense_slot_sidebar' => $settings['adsense_slot_sidebar'] ?? null,
            'adsense_slot_native' => $settings['adsense_slot_native'] ?? null,
            'head_code' => $settings['head_code'] ?? null,
            'body_code' => $settings['body_code'] ?? null,
            'positions' => $positions,
        ];
    }

    /** @return array<int, Action> */
    protected function getFormActions(): array
    {
        return [
            Action::make('save')->label('Save')->submit('save'),
        ];
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $positions = (array) ($data['positions'] ?? []);
        unset($data['positions']);

        // Always stored as 1 or 0, so the switch wins over the server default either way.
        $data['ads_enabled'] = ! empty($data['ads_enabled']) ? '1' : '0';

        app(AdPositions::class)->save($positions);
        app(SiteSettings::class)->save($data);

        $off = array_keys(array_filter($positions, fn ($position): bool => empty($position['on'])));
        $own = array_keys(array_filter($positions, fn ($position): bool => filled($position['code'] ?? null)));

        // What changed in outline, never the pasted code itself.
        app(AdminAudit::class)->record(auth()->user(), 'update_ad_settings', metadata: [
            'ads_enabled' => $data['ads_enabled'] === '1',
            'positions_off' => $off,
            'positions_partners_only' => array_keys(array_filter($positions, fn ($position): bool => ($position['show'] ?? null) === AdPositions::SHOW_PARTNERS)),
            'positions_adsense_only' => array_keys(array_filter($positions, fn ($position): bool => ($position['show'] ?? null) === AdPositions::SHOW_ADSENSE)),
            'positions_with_own_unit' => $own,
            'head_code' => filled($data['head_code'] ?? null),
            'body_code' => filled($data['body_code'] ?? null),
        ]);

        $this->form->fill($this->stored());

        Notification::make()
            ->title('Advertising saved')
            ->body('The public page cache was cleared, so the site shows the change now.')
            ->success()
            ->send();
    }
}
